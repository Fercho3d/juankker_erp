<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\Poliza;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saldos con los que arranca la contabilidad de un contribuyente en el ERP: una
 * póliza de diario de apertura (origen `apertura`) el primer día del mes de
 * inicio. La balanza la cuenta como saldo inicial, no como movimiento del mes.
 *
 * Se capturan o se pegan desde la balanza del sistema anterior, una cuenta por
 * renglón. Según cuántas cifras trae cada renglón:
 *   1 cifra   saldo (positivo = del lado de la naturaleza de la cuenta)
 *   2 cifras  saldo deudor y saldo acreedor
 *   4 cifras  saldo inicial, cargos, abonos, saldo final: se toma el final
 *   6 cifras  inicial deudor/acreedor, cargos, abonos, final deudor/acreedor: se toma el final
 * Las cuentas de mayor se saltan (sus saldos salen de las subcuentas).
 * Saldo de clientes y proveedores: por subcuenta de cada tercero.
 */
class SaldosIniciales
{
    public function __construct(private Contribuyente $contribuyente) {}

    public function poliza(): ?Poliza
    {
        return $this->contribuyente->polizas()->where('origen', 'apertura')->with('movimientos.cuenta')->first();
    }

    /**
     * @return array{lineas: array<int, array{0: \App\Models\CuentaContable, 1: float, 2: float}>, errores: array<int, string>, mayores: int}
     */
    public function leer(string $texto): array
    {
        $cuentas = $this->contribuyente->cuentas()->get()->keyBy('codigo');
        $tieneHijas = $cuentas->whereNotNull('padre_id')->pluck('padre_id')->flip()->map(fn () => true)->all();
        $lineas = $errores = [];
        $mayores = 0;

        foreach (preg_split('/\r\n|\r|\n/', trim($texto)) as $i => $renglon) {
            if (trim($renglon) === '') {
                continue;
            }
            $sep = str_contains($renglon, "\t") ? "\t" : (substr_count($renglon, ';') > 0 ? ';' : ',');
            $campos = array_map('trim', str_getcsv($renglon, $sep));
            $codigo = array_shift($campos);
            $cifras = array_values(array_filter(array_map([self::class, 'cifra'], $campos), fn ($v) => $v !== null));

            if (! $cifras && $i === 0) {
                continue; // encabezados
            }
            $cuenta = $cuentas[$codigo] ?? null;
            if (! $cuenta) {
                $errores[] = __('Renglón :n: la cuenta :c no está en el catálogo.', ['n' => $i + 1, 'c' => $codigo]);

                continue;
            }
            if (! $cuenta->afectable) {
                // Con subcuentas, su saldo sale de ellas; sin subcuentas (clientes y
                // proveedores de la plantilla) hay que darlo por tercero.
                if ($tieneHijas[$cuenta->id] ?? false) {
                    $mayores++;
                } elseif (array_filter($cifras)) {
                    $errores[] = __('Renglón :n: :c es de mayor y no tiene subcuentas; agrégalas en el catálogo y captura el saldo de cada una.', ['n' => $i + 1, 'c' => $codigo]);
                }

                continue;
            }

            [$deudor, $acreedor] = match (count($cifras)) {
                1, 4 => self::porNaturaleza(end($cifras), $cuenta->naturaleza),
                2 => $cifras,
                6 => [$cifras[4], $cifras[5]],
                default => [null, null],
            };
            if ($deudor === null) {
                $errores[] = __('Renglón :n: no sé qué cifras tomar (trae :k).', ['n' => $i + 1, 'k' => count($cifras)]);

                continue;
            }
            // El neto, del lado que toca
            $neto = round($deudor - $acreedor, 2);
            if ($neto != 0) {
                $lineas[$cuenta->id] = [$cuenta, max($neto, 0), max(-$neto, 0)];
            }
        }

        return ['lineas' => array_values($lineas), 'errores' => $errores, 'mayores' => $mayores];
    }

    /** Guarda la apertura (reemplaza la anterior). El mes es el primero que se lleva en el ERP. */
    public function guardar(string $texto, int $ejercicio, int $periodo): Poliza
    {
        $leido = $this->leer($texto);
        if ($leido['errores']) {
            throw ValidationException::withMessages(['saldos' => array_slice($leido['errores'], 0, 8)]);
        }
        if (! $leido['lineas']) {
            throw ValidationException::withMessages(['saldos' => __('No encontré saldos distintos de cero.')]);
        }
        $cargos = round(array_sum(array_column($leido['lineas'], 1)), 2);
        $abonos = round(array_sum(array_column($leido['lineas'], 2)), 2);
        if ($cargos !== $abonos) {
            throw ValidationException::withMessages(['saldos' => __('Los saldos no cuadran: deudores :d, acreedores :a (diferencia :x).', [
                'd' => number_format($cargos, 2), 'a' => number_format($abonos, 2), 'x' => number_format($cargos - $abonos, 2)])]);
        }

        $inicio = sprintf('%04d-%02d-01', $ejercicio, $periodo);
        $antes = $this->contribuyente->polizas()->where('origen', '!=', 'apertura')->where('fecha', '<', $inicio)->count();
        if ($antes) {
            throw ValidationException::withMessages(['saldos' => __('Hay :n pólizas antes de ese mes: la apertura tiene que ser el primer mes que llevas aquí.', ['n' => $antes])]);
        }

        return DB::transaction(function () use ($leido, $ejercicio, $periodo, $inicio) {
            $this->contribuyente->polizas()->where('origen', 'apertura')->get()->each->delete();
            $poliza = Poliza::create([
                'organization_id' => $this->contribuyente->organization_id, 'contribuyente_id' => $this->contribuyente->id,
                'tipo' => 'D', 'numero' => Poliza::siguienteNumero($this->contribuyente->id, $ejercicio, $periodo, 'D'),
                'fecha' => $inicio, 'ejercicio' => $ejercicio, 'periodo' => $periodo, 'origen' => 'apertura',
                'concepto' => __('Saldos iniciales al :f', ['f' => date('d/m/Y', strtotime($inicio.' -1 day'))]),
            ]);
            foreach ($leido['lineas'] as $i => [$cuenta, $cargo, $abono]) {
                $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => $i + 1,
                    'concepto' => $poliza->concepto, 'cargo' => $cargo, 'abono' => $abono]);
            }

            return $poliza;
        });
    }

    /** "1,234.56", "$1234.56", "(500.00)" o "1234,56" como número; lo que no es cifra, null. */
    public static function cifra(string $valor): ?float
    {
        $v = str_replace(['$', ' ', "\u{A0}"], '', $valor);
        $negativo = preg_match('/^\((.*)\)$/', $v, $m) === 1;
        $v = $negativo ? $m[1] : $v;
        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d{1,2}$|^-?\d+,\d{1,2}$/', $v)) {
            $v = str_replace(['.', ','], ['', '.'], $v); // coma decimal
        } else {
            $v = str_replace(',', '', $v);
        }
        if (! is_numeric($v)) {
            return null;
        }

        return $negativo ? -(float) $v : (float) $v;
    }

    /** @return array{0: float, 1: float} */
    private static function porNaturaleza(float $saldo, string $naturaleza): array
    {
        return $naturaleza === 'A' ? [0.0, $saldo] : [$saldo, 0.0];
    }
}
