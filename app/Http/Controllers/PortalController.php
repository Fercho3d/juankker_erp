<?php

namespace App\Http\Controllers;

use App\Models\PortalAcceso;
use App\Support\Contable\Estados;
use App\Support\Contable\PapelTrabajo;
use App\Support\PortalCliente;
use Illuminate\Http\Request;

/**
 * Portal del cliente del despacho, sólo lectura: estado de resultados, balance,
 * impuestos del mes y sus CFDI, de los contribuyentes que le compartieron.
 */
class PortalController extends Controller
{
    public const VISTAS = ['resultados', 'balance', 'impuestos', 'cfdi'];

    public function login(Request $request)
    {
        if (PortalCliente::accesos($request->session()->get(PortalCliente::SESION))->isNotEmpty()) {
            return redirect()->route('portal.inicio');
        }

        return view('portal.login');
    }

    public function pedir(Request $request)
    {
        $datos = $request->validate(['email' => 'required|email:rfc|max:190']);
        PortalCliente::enviarEnlace($datos['email']);

        return back()->with('status', __('Si ese correo tiene acceso, te llegará un enlace para entrar. Revisa también la carpeta de spam.'));
    }

    public function entrar(Request $request, string $token)
    {
        $email = PortalCliente::canjear($token);
        if (! $email) {
            return redirect()->route('portal.login')->withErrors(['email' => __('El enlace ya se usó o venció: pide uno nuevo.')]);
        }
        $request->session()->regenerate();
        $request->session()->put([PortalCliente::SESION => $email, PortalCliente::DESDE => now()->timestamp]);

        return redirect()->route('portal.inicio');
    }

    public function salir(Request $request)
    {
        $request->session()->forget([PortalCliente::SESION, PortalCliente::DESDE]);
        $request->session()->regenerate();

        return redirect()->route('portal.login')->with('status', __('Saliste del portal.'));
    }

    public function inicio(Request $request)
    {
        $accesos = PortalCliente::accesos($request->session()->get(PortalCliente::SESION));
        if ($accesos->count() === 1) {
            return redirect()->route('portal.show', $accesos->first()->contribuyente_id);
        }

        return view('portal.inicio', ['accesos' => $accesos->sortBy(fn ($a) => $a->contribuyente->razon_social)]);
    }

    public function show(Request $request, int $contribuyente)
    {
        $acceso = PortalCliente::accesos($request->session()->get(PortalCliente::SESION))->firstWhere('contribuyente_id', $contribuyente);
        abort_unless($acceso, 404);
        if (! $acceso->ultimo_acceso_at || $acceso->ultimo_acceso_at->lt(now()->subMinutes(10))) {
            PortalAcceso::whereKey($acceso->id)->update(['ultimo_acceso_at' => now()]);
        }
        $c = $acceso->contribuyente;
        $vista = in_array($request->input('ver'), self::VISTAS, true) ? $request->input('ver') : 'resultados';
        [$ejercicio, $periodo] = DespachoController::periodo($request, $c);
        $periodo = min($periodo, 12);

        $datos = compact('acceso', 'c', 'vista', 'ejercicio', 'periodo') + ['varios' => PortalCliente::accesos($acceso->email)->count() > 1];
        $estados = new Estados($c);
        $datos += match ($vista) {
            'resultados' => ['resultados' => $estados->resultados($ejercicio, 1, $periodo)],
            'balance' => ['balance' => $estados->balance($ejercicio, $periodo)],
            'impuestos' => (function () use ($c, $ejercicio, $periodo) {
                $papel = new PapelTrabajo($c);
                $hojas = $papel->hojas($ejercicio, $periodo);

                return ['hojas' => $hojas, 'hoja' => end($hojas), 'regimenIsr' => $papel->regimen()];
            })(),
            'cfdi' => ['cfdis' => $c->cfdis()->whereYear('fecha', $ejercicio)->whereMonth('fecha', $periodo)
                ->whereIn('tipo_comprobante', ['I', 'E', 'P', 'N'])->orderBy('fecha')->orderBy('id')->paginate(50)->withQueryString()],
        };

        return view('portal.show', $datos);
    }
}
