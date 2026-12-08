<?php

namespace App\Support\Contable;

use App\Models\ActivoFijo;
use App\Models\Contribuyente;
use App\Models\DocumentoRelacionado;

/**
 * Ajuste del IVA acreditado de inversiones (art. 5-A LIVA). Una inversión de
 * uso mixto se acredita en la proporción de actos gravados del mes en que se
 * paga (art. 5 fr. V inciso d numeral 3). En cada mes siguiente, mientras dure
 * su deducción con la tasa máxima del Título II de la LISR, si la proporción
 * cambia en más de 3% (puntos) contra la del mes del acreditamiento:
 *
 *   IVA de la inversión × tasa máxima ÷ 12 × (proporción de aquel mes − la del mes)
 *
 * positivo se reintegra (más IVA a cargo) y negativo se puede acreditar,
 * actualizado con el INPC del mes entre el del acreditamiento (`config/inpc.php`).
 *
 * Toma los activos fijos ligados a su factura (de ahí el IVA, en proporción al
 * MOI). No aplica en los ejercicios con la proporción fija del art. 5-B, en los
 * meses sin actos (no hay proporción) ni después del mes de la baja.
 */
class AjusteIva5A
{
    public const UMBRAL = 0.03;

    /** @var list<string> */
    public array $avisos = [];

    /** @var array<int, array<int, ?float>> ejercicio => mes => proporción (null: sin proporción ese mes) */
    private array $proporciones = [];

    /** @var array<int, bool> ejercicios con la proporción fija del 5-B */
    private array $fija = [];

    public function __construct(private Contribuyente $c) {}

    /**
     * Ajuste de cada mes del ejercicio.
     *
     * @param  array<int, array<string, float>>|null  $totales  los del ejercicio, si ya se calcularon
     * @return array<int, array{reintegro: float, incremento: float, detalle: list<array>}>
     */
    public function delEjercicio(int $ejercicio, ?array $totales = null): array
    {
        if ($totales !== null) {
            $this->cargar($ejercicio, $totales);
        }
        $meses = array_fill(1, 12, ['reintegro' => 0.0, 'incremento' => 0.0, 'detalle' => []]);
        $sinInpc = [];
        foreach ($this->inversiones() as $inv) {
            [$aE, $aM] = $inv['acreditado'];
            if ($this->esFija($aE)) {
                continue;
            }
            $pa = $this->proporcion($aE, $aM) ?? 1.0;
            for ($k = 1; $k < $inv['meses']; $k++) {
                $n = $aM + $k;
                [$e, $m] = [$aE + intdiv($n - 1, 12), ($n - 1) % 12 + 1];
                if ($e < $ejercicio || ($inv['baja'] && sprintf('%04d-%02d', $e, $m) >= $inv['baja'])) {
                    continue;
                }
                if ($e > $ejercicio) {
                    break;
                }
                $pm = $this->esFija($e) ? null : $this->proporcion($e, $m);
                if ($pm === null || abs($pa - $pm) <= self::UMBRAL) {
                    continue;
                }
                [$factor, $falta] = self::actualizacion($aE, $aM, $e, $m);
                if ($falta) {
                    $sinInpc[$falta] = true;
                }
                $monto = round($inv['iva'] * $inv['tasa'] / 100 / 12 * ($pa - $pm) * $factor, 2);
                $meses[$m][$monto > 0 ? 'reintegro' : 'incremento'] += abs($monto);
                $meses[$m]['detalle'][] = ['activo' => $inv['descripcion'], 'iva' => $inv['iva'], 'tasa' => $inv['tasa'],
                    'acreditado' => sprintf('%02d/%04d', $aM, $aE), 'proporcion_entonces' => $pa, 'proporcion_mes' => $pm, 'factor' => $factor, 'monto' => $monto];
            }
        }
        foreach ($meses as &$x) {
            $x['reintegro'] = round($x['reintegro'], 2);
            $x['incremento'] = round($x['incremento'], 2);
        }
        if ($sinInpc) {
            ksort($sinInpc);
            $this->avisos[] = __('Falta el INPC de :m en config/inpc.php: el ajuste del art. 5-A de esos meses va sin actualizar.', ['m' => implode(', ', array_keys($sinInpc))]);
        }

        return $meses;
    }

