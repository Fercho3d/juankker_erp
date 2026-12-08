<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Factura;
use App\Services\FacturaSATParser;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Mete los CFDI de un contribuyente a su contabilidad: XML sueltos, un ZIP
 * (como el del ADD de CONTPAQi o un paquete del SAT) o lo que ya bajó la
 * Descarga SAT del usuario.
 */
class ImportadorCfdi
{
    public int $nuevos = 0;

    public int $repetidos = 0;

    /** CFDI que no son del contribuyente (ni los emitió ni los recibió). */
    public int $ajenos = 0;

    /** @var array<int, string> */
    public array $errores = [];

    public function __construct(private Contribuyente $contribuyente) {}

    public function archivo(string $ruta, string $nombre): void
    {
        if (str_ends_with(strtolower($nombre), '.zip')) {
            $this->zip($ruta);
        } else {
            $this->xml((string) file_get_contents($ruta), $nombre);
        }
    }

    public function zip(string $ruta): void
    {
        $zip = new ZipArchive;
        if ($zip->open($ruta) !== true) {
            $this->errores[] = __('No se pudo abrir el ZIP.');

            return;
        }
        // Un CFDI pesa unos KB: lo enorme no es un CFDI (y protege de un ZIP bomba)
        for ($i = 0; $i < min($zip->numFiles, 50000); $i++) {
            $nombre = $zip->getNameIndex($i);
            $tamaño = $zip->statIndex($i)['size'] ?? 0;
            if ($tamaño > 0 && $tamaño <= 5 * 1024 * 1024 && str_ends_with(strtolower($nombre), '.xml') && ! str_contains($nombre, '__MACOSX')) {
                $this->xml((string) $zip->getFromIndex($i), basename($nombre));
            }
        }
        $zip->close();
    }

    public function xml(string $contenido, string $nombre): ?CfdiContable
    {
        try {
            $datos = (new FacturaSATParser)->parse($contenido, pathinfo($nombre, PATHINFO_FILENAME));
        } catch (Throwable $e) {
            $this->errores[] = $nombre.': '.__('no es un CFDI válido.');

            return null;
        }

        $rfc = $this->contribuyente->rfc;
        $direccion = match ($rfc) {
            $datos['rfc_emisor'] => 'emitida',
            $datos['rfc_receptor'] => 'recibida',
            default => null,
        };
        if (! $direccion) {
            $this->ajenos++;

            return null;
        }
        if ($this->contribuyente->cfdis()->where('uuid', $datos['uuid'])->exists()) {
            $this->repetidos++;

            return null;
        }

        $ruta = "contable/{$this->contribuyente->organization_id}/{$this->contribuyente->id}/{$datos['uuid']}.xml";
        Storage::disk('local')->put($ruta, $contenido);
        $this->nuevos++;

        // Ya viene en una póliza (importada de otro sistema): no se contabiliza otra vez
        $polizaId = \App\Models\PolizaMovimiento::where('uuid', strtoupper($datos['uuid']))
            ->whereHas('poliza', fn ($q) => $q->where('contribuyente_id', $this->contribuyente->id))->value('poliza_id');

        $cfdi = CfdiContable::create([
            'organization_id' => $this->contribuyente->organization_id,
            'estado' => $polizaId ? 'contabilizado' : 'pendiente', 'poliza_id' => $polizaId,
            'contribuyente_id' => $this->contribuyente->id,
            'direccion' => $direccion,
            'fecha' => $datos['fecha_emision'],
            'pago' => $datos['tipo_comprobante'] === 'P' ? self::pago($contenido) : null,
            'impuestos' => self::desglose($contenido),
            'xml_path' => $ruta,
        ] + array_intersect_key($datos, array_flip(['uuid', 'tipo_comprobante', 'rfc_emisor', 'nombre_emisor', 'rfc_receptor',
            'nombre_receptor', 'uso_cfdi', 'metodo_pago', 'forma_pago', 'moneda', 'tipo_cambio', 'subtotal', 'descuento',
            'iva_trasladado', 'iva_retenido', 'isr_retenido', 'total'])));
        if (in_array($cfdi->tipo_comprobante, ['P', 'E'], true)) {
            Cartera::leer($cfdi, $contenido);
        }

        return $cfdi;
    }

