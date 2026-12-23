<?php

namespace App\Services\Captura;

use App\Models\FeBaja;
use App\Models\FeControlRegistro;
use App\Models\FeTienda;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Baja ante SUNAT de documentos ya aceptados que se anularon en Soluflex
 * (CODIGO_ESTADO = '05').
 *
 *  - Factura (01) y NC/ND de factura  -> Resumen de Bajas  (SPE_CANCELHEADER/DETAIL, RA-)
 *  - Boleta (03) y NC/ND de boleta    -> Resumen Diario con estadoItem=3 (SPE_SUMMARYHEADER/ITEM, RC-)
 *
 * El correlativo del resumen arranca en 90001 para no chocar con los
 * resúmenes que Bizlinks genera por su cuenta.
 */
class BajaBizlinksService
{
    const MOTIVO_DEFECTO = 'ANULACION DE LA OPERACION';

    /** @var ConexionTiendaService */
    private $conexiones;

    public function __construct(ConexionTiendaService $conexiones)
    {
        $this->conexiones = $conexiones;
    }

    /**
     * Busca documentos anulados en Soluflex (CENTRAL) que el motor capturó y
     * SUNAT aceptó, y los deja en fe_bajas como PENDIENTE.
     *
     * @param string $desde  fecha Ymd; solo documentos con FECHA_DOCUMENTO >= desde
     * @return FeBaja[]  las bajas nuevas
     */
    public function detectar($desde)
    {
        $central = FeTienda::where('tipo_fuente', 'CENTRAL')->first();
        if (! $central) {
            return [];
        }

        $con = $this->conexiones->conexionSoluflex($central);
        $pfx = $this->conexiones->prefijoSoluflex($central);

        try {
            $anulados = $con->select("
                SELECT c.IDTRANSACCION AS id, d.CODIGO_SUNAT AS sunat, c.NUMERO_SERIE AS serie,
                       c.NUMERO_DOCUMENTO AS numero, od.CODIGO_SUNAT AS orig_sunat
                FROM {$pfx}[CABECERA_DOCUMENTO] c
                INNER JOIN {$pfx}[DOCUMENTOS] d ON d.CODIGO_DOCUMENTO = c.CODIGO_DOCUMENTO
                INNER JOIN {$pfx}[DOCUMENTOS_SERIES] ds
                    ON ds.CODIGO_DOCUMENTO = c.CODIGO_DOCUMENTO
                   AND ds.IDEMPRESA = c.IDEMPRESA AND ds.NUMERO_SERIE = c.NUMERO_SERIE
                LEFT JOIN {$pfx}[CABECERA_DOCUMENTO] o ON o.IDTRANSACCION = c.IDTRANSACCION_ORIGEN
                LEFT JOIN {$pfx}[DOCUMENTOS] od ON od.CODIGO_DOCUMENTO = o.CODIGO_DOCUMENTO
                WHERE c.CODIGO_ESTADO = '05'
                  AND d.FLAG_FACT_ELECTRONICA = 'S' AND ds.FLAG_ELECTRONICO = 'S'
                  AND c.NUMERO_SERIE >= 400
                  AND d.CODIGO_SUNAT IN ('01','03','07','08')
                  AND c.FECHA_DOCUMENTO >= ?
            ", [$desde]);
        } finally {
            $this->conexiones->cerrar($central, 'soluflex');
        }

        $nuevas = [];
        foreach ($anulados as $a) {
            $registro = $this->buscarRegistro($a);
            if (! $registro) {
                continue;
            }
            if (FeBaja::where('control_registro_id', $registro->id)->exists()) {
                continue;
            }

            $nuevas[] = FeBaja::create([
                'control_registro_id' => $registro->id,
                'codigo_tienda'       => $registro->codigo_tienda,
                'tipo_documento'      => $registro->tipo_documento_sunat,
                'serie_numero'        => $registro->serie_numero_bizlinks,
                'fecha_emision'       => $registro->fecha_venta ? $registro->fecha_venta->format('Y-m-d') : null,
                'motivo'              => self::MOTIVO_DEFECTO,
                'estado'              => 'PENDIENTE',
            ]);
        }

        return $nuevas;
    }

    /** Documento del motor, aceptado por SUNAT, que corresponde al anulado de Soluflex. */
    private function buscarRegistro($a)
    {
        $aceptado = function ($q) {
            $q->where('estado', 'CAPTURADO')->whereIn('estado_bizlinks', ['A', 'P']);
        };

        if (in_array($a->sunat, ['07', '08'], true)) {
            // NC/ND: solo las captura CENTRAL, por IDTRANSACCION.
            return FeControlRegistro::where('codigo_tienda', 'CENTRAL')
                ->where('idtransaccion_soluflex', $a->id)
                ->whereIn('tipo_documento_sunat', ['07', '08'])
                ->where($aceptado)
                ->first();
        }

        // Factura/boleta: puede haberla capturado la tienda o CENTRAL; se busca por serie y número.
        $prefijo = $a->sunat === '01' ? 'F' : 'B';
        $serie   = sprintf('%s%03d-%08d', $prefijo, (int) $a->serie, (int) $a->numero);

        return FeControlRegistro::where('serie_numero_bizlinks', $serie)
            ->where('tipo_documento_sunat', $a->sunat)
            ->where($aceptado)
            ->first();
    }

    /**
     * Inserta la baja en las tablas de Bizlinks. Devuelve [ok, mensaje].
     */
    public function enviar(FeBaja $baja)
    {
        $registro = $baja->registro;
        $tienda   = FeTienda::where('codigo_tienda', $baja->codigo_tienda)->first();
        if (! $registro || ! $tienda) {
            return $this->fallo($baja, 'Registro o tienda no encontrados.');
        }

        $con = $this->conexiones->conexionBizlinks($tienda);
        $pfx = $this->conexiones->prefijoBizlinks($tienda);

        try {
            $h = $con->selectOne(
                "SELECT * FROM {$pfx}[SPE_EINVOICEHEADER] WHERE [serieNumero] = ? AND [tipoDocumento] = ?",
                [$baja->serie_numero, $baja->tipo_documento]
            );
            if (! $h) {
                return $this->fallo($baja, 'El documento no está en SPE_EINVOICEHEADER de Bizlinks.');
            }

            $esFactura = $baja->tipo_documento === '01'
                || (in_array($baja->tipo_documento, ['07', '08'], true) && strpos($baja->serie_numero, 'F') === 0);
            $via = $esFactura ? 'RA' : 'RC';

            $resumenId = $this->siguienteResumenId($con, $pfx, $via);
            $hoy       = date('Y-m-d');
            $emision   = substr((string) $h->fechaEmision, 0, 10);

            if ($via === 'RA') {
                $this->insertarBaja($con, $pfx, $h, $baja, $resumenId, $emision, $hoy);
            } else {
                $this->insertarResumenDiario($con, $pfx, $h, $baja, $resumenId, $emision, $hoy);
            }

            $baja->update([
                'via'         => $via,
                'resumen_id'  => $resumenId,
                'fecha_emision' => $emision,
                'estado'      => 'ENVIADA',
                'mensaje'     => null,
                'fecha_envio' => now(),
            ]);

            return [true, "Baja {$resumenId} enviada a Bizlinks."];
        } catch (Throwable $e) {
            return $this->fallo($baja, $e->getMessage());
        } finally {
            $this->conexiones->cerrar($tienda, 'bizlinks');
        }
    }

    private function insertarBaja(ConnectionInterface $con, $pfx, $h, FeBaja $baja, $resumenId, $emision, $hoy)
    {
        list($serie, $numero) = explode('-', $baja->serie_numero);

        // Detalle primero y cabecera al final (Bizlinks sondea la cabecera).
        $this->insertar($con, "{$pfx}[SPE_CANCELDETAIL]", [
            'numeroDocumentoEmisor' => $h->numeroDocumentoEmisor,
            'tipoDocumentoEmisor'   => $h->tipoDocumentoEmisor,
            'resumenId'             => $resumenId,
            'numeroFila'            => 1,
            'motivoBaja'            => mb_substr($baja->motivo, 0, 200),
            'numeroDocumentoBaja'   => $numero,
            'serieDocumentoBaja'    => $serie,
            'tipoDocumento'         => $baja->tipo_documento,
        ]);

        try {
            $this->insertar($con, "{$pfx}[SPE_CANCELHEADER]", [
                'numeroDocumentoEmisor'   => $h->numeroDocumentoEmisor,
                'resumenId'               => $resumenId,
                'tipoDocumentoEmisor'     => $h->tipoDocumentoEmisor,
                'correoEmisor'            => $h->correoEmisor ?: '-',
                'fechaEmisionComprobante' => $emision,
                'fechaGeneracionResumen'  => $hoy,
                'razonSocialEmisor'       => $h->razonSocialEmisor,
                'inHabilitado'            => '1',
                'resumenTipo'             => 'RA',
                'bl_estadoRegistro'       => 'A',
            ]);
        } catch (Throwable $e) {
            $con->statement("DELETE FROM {$pfx}[SPE_CANCELDETAIL] WHERE [resumenId] = ?", [$resumenId]);
            throw $e;
        }
    }

    private function insertarResumenDiario(ConnectionInterface $con, $pfx, $h, FeBaja $baja, $resumenId, $emision, $hoy)
    {
        $item = [
            'numeroDocumentoEmisor'      => $h->numeroDocumentoEmisor,
            'tipoDocumentoEmisor'        => $h->tipoDocumentoEmisor,
            'resumenId'                  => $resumenId,
            'numeroFila'                 => 1,
            'tipoDocumento'              => $baja->tipo_documento,
            'numeroCorrelativo'          => $baja->serie_numero,
            'tipoDocumentoAdquiriente'   => $h->tipoDocumentoAdquiriente ?: '0',
            'numeroDocumentoAdquiriente' => $h->numeroDocumentoAdquiriente ?: '-',
            'estadoItem'                 => '3',
            'tipoMoneda'                 => $h->tipoMoneda ?: 'PEN',
            'totalIgv'                   => $this->num($h->totalIgv ?? 0),
            'totalIsc'                   => '0.00',
            'totalOtrosCargos'           => '0.00',
            'totalOtrosTributos'         => '0.00',
            'totalValorVentaOpExoneradasIgv' => $this->num($h->totalValorVentaNetoOpExonerada ?? 0),
            'totalValorVentaOpGratuitas' => '0.00',
            'totalValorVentaOpGravadaConIgv' => $this->num($h->totalValorVentaNetoOpGravadas ?? 0),
            'totalValorVentaOpInafectasIgv'  => $this->num(0),
            'totalVenta'                 => $this->num($h->totalVenta ?? 0),
        ];

        // NC/ND de boleta: el resumen debe indicar la boleta que modifican.
        if (in_array($baja->tipo_documento, ['07', '08'], true)) {
            $item['numeroCorrBoletaModificada'] = $h->numeroDocumentoReferenciaPrinc;
            $item['tipoDocumentoModificado']    = $h->tipoDocumentoReferenciaPrincip ?: '03';
        }

        $this->insertar($con, "{$pfx}[SPE_SUMMARY_ITEM]", $item);

        try {
            $this->insertar($con, "{$pfx}[SPE_SUMMARYHEADER]", [
                'numeroDocumentoEmisor'   => $h->numeroDocumentoEmisor,
                'resumenId'               => $resumenId,
                'tipoDocumentoEmisor'     => $h->tipoDocumentoEmisor,
                'correoEmisor'            => $h->correoEmisor ?: '-',
                'fechaEmisionComprobante' => $emision,
                'fechaGeneracionResumen'  => $hoy,
                'razonSocialEmisor'       => $h->razonSocialEmisor,
                'inHabilitado'            => '1',
                'resumenTipo'             => 'RC',
                'bl_estadoRegistro'       => 'A',
            ]);
        } catch (Throwable $e) {
            $con->statement("DELETE FROM {$pfx}[SPE_SUMMARY_ITEM] WHERE [resumenId] = ?", [$resumenId]);
            throw $e;
        }
    }

    /**
     * Lee la respuesta de SUNAT de las bajas ENVIADAS y actualiza fe_bajas
     * y, si se aceptó, el estado del documento (estado_bizlinks = 'X' = anulado).
     *
     * @return int  bajas actualizadas
     */
    public function sincronizar()
    {
        $n = 0;
        $porTienda = FeBaja::where('estado', 'ENVIADA')->get()->groupBy('codigo_tienda');

        foreach ($porTienda as $codigo => $bajas) {
            $tienda = FeTienda::where('codigo_tienda', $codigo)->first();
            if (! $tienda) {
                continue;
            }

            try {
                $con = $this->conexiones->conexionBizlinks($tienda);
                $pfx = $this->conexiones->prefijoBizlinks($tienda);

                foreach ($bajas as $baja) {
                    $tabla = $baja->via === 'RA' ? 'SPE_CANCEL_RESPONSE' : 'SPE_SUMMARY_RESPONSE';
                    $r = $con->selectOne(
                        "SELECT bl_estadoRegistro, bl_mensajeSunat FROM {$pfx}[{$tabla}] WHERE [resumenId] = ?",
                        [$baja->resumen_id]
                    );
                    if (! $r) {
                        continue;
                    }

                    $sunat  = json_decode((string) $r->bl_mensajeSunat, true);
                    $codigoSunat = isset($sunat['codigo']) ? (string) $sunat['codigo'] : null;
                    if ($codigoSunat === null) {
                        continue; // sigue en proceso
                    }

                    if ($codigoSunat === '0') {
                        $baja->update(['estado' => 'ACEPTADA', 'mensaje' => null, 'fecha_respuesta' => now()]);
                        $this->marcarAnulado($baja);
                    } else {
                        $baja->update([
                            'estado'          => 'RECHAZADA',
                            'mensaje'         => mb_substr((string) $r->bl_mensajeSunat, 0, 490),
                            'fecha_respuesta' => now(),
                        ]);
                    }
                    $n++;
                }
            } catch (Throwable $e) {
                // tienda sin conexión: se reintenta en la próxima corrida
            } finally {
                $this->conexiones->cerrar($tienda, 'bizlinks');
            }
        }

        return $n;
    }

    private function marcarAnulado(FeBaja $baja)
    {
        $registro = $baja->registro;
        if (! $registro) {
            return;
        }
        $anterior = $registro->estado_bizlinks;
        $registro->update(['estado_bizlinks' => 'X', 'mensaje_bizlinks' => 'Anulado ante SUNAT (baja ' . $baja->resumen_id . ')']);
        $registro->auditoria()->create([
            'estado_anterior' => (string) $anterior,
            'estado_nuevo'    => 'X',
            'origen'          => 'MONITOREO',
            'detalle'         => 'Baja aceptada por SUNAT: ' . $baja->resumen_id,
        ]);
    }

    private function siguienteResumenId(ConnectionInterface $con, $pfx, $via)
    {
        $tabla = $via === 'RA' ? 'SPE_CANCELHEADER' : 'SPE_SUMMARYHEADER';
        $base  = $via . '-' . date('Ymd') . '-';
        $n     = 90000 + FeBaja::where('resumen_id', 'like', $base . '%')->count();

        do {
            $n++;
            $id = $base . sprintf('%05d', $n);
            $existe = $con->selectOne("SELECT TOP 1 1 AS x FROM {$pfx}[{$tabla}] WHERE [resumenId] = ?", [$id]);
        } while ($existe);

        return $id;
    }

    private function insertar(ConnectionInterface $con, $tabla, array $fila)
    {
        $cols = implode(',', array_map(function ($c) { return "[{$c}]"; }, array_keys($fila)));
        $ph   = implode(',', array_fill(0, count($fila), '?'));
        $con->statement("INSERT INTO {$tabla} ({$cols}) VALUES ({$ph})", array_values($fila));
    }

    private function num($v)
    {
        return number_format((float) $v, 2, '.', '');
    }

    private function fallo(FeBaja $baja, $mensaje)
    {
        $baja->update(['estado' => 'ERROR', 'mensaje' => mb_substr($mensaje, 0, 490)]);

        return [false, $mensaje];
    }
}
