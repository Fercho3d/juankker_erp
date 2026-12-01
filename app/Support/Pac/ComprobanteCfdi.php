<?php

namespace App\Support\Pac;

use App\Models\PacCuenta;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Un CFDI 4.0 de ingreso, antes de timbrar: emisor (de la cuenta con el PAC),
 * receptor, conceptos con su IVA y totales. `xml()` lo arma sin sello ni
 * certificado; el driver del PAC lo sella o lo convierte a su formato.
 *
 * Cada concepto: clave_prod_serv, cantidad, clave_unidad, unidad, descripcion,
 * valor_unitario (sin IVA), objeto_imp ('01' sin impuestos, '02' con IVA) y
 * tasa_iva (0.16, 0.08 o 0).
 */
class ComprobanteCfdi
{
    public const NS = 'http://www.sat.gob.mx/cfd/4';

    public readonly array $conceptos;

    public readonly Carbon $fecha;

    /** @param array{rfc:string,nombre:string,regimen:string,cp:string,uso:string} $receptor */
    public function __construct(
        public readonly PacCuenta $emisor,
        public readonly array $receptor,
        array $conceptos,
        public readonly string $formaPago,
        public readonly string $metodoPago,
        public readonly string $serie,
        public readonly string $folio,
        public readonly string $moneda = 'MXN',
        ?Carbon $fecha = null,
    ) {
        $this->conceptos = array_map(fn ($c) => $this->calcular($c), array_values($conceptos));
        $this->fecha = $fecha ?? now('America/Mexico_City');
        $this->validar();
    }

    /** Importe, base e IVA de cada concepto, a dos decimales. */
    private function calcular(array $c): array
    {
        $importe = round((float) $c['cantidad'] * (float) $c['valor_unitario'], 2);
        $objeto = $c['objeto_imp'] ?? '02';
        $tasa = $objeto === '02' ? (float) ($c['tasa_iva'] ?? 0.16) : 0.0;

        return $c + ['objeto_imp' => $objeto, 'tasa_iva' => $tasa, 'importe' => $importe,
            'iva' => $objeto === '02' ? round($importe * $tasa, 2) : 0.0];
    }

    public function subtotal(): float
    {
        return round(array_sum(array_column($this->conceptos, 'importe')), 2);
    }

    public function iva(): float
    {
        return round(array_sum(array_column($this->conceptos, 'iva')), 2);
    }

    public function total(): float
    {
        return round($this->subtotal() + $this->iva(), 2);
    }

