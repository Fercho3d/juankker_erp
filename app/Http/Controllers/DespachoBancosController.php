<?php

namespace App\Http\Controllers;

use App\Models\Contribuyente;
use App\Models\MovimientoBancario;
use App\Models\PolizaMovimiento;
use App\Support\Contable\BancosDivisas;
use App\Support\Contable\ConciliacionBancaria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Conciliación bancaria de cada contribuyente del despacho (pestaña Bancos). */
class DespachoBancosController extends Controller
{
    /** Datos de la pestaña: cuenta elegida, renglones del mes con sugerencias y la conciliación. */
    public static function datos(Request $request, Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $cb = new ConciliacionBancaria($c);
        $cuentas = $cb->cuentas();
        $cuenta = $cuentas->firstWhere('id', (int) $request->input('cuenta')) ?? $cuentas->first();
        if (! $cuenta) {
            return ['cuentasBanco' => $cuentas, 'cuentaBanco' => null];
        }
        $mes = min($periodo, 12);
        $renglones = MovimientoBancario::where('contribuyente_id', $c->id)->where('cuenta_contable_id', $cuenta->id)
            ->whereYear('fecha', $ejercicio)->whereMonth('fecha', $mes)->with('movimientos.poliza')
            ->orderBy('fecha')->orderBy('id')->get();

        // Para ligar a mano: lo libre de la cuenta alrededor del mes, del mismo sentido que cada renglón
        $libres = $renglones->whereNull('conciliacion')->isEmpty() ? collect() : $cb->libres($cuenta)
            ->whereBetween('p.fecha', [$renglones->min('fecha')->copy()->subDays(ConciliacionBancaria::DIAS_SUGERENCIAS), $renglones->max('fecha')->copy()->addDays(ConciliacionBancaria::DIAS_SUGERENCIAS)])
            ->orderBy('p.fecha')->limit(500)->get();

        // Cuenta en divisas: lo que falta de importe en divisas y el tipo de cambio guardado de cada día del mes (sin ir al DOF)
        $divisas = BancosDivisas::enDivisas($cuenta);
        $tiposDelDia = [];
        if ($divisas && $renglones->isNotEmpty()) {
            $tipos = DB::table('tipos_cambio')->where('moneda', $cuenta->moneda)
                ->whereBetween('fecha', [$renglones->min('fecha')->copy()->subDays(10)->toDateString(), $renglones->max('fecha')->toDateString()])
                ->orderBy('fecha')->pluck('valor', 'fecha');
            foreach ($renglones as $r) {
                $tiposDelDia[$r->fecha->toDateString()] = $tipos->filter(fn ($v, $f) => $f <= $r->fecha->toDateString())->last();
            }
        }

        return [
            'sinDivisas' => $divisas ? (new BancosDivisas($c))->sinDivisas($cuenta)->limit(100)->get() : collect(), 'tiposDelDia' => $tiposDelDia,
            'cuentasBanco' => $cuentas, 'cuentaBanco' => $cuenta, 'renglones' => $renglones, 'libres' => $libres,
            'conciliacion' => $cb->reporte($cuenta, $ejercicio, $mes),
            'contras' => $c->cuentas()->where('afectable', true)->whereNull('rfc_tercero')->where('id', '!=', $cuenta->id)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ];
    }

    public function importar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate([
            'cuenta' => 'required|integer',
            'archivo' => 'required_without:texto|nullable|file|max:10240|mimes:csv,txt,xlsx',
            'texto' => 'nullable|string|max:2000000',
        ], ['archivo.required_without' => __('Pega el estado de cuenta o elige el archivo.')]);
        $cb = new ConciliacionBancaria($c);
        $cuenta = $cb->cuenta((int) $request->input('cuenta'));

        $archivo = $request->file('archivo');
        $leido = $archivo
            ? ConciliacionBancaria::leer(file_get_contents($archivo->getRealPath()), strtolower($archivo->getClientOriginalExtension()) === 'xlsx')
            : ConciliacionBancaria::leer((string) $request->input('texto'));
        if (! $leido['filas']) {
            return back()->withInput()->withErrors(['estado' => $leido['errores'] ?: [__('El archivo no trae movimientos.')]]);
        }

        $r = $cb->importar($cuenta, $leido['filas'], Auth::id());
        $ligados = $cb->emparejar($cuenta);
        $ultimo = max(array_column($leido['filas'], 'fecha'));

        $avisos = array_merge($r['avisos'], array_slice($leido['errores'], 0, 10));
        $respuesta = redirect()->route('despacho.show', [$c->id, 'ver' => 'bancos', 'cuenta' => $cuenta->id, 'mes' => substr($ultimo, 0, 7)])
            ->with('status', __(':n movimientos nuevos, :r ya estaban; :l se conciliaron solos.', ['n' => $r['nuevos'], 'r' => $r['repetidos'], 'l' => $ligados]));

