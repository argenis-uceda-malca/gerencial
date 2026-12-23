<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        // $schedule->command('tbretail:guardar-conteos')
        //      ->dailyAt('02:00');

        // Actualiza ventas cada 30 min (ventas_diarias + reporte_ventas, ultimos 3 dias),
        // alineado al volcado Pentaho de datamart_ventas_actual (cada 30 min).
        // Se dispara a :08 y :38 para leer DESPUES de que el volcado termina
        // (evita leer la tabla a medio TRUNCATE+INSERT del Pentaho).
        // $schedule->command('etl:refrescar-ultimos-dias')
        //      ->cron('8,38 * * * *')
        //      ->withoutOverlapping(20);

        // // Clasificacion SSS/NUEVO/CIERRE: una vez al dia (suficiente)
        // $schedule->command('etl:refrescar-filtro-sss')
        //      ->dailyAt('04:00')
        //      ->withoutOverlapping(10);

        // Stock act+hst: bootstrap completo una vez al día a las 05:00
        // (full-recalculation para evitar drift por movimientos backdateados)
        // $schedule->command('etl:refrescar-stock')
        //      ->dailyAt('05:00')
        //      ->withoutOverlapping(30)
        //      ->runInBackground()
        //      ->appendOutputTo(storage_path('logs/stock-semanal.log'));

        // Stock diario: reemplaza a etl:refrescar-stock (que saturaba el servidor).
        // Cada madrugada repasa los ultimos 3 dias, una consulta por dia:
        //   - lunes a sabado: incremental sobre el dia anterior (~15-30 s)
        //   - domingos: recalculo completo desde el saldo inicial (~70 s)
        //   - resumen por almacen/marca/categoria (~4 s)
        // Si un dia no se genera, el comando se detiene y devuelve error.
        $schedule->command('etl:stock-diario')
             ->dailyAt('05:00')
             ->withoutOverlapping(30)
             ->runInBackground()
             ->appendOutputTo(storage_path('logs/stock-diario.log'));

        // Motor de Captura FE: corre cada minuto pero con mutex para que no
        // se solapen ejecuciones si una tienda tarda más de 60 s en procesar.
        $schedule->command('captura:ejecutar')
             ->everyMinute()
             ->withoutOverlapping(30)
             ->runInBackground();

        $schedule->command('captura:monitorear-bizlinks')
             ->everyFiveMinutes()
             ->withoutOverlapping(3)
             ->runInBackground()
             ->appendOutputTo(storage_path('logs/monitor-bizlinks.log'));

        // Monitor de anomalías en ventas: cada 30 minutos en horario comercial.
        // Detecta: ETL congelado, sin ventas, venta anormal alta/baja, tiendas silenciosas.
        $schedule->command('ventas:monitorear')
             ->everyThirtyMinutes()
             ->between('08:00', '23:00')
             ->withoutOverlapping(10)
             ->runInBackground()
             ->appendOutputTo(storage_path('logs/monitor-ventas.log'));

        // Reporte ejecutivo de ventas por correo (Excel + imágenes), acumulado del año hasta ayer.
        // Destinatarios: MAIL_REPORTE_EJECUTIVO_DESTINATARIOS en .env.
        $schedule->command('reporte:ejecutivo')
             ->dailyAt('07:30')
             ->withoutOverlapping(30)
             ->runInBackground()
             ->appendOutputTo(storage_path('logs/reporte-ejecutivo.log'));
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {

        \App\Console\Commands\GuardarConteosTbRetail::class;
        \App\Console\Commands\RefrescarUltimosDiasEtl::class;
        \App\Console\Commands\RefrescarFiltroSss::class;

        $this->load(__DIR__.'/Commands');
        

        require base_path('routes/console.php');
    }
}
