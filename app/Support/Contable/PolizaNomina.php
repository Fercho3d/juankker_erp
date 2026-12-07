<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\Poliza;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Throwable;

/**
 * Póliza de nómina desde los recibos (CFDI tipo N, complemento Nómina 1.2) que
 * emitió el contribuyente como patrón. Una póliza de egresos por periodo de
 * pago (fecha de pago, del, al, ordinaria o extraordinaria); cada recibo suma
 * sus movimientos con su UUID:
 *
 * - Cargo a la cuenta de gasto de cada percepción (601.xx según su tipo).
 * - Cargo del subsidio para el empleo (113.06) y del ISR reintegrado (216.01).
 * - Abono de cada deducción: ISR (216.01, o 216.02 en asimilados), IMSS del
 *   trabajador (216.11), crédito INFONAVIT (211.03) y lo demás a acreedores (205.06).
 * - Abono a bancos por el neto pagado.
 *
 * Las cuentas se buscan por código agrupador y, si el catálogo no tiene una, se
 * abre con el nombre oficial. Las cuotas patronales (IMSS, SAR, INFONAVIT) y el
 * impuesto sobre nóminas no vienen en el CFDI: van en otra póliza.
 */
class PolizaNomina
{
    public const ORIGEN = 'nomina';

    /** Fracción deducible de las percepciones exentas (art. 28 fr. XXX LISR: no se deduce el 53%). */
    public const EXENTO_DEDUCIBLE = 0.47;

    /** Cuenta del gasto por TipoPercepcion (c_TipoPercepcion); lo demás a 601.25. */
    private const PERCEPCIONES = [
        '001' => '601.01', '002' => '601.12', '003' => '601.21', '005' => '601.19', '010' => '601.05', '019' => '601.03',
        '020' => '601.08', '021' => '601.07', '022' => '601.11', '023' => '601.13', '025' => '601.13', '028' => '601.02',
        '029' => '601.15', '039' => '601.24', '044' => '601.24', '046' => '601.01', '049' => '601.04',
    ];

    /** Cuenta del abono por TipoDeduccion (c_TipoDeduccion); lo demás a 205.06. */
    private const DEDUCCIONES = ['001' => '216.11', '002' => '216.01', '010' => '211.03'];

    /** TipoRegimen de asimilados a salarios: su ISR va en 216.02. */
    private const ASIMILADOS = ['05', '06', '07', '08', '09', '10', '11'];

    private Catalogo $catalogo;

    /** Percepción de la participación de los trabajadores en las utilidades. */
    public const PTU = '003';

    public function __construct(private Contribuyente $c)
    {
        $this->catalogo = new Catalogo($c);
    }

