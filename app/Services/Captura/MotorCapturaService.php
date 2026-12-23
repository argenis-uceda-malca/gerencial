<?php

namespace App\Services\Captura;

use App\Models\FeControlRegistro;
use App\Models\FeLogSistema;
use App\Models\FeTienda;
use App\Services\Captura\DuplicadoEnBizlinksException;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Orquesta la captura completa de una tienda: detecta ventas nuevas,
 * las transforma, valida, e inserta en Bizlinks. Ver Diseno de Flujo
 * del Motor de Captura para el algoritmo completo documentado.
 */
class MotorCapturaService
{
    /** @var ConexionTiendaService */
    private $conexiones;
    /** @var DetectorVentasService */
    private $detector;
    /** @var TransformadorDocumentoService */
    private $transformador;
    /** @var ValidadorCapturaService */
    private $validador;
    /** @var InsercionBizlinksService */
    private $insercion;

    public function __construct(
        ConexionTiendaService $conexiones,
        DetectorVentasService $detector,
        TransformadorDocumentoService $transformador,
        ValidadorCapturaService $validador,
        InsercionBizlinksService $insercion
    ) {
        $this->conexiones   = $conexiones;
        $this->detector     = $detector;
        $this->transformador = $transformador;
        $this->validador    = $validador;
        $this->insercion    = $insercion;
    }

    /**
     * Procesa todas las ventas nuevas de una tienda. Aisla cualquier
     * excepcion para que un fallo en una tienda no afecte a las demas.
     *
     * @return array{capturados: int, cuarentena: int, errores: int}
     */
    public function procesarTienda(FeTienda $tienda): array
    {
        $resumen = ['capturados' => 0, 'cuarentena' => 0, 'errores' => 0];

        // Una sola corrida por tienda a la vez: si otra ejecución del motor
        // (mutex del scheduler vencido, corrida manual) ya la está procesando, se salta.
        $claveTienda = 'tienda:' . $tienda->codigo_tienda;
        if (! $this->bloquear($claveTienda, 0)) {
            FeLogSistema::log('INFO', 'MOTOR_CAPTURA', "Tienda {$tienda->codigo_tienda}: omitida, otra ejecución la está procesando.", $tienda->codigo_tienda);
            return $resumen;
        }

        try {
            $conexionSoluflex = $this->conexiones->conexionSoluflex($tienda);
            $pfxSoluflex      = $this->conexiones->prefijoSoluflex($tienda);

            if ($tienda->tipo_fuente === 'CENTRAL') {
                // Sucursales con motor individual activo: se excluyen de la captura
                // central para evitar duplicados (cada motor captura las suyas).
                $sucursalesConMotor = FeTienda::where('tipo_fuente', 'TIENDA')
                    ->where('estado', 'ACTIVA')
                    ->whereNotNull('idsucursal_soluflex')
                    ->pluck('idsucursal_soluflex')
                    ->toArray();

                // Ventana deslizante de 5 días: cubre retrasos de sincronización
                // en tiendas que pierden conexión temporalmente.
                $fechaInicioCentral = date('Ymd', strtotime('-1 day'));

                $ventas = $this->detector->obtenerDocumentosCentral(
                    $conexionSoluflex,
                    $pfxSoluflex,
                    $fechaInicioCentral,
                    $sucursalesConMotor
                );
            } else {
                $ventas = $this->detector->obtenerVentasNuevas(
                    $conexionSoluflex,
                    $tienda->ultimo_idtransaccion_capturado,
                    $pfxSoluflex
                );
            }

            // Reintentar documentos que quedaron PENDIENTE o ERROR_CAPTURA
            // antes del cursor (captura parcial, fallo de red, etc.).
            // Sin esto, el detector nunca los devuelve porque su IDTRANSACCION
            // ya quedó por debajo de ultimo_idtransaccion_capturado.
            $pendientes = FeControlRegistro::where('codigo_tienda', $tienda->codigo_tienda)
                ->whereIn('estado', ['PENDIENTE', 'ERROR_CAPTURA'])
                ->orderBy('idtransaccion_soluflex')
                ->get();

            foreach ($pendientes as $reg) {
                $venta = $this->detector->obtenerVentaPorId(
                    $conexionSoluflex,
                    (int) $reg->idtransaccion_soluflex,
                    $pfxSoluflex
                );
                if ($venta) {
                    $this->procesarVenta($tienda, $conexionSoluflex, $pfxSoluflex, $venta, $resumen);
                }
            }

            foreach ($ventas as $venta) {
                $this->procesarVenta($tienda, $conexionSoluflex, $pfxSoluflex, $venta, $resumen);

                // CENTRAL no usa cursor: la deduplicación la hace firstOrCreate
                // en procesarVenta() vía la restricción UNIQUE de fe_control_registros.
                // Solo las tiendas con cursor propio avanzan aquí.
                if ($tienda->tipo_fuente !== 'CENTRAL') {
                    $tienda->ultimo_idtransaccion_capturado = (int) $venta->IDTRANSACCION;
                    $tienda->save();
                }
            }

            $tienda->fecha_ultima_captura = now();
            $tienda->save();

            FeLogSistema::log(
                'INFO',
                'MOTOR_CAPTURA',
                "Tienda {$tienda->codigo_tienda}: capturados={$resumen['capturados']}, cuarentena={$resumen['cuarentena']}, errores={$resumen['errores']}",
                $tienda->codigo_tienda
            );
        } catch (Throwable $e) {
            FeLogSistema::log(
                'ERROR',
                'MOTOR_CAPTURA',
                "Fallo procesando tienda {$tienda->codigo_tienda}: {$e->getMessage()}",
                $tienda->codigo_tienda
            );
        } finally {
            $this->conexiones->cerrar($tienda, 'soluflex');
            $this->conexiones->cerrar($tienda, 'bizlinks');
            $this->desbloquear($claveTienda, 0);
        }

        return $resumen;
    }