    /**
     * Lo que ya bajó la Descarga SAT del usuario, si el RFC es el del contribuyente.
     */
    public function desdeDescargaSat(int $userId): void
    {
        $rfc = $this->contribuyente->rfc;
        Factura::where('user_id', $userId)->where('origen', '!=', 'erp')
            ->where(fn ($q) => $q->where('rfc_emisor', $rfc)->orWhere('rfc_receptor', $rfc))
            ->whereNotNull('xml_path')->orderBy('id')
            ->chunk(200, function ($facturas) {
                foreach ($facturas as $f) {
                    if (Storage::disk('local')->exists($f->xml_path)) {
                        $this->xml(Storage::disk('local')->get($f->xml_path), $f->uuid.'.xml');
                    }
                }
            });
    }

    /**
     * Totales del complemento de pago 2.0 (MXN): monto cobrado y el IVA que se
     * pasa de "no cobrado" a "cobrado". Sin el nodo Totales (pagos 1.0) no hay
     * de dónde sacar el IVA y se deja para revisión.
     */
    public static function pago(string $xml): ?array
    {
        try {
            $x = new SimpleXMLElement($xml);
        } catch (Throwable) {
            return null;
        }
        $pagos = $x->xpath('//*[local-name()="Pagos"]/*[local-name()="Pago"]') ?: [];
        if (! $pagos) {
            return null;
        }
        $totales = ($x->xpath('//*[local-name()="Pagos"]/*[local-name()="Totales"]') ?: [null])[0];
        $fecha = substr((string) $pagos[0]['FechaPago'], 0, 10);

        if (! $totales) {
            return ['fecha' => $fecha, 'con_totales' => false];
        }
        $iva = 0.0;
        foreach (['TotalTrasladosImpuestoIVA16', 'TotalTrasladosImpuestoIVA8'] as $campo) {
            $iva += (float) ($totales[$campo] ?? 0);
        }

        // Moneda del pago (si todos los Pago son de la misma): para mandarlo a la cuenta de bancos de esa moneda
        $monedas = array_unique(array_map(fn ($p) => (string) $p['MonedaP'], $pagos));
        $moneda = count($monedas) === 1 ? $monedas[0] : null;
        $enDivisas = $moneda && $moneda !== 'MXN';

        return [
            'fecha' => $fecha, 'con_totales' => true,
            'monto' => (float) $totales['MontoTotalPagos'],
            'iva' => round($iva, 2),
        ] + ($enDivisas ? [
            'moneda' => $moneda,
            'monto_me' => round(array_sum(array_map(fn ($p) => (float) $p['Monto'], $pagos)), 2),
            'tipo_cambio' => (float) $pagos[0]['TipoCambioP'],
        ] : []);
    }