        return $avisos ? $respuesta->withErrors(['estado' => $avisos]) : $respuesta;
    }

    public function emparejar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $cb = new ConciliacionBancaria($c);
        $ligados = $cb->emparejar($cb->cuenta((int) $request->input('cuenta')));

        return back()->with('status', trans_choice('{0} No encontré coincidencias nuevas.|{1} Se concilió 1 movimiento.|[2,*] Se conciliaron :n movimientos.', $ligados, ['n' => $ligados]));
    }

    public function vincular(Request $request, int $contribuyente, int $bancario)
    {
        [$cb, $b] = $this->renglon($contribuyente, $bancario);
        $request->validate(['movimientos' => 'required|array|max:50', 'movimientos.*' => 'integer'],
            ['movimientos.required' => __('Marca el o los movimientos de póliza que corresponden.')]);
        $cb->vincular($b, $request->input('movimientos'));

        return back()->with('status', __('Movimiento conciliado.'));
    }

    public function desvincular(int $contribuyente, int $bancario)
    {
        [$cb, $b] = $this->renglon($contribuyente, $bancario);
        $registrada = $b->conciliacion === 'registrada';
        $cb->desvincular($b);

        return back()->with('status', $registrada
            ? __('Se quitó la liga. La póliza que se registró sigue en Pólizas: bórrala ahí si ya no va.') : __('Se quitó la liga.'));
    }

    public function registrar(Request $request, int $contribuyente, int $bancario)
    {
        [$cb, $b] = $this->renglon($contribuyente, $bancario);
        $datos = $request->validate(['contra' => 'required|integer', 'iva' => 'nullable|boolean', 'concepto' => 'nullable|string|max:300',
            'tipo_cambio' => 'nullable|numeric|min:0|max:100000']);
        $contra = DespachoController::contribuyente($contribuyente)->cuentas()->findOrFail($datos['contra']);
        $poliza = $cb->registrar($b, $contra, $request->boolean('iva'), (string) ($datos['concepto'] ?? ''), isset($datos['tipo_cambio']) ? (float) $datos['tipo_cambio'] : null);

        return back()->with('status', __('Se registró la póliza :p y quedó conciliada.', ['p' => $poliza->nombreTipo().' '.$poliza->numero]));
    }

    public function borrar(int $contribuyente, int $bancario)
    {
        [$cb, $b] = $this->renglon($contribuyente, $bancario);
        $cb->desvincular($b);
        $b->delete();

        return back()->with('status', __('Renglón del estado de cuenta borrado.'));
    }

    public function saldo(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['cuenta' => 'required|integer', 'mes' => 'required|date_format:Y-m', 'saldo' => 'required|numeric|between:-9999999999999,9999999999999']);
        $cb = new ConciliacionBancaria($c);
        [$a, $m] = array_map('intval', explode('-', $datos['mes']));
        $cb->guardarSaldo($cb->cuenta((int) $datos['cuenta']), $a, $m, (float) $datos['saldo']);

        return back()->with('status', __('Saldo del estado de cuenta guardado.'));
    }

    /** Moneda de la cuenta de bancos (con el saldo inicial en divisas si tiene apertura). */
    public function moneda(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['cuenta' => 'required|integer', 'moneda' => 'required|in:MXN,'.implode(',', BancosDivisas::MONEDAS),
            'saldo_inicial' => 'nullable|numeric|min:0|max:9999999999999']);
        $cuenta = (new ConciliacionBancaria($c))->cuenta((int) $datos['cuenta']);
        (new BancosDivisas($c))->marcar($cuenta, $datos['moneda'], isset($datos['saldo_inicial']) ? (float) $datos['saldo_inicial'] : null);

        return back()->with('status', __('La cuenta :c queda en :m.', ['c' => $cuenta->codigo.' '.$cuenta->nombre, 'm' => $datos['moneda']]));
    }

    /** Importe en divisas de un movimiento de póliza de una cuenta en divisas. */
    public function divisas(Request $request, int $contribuyente, int $movimiento)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['importe' => 'required|numeric|min:0.01|max:9999999999999']);
        $m = PolizaMovimiento::whereHas('poliza', fn ($p) => $p->where('contribuyente_id', $c->id))->findOrFail($movimiento);
        $cuenta = (new ConciliacionBancaria($c))->cuenta((int) $m->cuenta_contable_id);
        abort_unless(BancosDivisas::enDivisas($cuenta), 404);
        (new BancosDivisas($c))->capturar($cuenta, $m, (float) $request->input('importe'));

        return back()->with('status', __('Importe en :m guardado: :i al tipo de cambio :t.', ['m' => $cuenta->moneda, 'i' => number_format((float) $m->importe_me, 2), 't' => $m->tipo_cambio]));
    }

    /** @return array{0: ConciliacionBancaria, 1: MovimientoBancario} */
    private function renglon(int $contribuyente, int $bancario): array
    {
        $c = DespachoController::contribuyente($contribuyente);

        return [new ConciliacionBancaria($c), MovimientoBancario::where('contribuyente_id', $c->id)->findOrFail($bancario)];
    }
}
