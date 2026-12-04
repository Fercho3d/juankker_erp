<?php

namespace App\Http\Controllers;

use App\Support\Contable\Cierre;
use App\Support\Contable\ContabilidadElectronica;
use App\Support\Contable\Diot;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Lo que se le entrega al SAT: contabilidad electrónica (XML en ZIP) y la DIOT. */
class DespachoSatController extends Controller
{
    public function catalogo(Request $request, int $contribuyente)
    {
        [$ce, $a, $m] = $this->periodo($request, $contribuyente, 12);
        if ($faltan = $ce->sinAgrupador()) {
            throw ValidationException::withMessages(['ce' => __('Estas cuentas no tienen código agrupador y el SAT lo exige: :c.', ['c' => implode(', ', array_slice($faltan, 0, 15))])]);
        }

        return $this->zip($ce->nombre($a, $m, 'CT'), $ce->catalogo($a, $m));
    }

    public function balanza(Request $request, int $contribuyente)
    {
        [$ce, $a, $m] = $this->periodo($request, $contribuyente, Cierre::PERIODO);
        $datos = $request->validate([
            'envio' => 'required|in:N,C',
            'fecha_mod' => 'required_if:envio,C|nullable|date_format:Y-m-d',
        ], ['fecha_mod.required_if' => __('La balanza complementaria lleva la fecha de la modificación.')]);

        return $this->zip($ce->nombre($a, $m, 'B'.$datos['envio']), $ce->balanza($a, $m, $datos['envio'], $datos['fecha_mod'] ?? null));
    }

    public function polizas(Request $request, int $contribuyente)
    {
        [$ce, $a, $m] = $this->periodo($request, $contribuyente, 12);
        $request->merge(['orden' => strtoupper(trim((string) $request->input('orden'))), 'tramite' => strtoupper(trim((string) $request->input('tramite')))]);
        $datos = $request->validate([
            'solicitud' => ['required', Rule::in(array_keys(ContabilidadElectronica::SOLICITUDES))],
            'archivo' => 'nullable|in:PL,XF,XC',
            'orden' => ['required_if:solicitud,AF,FC', 'nullable', 'max:13', 'regex:/^[A-Z0-9\/]+$/'],
            'tramite' => ['required_if:solicitud,DE,CO', 'nullable', 'max:14', 'regex:/^[A-Z0-9]+$/'],
        ], [
            'orden.required_if' => __('Para auditoría va el número de orden del oficio, p. ej. ABC6912345/24.'),
            'tramite.required_if' => __('Para devolución o compensación va el número de trámite.'),
        ]);

        $tipo = $request->input('archivo', 'PL');

        return match ($tipo) {
            'XF' => $this->zip($ce->nombre($a, $m, 'XF'), $ce->auxiliarFolios($a, $m, $datos['solicitud'], $datos['orden'], $datos['tramite'])),
            'XC' => $this->zip($ce->nombre($a, $m, 'XC'), $ce->auxiliarCuentas($a, $m, $datos['solicitud'], $datos['orden'], $datos['tramite'])),
            default => $this->zip($ce->nombre($a, $m, 'PL'), $ce->polizas($a, $m, $datos['solicitud'], $datos['orden'], $datos['tramite'])),
        };
    }

    public function diot(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        [, $a, $m] = $this->periodo($request, $contribuyente, 12);
        $renglones = (new Diot($c))->del($a, $m);

        if ($request->input('formato') === 'txt') {
            if ($a < Diot::TXT_DESDE) {
                throw ValidationException::withMessages(['diot' => __('El TXT de la DIOT es para declaraciones de :a en adelante.', ['a' => Diot::TXT_DESDE])]);
            }

            return response(Diot::txt($renglones), 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => sprintf('attachment; filename="DIOT_%s_%04d_%02d.txt"', $c->rfc, $a, $m),
            ]);
        }

        return DespachoReportesController::csv(sprintf('DIOT_%s_%04d_%02d.csv', $c->rfc, $a, $m),
            ['Tipo de tercero', 'Tipo de operación', 'RFC', 'Nombre', 'Base 16%', 'IVA 16%', 'Base 8%', 'IVA 8%',
                'Base 0%', 'Exento', 'No objeto', 'Devoluciones (base)', 'IVA de devoluciones', 'IVA retenido', 'Comprobantes'],
            $renglones->map(fn ($r) => [$r['tercero'], $r['operacion'], $r['rfc'], $r['nombre'], ...array_map(fn ($k) => $r[$k], Diot::MONTOS), $r['comprobantes']]));
    }

    /** @return array{0: ContabilidadElectronica, 1: int, 2: int} */
    private function periodo(Request $request, int $contribuyente, int $ultimoMes): array
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['mes' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        [$a, $m] = array_map('intval', explode('-', $request->input('mes')));
        if ($m < 1 || $m > $ultimoMes) {
            throw ValidationException::withMessages(['mes' => __('Mes no válido.')]);
        }

        return [new ContabilidadElectronica($c), $a, $m];
    }

    /** Nunca se entrega un XML que el SAT rechazaría por esquema. */
    private function zip(string $nombre, string $xml)
    {
        if ($errores = ContabilidadElectronica::validar($xml)) {
            report(new \RuntimeException("Contabilidad electrónica $nombre no pasa el XSD: ".implode(' | ', array_slice($errores, 0, 5))));
            throw ValidationException::withMessages(['ce' => __('El XML no pasa la validación del SAT, avísanos: :e', ['e' => implode(' ', array_slice($errores, 0, 3))])]);
        }

        return response(ContabilidadElectronica::zip($nombre, $xml), 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'.zip"',
        ]);
    }
}
