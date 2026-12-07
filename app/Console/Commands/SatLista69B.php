<?php

namespace App\Console\Commands;

use App\Support\Contable\Lista69B;
use Illuminate\Console\Command;
use Throwable;

/** Baja la lista 69-B del SAT y reemplaza la copia local. */
class SatLista69B extends Command
{
    protected $signature = 'sat:lista-69b {--archivo= : CSV ya descargado, en lugar de bajarlo}';

    protected $description = 'Actualiza la lista del artículo 69-B (operaciones inexistentes) desde el SAT';

    public function handle(): int
    {
        try {
            $n = Lista69B::actualizar($this->option('archivo') ? file_get_contents($this->option('archivo')) : null);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            report($e);

            return self::FAILURE;
        }
        $this->info("Lista 69-B: {$n} RFC, actualizada al ".(Lista69B::estado()->actualizada_al ?? '¿?').'.');

        return self::SUCCESS;
    }
}
