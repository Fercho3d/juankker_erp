<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Support\MuestraWeb;
use Illuminate\Console\Command;

/**
 * Arma la página de muestra para contestarle a quien pidió "una muestra de
 * cómo se vería la suya". La lógica vive en App\Support\MuestraWeb.
 */
class CrmMuestraWeb extends Command
{
    protected $signature = 'crm:muestra-web
        {lead : ID del prospecto}
        {--dominio= : Dominio sugerido (por omisión, se arma con su nombre)}
        {--horario= : Horario a mostrar}';

    protected $description = 'Genera la página web de muestra para un prospecto';

    public function handle(): int
    {
        $lead = Lead::where('organization_id', (int) config('services.crm_envio.organizacion'))->find($this->argument('lead'));
        if (! $lead) {
            $this->error('No existe ese prospecto en la empresa del buzón.');

            return self::FAILURE;
        }

        $url = MuestraWeb::generar($lead, $this->option('dominio'), $this->option('horario'));
        $this->info("Muestra lista: {$lead->nombreParaSaludo()}");
        $this->line($url);

        return self::SUCCESS;
    }
}
