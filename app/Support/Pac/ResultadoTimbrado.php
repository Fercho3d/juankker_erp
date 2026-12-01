<?php

namespace App\Support\Pac;

use Illuminate\Support\Carbon;

final class ResultadoTimbrado
{
    public function __construct(
        public readonly string $uuid,
        public readonly string $xml,
        public readonly string $selloSat,
        public readonly string $noCertificadoSat,
        public readonly Carbon $fechaTimbrado,
    ) {
    }
}