    /**
     * Factor de actualización (art. 5-A último párrafo y 17-A CFF): INPC del mes
     * del ajuste entre el del acreditamiento, a diezmilésimos y no menor de 1.
     *
     * @return array{0: float, 1: ?string} [factor, mes sin INPC]
     */
    public static function actualizacion(int $aE, int $aM, int $e, int $m): array
    {
        $inpc = Inpc::todos();
        $de = sprintf('%04d-%02d', $aE, $aM);
        $a = sprintf('%04d-%02d', $e, $m);
        if (empty($inpc[$de]) || empty($inpc[$a])) {
            return [1.0, empty($inpc[$a]) ? $a : $de];
        }

        return [max(1.0, floor($inpc[$a] / $inpc[$de] * 10000) / 10000), null];
    }

    /** Proporción de actos gravados (16, 8 y 0%) del mes; null si no hubo actos. */
    public function proporcion(int $ejercicio, int $mes): ?float
    {
        if (! isset($this->proporciones[$ejercicio])) {
            $this->cargar($ejercicio, (new PapelTrabajo($this->c))->totales($ejercicio));
        }

        return $this->proporciones[$ejercicio][$mes];
    }

    private function cargar(int $ejercicio, array $totales): void
    {
        $this->fija[$ejercicio] = (new PapelTrabajo($this->c))->parametros($ejercicio)['factor_iva'] !== null;
        foreach ($totales as $mes => $t) {
            $gravados = $t['actos16'] + $t['actos8'] + $t['actos0'];
            $total = $gravados + $t['actos_exentos'];
            $this->proporciones[$ejercicio][$mes] = $total > 0.005 ? round(min(1, $gravados / $total), 4) : null;
        }
    }

    private function esFija(int $ejercicio): bool
    {
        if (! isset($this->fija[$ejercicio])) {
            $this->fija[$ejercicio] = (new PapelTrabajo($this->c))->parametros($ejercicio)['factor_iva'] !== null;
        }

        return $this->fija[$ejercicio];
    }

    /**
     * Activos ligados a una factura recibida contabilizada, con su IVA, el mes
     * en que se acreditó (el de la póliza si es PUE, el del primer pago si es
     * PPD) y los meses de su deducción con la tasa máxima.
     *
     * @return list<array{descripcion: string, iva: float, tasa: float, meses: int, acreditado: array{0: int, 1: int}, baja: ?string}>
     */
    private function inversiones(): array
    {
        $activos = ActivoFijo::where('contribuyente_id', $this->c->id)->whereNotNull('cfdi_contable_id')
            ->whereHas('cfdi', fn ($q) => $q->where('estado', 'contabilizado')->where('direccion', 'recibida')->sinCancelar())
            ->with('cfdi.poliza:id,ejercicio,periodo')->get();
        $lista = [];
        foreach ($activos as $a) {
            $f = $a->cfdi;
            if (DestinoIva::propio($f, $this->c) !== null) {
                continue; // sólo para gravados (completo) o sólo para exentos (nada): no hay proporción que ajustar
            }
            $d = $f->impuestos ?? [];
            $tc = (float) $f->tipo_cambio ?: 1.0;
            $base = (($d['base16'] ?? 0) + ($d['base8'] ?? 0) + ($d['base0'] ?? 0) + ($d['exento'] ?? 0) + ($d['no_objeto'] ?? 0)) * $tc;
            $iva = (($d['iva16'] ?? 0) + ($d['iva8'] ?? 0)) * $tc;
            if ($iva <= 0 || $base <= 0) {
                continue;
            }
            if ($f->metodo_pago === 'PPD') {
                $pago = DocumentoRelacionado::where('contribuyente_id', $this->c->id)->where('tipo', 'pago')->where('uuid_documento', strtoupper($f->uuid))->min('fecha');
                if (! $pago) {
                    continue; // sin pagar: todavía no se acredita
                }
                $acreditado = [(int) substr($pago, 0, 4), (int) substr($pago, 5, 2)];
            } else {
                $acreditado = [(int) $f->poliza->ejercicio, min((int) $f->poliza->periodo, 12)];
            }
            $tasa = (float) (Depreciacion::TIPOS[$a->tipo][1] ?? $a->tasa);
            if ($tasa <= 0) {
                continue;
            }
            $lista[] = ['descripcion' => $a->descripcion, 'iva' => round($iva * min(1, (float) $a->moi / $base), 2), 'tasa' => $tasa,
                'meses' => (int) ceil(1200 / $tasa), 'acreditado' => $acreditado, 'baja' => $a->baja_at?->format('Y-m')];
        }

        return $lista;
    }
}
