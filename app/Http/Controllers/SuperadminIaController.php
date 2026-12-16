<?php

namespace App\Http\Controllers;

use App\Models\IaMovimiento;
use App\Models\Organization;
use App\Support\Ia\ClienteIa;
use App\Support\Ia\SaldoIa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lo que gastó cada empresa en IA, lo que costó en AWS y la ganancia. */
class SuperadminIaController extends Controller
{
    public function index(Request $request)
    {
        $mes = $request->query('mes') && preg_match('/^\d{4}-\d{2}$/', $request->query('mes')) ? $request->query('mes') : now(SaldoIa::ZONA)->format('Y-m');
        $desde = Carbon::parse($mes.'-01', SaldoIa::ZONA)->startOfMonth();
        $hasta = $desde->copy()->endOfMonth();

        $filas = IaMovimiento::where('tipo', 'consumo')->whereBetween('created_at', [$desde->copy()->utc(), $hasta->copy()->utc()])
            ->select('organization_id',
                DB::raw('SUM(-monto) as cobrado'),
                DB::raw('SUM(costo_usd) as costo_usd'),
                DB::raw('SUM(costo_usd * tipo_cambio) as costo_mxn'),
                DB::raw('SUM(tokens_entrada) as entrada'),
                DB::raw('SUM(tokens_salida) as salida'),
                DB::raw('COUNT(*) as llamadas'))
            ->groupBy('organization_id')->with('organization:id,name,plan,ia_saldo,ia_cupo')->orderByDesc('cobrado')->get();

        $recargas = (float) IaMovimiento::where('tipo', 'recarga')->whereBetween('created_at', [$desde->copy()->utc(), $hasta->copy()->utc()])->sum('monto');

        return view('superadmin.ia', [
            'mes' => $mes,
            'filas' => $filas,
            'total' => ['cobrado' => $filas->sum('cobrado'), 'costo_mxn' => $filas->sum('costo_mxn'), 'costo_usd' => $filas->sum('costo_usd')],
            'recargas' => $recargas,
            'configurado' => ClienteIa::configurado(),
            'modelo' => ClienteIa::modelo(),
            'margen' => config('ia.margen'),
            'iva' => (float) config('ia.iva', 1),
            'tipoCambio' => SaldoIa::tipoCambio(),
            'organizaciones' => Organization::orderBy('name')->get(['id', 'name', 'plan']),
        ]);
    }

    /** Regala o descuenta saldo de IA a una empresa (cortesía, corrección). */
    public function ajuste(Request $request)
    {
        $v = $request->validate([
            'organization_id' => 'required|integer|exists:organizations,id',
            'monto' => 'required|numeric|between:-100000,100000|not_in:0',
        ]);
        $org = Organization::findOrFail($v['organization_id']);
        SaldoIa::abonar($org, (float) $v['monto'], 'ajuste:'.now()->format('YmdHisu'), $request->user(), 'ajuste');

        return back()->with('status', 'Saldo de IA de '.$org->name.': $'.number_format((float) $org->fresh()->ia_saldo, 2));
    }
}
