<?php

namespace App\Console\Commands;

use App\Models\CrmActivity;
use App\Support\RespuestasDeProspectos;
use Illuminate\Console\Command;

/**
 * Vuelve a pasar por el detector actual las respuestas que entraron antes de
 * que se decodificaran los asuntos (=?UTF-8?Q?…): decodifica el asunto y
 * marca como "Respuesta automática" los fuera de oficina, rebotes y tickets.
 * A esos prospectos les quita el "Contestar su correo" que no aplica.
 */
class CrmReclasificarRespuestas extends Command
{
    protected $signature = 'crm:reclasificar-respuestas {--simular : Muestra los cambios sin guardarlos}';

    protected $description = 'Corrige respuestas viejas: asunto legible y automáticas bien marcadas';

    private const FORMATO = '/^Respondió(?: \(desde ([^)]+)\))?: (.*?)\n\n(.*)$/su';

    public function handle(): int
    {
        $cambios = 0;
        CrmActivity::whereNotNull('mensaje_id')->where('descripcion', 'like', 'Respondió%')->with('lead')
            ->each(function (CrmActivity $actividad) use (&$cambios) {
                if (! $actividad->lead || ! preg_match(self::FORMATO, $actividad->descripcion, $m)) {
                    return;
                }
                [, $desde, $asunto, $texto] = $m;
                $asunto = RespuestasDeProspectos::decodificar($asunto);
                $automatica = RespuestasDeProspectos::esAutomatica($desde ?: (string) $actividad->lead->email, $asunto, $texto);
                $nueva = ($automatica ? 'Respuesta automática' : 'Respondió').($desde ? " (desde {$desde})" : '').": {$asunto}\n\n{$texto}";

                if ($nueva === $actividad->descripcion) {
                    return;
                }
                $cambios++;
                $this->line(($automatica ? '[automática] ' : '[asunto]     ')."#{$actividad->lead_id} {$actividad->lead->nombreParaSaludo()}: {$asunto}");

                if (! $this->option('simular')) {
                    $actividad->update(['descripcion' => $nueva]);
                    $automatica && $this->quitarPendiente($actividad);
                }
            });

        $this->info(($this->option('simular') ? 'Se corregirían: ' : 'Corregidas: ').$cambios);

        return self::SUCCESS;
    }

    /** "Contestar su correo" sólo aplica si le escribió una persona. */
    private function quitarPendiente(CrmActivity $actividad): void
    {
        $lead = $actividad->lead;
        $otraDePersona = $lead->activities()->whereNotNull('mensaje_id')->where('descripcion', 'like', 'Respondió%')->exists();

        if ($lead->proxima_accion === 'Contestar su correo' && ! $otraDePersona) {
            $lead->update(['proxima_accion' => null, 'proxima_accion_at' => null]);
        }
    }
}
