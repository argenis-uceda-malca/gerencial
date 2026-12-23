<?php

namespace App\Console\Commands;

use App\Models\FeControlRegistro;
use App\Models\FeTienda;
use App\Services\Captura\ConexionTiendaService;
use Illuminate\Console\Command;
use Throwable;

class MonitorearBizlinks extends Command
{
    protected $signature   = 'captura:monitorear-bizlinks {--tienda= : Código de tienda específica}';
    protected $description = 'Sincroniza el estado y errores de Bizlinks en fe_control_registros';

    public function handle(ConexionTiendaService $conexionSvc): int
    {
        $query = FeTienda::where('estado', 'ACTIVA');
        if ($this->option('tienda')) {
            $query->where('codigo_tienda', $this->option('tienda'));
        }

        foreach ($query->get() as $tienda) {
            $this->resetearAtascados($tienda);
            $this->sincronizarTienda($tienda, $conexionSvc);
        }

        return 0;
    }

    private function resetearAtascados(FeTienda $tienda): void
    {
        // Documentos CAPTURADO sin respuesta de Bizlinks después de 30 minutos:
        // Bizlinks filtra por fecha al reiniciarse y no levanta registros viejos.
        // Resetear a ERROR_CAPTURA para que el motor los re-inserte automáticamente.
        $atascados = FeControlRegistro::where('codigo_tienda', $tienda->codigo_tienda)
            ->where('estado', 'CAPTURADO')
            ->whereNotNull('serie_numero_bizlinks')
            ->where(function ($q) {
                $q->whereNull('estado_bizlinks')
                  ->orWhere('estado_bizlinks', '');
            })
            ->where('fecha_captura', '<', now()->subMinutes(30))
            ->get();

        foreach ($atascados as $reg) {
            $reg->estado = 'PENDIENTE';
            $reg->save();

            $reg->auditoria()->create([
                'estado_anterior' => 'CAPTURADO',
                'estado_nuevo'    => 'PENDIENTE',
                'origen'          => 'MONITOREO',
                'detalle'         => 'Re-envío automático: sin respuesta de Bizlinks por más de 30 minutos.',
            ]);
        }

        if ($atascados->count() > 0) {
            $this->info("[{$tienda->codigo_tienda}] Re-envío automático: {$atascados->count()} documentos sin respuesta de Bizlinks → PENDIENTE");
        }
    }

