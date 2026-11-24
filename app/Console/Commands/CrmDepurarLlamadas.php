<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Support\AgendaDeLlamadas;
use App\Support\EnvioDeCorreos;
use Illuminate\Console\Command;

/**
 * Las llamadas de "no contestó el correo" vencidas: a quien vale la pena
 * llamar (crm.llamadas) se le reparte en la agenda, de los más grandes a los
 * más chicos; a los demás se les quita la tarea (siguen en su etapa).
 */
class CrmDepurarLlamadas extends Command
{
    protected $signature = 'crm:depurar-llamadas {--simular : Muestra el reparto sin guardarlo}';

    protected $description = 'Reagenda las llamadas vencidas que valen la pena y quita las demás';

    public function handle(): int
    {
        $vencidas = fn () => Lead::where('organization_id', (int) config('services.crm_envio.organizacion'))
            ->abiertos()->where('proxima_accion', EnvioDeCorreos::LLAMAR)->where('proxima_accion_at', '<', today());

        $agenda = new AgendaDeLlamadas(today());
        $llamar = $vencidas()->paraLlamar()->orderByDesc('personal_min')->orderBy('id')->get();
        foreach ($llamar as $lead) {
            $cuando = $agenda->siguiente();
            $this->line($cuando->format('D d/m H:i')."  #{$lead->id} {$lead->nombreParaSaludo()} · {$lead->rangoPersonal()} · {$lead->municipio} · {$lead->telefono}");
            $this->option('simular') || $lead->update(['proxima_accion_at' => $cuando]);
        }

        $resto = $vencidas()->whereNotIn('id', $llamar->modelKeys());
        $quitadas = $this->option('simular') ? $resto->count() : $resto->update(['proxima_accion' => null, 'proxima_accion_at' => null]);

        $this->info(($this->option('simular') ? 'Se reagendarían ' : 'Reagendadas ').$llamar->count()
            .' llamadas; '.($this->option('simular') ? 'se quitarían ' : 'quitadas ')."{$quitadas} tareas.");

        return self::SUCCESS;
    }
}
