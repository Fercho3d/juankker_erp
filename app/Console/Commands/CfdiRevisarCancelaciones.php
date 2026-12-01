<?php

namespace App\Console\Commands;

use App\Models\Factura;
use App\Support\Pac\Timbrado;
use Illuminate\Console\Command;
use Throwable;

/** Pregunta al SAT por las cancelaciones pendientes: el PAC sólo avisa una vez. */
class CfdiRevisarCancelaciones extends Command
{
    protected $signature = 'cfdi:revisar-cancelaciones';

    protected $description = 'Consulta en el SAT las facturas con cancelación pendiente y marca las que ya se cancelaron';

    public function handle(Timbrado $timbrado): int
    {
        $canceladas = 0;
        Factura::where('origen', 'erp')->where('estatus_cfdi', 'cancelacion_pendiente')->each(function (Factura $f) use ($timbrado, &$canceladas) {
            try {
                $canceladas += strcasecmp($timbrado->actualizarEstatus($f), 'Cancelado') === 0 ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        });
        $this->info("Cancelaciones confirmadas: {$canceladas}");

        return self::SUCCESS;
    }
}
