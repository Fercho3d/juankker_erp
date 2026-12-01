<?php

namespace App\Support\Pac;

/**
 * El layout de texto que recibe Dinvbox (Facturación Moderna) en modo TXT:
 * secciones tipo INI con los mismos datos del CFDI 4.0. El PAC lo convierte en
 * XML y lo sella con el CSD que tiene del RFC (por eso NoCertificado va vacío).
 * Formato tomado de FregoLaravel, que ya timbra así en producción.
 *
 * Los totales salen de `ComprobanteCfdi`, que ya suma los importes redondeados
 * de cada concepto: si no cuadran, el PAC rechaza con CFDI40110/CFDI40211.
 */
class LayoutDinvbox
{
    public static function de(ComprobanteCfdi $cfdi): string
    {
        return self::comprobante($cfdi).self::emisor($cfdi).self::receptor($cfdi).self::conceptos($cfdi).self::traslados($cfdi);
    }

    private static function m(float $valor, int $decimales = 2): string
    {
        return number_format(round($valor, $decimales), $decimales, '.', '');
    }

    private static function comprobante(ComprobanteCfdi $cfdi): string
    {
        return "[ComprobanteFiscalDigital]\n"
            ."Version=4.0\n"
            ."Serie={$cfdi->serie}\n"
            ."Folio={$cfdi->folio}\n"
            .'Fecha='.$cfdi->fecha->format('Y-m-d\TH:i:s')."\n"
            ."FormaPago={$cfdi->formaPago}\n"
            ."NoCertificado=\n"
            .'SubTotal='.self::m($cfdi->subtotal())."\n"
            ."Descuento=0.00\n"
            .'Total='.self::m($cfdi->total())."\n"
            ."Moneda={$cfdi->moneda}\n"
            ."TipoDeComprobante=I\n"
            ."MetodoPago={$cfdi->metodoPago}\n"
            ."LugarExpedicion={$cfdi->emisor->codigo_postal}\n"
            ."Exportacion=01\n"
            ."\n[DatosAdicionales]\n"
            ."tipoDocumento=Factura\n";
    }

    private static function emisor(ComprobanteCfdi $cfdi): string
    {
        return "\n[Emisor]\n"
            ."Rfc={$cfdi->emisor->rfc}\n"
            ."Nombre={$cfdi->emisor->razon_social}\n"
            ."RegimenFiscal={$cfdi->emisor->regimen_fiscal}\n";
    }

    private static function receptor(ComprobanteCfdi $cfdi): string
    {
        $r = $cfdi->receptor;

        return "\n[Receptor]\n"
            .'Rfc='.strtoupper($r['rfc'])."\n"
            ."UsoCFDI={$r['uso']}\n"
            ."Nombre={$r['nombre']}\n"
            ."RegimenFiscalReceptor={$r['regimen']}\n"
            ."DomicilioFiscalReceptor={$r['cp']}\n";
    }

    private static function conceptos(ComprobanteCfdi $cfdi): string
    {
        $texto = '';
        foreach ($cfdi->conceptos as $i => $c) {
            $importe = self::m($c['importe']);
            $texto .= "\n[Concepto#".($i + 1)."]\n"
                ."ClaveProdServ={$c['clave_prod_serv']}\n"
                .'Cantidad='.rtrim(rtrim(number_format((float) $c['cantidad'], 6, '.', ''), '0'), '.')."\n"
                ."ClaveUnidad={$c['clave_unidad']}\n"
                .(filled($c['unidad'] ?? null) ? 'Unidad='.mb_strtoupper($c['unidad'])."\n" : '')
                ."ObjetoImp={$c['objeto_imp']}\n"
                .'Descripcion='.str_replace(["\r", "\n"], ' ', $c['descripcion'])."\n"
                .'ValorUnitario='.self::m((float) $c['valor_unitario'], 4)."\n"
                ."Importe={$importe}\n"
                ."Descuento=0.00\n";
            if ($c['objeto_imp'] === '02') {
                $texto .= "\nImpuestos.Traslados.Base=[{$importe}]\n"
                    ."Impuestos.Traslados.Impuesto=[002]\n"
                    ."Impuestos.Traslados.TipoFactor=[Tasa]\n"
                    .'Impuestos.Traslados.TasaOCuota=['.number_format($c['tasa_iva'], 6, '.', '')."]\n"
                    .'Impuestos.Traslados.Importe=['.self::m($c['iva'])."]\n";
            }
        }

        return $texto;
    }

    /** Un traslado por tasa de IVA, con la suma de los conceptos. */
    private static function traslados(ComprobanteCfdi $cfdi): string
    {
        $porTasa = $cfdi->trasladosPorTasa();
        if ($porTasa->isEmpty()) {
            return '';
        }
        $lista = fn ($f) => '['.$porTasa->map($f)->implode(',').']';

        return "\n[Traslados]\n"
            .'Base='.$lista(fn ($g) => self::m($g->sum('importe')))."\n"
            .'Impuesto='.$lista(fn () => '002')."\n"
            .'TipoFactor='.$lista(fn () => 'Tasa')."\n"
            .'TasaOCuota='.$lista(fn ($g, $tasa) => $tasa)."\n"
            .'TotalImpuestosTrasladados='.self::m($cfdi->iva())."\n"
            .'Importe='.$lista(fn ($g) => self::m($g->sum('iva')))."\n";
    }
}
