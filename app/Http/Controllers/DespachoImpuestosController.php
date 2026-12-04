<?php

namespace App\Http\Controllers;

use App\Models\Contribuyente;
use App\Support\Contable\PapelTrabajo;
use Illuminate\Http\Request;

/** Papel de trabajo de ISR e IVA de cada contribuyente del despacho (pestaña Impuestos). */
class DespachoImpuestosController extends Controller
{
    public static function datos(Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $papel = new PapelTrabajo($c);
        $hojas = $papel->hojas($ejercicio, min($periodo, 12));

        return ['papel' => $papel, 'hojas' => $hojas, 'hoja' => end($hojas), 'regimenIsr' => $papel->regimen(),
            'parametros' => $papel->parametros($ejercicio), 'avisosImpuestos' => $papel->avisos];
    }

    public function parametros(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate([
            'ejercicio' => 'required|integer|between:2000,2100',
            'regimen_fiscal' => ['nullable', 'digits:3'],
            'coeficiente' => 'nullable|numeric|between:0,1',
            'perdidas' => 'nullable|numeric|min:0',
            'saldo_iva' => 'nullable|numeric|min:0',
            'deduccion_ciega' => 'nullable|boolean',
        ]);
        $c->update(['regimen_fiscal' => $datos['regimen_fiscal'] ?? null]);
        (new PapelTrabajo($c))->guardarParametros((int) $datos['ejercicio'], $datos);

        return back()->with('status', __('Datos fiscales guardados.'));
    }

    /** Resumen del año en CSV, un renglón por mes. */
    public function csv(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['mes' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        [$a, $m] = array_map('intval', explode('-', $request->input('mes')));
        $hojas = (new PapelTrabajo($c))->hojas($a, $m);

        return DespachoReportesController::csv(sprintf('Impuestos_%s_%04d_%02d.csv', $c->rfc, $a, $m),
            ['Mes', 'Ingresos para ISR', 'Deducciones', 'Base', 'ISR causado', 'ISR retenido', 'ISR a cargo',
                'Actos 16%', 'Actos 8%', 'Actos 0%', 'Exentos', 'IVA cobrado', 'IVA retenido', 'IVA acreditable', 'IVA a cargo', 'IVA a favor',
                'ISR retenido por sueldos', 'ISR retenido a terceros', 'IVA retenido a terceros'],
            collect($hojas)->map(fn ($h) => [sprintf('%04d-%02d', $a, $h['mes']), $h['isr']['ingresos'] ?? '', $h['isr']['deducciones'] ?? '',
                $h['isr']['base'] ?? '', $h['isr']['causado'] ?? '', $h['isr']['retenido'] ?? '', $h['isr']['a_cargo'] ?? '',
                $h['iva']['actos16'], $h['iva']['actos8'], $h['iva']['actos0'], $h['iva']['actos_exentos'], $h['iva']['cobrado'], $h['iva']['retenido'],
                $h['iva']['acreditable'], $h['iva']['a_cargo'], $h['iva']['a_favor'], $h['retenciones']['isr_salarios'], $h['retenciones']['isr'], $h['retenciones']['iva']]));
    }
}
