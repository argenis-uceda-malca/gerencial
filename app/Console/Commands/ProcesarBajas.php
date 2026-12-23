<?php

namespace App\Console\Commands;

use App\Models\FeBaja;
use App\Services\Captura\BajaBizlinksService;
use Illuminate\Console\Command;

class ProcesarBajas extends Command
{
    protected $signature = 'captura:bajas
        {--desde= : Fecha Ymd mínima de los documentos anulados (por defecto, hace 60 días)}
        {--enviar : Envía a Bizlinks las bajas PENDIENTE}';
    protected $description = 'Detecta documentos anulados en Soluflex y aceptados por SUNAT, y gestiona su baja';

    public function handle(BajaBizlinksService $svc)
    {
        $desde = $this->option('desde') ?: date('Ymd', strtotime('-60 days'));

        $nuevas = $svc->detectar($desde);
        $this->info('Bajas nuevas detectadas: ' . count($nuevas));

        if ($this->option('enviar')) {
            foreach (FeBaja::whereIn('estado', ['PENDIENTE'])->orderBy('id')->get() as $baja) {
                list($ok, $msg) = $svc->enviar($baja);
                $this->line(($ok ? 'OK    ' : 'ERROR ') . "{$baja->codigo_tienda} {$baja->serie_numero}: {$msg}");
            }
        }

        $act = $svc->sincronizar();
        $this->info("Bajas con respuesta de SUNAT: {$act}");

        foreach (FeBaja::orderBy('id')->get() as $b) {
            $this->line(sprintf('%-9s %-10s %s %s %s', $b->estado, $b->codigo_tienda, $b->tipo_documento, $b->serie_numero, $b->mensaje ?: ''));
        }

        return 0;
    }
}
