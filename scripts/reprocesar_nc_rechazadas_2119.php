<?php
/**
 * Reprocesa NC de CENTRAL rechazadas por SUNAT con error 2119 (original no registrado al enviarse).
 * Uso (VPS): php reprocesar_nc_rechazadas_2119.php  -- lista de series en la variable $SERIES.
 * Por cada NC: guarda el estado previo en fe_auditoria_estados, resetea y reenvía con el motor.
 */
$BASE = '/var/www/html/movil';
require $BASE . '/vendor/autoload.php';
$app = require $BASE . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$SERIES = ['__SERIES__'];
$motor  = app(App\Services\Captura\MotorCapturaService::class);

foreach ($SERIES as $serie) {
    $reg = App\Models\FeControlRegistro::with('tienda')
        ->where('codigo_tienda', 'CENTRAL')->where('tipo_documento_sunat', '07')
        ->where('serie_numero_bizlinks', $serie)->first();
    if (! $reg) { echo "$serie: NO ENCONTRADO en control\n"; continue; }

    $reg->auditoria()->create([
        'estado_anterior' => $reg->estado,
        'estado_nuevo'    => 'ERROR_CAPTURA',
        'origen'          => 'MONITOREO',
        'detalle'         => mb_substr("Reproceso NC 2119. Antes: estado_bizlinks={$reg->estado_bizlinks}, msg=" . ($reg->mensaje_bizlinks ?? ''), 0, 490),
    ]);
    $reg->update([
        'estado' => 'ERROR_CAPTURA', 'estado_bizlinks' => null, 'codigo_error_bizlinks' => null,
        'mensaje_bizlinks' => null, 'fecha_sync_bizlinks' => null,
    ]);
    $r = $motor->forzarDocumento($reg->tienda, (int) $reg->idtransaccion_soluflex);
    echo "$serie: " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
}