    /**
     * Fuerza la captura de un documento específico por IDTRANSACCION,
     * ignorando el cursor de la tienda. Útil para documentos que quedaron
     * atrás del cursor por un problema puntual.
     *
     * @return array{ok: bool, mensaje: string, estado: string}
     */
    public function forzarDocumento(FeTienda $tienda, int $idTransaccion): array
    {
        try {
            $conexionSoluflex = $this->conexiones->conexionSoluflex($tienda);
            $pfxSoluflex      = $this->conexiones->prefijoSoluflex($tienda);

            $venta = $this->detector->obtenerVentaPorId($conexionSoluflex, $idTransaccion, $pfxSoluflex);

            if (! $venta) {
                return ['ok' => false, 'mensaje' => "IDTRANSACCION {$idTransaccion} no encontrado en Soluflex (debe estar cerrado con CODIGO_ESTADO=12 y FLAG_FACT_ELECTRONICA=S).", 'estado' => ''];
            }

            $resumen = ['capturados' => 0, 'cuarentena' => 0, 'errores' => 0];
            $espera  = $this->evaluarOriginalNcNd($conexionSoluflex, $pfxSoluflex, $venta);
            $this->procesarVenta($tienda, $conexionSoluflex, $pfxSoluflex, $venta, $resumen);

            FeLogSistema::log(
                'INFO',
                'FORZAR_CAPTURA',
                "Forzado IDTRANSACCION={$idTransaccion} tienda={$tienda->codigo_tienda}: " . json_encode($resumen),
                $tienda->codigo_tienda
            );

            if ($resumen['capturados'] > 0) {
                return ['ok' => true, 'mensaje' => 'Documento capturado correctamente.', 'estado' => 'CAPTURADO'];
            }
            if ($resumen['cuarentena'] > 0) {
                return ['ok' => false, 'mensaje' => 'El documento fue a cuarentena por errores de validación.', 'estado' => 'CUARENTENA'];
            }
            if ($espera === 'OMITIR') {
                return ['ok' => false, 'mensaje' => 'NC omitida: su documento original es de una serie < 400 (otro sistema); no se envía a SUNAT.', 'estado' => 'RECHAZADO'];
            }
            if ($espera === 'ESPERAR') {
                return ['ok' => false, 'mensaje' => 'NC en espera: su documento original aún no está aceptado por SUNAT. Se enviará cuando lo esté.', 'estado' => 'PENDIENTE'];
            }
            return ['ok' => false, 'mensaje' => 'Error al insertar en Bizlinks. Revisá la tabla de errores.', 'estado' => 'ERROR_CAPTURA'];
        } catch (Throwable $e) {
            FeLogSistema::log('ERROR', 'FORZAR_CAPTURA', $e->getMessage(), $tienda->codigo_tienda);
            return ['ok' => false, 'mensaje' => $e->getMessage(), 'estado' => 'ERROR'];
        } finally {
            try { $this->conexiones->cerrar($tienda, 'soluflex'); } catch (Throwable $e) {}
            try { $this->conexiones->cerrar($tienda, 'bizlinks'); } catch (Throwable $e) {}
        }
    }

