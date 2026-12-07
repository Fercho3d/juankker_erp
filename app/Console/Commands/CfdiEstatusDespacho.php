<?php

namespace App\Console\Commands;

use App\Models\CfdiContable;
use App\Support\Contable\EstatusCfdi;
use Illuminate\Console\Command;

/** Pregunta al SAT el estatus de los CFDI de los despachos (cancelados después de contabilizarse). */
class CfdiEstatusDespacho extends Command
{
    protected $signature = 'cfdi:estatus-despacho {--limite=2000 : Consultas como máximo en esta vuelta}';

    protected $description = 'Consulta en el SAT si los CFDI de los despachos siguen vigentes';

    public function handle(): int
    {
        $cfdis = EstatusCfdi::porRevisar(CfdiContable::query())->limit(max(1, (int) $this->option('limite')))->get();
        $r = EstatusCfdi::revisar($cfdis->values());
        $this->info("Revisados {$cfdis->count()}: {$r['vigentes']} vigentes, {$r['cancelados']} cancelados ({$r['nuevos_cancelados']} nuevos), {$r['no_encontrados']} no encontrados, {$r['errores']} sin respuesta.");
        if ($cfdis->isNotEmpty() && $r['errores'] === $cfdis->count()) {
            $this->error('El servicio de consulta del SAT no contestó.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