    /** Datos del complemento de nómina, o null si el XML no lo trae. */
    public static function leer(string $xml): ?array
    {
        try {
            $x = new SimpleXMLElement($xml);
        } catch (Throwable) {
            return null;
        }
        $n = ($x->xpath('//*[local-name()="Complemento"]/*[local-name()="Nomina"]') ?: [null])[0];
        if (! $n) {
            return null;
        }
        $hijos = fn (string $ruta) => $n->xpath($ruta) ?: [];
        $percepciones = array_map(fn ($p) => ['tipo' => (string) $p['TipoPercepcion'], 'importe' => round((float) $p['ImporteGravado'] + (float) $p['ImporteExento'], 2),
            'gravado' => (float) $p['ImporteGravado'], 'exento' => (float) $p['ImporteExento']], $hijos('./*[local-name()="Percepciones"]/*[local-name()="Percepcion"]'));
        $deducciones = array_map(fn ($d) => ['tipo' => (string) $d['TipoDeduccion'], 'importe' => (float) $d['Importe']],
            $hijos('./*[local-name()="Deducciones"]/*[local-name()="Deduccion"]'));
        $otros = array_map(fn ($o) => ['tipo' => (string) $o['TipoOtroPago'], 'importe' => (float) $o['Importe']],
            $hijos('./*[local-name()="OtrosPagos"]/*[local-name()="OtroPago"]'));
        $receptor = ($hijos('./*[local-name()="Receptor"]') ?: [null])[0];
        $suma = fn (array $filas, string $tipo) => round(array_sum(array_column(array_filter($filas, fn ($f) => $f['tipo'] === $tipo), 'importe')), 2);

        return [
            'fecha_pago' => substr((string) $n['FechaPago'], 0, 10), 'del' => substr((string) $n['FechaInicialPago'], 0, 10),
            'al' => substr((string) $n['FechaFinalPago'], 0, 10), 'tipo' => (string) $n['TipoNomina'] ?: 'O',
            'regimen' => (string) ($receptor['TipoRegimen'] ?? ''), 'contrato' => (string) ($receptor['TipoContrato'] ?? ''),
            'dias' => (float) $n['NumDiasPagados'],
            'sueldo' => round(array_sum(array_column(array_filter($percepciones, fn ($p) => $p['tipo'] === '001'), 'importe')), 2),
            'ptu_gravado' => round(array_sum(array_column(array_filter($percepciones, fn ($p) => $p['tipo'] === self::PTU), 'gravado')), 2),
            'ptu_exento' => round(array_sum(array_column(array_filter($percepciones, fn ($p) => $p['tipo'] === self::PTU), 'exento')), 2),
            'percepciones' => $percepciones, 'deducciones' => $deducciones, 'otros' => $otros,
            'gravado' => round(array_sum(array_column($percepciones, 'gravado')), 2), 'exento' => round(array_sum(array_column($percepciones, 'exento')), 2),
            'isr' => $suma($deducciones, '002'), 'subsidio' => $suma($otros, '002'),
            'neto' => round(array_sum(array_column($percepciones, 'importe')) + array_sum(array_column($otros, 'importe')) - array_sum(array_column($deducciones, 'importe')), 2),
        ];
    }

    /** Lo que el papel de trabajo y la PTU leen del recibo, guardado en `impuestos.nomina`. */
    private const RESUMEN = ['gravado', 'exento', 'isr', 'subsidio', 'regimen', 'contrato', 'dias', 'sueldo', 'ptu_gravado', 'ptu_exento'];

    private static function guardarResumen(CfdiContable $cfdi, array $n): void
    {
        $cfdi->update(['impuestos' => array_merge($cfdi->impuestos ?? [], ['nomina' => array_intersect_key($n, array_flip(self::RESUMEN))])]);
    }

    /**
     * Resumen del recibo; los que se contabilizaron antes de guardar días, sueldo
     * y PTU se vuelven a leer del XML una vez.
     */
    public static function resumen(CfdiContable $cfdi): ?array
    {
        $n = $cfdi->impuestos['nomina'] ?? null;
        if ($n && ! array_key_exists('ptu_gravado', $n)) {
            $disco = Storage::disk('local');
            $leido = $cfdi->xml_path && $disco->exists($cfdi->xml_path) ? self::leer($disco->get($cfdi->xml_path)) : null;
            if ($leido) {
                self::guardarResumen($cfdi, $leido);
                $n = $cfdi->impuestos['nomina'];
            }
        }

        return $n;
    }

    /** Suma el recibo a la póliza de su periodo de pago, o lo deja pendiente con el motivo. */
    public function contabilizar(CfdiContable $cfdi): ?Poliza
    {
        $disco = Storage::disk('local');
        $n = $cfdi->xml_path && $disco->exists($cfdi->xml_path) ? self::leer($disco->get($cfdi->xml_path)) : null;
        if (! $n || ! $n['fecha_pago']) {
            return $this->pendiente($cfdi, __('No se pudo leer el complemento de nómina.'));
        }
        self::guardarResumen($cfdi, $n);

        $lineas = $this->lineas($cfdi, $n);
        if (is_string($lineas)) {
            return $this->pendiente($cfdi, $lineas);
        }

        return DB::transaction(fn () => $this->guardar($cfdi, $n, $lineas));
    }

