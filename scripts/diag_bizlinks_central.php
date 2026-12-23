<?php
/**
 * Diagnóstico SOLO LECTURA del Bizlinks de CENTRAL (donde se insertan las NC).
 * Ejecutar en el VPS:  php scripts/diag_bizlinks_central.php
 */
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$svc = app('App\Services\Captura\ConexionTiendaService');
$t   = App\Models\FeTienda::where('codigo_tienda', 'CENTRAL')->first();
$con = $svc->conexionBizlinks($t);
echo "Servidor: {$t->servidor_host}  BD: {$t->bd_bizlinks_nombre}\n\n";

$q = function ($titulo, $sql) use ($con) {
    echo "== $titulo\n";
    try { foreach ($con->select($sql) as $r) echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"; }
    catch (\Throwable $e) { echo 'ERR ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 150) . "\n"; }
    echo "\n";
};

$q('Documentos por tipo', "SELECT tipoDocumento, COUNT(*) n, MAX(fechaEmision) hasta FROM SPE_EINVOICEHEADER GROUP BY tipoDocumento");
$q('NC B422-00000021 (header)', "SELECT serieNumero, tipoDocumento, fechaEmision, bl_estadoRegistro, numeroDocumentoReferenciaPrinc, tipoDocumentoReferenciaPrincipal FROM SPE_EINVOICEHEADER WHERE serieNumero = 'B422-00000021'");
$q('NC B422-00000021 (respuesta SUNAT)', "SELECT serieNumero, bl_estadoRegistro, bl_estadoProceso, bl_mensaje, bl_fechaRespuestaSunat FROM SPE_EINVOICE_RESPONSE WHERE serieNumero = 'B422-00000021'");
$q('Filas en tablas de resumen/baja', "SELECT 'SUMMARYHEADER' t, COUNT(*) n FROM SPE_SUMMARYHEADER UNION ALL SELECT 'SUMMARY_ITEM', COUNT(*) FROM SPE_SUMMARY_ITEM UNION ALL SELECT 'CANCELHEADER', COUNT(*) FROM SPE_CANCELHEADER UNION ALL SELECT 'CANCELDETAIL', COUNT(*) FROM SPE_CANCELDETAIL");
$q('Columnas SPE_SUMMARY_ITEM', "SELECT name FROM sys.columns WHERE object_id = OBJECT_ID('SPE_SUMMARY_ITEM')");