    /**
     * Bloqueo por documento: dos procesos (motor + Forzar, o dos corridas del
     * motor) capturando el mismo documento a la vez se borraban las líneas en
     * Bizlinks y SUNAT recibía la factura incompleta (error 3277). Con el
     * bloqueo, el segundo proceso espera su turno y al leer el registro ya lo
     * ve CAPTURADO, así que no vuelve a insertarlo.
     */
    private function procesarVenta(FeTienda $tienda, ConnectionInterface $conexionSoluflex, string $pfxSoluflex, object $venta, array &$resumen): void
    {
        $clave = 'doc:' . $tienda->codigo_tienda;
        $idt   = (int) $venta->IDTRANSACCION;
        if (! $this->bloquear($clave, $idt, 60)) {
            FeLogSistema::log('WARNING', 'MOTOR_CAPTURA', "IDTRANSACCION {$idt}: otro proceso lo está capturando, se omite en esta corrida.", $tienda->codigo_tienda);
            return;
        }
        try {
            $this->procesarVentaBloqueada($tienda, $conexionSoluflex, $pfxSoluflex, $venta, $resumen);
        } finally {
            $this->desbloquear($clave, $idt);
        }
    }

    /**
     * Bloqueo asesor de Postgres (entre procesos; se libera solo si el proceso muere).
     * $esperaSeg > 0 reintenta cada segundo hasta ese límite.
     */
    private function bloquear(string $clave, int $id, int $esperaSeg = 0): bool
    {
        $db = (new FeControlRegistro())->getConnection();
        $limite = time() + $esperaSeg;
        do {
            $fila = $db->selectOne('SELECT pg_try_advisory_lock(hashtext(?), ?) AS ok', [$clave, $id]);
            if ($fila && $fila->ok) {
                return true;
            }
            if ($esperaSeg > 0) {
                sleep(1);
            }
        } while (time() < $limite);

        return false;
    }

    private function desbloquear(string $clave, int $id): void
    {
        try {
            (new FeControlRegistro())->getConnection()
                ->selectOne('SELECT pg_advisory_unlock(hashtext(?), ?) AS ok', [$clave, $id]);
        } catch (Throwable $e) {
            // Si la conexión se cayó, Postgres ya liberó el bloqueo.
        }
    }

