<?php

namespace App\Support\Pac;

use App\Models\PacCuenta;

/** Elige el driver del PAC de una cuenta. `services.pac.driver` lo fuerza (fake en desarrollo y pruebas). */
class Pac
{
    public static function para(PacCuenta $cuenta): ProveedorPac
    {
        $driver = config('services.pac.driver') ?: $cuenta->proveedor;

        return match ($driver) {
            'fake' => app(FakePac::class),
            'dinvbox' => app(DinvboxPac::class),
            default => throw new PacError(__('Proveedor de timbrado desconocido: :p', ['p' => $driver])),
        };
    }
}
