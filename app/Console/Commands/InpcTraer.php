<?php

namespace App\Console\Commands;

use App\Support\Contable\Inpc;
use Illuminate\Console\Command;
use Throwable;

/** Baja del DOF los INPC publicados que todavía no tenemos (corre diario). */
class InpcTraer extends Command
{
    protected $signature = 'inpc:traer';

    protected $description = 'Trae del DOF el INPC de los meses que faltan';

    public function handle(): int
    {
        try {
            $nuevos = Inpc::traer();
        } catch (Throwable $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($nuevos as $mes => $valor) {
            $this->info("INPC {$mes}: {$valor}");
        }
        if (! $nuevos) {
            $this->line('Sin publicaciones nuevas; el último INPC es el de '.Inpc::ultimo().'.');
        }

        return self::SUCCESS;
    }
}