    private function procesarVentaBloqueada(FeTienda $tienda, ConnectionInterface $conexionSoluflex, string $pfxSoluflex, object $venta, array &$resumen): void
    {
        // NC/ND: SUNAT rechaza (2119) si el documento modificado aún no está registrado.
        // OMITIR  = el original es de una serie < 400 (no electrónica): nunca se envía.
        // ESPERAR = el original aún no está aceptado en Bizlinks: se deja PENDIENTE y se reintenta.
        $espera = $this->evaluarOriginalNcNd($conexionSoluflex, $pfxSoluflex, $venta);
        if ($espera === 'OMITIR') {
            $this->marcarNcOmitida($tienda, $venta);
            return;
        }

        // La reserva del registro ocurre ANTES de tocar Bizlinks. La
        // restriccion UNIQUE (codigo_tienda, idtransaccion_soluflex) es
        // la que garantiza que esta venta nunca se procese dos veces,
        // incluso si el proceso se interrumpe a mitad de camino.
        $registro = FeControlRegistro::firstOrCreate(
            [
                'codigo_tienda'          => $tienda->codigo_tienda,
                'idtransaccion_soluflex' => $venta->IDTRANSACCION,
            ],
            [
                'estado'         => 'PENDIENTE',
                'fecha_venta'    => $venta->FECHA_DOCUMENTO,
                'importe_total'  => $venta->IMPORTE_TOTAL,
            ]
        );

        if (! in_array($registro->estado, ['PENDIENTE', 'ERROR_CAPTURA'], true)) {
            return;
        }

        if ($espera === 'ESPERAR') {
            return;
        }

        $detalle   = $this->detector->obtenerDetalle($conexionSoluflex, (int) $venta->IDTRANSACCION, $pfxSoluflex);
        $documento = $this->transformador->transformar($conexionSoluflex, $tienda, $venta, $detalle, $pfxSoluflex);

        // Guardar metadatos del documento antes de intentar Bizlinks,
        // para que los errores también muestren tipo, serie y cliente.
        $registro->fill([
            'tipo_documento_sunat'      => $documento['cabecera']['tipoDocumento'] ?? null,
            'serie_numero_bizlinks'     => $documento['cabecera']['serieNumero'] ?? null,
            'numero_documento_cliente'  => $documento['cabecera']['numeroDocumentoAdquiriente'] ?? null,
            'razon_social_cliente'      => $documento['cabecera']['razonSocialAdquiriente'] ?? null,
        ]);
        $registro->save();

        $resultado = $this->validador->validar($documento);
        $errores   = $resultado['errores'];
        $mensajes  = $resultado['mensajes'];

        if (! empty($errores)) {
            $continuar = $this->validador->resolver($registro, $documento, $errores, $mensajes);
            if (! $continuar) {
                $resumen['cuarentena']++;

                return;
            }
        }

        try {
            $this->insertarYConfirmar($tienda, $registro, $documento);
            $resumen['capturados']++;
        } catch (DuplicadoEnBizlinksException $e) {
            // El documento ya existía en Bizlinks — captura parcial previa.
            // Marcarlo como CAPTURADO sin volver a insertar.
            $this->marcarYaCapturado($registro, $e->getMessage());
            $resumen['capturados']++;
        } catch (Throwable $e) {
            $this->marcarErrorCaptura($registro, $e->getMessage());
            $resumen['errores']++;
        }
    }

    /**
     * NC/ND cuyo original es de una serie < 400 (otro sistema): nunca se envía.
     * Si ya existe un registro (p. ej. alguien lo reseteó a PENDIENTE), se deja
     * de nuevo como rechazado para que no quede colgado como pendiente.
     */
    private function marcarNcOmitida(FeTienda $tienda, object $venta): void
    {
        $registro = FeControlRegistro::where('codigo_tienda', $tienda->codigo_tienda)
            ->where('idtransaccion_soluflex', $venta->IDTRANSACCION)
            ->first();
        if (! $registro || ($registro->estado === 'CAPTURADO' && $registro->estado_bizlinks === 'R')) {
            return;
        }

        $registro->update([
            'estado'                => 'CAPTURADO',
            'estado_bizlinks'       => 'R',
            'codigo_error_bizlinks' => '2119',
            'mensaje_bizlinks'      => 'NC omitida: su documento original es de una serie < 400 (otro sistema) y no se envía a SUNAT.',
            'fecha_sync_bizlinks'   => now(),
        ]);
    }

