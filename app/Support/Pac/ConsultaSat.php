<?php

namespace App\Support\Pac;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Servicio público de consulta de CFDI del SAT (el mismo del QR): sólo
 * lectura, sin credenciales. Es lo único que dice si una cancelación ya se
 * consumó, porque el PAC contesta una sola vez.
 */
class ConsultaSat
{
    private const URL = 'https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc';

    /** "Vigente", "Cancelado" o "No Encontrado". */
    public function estado(string $rfcEmisor, string $rfcReceptor, float $total, string $uuid): string
    {
        $expresion = '?re='.$rfcEmisor.'&rr='.$rfcReceptor.'&tt='.number_format($total, 6, '.', '').'&id='.$uuid;
        $sobre = '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tem="http://tempuri.org/"><soapenv:Header/>'
            .'<soapenv:Body><tem:Consulta><tem:expresionImpresa><![CDATA['.$expresion.']]></tem:expresionImpresa></tem:Consulta></soapenv:Body></soapenv:Envelope>';

        try {
            $respuesta = Http::timeout(15)->withHeaders(['SOAPAction' => 'http://tempuri.org/IConsultaCFDIService/Consulta'])
                ->withBody($sobre, 'text/xml; charset=utf-8')->post(self::URL)->body();
        } catch (Throwable $e) {
            report($e);
            throw new PacError(__('El servicio de consulta del SAT no contestó.'));
        }

        if (preg_match('/<(?:\w+:)?Estado>(.*?)<\//s', $respuesta, $m) !== 1) {
            throw new PacError(__('El SAT contestó algo que no se pudo leer.'));
        }

        return trim($m[1]);
    }
}
