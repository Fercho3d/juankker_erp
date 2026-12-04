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

        return CfdiContable::create([
            'organization_id' => $this->contribuyente->organization_id,
            'contribuyente_id' => $this->contribuyente->id,
            'direccion' => $direccion,
            'fecha' => $datos['fecha_emision'],
            'pago' => $datos['tipo_comprobante'] === 'P' ? self::pago($contenido) : null,
            'xml_path' => $ruta,
        ] + array_intersect_key($datos, array_flip(['uuid', 'tipo_comprobante', 'rfc_emisor', 'nombre_emisor', 'rfc_receptor',
            'nombre_receptor', 'uso_cfdi', 'metodo_pago', 'forma_pago', 'moneda', 'tipo_cambio', 'subtotal', 'descuento',
            'iva_trasladado', 'iva_retenido', 'isr_retenido', 'total'])));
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

        return [
            'fecha' => $fecha, 'con_totales' => true,
            'monto' => (float) $totales['MontoTotalPagos'],
            'iva' => round($iva, 2),
        ];
    }
}
