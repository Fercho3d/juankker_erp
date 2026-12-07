<?php

namespace App\Http\Controllers;

use App\Models\ActivoFijo;
use App\Models\Contribuyente;
use App\Support\Contable\Depreciacion;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Activos fijos de cada contribuyente y sus pólizas de depreciación (pestaña Activos fijos). */
class DespachoActivosController extends Controller
{
    public static function datos(Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $d = new Depreciacion($c);

        return ['activos' => $d->resumen($ejercicio, min($periodo, 12)), 'facturasInversion' => $d->facturasSinActivo($ejercicio),
            'polizasDepreciacion' => $c->polizas()->where('origen', Depreciacion::ORIGEN)->where('ejercicio', $ejercicio)->count()];
    }

    public function store(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate([
            'descripcion' => 'required|string|max:300',
            'tipo' => ['required', Rule::in(array_keys(Depreciacion::TIPOS))],
            'tasa' => 'nullable|numeric|min:0.01|max:100',
            'moi' => 'required|numeric|min:0.01|max:9999999999',
            'fecha_adquisicion' => 'required|date|after:1990-01-01',
            'inicio_uso' => 'required|date|after_or_equal:fecha_adquisicion',
            'cfdi_contable_id' => ['nullable', 'integer', Rule::exists('cfdis_contables', 'id')->where('contribuyente_id', $c->id),
                Rule::unique('activos_fijos', 'cfdi_contable_id')->where('contribuyente_id', $c->id)],
        ]);
        $anio = (int) substr($datos['fecha_adquisicion'], 0, 4);
        $maxima = Depreciacion::tasaMaxima($datos['tipo'], $c, (int) substr($datos['inicio_uso'], 0, 4),
            (new Depreciacion($c))->inversionesDelEjercicio($anio) + (float) $datos['moi']);
        $tasa = isset($datos['tasa']) ? (float) $datos['tasa'] : $maxima;
        if ($tasa > $maxima) {
            throw ValidationException::withMessages(['tasa' => __('La tasa máxima para este tipo de activo es :t%.', ['t' => $maxima])]);
        }
        $activo = ActivoFijo::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'tasa' => $tasa] + $datos);

        return back()->with('status', __('Activo dado de alta: :d (:m, :t% anual). Registra la depreciación para actualizar las pólizas.',
            ['d' => $activo->descripcion, 'm' => '$'.number_format($activo->moi, 2), 't' => $activo->tasa + 0]));
    }

    /** Venta o baja: deja de depreciarse desde ese mes. */
    public function baja(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $activo = $this->activo($request, $c);
        $datos = $request->validate(['baja_at' => 'required|date|after_or_equal:'.$activo->inicio_uso->toDateString()]);
        $activo->update($datos);
        $pendiente = Depreciacion::fiscalDelMes($activo, $activo->baja_at->year, $activo->baja_at->month);

        return back()->with('status', __('Baja de :d el :f: lo que faltaba por deducir (:m) se deduce en ese mes.',
            ['d' => $activo->descripcion, 'f' => $activo->baja_at->format('d/m/Y'), 'm' => '$'.number_format($pendiente, 2)]));
    }

    public function destroy(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $activo = $this->activo($request, $c);
        $activo->delete();

        return back()->with('status', __('Activo borrado: :d. Registra la depreciación para actualizar las pólizas.', ['d' => $activo->descripcion]));
    }

    /** Rehace las pólizas de depreciación de enero al mes elegido. */
    public function polizas(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['mes' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        [$a, $m] = array_map('intval', explode('-', $request->input('mes')));
        $hechas = (new Depreciacion($c))->registrar($a, $m);

        return back()->with('status', trans_choice('{0} No hay depreciación de enero a :mes de :a.|{1} Depreciación de enero a :mes de :a registrada: 1 póliza.|[2,*] Depreciación de enero a :mes de :a registrada: :n pólizas.',
            $hechas, ['n' => $hechas, 'mes' => __(Carbon::create($a, $m)->locale('es')->monthName), 'a' => $a]));
    }

    private function activo(Request $request, Contribuyente $c): ActivoFijo
    {
        $datos = $request->validate(['activo' => ['required', 'integer', Rule::exists('activos_fijos', 'id')->where('contribuyente_id', $c->id)]]);

        return ActivoFijo::where('contribuyente_id', $c->id)->findOrFail($datos['activo']);
    }
}
