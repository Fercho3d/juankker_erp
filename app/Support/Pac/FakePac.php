<?php

namespace App\Support\Pac;

use App\Models\PacCuenta;
use DOMDocument;
use Illuminate\Support\Str;

/**
 * PAC de mentira para desarrollo y pruebas: agrega un TimbreFiscalDigital con
 * UUID inventado. Nada de lo que timbra tiene validez fiscal.
 */
class FakePac implements ProveedorPac
{
    public const TFD = 'http://www.sat.gob.mx/TimbreFiscalDigital';

    public function timbrar(PacCuenta $cuenta, ComprobanteCfdi $cfdi): ResultadoTimbrado
    {
        $uuid = strtoupper((string) Str::uuid());
        $fecha = now('America/Mexico_City');
        $sello = base64_encode(hash('sha256', $uuid, true));
        $noCertificadoSat = '00001000000000000000';

        $doc = new DOMDocument();
        $doc->loadXML($cfdi->xml());
        $raiz = $doc->documentElement;
        $raiz->setAttribute('NoCertificado', $cuenta->csd_no_certificado ?: '00001000000000000001');
        $raiz->setAttribute('Sello', base64_encode('sello-de-prueba'));
        $complemento = $doc->createElementNS(ComprobanteCfdi::NS, 'cfdi:Complemento');
        $raiz->appendChild($complemento);
        $tfd = $doc->createElementNS(self::TFD, 'tfd:TimbreFiscalDigital');
        $complemento->appendChild($tfd);
        foreach (['Version' => '1.1', 'UUID' => $uuid, 'FechaTimbrado' => $fecha->format('Y-m-d\TH:i:s'), 'RfcProvCertif' => 'SPR190613I52',
            'SelloCFD' => base64_encode('sello-de-prueba'), 'NoCertificadoSAT' => $noCertificadoSat, 'SelloSAT' => $sello] as $k => $v) {
            $tfd->setAttribute($k, $v);
        }

        return new ResultadoTimbrado($uuid, $doc->saveXML(), $sello, $noCertificadoSat, $fecha);
    }

    public function cancelar(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total, string $motivo, ?string $folioSustitucion = null): ResultadoCancelacion
    {
        return new ResultadoCancelacion('cancelada', '<Acuse UUID="'.$uuid.'" Estatus="Cancelado" />');
    }

    public function consultarEstatus(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total): string
    {
        return 'Vigente';
    }

    public function saldo(PacCuenta $cuenta): ?int
    {
        return $cuenta->timbresRestantes();
    }

    public function probarConexion(PacCuenta $cuenta): string
    {
        return __('Conexión de prueba correcta (PAC simulado, sin validez fiscal).');
    }
}
