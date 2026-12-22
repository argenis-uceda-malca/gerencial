<?php

use App\Http\Controllers\EntradasController;
use App\Http\Controllers\ReportEnterController;
use App\Http\Controllers\AdministradorController;
use App\Http\Controllers\Auth\LoginController;
use App\Models\Report_enter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\ReportRfmController;
use App\Http\Controllers\ReproteTxdController;
use App\Http\Controllers\TxdUploadController;
use App\Services\TbRetailService;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Route::get('/', function () {
//     return view('reporte_venta');
// });

Route::get('/probar-python', [ReproteTxdController::class, 'ejecutarPython']);
Route::get('/test-python-version', [ReproteTxdController::class, 'testPythonVersion']);


Route::get('/inicio', [InicioController::class, 'index'])->name('inicio.index');
Route::get('/reporte', [ReportEnterController::class, 'index'])->name('entradas.index');
Route::get('/reportesb', [ReportEnterController::class, 'reportesb'])->name('reportesb.index');//reporte simplificado
//Route::post('/submit', [ReportEnterController::class, 'submitForm'])->name('form.submit');//original
Route::post('/submit', [ReportEnterController::class, 'nueva_tabla'])->name('form.submit');//
Route::post('/config_sucursales', [ReportEnterController::class, 'updateSucursales'])->name('form.config_sucursales');//
Route::get('/tabla', [ReportEnterController::class, 'vista_tabla'])->name('tabla');//original
Route::get('/rfm', [ReportRfmController::class, 'rfm'])->name('rfm');//original
Route::post('/submit_rfm', [ReportRfmController::class, 'submit_rfm'])->name('form.submit_rfm');//

Route::get('/reporte-ventas', [ReportEnterController::class, 'reporte_ventas'])->name('reporte_ventas');//original

Route::get('/getapi_conteo/{tipo}/{fecha_inicio}/{fecha_fin}', [ReportEnterController::class, 'getapi_conteo'])->name('form.getapi_conteo');//

Route::post('/getapi', [ReportEnterController::class, 'getapi'])->name('form.getapi');//real time
Route::get('/ver_mas2', [ReportEnterController::class, 'getapiprueba'])->name('form.getapiprueba');//

Route::get('/vermas', [ReportEnterController::class, 'vermas_tienda'])->name('form.vermas');
Route::post('/vermas_tienda', [ReportEnterController::class, 'vermas_tienda2'])->name('form.vermas2');

Route::get('/useradmin', [AdministradorController::class, 'index'])->name('admin.index');
Route::post('/get_usuario', [AdministradorController::class, 'get_usuario'])->name('form.usuario');
Route::post('/cambiar_permisos', [AdministradorController::class, 'cambiar'])->name('admin.cambiar');
Route::post('/sync-users', [AdministradorController::class, 'syncUsers'])->name('admin.sync');

Route::get('/', [LoginController::class,'index'] )->name('login.index');
//Route::post('/login', [LoginController::class,'login'] )->name('form.login');
Route::post('/login', [LoginController::class,'login2'] )->name('form.login');
Route::get('/cerrar', [LoginController::class,'cerrar'] )->name('cerrar');

Route::get('/reportetxd', [ReproteTxdController::class, 'reportetxd'])->name('reportetxd');;
Route::get('/cargar_documentos', [ReproteTxdController::class, 'cargar_documentos'])->name('cargar_documentos');
Route::post('/subir_documentos', [ReproteTxdController::class, 'subir_documentos'])->name('subir_documentos');
Route::post('/submit_txd', [ReproteTxdController::class, 'submit_txd'])->name('form.submit_txd');//


Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');

// Nuevo proceso de dashboards (sobre automatizacion_pla_reporte_ventas)
Route::middleware('session.auth')->group(function () {
    // Motor de Captura FE — monitor y administración
    Route::get('/captura/monitor', [\App\Http\Controllers\CapturaMonitorController::class, 'index'])->name('captura.monitor');
    Route::get('/captura/registros', [\App\Http\Controllers\CapturaMonitorController::class, 'registros'])->name('captura.registros');
    Route::get('/captura/registros/{id}/errores', [\App\Http\Controllers\CapturaMonitorController::class, 'erroresRegistro'])->name('captura.errores');
    Route::post('/captura/registros/{id}/reset', [\App\Http\Controllers\CapturaMonitorController::class, 'resetRegistro'])->name('captura.reset');
    Route::post('/captura/registros/{id}/reintentar-bizlinks', [\App\Http\Controllers\CapturaMonitorController::class, 'reintentarBizlinks'])->name('captura.reintentar-bizlinks');
    Route::get('/captura/estado-motor', [\App\Http\Controllers\CapturaMonitorController::class, 'estadoMotor'])->name('captura.estado-motor');
    Route::post('/captura/reset-estado-motor', [\App\Http\Controllers\CapturaMonitorController::class, 'resetEstadoMotor'])->name('captura.reset-estado-motor');
    Route::post('/captura/ejecutar', [\App\Http\Controllers\CapturaMonitorController::class, 'ejecutar'])->name('captura.ejecutar');
    Route::get('/captura/cola-por-tienda', [\App\Http\Controllers\CapturaMonitorController::class, 'colaPorTienda'])->name('captura.cola-por-tienda');
    Route::post('/captura/forzar', [\App\Http\Controllers\CapturaMonitorController::class, 'forzarCaptura'])->name('captura.forzar');
    Route::post('/captura/registros/{id}/forzar', [\App\Http\Controllers\CapturaMonitorController::class, 'forzarRegistro'])->name('captura.forzar-registro');
    Route::get('/captura/registros/{id}/documento', [\App\Http\Controllers\CapturaMonitorController::class, 'verDocumento'])->name('captura.documento');
    Route::post('/captura/registros/reset-masivo', [\App\Http\Controllers\CapturaMonitorController::class, 'resetMasivo'])->name('captura.reset-masivo');
    Route::post('/captura/sync-bizlinks', [\App\Http\Controllers\CapturaMonitorController::class, 'syncBizlinks'])->name('captura.sync-bizlinks');
    Route::get('/captura/rezagados', [\App\Http\Controllers\CapturaMonitorController::class, 'rezagados'])->name('captura.rezagados');
    Route::post('/captura/tiendas/{codigo}/reset-correlativo', [\App\Http\Controllers\CapturaMonitorController::class, 'resetCorrelativo'])->name('captura.reset-correlativo');

    Route::get('/dashboard/ventas', [App\Http\Controllers\DashboardVentasController::class, 'index'])->name('dashboard.ventas');
    Route::get('/dashboard/ventas/tiendas', [App\Http\Controllers\DashboardVentasController::class, 'tiendas'])->name('dashboard.ventas.tiendas');
    Route::get('/dashboard/ventas/rows', [App\Http\Controllers\DashboardVentasController::class, 'rows'])->name('dashboard.ventas.rows');
    Route::get('/dashboard/ventas/top-productos', [App\Http\Controllers\DashboardVentasController::class, 'topProductos'])->name('dashboard.ventas.top-productos');
    Route::get('/dashboard/reporte', [App\Http\Controllers\DashboardReporteController::class, 'index'])->name('dashboard.reporte');
    Route::get('/dashboard/reporte/dia', [App\Http\Controllers\DashboardReporteController::class, 'dia'])->name('dashboard.reporte.dia');
    Route::get('/dashboard/reporte/detalle', [App\Http\Controllers\DashboardReporteController::class, 'detalle'])->name('dashboard.reporte.detalle');
    Route::get('/dashboard/reporte/pivot', [App\Http\Controllers\DashboardReporteController::class, 'pivot'])->name('dashboard.reporte.pivot');
    Route::post('/dashboard/reporte/enviar-ejecutivo', [App\Http\Controllers\DashboardReporteController::class, 'enviarEjecutivo'])->name('dashboard.reporte.enviar-ejecutivo');

    Route::get('/dashboard/seguimiento', [App\Http\Controllers\DashboardSeguimientoController::class, 'index'])->name('dashboard.seguimiento');
    Route::get('/dashboard/seguimiento/data', [App\Http\Controllers\DashboardSeguimientoController::class, 'data'])->name('dashboard.seguimiento.data');
    Route::get('/dashboard/seguimiento/pivot', [App\Http\Controllers\DashboardSeguimientoController::class, 'pivot'])->name('dashboard.seguimiento.pivot');
    Route::get('/dashboard/seguimiento/sucursales', [App\Http\Controllers\DashboardSeguimientoController::class, 'sucursales'])->name('dashboard.seguimiento.sucursales');
    Route::get('/dashboard/seguimiento/sku', [App\Http\Controllers\DashboardSeguimientoController::class, 'sku'])->name('dashboard.seguimiento.sku');
    Route::get('/dashboard/seguimiento/sku/export', [App\Http\Controllers\DashboardSeguimientoController::class, 'skuExport'])->name('dashboard.seguimiento.sku.export');
    Route::get('/dashboard/seguimiento/export', [App\Http\Controllers\DashboardSeguimientoController::class, 'export'])->name('dashboard.seguimiento.export');

    Route::get('/dashboard/reporte-consolidado', [App\Http\Controllers\DashboardConsolidadoController::class, 'index'])->name('dashboard.reporte.consolidado');
    Route::get('/dashboard/reporte-consolidado/pivot', [App\Http\Controllers\DashboardConsolidadoController::class, 'pivot'])->name('dashboard.reporte.consolidado.pivot');
    Route::get('/dashboard/reporte-consolidado/dia', [App\Http\Controllers\DashboardConsolidadoController::class, 'dia'])->name('dashboard.reporte.consolidado.dia');
    Route::get('/dashboard/reporte-consolidado/detalle', [App\Http\Controllers\DashboardConsolidadoController::class, 'detalle'])->name('dashboard.reporte.consolidado.detalle');
    Route::get('/dashboard/reporte-txd', [App\Http\Controllers\DashboardTxdController::class, 'index'])->name('dashboard.reporte.txd');
    Route::get('/dashboard/reporte-txd/pivot', [App\Http\Controllers\DashboardTxdController::class, 'pivot'])->name('dashboard.reporte.txd.pivot');
    Route::get('/dashboard/reporte-txd/dia', [App\Http\Controllers\DashboardTxdController::class, 'dia'])->name('dashboard.reporte.txd.dia');
    Route::get('/dashboard/reporte-txd/detalle', [App\Http\Controllers\DashboardTxdController::class, 'detalle'])->name('dashboard.reporte.txd.detalle');

    // Monitor de ventas y ETL
    Route::get('/monitor/ventas', [\App\Http\Controllers\MonitorVentasController::class, 'index'])->name('monitor.ventas');
});

// FF vs TO: única vista pública (no requiere login). La URL lleva un slug
// secreto (FFTO_PUBLIC_SLUG en .env) para que no sea adivinable.
if ($fftoSlug = config('app.ffto_public_slug')) {
    Route::get('/p/' . $fftoSlug, [App\Http\Controllers\DashboardFfToController::class, 'index'])->name('dashboard.ffto');
    Route::get('/p/' . $fftoSlug . '/data', [App\Http\Controllers\DashboardFfToController::class, 'data'])->name('dashboard.ffto.data');
}

// Seguimiento diario por tienda: versión pública (sin login), con slug secreto
// (SEGUIMIENTO_PUBLIC_SLUG en .env). Misma vista que /dashboard/seguimiento.
if ($segSlug = config('app.seguimiento_public_slug')) {
    $segCtl = App\Http\Controllers\DashboardSeguimientoController::class;
    Route::get('/p/' . $segSlug, [$segCtl, 'index'])->name('seguimiento.publico');
    Route::get('/p/' . $segSlug . '/data', [$segCtl, 'data'])->name('seguimiento.publico.data');
    Route::get('/p/' . $segSlug . '/pivot', [$segCtl, 'pivot'])->name('seguimiento.publico.pivot');
    Route::get('/p/' . $segSlug . '/sucursales', [$segCtl, 'sucursales'])->name('seguimiento.publico.sucursales');
    Route::get('/p/' . $segSlug . '/export', [$segCtl, 'export'])->name('seguimiento.publico.export');
    Route::get('/p/' . $segSlug . '/sku', [$segCtl, 'sku'])->name('seguimiento.publico.sku');
    Route::get('/p/' . $segSlug . '/sku-export', [$segCtl, 'skuExport'])->name('seguimiento.publico.sku.export');
}


Route::get('/probar-tbretail', function (TbRetailService $tbRetailService) {
    $resultadoMarca = $tbRetailService->guardarConteosTbRetail('marca');
    $resultadoTienda = $tbRetailService->guardarConteosTbRetail('tienda');

    return response()->json([
        'marca'   => $resultadoMarca,
        'tienda'  => $resultadoTienda,
        'status'  => 'ok'
    ]);
});


Route::get('/probar-tbretail-masivo', function (TbRetailService $tbRetailService) {

    set_time_limit(0);
    ini_set('memory_limit', '-1');

    $inicio = Carbon::create(2026, 06, 10);
    $fin    = Carbon::create(2026, 06, 15);

    $procesados = 0;
    $errores = [];

    while ($inicio->lte($fin)) {

        $fecha = $inicio->format('Y-m-d');

        try {

            // SOLO TIENDAS
            $tbRetailService->guardarConteosTbRetail('tienda', $fecha);

            $procesados++;

        } catch (\Exception $e) {

            $errores[] = [
                'fecha' => $fecha,
                'error' => $e->getMessage()
            ];
        }

        $inicio->addDay();

        // Evitar saturar la API
        sleep(1);
    }

    return response()->json([
        'status' => 'finalizado',
        'procesados' => $procesados,
        'errores' => $errores
    ]);
});



Route::get('/txd/cargar', [TxdUploadController::class, 'create'])->name('txd.upload.create');
Route::post('/txd/cargar', [TxdUploadController::class, 'store'])->name('txd.upload.store');
Route::post('/txd/pipeline', [TxdUploadController::class, 'pipeline'])->name('txd.pipeline');