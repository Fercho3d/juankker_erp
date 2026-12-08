<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\Revaluacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Revaluación de clientes y proveedores en moneda extranjera al cierre del mes
 * (NIF B-15): el saldo de cada factura PPD (de la `Cartera`) al tipo de cambio
 * de cierre contra el de la factura. La diferencia va a utilidad (702.01) o
 * pérdida cambiaria (701.01) en una póliza de diario del último día del mes,
 * y se revierte el día 1 del siguiente: así cada mes se calcula desde el tipo
 * de cambio de la factura y el pago (que salda al de la factura) no se cruza.
 * Los bancos en otra moneda (`BancosDivisas`) también: su saldo en divisas al
 * tipo de cambio de cierre contra su saldo en pesos en libros.
 */
class RevaluacionCambiaria
{
    use ArmaPolizas;

    public const ORIGEN = 'revaluar';

    private Catalogo $catalogo;

    public function __construct(private Contribuyente $c)
    {
        $this->catalogo = new Catalogo($c);
    }

    public static function corte(int $ejercicio, int $periodo): Carbon
    {
        return Carbon::create($ejercicio, min($periodo, 12), 1)->endOfMonth()->startOfDay();
    }

    /**
     * Saldos en otra moneda al cierre, por cliente o proveedor y moneda. La
     * diferencia va en términos de cargo: positiva es utilidad.
     *
     * @param  array<string, float>  $tipos  moneda => tipo de cambio de cierre
     * @return array{renglones: list<array>, monedas: list<string>, sin_tipo: list<string>, utilidad: float, perdida: float, avisos: list<string>}
     */
    public function calcular(int $ejercicio, int $periodo, array $tipos): array
    {
        $cartera = new Cartera($this->c);
        $renglones = [];
        $monedas = $sinTipo = $avisos = [];
        foreach (['clientes' => 1, 'proveedores' => -1] as $lado => $signo) {
            foreach ($cartera->al($lado, $ejercicio, $periodo)['terceros'] as $t) {
                foreach ($t['documentos'] as $d) {
                    $f = $d['cfdi'];
                    $moneda = (string) $f->moneda;
                    if (in_array($moneda, ['MXN', 'XXX', ''], true)) {
                        continue;
                    }
                    $monedas[$moneda] = true;
                    if ((float) $f->tipo_cambio <= 0) {
                        $avisos[] = __('La factura :u viene en :m sin tipo de cambio: no se revalúa.', ['u' => substr($f->uuid, 0, 8), 'm' => $moneda]);

                        continue;
                    }
                    $tc = (float) ($tipos[$moneda] ?? 0);
                    if ($tc <= 0) {
                        $sinTipo[$moneda] = true;

                        continue;
                    }
                    $r = &$renglones[$lado.'|'.$t['rfc'].'|'.$moneda];
                    $r ??= ['lado' => $lado, 'rfc' => $t['rfc'], 'nombre' => $t['nombre'], 'moneda' => $moneda, 'facturas' => 0, 'saldo' => 0.0, 'historico' => 0.0, 'revaluado' => 0.0];
                    $r['facturas']++;
                    $r['saldo'] += $d['saldo'];
                    $r['historico'] += $d['saldo'] * (float) $f->tipo_cambio;
                    $r['revaluado'] += $d['saldo'] * $tc;
                    $r['diferencia'] = round($signo * ($r['revaluado'] - $r['historico']), 2);
                    unset($r);
                }
            }
            array_push($avisos, ...$cartera->avisos);
        }
        $this->bancos($ejercicio, $periodo, $tipos, $renglones, $monedas, $sinTipo, $avisos);
        $renglones = array_values(array_map(fn ($r) => array_merge($r, ['saldo' => round($r['saldo'], 2), 'historico' => round($r['historico'], 2),
            'revaluado' => round($r['revaluado'], 2)]), $renglones));
        $difs = array_column($renglones, 'diferencia');

        return ['renglones' => $renglones, 'monedas' => array_keys($monedas), 'sin_tipo' => array_keys($sinTipo), 'avisos' => array_values(array_unique($avisos)),
            'utilidad' => round(array_sum(array_filter($difs, fn ($v) => $v > 0)), 2), 'perdida' => round(-array_sum(array_filter($difs, fn ($v) => $v < 0)), 2)];
    }

