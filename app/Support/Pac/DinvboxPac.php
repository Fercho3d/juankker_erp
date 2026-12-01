<?php

namespace App\Support\Pac;

use App\Models\PacCuenta;

/**
 * Driver de Dinvbox. PENDIENTE: no hay endpoints inventados; cada método falla
 * con un mensaje claro hasta tener su documentación y credenciales de pruebas.
 *
 * TODO(dinvbox) — lo que falta de su documentación:
 *  - URL base de pruebas y de producción, y forma de autenticar (usuario y
 *    contraseña, token, o ambos; ¿caduca el token?).
 *  - Modo "txt": layout exacto del archivo de texto (secciones, separadores,
 *    codificación) y si con ese modo ellos sellan con el CSD que tienen del RFC.
 *  - Modo "xml": si reciben el XML ya sellado por nosotros (entonces hay que
 *    generar la cadena original con el XSLT del SAT y firmar con el CSD de
 *    `pac_cuentas`) o lo sellan ellos.
 *  - Respuesta del timbrado: dónde vienen UUID, XML timbrado, SelloSAT,
 *    NoCertificadoSAT y FechaTimbrado; códigos de error y mensajes.
 *  - Cancelación CFDI 4.0: parámetros (motivo, folio sustituto), respuesta y
 *    acuse; cómo informan "en proceso" cuando el receptor debe aceptar.
 *  - Consulta de estatus y de saldo de timbres por RFC.
 *  - Llamada ligera para "Probar conexión" que no gaste timbres.
 */
class DinvboxPac implements ProveedorPac
{
    private function pendiente(): never
    {
        throw new PacError(__('La conexión con Dinvbox está pendiente: falta su documentación y las credenciales de pruebas.'));
    }

    public function timbrar(PacCuenta $cuenta, ComprobanteCfdi $cfdi): ResultadoTimbrado
    {
        // TODO(dinvbox): $cuenta->modo === 'txt' → convertir $cfdi a su layout; 'xml' → sellar $cfdi->xml() o mandarlo según su API.
        $this->pendiente();
    }

    public function cancelar(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total, string $motivo, ?string $folioSustitucion = null): ResultadoCancelacion
    {
        // TODO(dinvbox): endpoint de cancelación CFDI 4.0 con motivo y folio sustituto.
        $this->pendiente();
    }

    public function consultarEstatus(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total): string
    {
        // TODO(dinvbox): consulta de estatus (o la del SAT directamente).
        $this->pendiente();
    }

    public function saldo(PacCuenta $cuenta): ?int
    {
        // TODO(dinvbox): saldo de timbres del RFC; mientras, el ERP lleva su propia cuenta.
        return null;
    }

    public function probarConexion(PacCuenta $cuenta): string
    {
        // TODO(dinvbox): autenticarse contra $cuenta->ambiente con usuario/secreto sin timbrar.
        $this->pendiente();
    }
}
