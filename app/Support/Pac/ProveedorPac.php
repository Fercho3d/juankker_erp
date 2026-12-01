<?php

namespace App\Support\Pac;

use App\Models\PacCuenta;

/**
 * Lo que el ERP necesita de un PAC. Cada proveedor (Dinvbox, y los que se
 * agreguen) es un driver; `Pac::para()` elige el de la cuenta.
 */
interface ProveedorPac
{
    /** Sella (si el modo lo pide) y timbra el comprobante. */
    public function timbrar(PacCuenta $cuenta, ComprobanteCfdi $cfdi): ResultadoTimbrado;

    /** Cancela un CFDI timbrado. `$motivo` 01–04; el 01 requiere `$folioSustitucion` (UUID). */
    public function cancelar(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total, string $motivo, ?string $folioSustitucion = null): ResultadoCancelacion;

    /** Estatus del CFDI ante el SAT: Vigente, Cancelado o No encontrado. */
    public function consultarEstatus(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total): string;

    /** Timbres disponibles según el PAC, o null si el proveedor no lo informa. */
    public function saldo(PacCuenta $cuenta): ?int;

    /** Comprueba las credenciales sin timbrar nada; devuelve un mensaje para mostrar. */
    public function probarConexion(PacCuenta $cuenta): string;
}