    /**
     * IVA por tasa, en la moneda del comprobante (el pago, en MXN): base e
     * impuesto al 16 y al 8, base al 0, exento, no objeto y retenciones; IEPS
     * trasladado e impuestos locales (complemento implocal). Lo usan la DIOT,
     * el papel de trabajo y el Contabilizador.
     *
     * @return array<string, float>|null
     */
    public static function desglose(string $xml): ?array
    {
        try {
            $x = new SimpleXMLElement($xml);
        } catch (Throwable) {
            return null;
        }
        $d = array_fill_keys(['base16', 'iva16', 'base8', 'iva8', 'base0', 'exento', 'no_objeto', 'iva_retenido', 'isr_retenido', 'ieps', 'locales_trasladados', 'locales_retenidos'], 0.0);
        $base = fn ($importe, $tasa) => round((float) $importe / $tasa, 2);

        $totales = ($x->xpath('//*[local-name()="Pagos"]/*[local-name()="Totales"]') ?: [null])[0];
        if ($totales) {
            $d['iva16'] = (float) ($totales['TotalTrasladosImpuestoIVA16'] ?? 0);
            $d['base16'] = isset($totales['TotalTrasladosBaseIVA16']) ? (float) $totales['TotalTrasladosBaseIVA16'] : $base($d['iva16'], 0.16);
            $d['iva8'] = (float) ($totales['TotalTrasladosImpuestoIVA8'] ?? 0);
            $d['base8'] = isset($totales['TotalTrasladosBaseIVA8']) ? (float) $totales['TotalTrasladosBaseIVA8'] : $base($d['iva8'], 0.08);
            $d['base0'] = (float) ($totales['TotalTrasladosBaseIVA0'] ?? 0);
            $d['exento'] = (float) ($totales['TotalTrasladosBaseIVAExento'] ?? 0);
            $d['iva_retenido'] = (float) ($totales['TotalRetencionesIVA'] ?? 0);
            $d['isr_retenido'] = (float) ($totales['TotalRetencionesISR'] ?? 0);
            // El IEPS no viene en los totales: el de cada pago, a pesos con su tipo de cambio
            foreach ($x->xpath('//*[local-name()="Pagos"]/*[local-name()="Pago"]') ?: [] as $pago) {
                $tcP = (float) ($pago['TipoCambioP'] ?? 1) ?: 1.0;
                foreach ($pago->xpath('.//*[local-name()="TrasladoP"][@ImpuestoP="003"]') ?: [] as $t) {
                    $d['ieps'] += round((float) $t['ImporteP'] * $tcP, 2);
                }
            }
            $d['no_objeto'] = max(round((float) $totales['MontoTotalPagos'] - $d['base16'] - $d['iva16'] - $d['base8'] - $d['iva8']
                - $d['base0'] - $d['exento'] + $d['iva_retenido'] + $d['isr_retenido'], 2), 0.0);

            return array_map(fn ($v) => round($v, 2), $d);
        }

        // Impuestos del comprobante (los del nodo raíz, no los de cada concepto)
        $raiz = '/*[local-name()="Comprobante"]/*[local-name()="Impuestos"]';
        foreach ($x->xpath($raiz.'/*[local-name()="Traslados"]/*[local-name()="Traslado"][@Impuesto="002"]') ?: [] as $t) {
            $tasa = round((float) $t['TasaOCuota'], 6);
            $importe = (float) $t['Importe'];
            if ((string) $t['TipoFactor'] === 'Exento') {
                $d['exento'] += (float) $t['Base'];
            } elseif ($tasa == 0.16) {
                $d['base16'] += isset($t['Base']) ? (float) $t['Base'] : $base($importe, 0.16);
                $d['iva16'] += $importe;
            } elseif ($tasa == 0.08) {
                $d['base8'] += isset($t['Base']) ? (float) $t['Base'] : $base($importe, 0.08);
                $d['iva8'] += $importe;
            } elseif ($tasa == 0.0) {
                $d['base0'] += (float) $t['Base'];
            }
        }
        foreach ($x->xpath($raiz.'/*[local-name()="Traslados"]/*[local-name()="Traslado"][@Impuesto="003"]') ?: [] as $t) {
            $d['ieps'] += (float) $t['Importe'];
        }
        foreach ($x->xpath('//*[local-name()="ImpuestosLocales"]') ?: [] as $l) {
            $d['locales_trasladados'] += (float) ($l['TotaldeTraslados'] ?? 0);
            $d['locales_retenidos'] += (float) ($l['TotaldeRetenciones'] ?? 0);
        }
        $retenciones = ['001' => 'isr_retenido', '002' => 'iva_retenido'];
        foreach ($x->xpath($raiz.'/*[local-name()="Retenciones"]/*[local-name()="Retencion"]') ?: [] as $r) {
            if ($campo = $retenciones[(string) $r['Impuesto']] ?? null) {
                $d[$campo] += (float) $r['Importe'];
            }
        }
        $neto = (float) $x['SubTotal'] - (float) ($x['Descuento'] ?? 0);
        // La base del IVA incluye el IEPS (art. 12 LIVA)
        $d['no_objeto'] = max(round($neto + $d['ieps'] - $d['base16'] - $d['base8'] - $d['base0'] - $d['exento'], 2), 0.0);

        return array_map(fn ($v) => round($v, 2), $d);
    }
}
