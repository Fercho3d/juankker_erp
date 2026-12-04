<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\Poliza;
use DOMDocument;
use DOMElement;
use ZipArchive;

/**
 * Contabilidad electrónica del Anexo 24 (versión 1.3): catálogo de cuentas,
 * balanza de comprobación y pólizas del periodo. Sin sello: el portal del SAT
 * firma con la e.firma al enviarlos. Cada XML se entrega en un ZIP con el
 * nombre que pide el SAT: RFC + año + mes + CT/BN/BC/PL.
 */
class ContabilidadElectronica
{
    private const BASE = 'http://www.sat.gob.mx/esquemas/ContabilidadE/1_3/';

    public const SOLICITUDES = ['AF' => 'Acto de fiscalización', 'FC' => 'Fiscalización compulsa',
        'DE' => 'Devolución', 'CO' => 'Compensación'];

    public function __construct(private Contribuyente $contribuyente) {}

    public function catalogo(int $anio, int $mes): string
    {
        [$doc, $raiz] = $this->documento('CatalogoCuentas', 'catalogocuentas', 'Catalogo', $anio, $mes);
        $cuentas = $this->contribuyente->cuentas()->orderBy('codigo')->get();
        $codigos = $cuentas->pluck('codigo', 'id');
        foreach ($cuentas as $c) {
            $this->hijo($raiz, 'Ctas', array_filter([
                'CodAgrup' => $c->codigo_agrupador, 'NumCta' => $c->codigo, 'Desc' => mb_substr($c->nombre, 0, 400),
                'SubCtaDe' => $c->padre_id ? $codigos[$c->padre_id] : null, 'Nivel' => (string) $c->nivel, 'Natur' => $c->naturaleza,
            ], fn ($v) => $v !== null && $v !== ''));
        }

        return $doc->saveXML();
    }

    /** Cuentas sin código agrupador: el catálogo del SAT lo exige en todas. */
    public function sinAgrupador(): array
    {
        return $this->contribuyente->cuentas()->where(fn ($q) => $q->whereNull('codigo_agrupador')->orWhere('codigo_agrupador', ''))
            ->orderBy('codigo')->pluck('codigo')->all();
    }

    /** Mes 13: balanza de cierre. Complementaria (C) con la fecha de la última modificación. */
    public function balanza(int $anio, int $mes, string $tipoEnvio = 'N', ?string $fechaModificacion = null): string
    {
        [$doc, $raiz] = $this->documento('BalanzaComprobacion', 'BCE', 'Balanza', $anio, $mes, array_filter([
            'TipoEnvio' => $tipoEnvio, 'FechaModBal' => $tipoEnvio === 'C' ? $fechaModificacion : null,
        ]));
        foreach (Balanza::del($this->contribuyente, $anio, $mes) as $r) {
            $this->hijo($raiz, 'Ctas', ['NumCta' => $r->cuenta->codigo, 'SaldoIni' => self::importe($r->inicial),
                'Debe' => self::importe($r->cargos), 'Haber' => self::importe($r->abonos), 'SaldoFin' => self::importe($r->final)]);
        }

        return $doc->saveXML();
    }

    /**
     * Pólizas del mes (diciembre lleva también las del cierre). Sólo se envían
     * a petición del SAT: auditoría (AF/FC, con número de orden) o devolución
     * y compensación (DE/CO, con número de trámite).
     */
    public function polizas(int $anio, int $mes, string $solicitud, ?string $numOrden = null, ?string $numTramite = null): string
    {
        [$doc, $raiz] = $this->documento('PolizasPeriodo', 'PLZ', 'Polizas', $anio, $mes, self::solicitud($solicitud, $numOrden, $numTramite));

        $cfdis = $this->contribuyente->cfdis()->whereNotNull('poliza_id')
            ->whereHas('poliza', fn ($q) => $this->delMes($q, $anio, $mes))->get()->keyBy('uuid');

        $this->delMes($this->contribuyente->polizas(), $anio, $mes)->with('movimientos.cuenta')
            ->orderBy('fecha')->orderBy('periodo')->orderBy('tipo')->orderBy('numero')
            ->chunk(200, function ($polizas) use ($raiz, $cfdis) {
                foreach ($polizas as $p) {
                    $nodo = $this->hijo($raiz, 'Poliza', ['NumUnIdenPol' => self::identificador($p),
                        'Fecha' => $p->fecha->format('Y-m-d'), 'Concepto' => self::texto($p->concepto, 300)]);
                    foreach ($p->movimientos as $m) {
                        $t = $this->hijo($nodo, 'Transaccion', ['NumCta' => $m->cuenta->codigo, 'DesCta' => self::texto($m->cuenta->nombre, 100),
                            'Concepto' => self::texto($m->concepto ?: $p->concepto, 200), 'Debe' => self::importe($m->cargo), 'Haber' => self::importe($m->abono)]);
                        if ($m->uuid && ($cfdi = $cfdis[$m->uuid] ?? null)) {
                            $pago = $cfdi->tipo_comprobante === 'P';
                            $this->hijo($t, 'CompNal', array_filter([
                                'UUID_CFDI' => strtoupper($m->uuid), 'RFC' => $m->rfc ?: $cfdi->rfcTercero(),
                                'MontoTotal' => self::importe($pago ? ($cfdi->pago['monto'] ?? 0) : $cfdi->total),
                                'Moneda' => ! $pago && $cfdi->moneda !== 'MXN' ? $cfdi->moneda : null,
                                'TipCamb' => ! $pago && $cfdi->moneda !== 'MXN' ? number_format($cfdi->tipo_cambio, 5, '.', '') : null,
                            ]));
                        }
                    }
                }
            });

        return $doc->saveXML();
    }

