<?php

namespace App\Support\Pac;

final class ResultadoCancelacion
{
    /** @param string $estatus 'cancelada' o 'cancelacion_pendiente' (el receptor debe aceptarla) */
    public function __construct(
        public readonly string $estatus,
        public readonly ?string $acuse = null,
    ) {
    }
}