    /** Cuentas de banco en divisas: saldo en divisas al cierre contra su saldo en pesos (sin la revaluación que se va a rehacer). */
    private function bancos(int $ejercicio, int $periodo, array $tipos, array &$renglones, array &$monedas, array &$sinTipo, array &$avisos): void
    {
        $bd = new BancosDivisas($this->c);
        $previa = $this->guardada($ejercicio, $periodo)?->poliza_id;
        foreach ($bd->cuentas() as $cuenta) {
            $s = $bd->saldos($cuenta, $ejercicio, min($periodo, 12), $previa);
            if ($s['sin_divisas']) {
                $avisos[] = __('La cuenta :c tiene :n movimientos sin su importe en :m: captúralos en Bancos para que el saldo en divisas sea el real.', ['c' => $cuenta->codigo, 'n' => $s['sin_divisas'], 'm' => $cuenta->moneda]);
            }
            if ($s['divisas'] == 0 && $s['pesos'] == 0) {
                continue;
            }
            $monedas[$cuenta->moneda] = true;
            $tc = (float) ($tipos[$cuenta->moneda] ?? 0);
            if ($tc <= 0) {
                $sinTipo[$cuenta->moneda] = true;

                continue;
            }
            $revaluado = round($s['divisas'] * $tc, 2);
            $renglones['bancos|'.$cuenta->id] = ['lado' => 'bancos', 'cuenta_id' => $cuenta->id, 'rfc' => $cuenta->codigo, 'nombre' => $cuenta->nombre,
                'moneda' => $cuenta->moneda, 'facturas' => 0, 'saldo' => $s['divisas'], 'historico' => $s['pesos'], 'revaluado' => $revaluado,
                'diferencia' => round($revaluado - $s['pesos'], 2)];
        }
    }

    /** Tipos de cambio para la pantalla: los que se usaron, o el del DOF al cierre. */
    public function sugeridos(int $ejercicio, int $periodo, array $monedas): array
    {
        $guardados = $this->guardada($ejercicio, $periodo)?->tipos ?? [];

        return collect($monedas)->mapWithKeys(fn ($m) => [$m => $guardados[$m] ?? TipoCambio::dof($m, self::corte($ejercicio, $periodo))])->all();
    }

    public function guardada(int $ejercicio, int $periodo): ?Revaluacion
    {
        return Revaluacion::where('contribuyente_id', $this->c->id)->where('ejercicio', $ejercicio)->where('periodo', min($periodo, 12))->first();
    }

    /** Rehace la póliza del mes y su reversa del día 1 siguiente. */
    public function registrar(int $ejercicio, int $periodo, array $tipos): Revaluacion
    {
        $periodo = min($periodo, 12);
        $r = $this->calcular($ejercicio, $periodo, $tipos);
        if ($r['sin_tipo']) {
            throw ValidationException::withMessages(['tc' => __('Falta el tipo de cambio de :m.', ['m' => implode(', ', $r['sin_tipo'])])]);
        }
        $corte = self::corte($ejercicio, $periodo);

        return DB::transaction(function () use ($r, $ejercicio, $periodo, $tipos, $corte) {
            $this->borrar($ejercicio, $periodo);
            $porCuenta = [];
            foreach ($r['renglones'] as $x) {
                if ($x['diferencia'] == 0) {
                    continue;
                }
                $cuenta = $x['lado'] === 'bancos' ? $this->c->cuentas()->findOrFail($x['cuenta_id']) : $this->catalogo->tercero($x['lado'], $x['rfc'], $x['nombre'])
                    ?? throw ValidationException::withMessages(['tc' => __('Falta en el catálogo la cuenta de ":r".', ['r' => __(Catalogo::ROLES[$x['lado']])])]);
                $porCuenta[$cuenta->id] = [$cuenta, ($porCuenta[$cuenta->id][1] ?? 0) + $x['diferencia']];
            }
            $lineas = [];
            foreach ($porCuenta as [$cuenta, $d]) {
                if (round($d, 2) != 0) {
                    $lineas[] = [$cuenta, max(round($d, 2), 0), max(round(-$d, 2), 0)];
                }
            }
            foreach ([[false, 0, $r['utilidad']], [true, $r['perdida'], 0]] as [$perdida, $cargo, $abono]) {
                if ($cargo || $abono) {
                    $lineas[] = [$this->catalogo->cambiaria($perdida) ?? throw ValidationException::withMessages(['tc' => __('La cuenta del código agrupador :a tiene movimientos y no admite subcuentas: crea una subcuenta con ese código.', ['a' => $perdida ? '701.01' : '702.01'])]), $cargo, $abono];
                }
            }
            $usados = array_intersect_key($tipos, array_flip($r['monedas']));
            $texto = collect($usados)->map(fn ($v, $m) => $m.' '.rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.'))->implode(', ');
            $poliza = $reversa = null;
            if ($lineas) {
                $poliza = $this->nuevaPoliza(self::ORIGEN, 'D', $corte, __('Revaluación de moneda extranjera al :f (:t)', ['f' => $corte->format('d/m/Y'), 't' => $texto]), $lineas);
                $reversa = $this->nuevaPoliza(self::ORIGEN, 'D', $corte->copy()->addDay(), __('Reversa de la revaluación al :f', ['f' => $corte->format('d/m/Y')]),
                    array_map(fn ($l) => [$l[0], $l[2], $l[1]], $lineas));
            }

            return Revaluacion::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'ejercicio' => $ejercicio,
                'periodo' => $periodo, 'tipos' => array_map('floatval', $usados), 'utilidad' => $r['utilidad'], 'perdida' => $r['perdida'],
                'poliza_id' => $poliza?->id, 'reversa_id' => $reversa?->id]);
        });
    }

    public function borrar(int $ejercicio, int $periodo): bool
    {
        $previa = $this->guardada($ejercicio, $periodo);
        if (! $previa) {
            return false;
        }
        $previa->poliza?->delete();
        $previa->reversa?->delete();
        $previa->delete();

        return true;
    }
}