    /** Auxiliar de folios (XF): los CFDI que respaldan cada póliza del mes. Mismas solicitudes que las pólizas. */
    public function auxiliarFolios(int $anio, int $mes, string $solicitud, ?string $numOrden = null, ?string $numTramite = null): string
    {
        [$doc, $raiz] = $this->documento('AuxiliarFolios', 'RepAux', 'RepAuxFol', $anio, $mes, self::solicitud($solicitud, $numOrden, $numTramite));
        $polizas = $this->delMes($this->contribuyente->polizas(), $anio, $mes)->whereHas('cfdis')->with('cfdis')
            ->orderBy('fecha')->orderBy('periodo')->orderBy('tipo')->orderBy('numero')->get();
        foreach ($polizas as $p) {
            $nodo = $this->hijo($raiz, 'DetAuxFol', ['NumUnIdenPol' => self::identificador($p), 'Fecha' => $p->fecha->format('Y-m-d')]);
            foreach ($p->cfdis as $cfdi) {
                $pago = $cfdi->tipo_comprobante === 'P';
                $this->hijo($nodo, 'ComprNal', array_filter([
                    'UUID_CFDI' => strtoupper($cfdi->uuid),
                    'MontoTotal' => self::importe($pago ? ($cfdi->pago['monto'] ?? 0) : $cfdi->total),
                    'RFC' => $cfdi->rfcTercero(),
                    'MetPagoAux' => $cfdi->forma_pago ?: null,
                    'Moneda' => ! $pago && $cfdi->moneda !== 'MXN' ? $cfdi->moneda : null,
                    'TipCamb' => ! $pago && $cfdi->moneda !== 'MXN' ? number_format($cfdi->tipo_cambio, 5, '.', '') : null,
                ]));
            }
        }

        return $doc->saveXML();
    }

    /** Auxiliar de cuentas (XC): saldos y cada movimiento del mes de las cuentas que se movieron. */
    public function auxiliarCuentas(int $anio, int $mes, string $solicitud, ?string $numOrden = null, ?string $numTramite = null): string
    {
        [$doc, $raiz] = $this->documento('AuxiliarCtas', 'AuxiliarCtas', 'AuxiliarCtas', $anio, $mes, self::solicitud($solicitud, $numOrden, $numTramite));
        $saldos = Balanza::del($this->contribuyente, $anio, $mes)->keyBy(fn ($r) => $r->cuenta->id);
        $movimientos = \App\Models\PolizaMovimiento::query()
            ->whereHas('poliza', fn ($q) => $this->delMes($q->where('contribuyente_id', $this->contribuyente->id), $anio, $mes)->where('origen', '!=', 'apertura'))
            ->with('poliza', 'cuenta')->get()
            ->sortBy(fn ($m) => [$m->cuenta->codigo, $m->poliza->fecha->format('Ymd'), $m->poliza->tipo, $m->poliza->numero, $m->orden])
            ->groupBy('cuenta_contable_id');
        foreach ($movimientos as $id => $lista) {
            $cuenta = $lista->first()->cuenta;
            $saldo = $saldos[$id] ?? null;
            $nodo = $this->hijo($raiz, 'Cuenta', ['NumCta' => $cuenta->codigo, 'DesCta' => self::texto($cuenta->nombre, 100),
                'SaldoIni' => self::importe($saldo?->inicial), 'SaldoFin' => self::importe($saldo?->final)]);
            foreach ($lista as $m) {
                $this->hijo($nodo, 'DetalleAux', ['Fecha' => $m->poliza->fecha->format('Y-m-d'), 'NumUnIdenPol' => self::identificador($m->poliza),
                    'Concepto' => self::texto($m->concepto ?: $m->poliza->concepto, 200), 'Debe' => self::importe($m->cargo), 'Haber' => self::importe($m->abono)]);
            }
        }

        return $doc->saveXML();
    }

