<?php

namespace App\Console\Commands;

use App\Support\Tareas\Programador;
use Illuminate\Console\Command;

class TareasDespachar extends Command
{
    protected $signature = 'tareas:despachar';

    protected $description = 'Manda a la cola las tareas programadas a las que ya les tocó';

    public function handle(): int
    {
        $n = Programador::despachar();
        if ($n) {
            $this->info("Tareas en cola: {$n}.");
        }

        return self::SUCCESS;
    }
}
