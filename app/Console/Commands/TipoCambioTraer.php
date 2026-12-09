<?php

namespace App\Console\Commands;

use App\Support\Contable\TipoCambio;
use Illuminate\Console\Command;

/** Baja del DOF el dólar de los últimos días (para /herramientas/tipo-de-cambio y la contabilidad). */
class TipoCambioTraer extends Command
{
    protected $signature = 'tipo-cambio:traer {--dias=15}';

    protected $description = 'Trae el tipo de cambio del dólar publicado en el DOF';

    public function handle(): int
    {
        $n = TipoCambio::traer(now('America/Mexico_City')->subDays((int) $this->option('dias'))->startOfDay(), now('America/Mexico_City')->startOfDay());
        $this->info("Publicaciones guardadas: {$n}");

        return self::SUCCESS;
    }
}