    private static function solicitud(string $solicitud, ?string $numOrden, ?string $numTramite): array
    {
        return array_filter([
            'TipoSolicitud' => $solicitud,
            'NumOrden' => in_array($solicitud, ['AF', 'FC'], true) ? $numOrden : null,
            'NumTramite' => in_array($solicitud, ['DE', 'CO'], true) ? $numTramite : null,
        ]);
    }

    /** Nombre que pide el SAT, sin extensión. Tipo: CT, BN, BC, PL, XF o XC. */
    public function nombre(int $anio, int $mes, string $tipo): string
    {
        return $this->contribuyente->rfc.$anio.sprintf('%02d', $mes).$tipo;
    }

    /**
     * Valida contra el XSD oficial 1.3 del SAT (copia local en
     * resources/data/xsd/ContabilidadE_1_3, sin pedir nada a internet).
     *
     * @return array<int, string> errores; vacío si es válido
     */
    public static function validar(string $xml): array
    {
        $doc = new DOMDocument;
        $previo = libxml_use_internal_errors(true);
        try {
            if (! $doc->loadXML($xml, LIBXML_NONET)) {
                return [__('El XML no está bien formado.')];
            }
            $esquema = substr((string) $doc->documentElement->namespaceURI, strlen(self::BASE));
            $xsd = resource_path("data/xsd/ContabilidadE_1_3/{$esquema}_1_3.xsd");
            if (! preg_match('/^[A-Za-z]+$/', $esquema) || ! is_file($xsd)) {
                return [__('No hay esquema del SAT para :e.', ['e' => $esquema ?: '?'])];
            }
            libxml_clear_errors();
            $doc->schemaValidate($xsd, LIBXML_NONET);

            return array_values(array_unique(array_map(fn ($e) => trim($e->message), libxml_get_errors())));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previo);
        }
    }

    /** ZIP con el XML adentro, mismo nombre. */
    public static function zip(string $nombre, string $xml): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'ce');
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::OVERWRITE);
        $zip->addFromString($nombre.'.xml', $xml);
        $zip->close();
        $contenido = file_get_contents($ruta);
        @unlink($ruta);

        return $contenido;
    }

    public static function identificador(Poliza $p): string
    {
        return $p->tipo.'-'.$p->numero.($p->periodo == Cierre::PERIODO ? '-'.Cierre::PERIODO : '');
    }

    private function delMes($q, int $anio, int $mes)
    {
        return $q->where('ejercicio', $anio)->where(fn ($q) => $q->where('periodo', $mes)
            ->when($mes === 12, fn ($q) => $q->orWhere('periodo', Cierre::PERIODO)));
    }

    /** @return array{0: DOMDocument, 1: DOMElement} */
    private function documento(string $esquema, string $prefijo, string $raiz, int $anio, int $mes, array $extra = []): array
    {
        $ns = self::BASE.$esquema;
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $nodo = $doc->createElementNS($ns, "$prefijo:$raiz");
        $doc->appendChild($nodo);
        $nodo->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $nodo->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation', "$ns $ns/{$esquema}_1_3.xsd");
        foreach (['Version' => '1.3', 'RFC' => $this->contribuyente->rfc, 'Mes' => sprintf('%02d', $mes), 'Anio' => (string) $anio] + $extra as $k => $v) {
            $nodo->setAttribute($k, $v);
        }

        return [$doc, $nodo];
    }

    private function hijo(DOMElement $padre, string $nombre, array $atributos): DOMElement
    {
        $nodo = $padre->ownerDocument->createElementNS($padre->namespaceURI, $padre->prefix.':'.$nombre);
        foreach ($atributos as $k => $v) {
            $nodo->setAttribute($k, (string) $v);
        }
        $padre->appendChild($nodo);

        return $nodo;
    }

    public static function importe(float|string|null $n): string
    {
        return number_format(round((float) $n, 2) + 0.0, 2, '.', ''); // sin "-0.00"
    }

    /** Texto para un atributo con largo máximo; nunca vacío. */
    private static function texto(?string $t, int $max): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', (string) $t));

        return mb_substr($t !== '' ? $t : '-', 0, $max);
    }
}