    /**
     * Para NC/ND decide si se puede enviar ya.
     *
     * @return string|null  null = no aplica o se puede enviar; 'OMITIR' o 'ESPERAR'
     */
    private function evaluarOriginalNcNd(ConnectionInterface $conexion, string $pfx, object $venta)
    {
        $doc = $conexion->selectOne(
            "SELECT CODIGO_SUNAT FROM {$pfx}[DOCUMENTOS] WHERE CODIGO_DOCUMENTO = ?",
            [$venta->CODIGO_DOCUMENTO]
        );
        if (! $doc || ! in_array($doc->CODIGO_SUNAT, ['07', '08'], true)) {
            return null;
        }

        $idOrigen = (int) ($venta->IDTRANSACCION_ORIGEN ?? 0);
        if ($idOrigen <= 0) {
            return null; // sin original resoluble: se deja al flujo normal
        }

        $original = $conexion->selectOne("
            SELECT c.NUMERO_SERIE, c.NUMERO_DOCUMENTO, d.CODIGO_SUNAT
            FROM {$pfx}[CABECERA_DOCUMENTO] c
            INNER JOIN {$pfx}[DOCUMENTOS] d ON d.CODIGO_DOCUMENTO = c.CODIGO_DOCUMENTO
            WHERE c.IDTRANSACCION = ?
        ", [$idOrigen]);
        if (! $original) {
            return null;
        }

        if ((int) $original->NUMERO_SERIE < 400) {
            return 'OMITIR'; // series antiguas (B251, F001...): no se envían a SUNAT
        }

        $prefijo = ($original->CODIGO_SUNAT === '01') ? 'F' : 'B';
        $serieOriginal = sprintf('%s%03d-%08d', $prefijo, (int) $original->NUMERO_SERIE, (int) $original->NUMERO_DOCUMENTO);

        $aceptado = FeControlRegistro::where('serie_numero_bizlinks', $serieOriginal)
            ->whereIn('tipo_documento_sunat', ['01', '03'])
            ->where('estado', 'CAPTURADO')
            ->where('estado_bizlinks', 'A')
            ->exists();

        return $aceptado ? null : 'ESPERAR';
    }

    private function insertarYConfirmar(FeTienda $tienda, FeControlRegistro $registro, array $documento): void
    {
        $pfxBizlinks      = $this->conexiones->prefijoBizlinks($tienda);
        $conexionBizlinks = $this->conexiones->conexionBizlinks($tienda);

        $this->insercion->insertar($conexionBizlinks, $documento, $pfxBizlinks);

        $estadoAnterior = $registro->estado;
        $registro->fill([
            'estado'                    => 'CAPTURADO',
            'serie_numero_bizlinks'     => $documento['cabecera']['serieNumero'],
            'tipo_documento_sunat'      => $documento['cabecera']['tipoDocumento'],
            'numero_documento_emisor'   => $documento['cabecera']['numeroDocumentoEmisor'],
            'numero_documento_cliente'  => $documento['cabecera']['numeroDocumentoAdquiriente'],
            'razon_social_cliente'      => $documento['cabecera']['razonSocialAdquiriente'],
            'fecha_captura'             => now(),
        ]);
        $registro->save();

        $registro->auditoria()->create([
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo'    => 'CAPTURADO',
            'origen'          => 'CAPTURA',
        ]);
    }

    private function marcarYaCapturado(FeControlRegistro $registro, string $nota): void
    {
        $estadoAnterior = $registro->estado;
        $registro->estado        = 'CAPTURADO';
        $registro->fecha_captura = now();
        $registro->save();

        $registro->auditoria()->create([
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo'    => 'CAPTURADO',
            'origen'          => 'CAPTURA',
            'detalle'         => mb_substr($nota, 0, 490),
        ]);
    }

    private function marcarErrorCaptura(FeControlRegistro $registro, string $mensaje): void
    {
        $estadoAnterior = $registro->estado;
        $registro->estado = 'ERROR_CAPTURA';
        $registro->intentos_captura++;
        $registro->save();

        $registro->auditoria()->create([
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo'    => 'ERROR_CAPTURA',
            'origen'          => 'CAPTURA',
            // fe_auditoria_estados.detalle es VARCHAR(500); truncar para evitar error de BD.
            'detalle'         => mb_substr($mensaje, 0, 490),
        ]);

        $registro->errores()->create([
            'codigo_error'     => 'ERROR_INSERCION_BIZLINKS',
            'mensaje_original' => mb_substr($mensaje, 0, 1000),
            'resuelto'         => false,
        ]);
    }
}
