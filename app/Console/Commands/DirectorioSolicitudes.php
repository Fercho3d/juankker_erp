<?php

namespace App\Console\Commands;

use App\Models\DirectorioSolicitud;
use Illuminate\Console\Command;

/** Aplica las solicitudes de baja del directorio que nadie atendió en el plazo del aviso de privacidad. */
class DirectorioSolicitudes extends Command
{
    protected $signature = 'directorio:solicitudes {--simular : Sólo lista lo que haría}';

    protected $description = 'Aplica las solicitudes de baja del directorio que vencieron sin atender';

    public function handle(): int
    {
        $vencidas = DirectorioSolicitud::pendientes()->oldest()->get()->filter(fn ($s) => $s->vence()->isPast());
        foreach ($vencidas as $s) {
            $this->line("#{$s->id} {$s->despacho} ({$s->tipo})");
            if (! $this->option('simular')) {
                $s->aplicar($s->tipo, 'Aplicada automáticamente al cumplirse el plazo de '.DirectorioSolicitud::DIAS_HABILES.' días hábiles.');
            }
        }
        $this->info($vencidas->count().' vencida(s).');

        return self::SUCCESS;
    }
}