    /** Lo que el SAT rechazaría: mejor avisarlo antes de gastar un timbre. */
    private function validar(): void
    {
        $errores = [];
        if (! preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', strtoupper($this->receptor['rfc'] ?? ''))) {
            $errores['rfc'] = __('El RFC del cliente no es válido.');
        }
        foreach (['nombre' => __('Falta la razón social del cliente.'), 'regimen' => __('Falta el régimen fiscal del cliente.'), 'uso' => __('Falta el uso del CFDI.')] as $campo => $mensaje) {
            if (blank($this->receptor[$campo] ?? null)) {
                $errores[$campo] = $mensaje;
            }
        }
        if (! preg_match('/^\d{5}$/', (string) ($this->receptor['cp'] ?? ''))) {
            $errores['cp'] = __('El código postal fiscal del cliente debe tener 5 dígitos.');
        }
        if ($this->conceptos === []) {
            $errores['conceptos'] = __('Agrega al menos un concepto.');
        }
        foreach ($this->conceptos as $i => $c) {
            if (! preg_match('/^\d{8}$/', (string) ($c['clave_prod_serv'] ?? '')) || blank($c['clave_unidad'] ?? null)
                || (float) $c['cantidad'] <= 0 || (float) $c['valor_unitario'] < 0 || blank($c['descripcion'] ?? null)) {
                $errores["conceptos.{$i}"] = __('El concepto :n necesita clave SAT de 8 dígitos, clave de unidad, descripción, cantidad y precio.', ['n' => $i + 1]);
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /** CFDI 4.0 sin Sello, NoCertificado ni Certificado. */
    public function xml(): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $comprobante = $doc->createElementNS(self::NS, 'cfdi:Comprobante');
        $doc->appendChild($comprobante);
        $comprobante->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $comprobante->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation', self::NS.' http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd');
        $this->atributos($comprobante, [
            'Version' => '4.0', 'Serie' => $this->serie, 'Folio' => $this->folio, 'Fecha' => $this->fecha->format('Y-m-d\TH:i:s'),
            'FormaPago' => $this->formaPago, 'SubTotal' => $this->monto($this->subtotal()), 'Moneda' => $this->moneda,
            'Total' => $this->monto($this->total()), 'TipoDeComprobante' => 'I', 'Exportacion' => '01',
            'MetodoPago' => $this->metodoPago, 'LugarExpedicion' => $this->emisor->codigo_postal,
        ]);
        $this->hijo($doc, $comprobante, 'Emisor', ['Rfc' => $this->emisor->rfc, 'Nombre' => $this->emisor->razon_social, 'RegimenFiscal' => $this->emisor->regimen_fiscal]);
        $this->hijo($doc, $comprobante, 'Receptor', [
            'Rfc' => strtoupper($this->receptor['rfc']), 'Nombre' => $this->receptor['nombre'], 'DomicilioFiscalReceptor' => $this->receptor['cp'],
            'RegimenFiscalReceptor' => $this->receptor['regimen'], 'UsoCFDI' => $this->receptor['uso'],
        ]);
        $conceptos = $this->hijo($doc, $comprobante, 'Conceptos');
        foreach ($this->conceptos as $c) {
            $this->concepto($doc, $conceptos, $c);
        }
        $this->impuestos($doc, $comprobante);

        return $doc->saveXML();
    }

    private function concepto(DOMDocument $doc, DOMElement $padre, array $c): void
    {
        $nodo = $this->hijo($doc, $padre, 'Concepto', [
            'ClaveProdServ' => $c['clave_prod_serv'], 'Cantidad' => rtrim(rtrim(number_format((float) $c['cantidad'], 6, '.', ''), '0'), '.'),
            'ClaveUnidad' => $c['clave_unidad'], 'Unidad' => $c['unidad'] ?? null, 'Descripcion' => $c['descripcion'],
            'ValorUnitario' => $this->monto((float) $c['valor_unitario']), 'Importe' => $this->monto($c['importe']), 'ObjetoImp' => $c['objeto_imp'],
        ]);
        if ($c['objeto_imp'] === '02') {
            $traslados = $this->hijo($doc, $this->hijo($doc, $nodo, 'Impuestos'), 'Traslados');
            $this->hijo($doc, $traslados, 'Traslado', ['Base' => $this->monto($c['importe']), 'Impuesto' => '002', 'TipoFactor' => 'Tasa',
                'TasaOCuota' => number_format($c['tasa_iva'], 6, '.', ''), 'Importe' => $this->monto($c['iva'])]);
        }
    }

    /** Impuestos del comprobante: un traslado por tasa de IVA. */
    private function impuestos(DOMDocument $doc, DOMElement $comprobante): void
    {
        $porTasa = $this->trasladosPorTasa();
        if ($porTasa->isEmpty()) {
            return;
        }
        $nodo = $this->hijo($doc, $comprobante, 'Impuestos', ['TotalImpuestosTrasladados' => $this->monto($this->iva())]);
        $traslados = $this->hijo($doc, $nodo, 'Traslados');
        foreach ($porTasa as $tasa => $grupo) {
            $this->hijo($doc, $traslados, 'Traslado', ['Base' => $this->monto($grupo->sum('importe')), 'Impuesto' => '002', 'TipoFactor' => 'Tasa',
                'TasaOCuota' => $tasa, 'Importe' => $this->monto($grupo->sum('iva'))]);
        }
    }

    /**
     * Conceptos con IVA agrupados por tasa. La llave es la tasa como texto
     * ("0.160000"): con un float de llave PHP la trunca a 0 y juntaría las tasas.
     */
    public function trasladosPorTasa(): \Illuminate\Support\Collection
    {
        return collect($this->conceptos)->where('objeto_imp', '02')->groupBy(fn ($c) => number_format($c['tasa_iva'], 6, '.', ''));
    }

    private function hijo(DOMDocument $doc, DOMElement $padre, string $nombre, array $atributos = []): DOMElement
    {
        $nodo = $doc->createElementNS(self::NS, 'cfdi:'.$nombre);
        $padre->appendChild($nodo);
        $this->atributos($nodo, $atributos);

        return $nodo;
    }

    private function atributos(DOMElement $nodo, array $atributos): void
    {
        foreach ($atributos as $nombre => $valor) {
            if ($valor !== null && $valor !== '') {
                $nodo->setAttribute($nombre, (string) $valor);
            }
        }
    }

    private function monto(float $valor): string
    {
        return number_format($valor, 2, '.', '');
    }
}