    /** @return list<array{0: CuentaContable, 1: float, 2: float}>|string */
    private function lineas(CfdiContable $cfdi, array $n): array|string
    {
        if (abs($n['neto'] - (float) $cfdi->total) > 0.05) {
            return __('Las percepciones menos las deducciones no dan el total del recibo: regístralo a mano.');
        }
        $bancos = $this->catalogo->rol('bancos');
        if (! $bancos) {
            return __('Falta en el catálogo la cuenta de ":r".', ['r' => __(Catalogo::ROLES['bancos'])]);
        }
        $isr = in_array($n['regimen'], self::ASIMILADOS, true) ? '216.02' : '216.01';
        $porCuenta = [];
        $suma = function (string $agrupador, float $cargo, float $abono) use (&$porCuenta) {
            $porCuenta[$agrupador] ??= [0.0, 0.0];
            $porCuenta[$agrupador][0] += $cargo;
            $porCuenta[$agrupador][1] += $abono;
        };
        foreach ($n['percepciones'] as $p) {
            $suma(self::PERCEPCIONES[$p['tipo']] ?? '601.25', $p['importe'], 0);
        }
        foreach ($n['otros'] as $o) {
            $suma(match ($o['tipo']) {
                '002' => '113.06', '001' => $isr, default => '601.25'
            }, $o['importe'], 0);
        }
        foreach ($n['deducciones'] as $d) {
            $suma($d['tipo'] === '002' ? $isr : (self::DEDUCCIONES[$d['tipo']] ?? '205.06'), 0, $d['importe']);
        }

        $lineas = [];
        foreach ($porCuenta as $agrupador => [$cargo, $abono]) {
            $cuenta = $this->catalogo->porAgrupador($agrupador);
            if (! $cuenta) {
                return __('La cuenta del código agrupador :a tiene movimientos y no admite subcuentas: crea una subcuenta con ese código.', ['a' => $agrupador]);
            }
            $lineas[] = [$cuenta, round($cargo, 2), round($abono, 2)];
        }
        $lineas[] = [$bancos, 0.0, round((float) $cfdi->total, 2)];

        return array_values(array_filter($lineas, fn ($l) => $l[1] != 0 || $l[2] != 0));
    }

    private function guardar(CfdiContable $cfdi, array $n, array $lineas): Poliza
    {
        $fecha = Carbon::parse($n['fecha_pago']);
        $concepto = mb_substr(__('Nómina del :del al :al', ['del' => Carbon::parse($n['del'])->format('d/m/Y'), 'al' => Carbon::parse($n['al'])->format('d/m/Y')])
            .($n['tipo'] === 'E' ? ' '.__('(extraordinaria)') : ''), 0, 300);
        $clave = ['contribuyente_id' => $this->c->id, 'origen' => self::ORIGEN, 'fecha' => $fecha->toDateString(), 'concepto' => $concepto];

        $poliza = Poliza::where($clave)->lockForUpdate()->first();
        if (! $poliza) {
            Poliza::where(['contribuyente_id' => $this->c->id, 'ejercicio' => $fecha->year, 'periodo' => $fecha->month, 'tipo' => 'E'])->lockForUpdate()->get(['id']);
            $poliza = Poliza::create($clave + ['organization_id' => $this->c->organization_id, 'tipo' => 'E', 'ejercicio' => $fecha->year, 'periodo' => $fecha->month,
                'numero' => Poliza::siguienteNumero($this->c->id, $fecha->year, $fecha->month, 'E')]);
        }
        $orden = (int) $poliza->movimientos()->max('orden');
        $texto = mb_substr(__('Nómina de :nombre', ['nombre' => $cfdi->nombreTercero()]), 0, 300);
        foreach ($lineas as [$cuenta, $cargo, $abono]) {
            $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => ++$orden, 'concepto' => $texto,
                'cargo' => $cargo, 'abono' => $abono, 'uuid' => $cfdi->uuid, 'rfc' => $cfdi->rfcTercero()]);
        }
        $cfdi->update(['estado' => 'contabilizado', 'motivo' => null, 'poliza_id' => $poliza->id]);

        return $poliza;
    }

    private function pendiente(CfdiContable $cfdi, string $motivo): null
    {
        $cfdi->update(['estado' => 'pendiente', 'motivo' => $motivo]);

        return null;
    }
}