    private function sincronizarTienda(FeTienda $tienda, ConexionTiendaService $conexionSvc): void
    {
        $registros = FeControlRegistro::where('codigo_tienda', $tienda->codigo_tienda)
            ->where('estado', 'CAPTURADO')
            ->whereNotNull('serie_numero_bizlinks')
            ->where(function ($q) {
                // Estados no finales: re-sincronizar hasta obtener A (aceptado) o R (rechazado).
                // P = pendiente de respuesta SUNAT (no es estado final).
                // L = en Resumen Diario (pendiente de procesamiento nocturno).
                // E = error transitorio en Bizlinks.
                // NULL = recién capturado, sin estado aún.
                $q->where(function ($q2) {
                    $q2->whereNull('estado_bizlinks')
                       ->orWhereIn('estado_bizlinks', ['L', 'E', 'P']);
                })->where(function ($q2) {
                    // No re-sincronizar si ya se revisó hace menos de 5 minutos.
                    $q2->whereNull('fecha_sync_bizlinks')
                       ->orWhere('fecha_sync_bizlinks', '<', now()->subMinutes(5));
                });
                // Red de seguridad: A/R de los últimos 3 días se re-verifican cada hora
                // (un reenvío o un estado mal leído antes se corrige solo).
                $q->orWhere(function ($q2) {
                    $q2->whereIn('estado_bizlinks', ['A', 'R'])
                       ->where('fecha_captura', '>=', now()->subDays(3))
                       ->where(function ($q3) {
                           $q3->whereNull('fecha_sync_bizlinks')
                              ->orWhere('fecha_sync_bizlinks', '<', now()->subMinutes(60));
                       });
                });
            })
            ->get();

        if ($registros->isEmpty()) {
            return;
        }

        try {
            $conexion = $conexionSvc->conexionBizlinks($tienda);
            $pfx      = $conexionSvc->prefijoBizlinks($tienda);

            // En vez de 2 queries por registro, traer todos los estados en 2 queries
            // totales usando IN por lotes de 500 (límite seguro de parámetros SQL Server).
            $actualizados = 0;
            foreach ($registros->chunk(500) as $lote) {
                $series = $lote->pluck('serie_numero_bizlinks')->all();
                $ph     = implode(',', array_fill(0, count($series), '?'));

                $responses = collect($conexion->select(
                    "SELECT [serieNumero], [tipoDocumento], bl_estadoRegistro, bl_estadoProceso,
                            bl_mensaje, bl_mensajeSunat
                     FROM {$pfx}[SPE_EINVOICE_RESPONSE]
                     WHERE [serieNumero] IN ({$ph})",
                    $series
                ))->keyBy(function ($r) {
                    // Boleta y NC pueden compartir serie-número: la clave incluye el tipo.
                    return $r->serieNumero . '|' . $r->tipoDocumento;
                });

                $errorLogs = collect($conexion->select(
                    "SELECT SERIENUMERO, CODIGOERROR, DESCRIPCIONERROR
                     FROM {$pfx}[SPE_ERROR_LOG]
                     WHERE SERIENUMERO IN ({$ph})",
                    $series
                ))->keyBy('SERIENUMERO');

                $now = now();
                foreach ($lote as $reg) {
                    $serie    = $reg->serie_numero_bizlinks;
                    $response = $responses->get($serie . '|' . $reg->tipo_documento_sunat);
                    $errorLog = $errorLogs->get($serie);

                    if ($response) {
                        // Estado real = respuesta de SUNAT, no la existencia del PDF:
                        // Bizlinks genera PDF/CDR también para pendientes (PE_09) y rechazados (RC_05).
                        //   SIGNED/AC_03 + bl_mensajeSunat codigo=0  → aceptado
                        //   SIGNED/RC_05 + bl_mensajeSunat codigo<>0 → rechazado
                        //   SIGNED/PE_09 sin mensaje SUNAT           → pendiente (se vuelve a consultar)
                        $proceso           = (string) ($response->bl_estadoProceso ?? '');
                        $mensajeSunatJson  = json_decode($response->bl_mensajeSunat ?? '', true);
                        $codigoSunat       = isset($mensajeSunatJson['codigo']) ? (string) $mensajeSunatJson['codigo'] : null;
                        if (strpos($proceso, 'RC_') !== false || ($codigoSunat !== null && $codigoSunat !== '0')) {
                            $estado = 'R';
                        } elseif (strpos($proceso, 'AC_') !== false || $codigoSunat === '0') {
                            $estado = 'A';
                        } else {
                            $estado = 'P';
                        }
                        $mensaje = $response->bl_mensajeSunat ?: $response->bl_mensaje ?: null;
                        if ($errorLog && ! in_array($estado, ['A'])) {
                            $mensaje = $mensaje ?: "Error {$errorLog->CODIGOERROR}: {$errorLog->DESCRIPCIONERROR}";
                        }
                        $codigo = ($estado === 'R' && $codigoSunat !== null) ? $codigoSunat : null;
                    } elseif ($errorLog) {
                        $estado  = 'E';
                        $mensaje = "Error {$errorLog->CODIGOERROR}: {$errorLog->DESCRIPCIONERROR}";
                        $codigo  = (string) $errorLog->CODIGOERROR;
                    } else {
                        continue;
                    }

                    $reg->update([
                        'estado_bizlinks'       => $estado,
                        'codigo_error_bizlinks'  => $codigo,
                        'mensaje_bizlinks'       => mb_substr($mensaje ?? '', 0, 500),
                        'fecha_sync_bizlinks'    => $now,
                    ]);
                    $actualizados++;
                }
            }

            $this->info("[{$tienda->codigo_tienda}] Sincronizados {$actualizados}/{$registros->count()} registros");
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            // Simplificar errores TCP/de red para no exponer nombres de tablas o queries
            if (str_contains($msg, 'TCP') || str_contains($msg, 'connection') || str_contains($msg, 'conectado')) {
                $msg = 'No se pudo conectar al servidor (timeout de red)';
            } elseif (str_contains($msg, 'Login') || str_contains($msg, 'login')) {
                $msg = 'Credenciales incorrectas o servidor no disponible';
            } elseif (strlen($msg) > 120) {
                $msg = mb_substr($msg, 0, 120) . '…';
            }
            $this->error("[{$tienda->codigo_tienda}] Sin conexión a Bizlinks: {$msg}");
        } finally {
            try { $conexionSvc->cerrar($tienda, 'bizlinks'); } catch (Throwable $e) {}
        }
    }
}
