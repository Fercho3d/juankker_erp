<?php

namespace App\Console\Commands;

use App\Support\Herramientas\Directorio;
use Illuminate\Console\Command;

/** Saca un despacho del directorio público (lo pidió por correo). Con --regresar lo vuelve a mostrar. */
class DirectorioQuitar extends Command
{
    protected $signature = 'directorio:quitar {id : Número del despacho (sale en el correo que mandan)} {--regresar}';

    protected $description = 'Quita (o regresa) un despacho del directorio público de contadores';

    public function handle(): int
    {
        $lead = Directorio::consultaBase()->find((int) $this->argument('id'));
        if (! $lead) {
            $this->error('Ese número no es de un despacho del directorio.');

            return self::FAILURE;
        }
        $lead->forceFill(['fuera_del_directorio_at' => $this->option('regresar') ? null : now()])->save();
        Directorio::olvidar();
        $this->info(($this->option('regresar') ? 'Regresó: ' : 'Quitado: ').$lead->empresa);

        return self::SUCCESS;
    }
}
