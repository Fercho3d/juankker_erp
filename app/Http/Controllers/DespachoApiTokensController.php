<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\AvisoSeguridad;
use App\Support\TokenDespacho;
use Illuminate\Http\Request;

/**
 * Despacho → API: tokens propios del usuario para la API del despacho y su
 * documentación. El token se muestra una sola vez; cada alta y baja se avisa
 * por correo y queda en el registro de la empresa.
 */
class DespachoApiTokensController extends Controller
{
    /** Días de vigencia que se pueden elegir (0 = sin vencimiento). */
    public const VIGENCIAS = [30, 90, 365, 0];

    public function index(Request $request)
    {
        return view('despacho.api', [
            'tokens' => $this->tokens($request)->orderByDesc('id')->get(),
            'tokenNuevo' => session('token_nuevo'),
            'base' => url('/api/despacho'),
            'contribuyente' => \App\Models\Contribuyente::deOrganizacion($request->user()->organization_id)->orderBy('razon_social')->first(['id', 'rfc']),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:60',
            'escritura' => 'nullable|boolean',
            'vigencia' => 'required|integer|in:'.implode(',', self::VIGENCIAS),
        ]);
        abort_if($this->tokens($request)->count() >= 20, 422, __('Ya tienes 20 tokens. Revoca los que no uses.'));

        $habilidades = $request->boolean('escritura') ? [TokenDespacho::LEER, TokenDespacho::ESCRIBIR] : [TokenDespacho::LEER];
        $vence = (int) $datos['vigencia'] ? now()->addDays((int) $datos['vigencia']) : null;
        $nuevo = $request->user()->createToken(TokenDespacho::PREFIJO.$datos['nombre'], $habilidades, $vence);

        AuditLog::record('token_api_despacho', $nuevo->accessToken);
        AvisoSeguridad::enviar($request->user(), __('Se creó el token ":nombre" de la API del despacho', ['nombre' => $datos['nombre']]));

        return redirect()->route('despacho.api')->with('token_nuevo', $nuevo->plainTextToken)
            ->with('status', __('Token creado. Cópialo ahora: no se vuelve a mostrar.'));
    }

    public function destroy(Request $request, int $tokenApi)
    {
        $t = $this->tokens($request)->findOrFail($tokenApi);
        $nombre = substr($t->name, strlen(TokenDespacho::PREFIJO));
        AuditLog::record('token_api_despacho_revocado', $t);
        \App\Support\OAuth\ServidorOAuth::olvidarDelToken($t->id);
        $t->delete();
        AvisoSeguridad::enviar($request->user(), __('Se revocó el token ":nombre" de la API del despacho', ['nombre' => $nombre]));

        return redirect()->route('despacho.api')->with('status', __('Token ":nombre" revocado.', ['nombre' => $nombre]));
    }

    /** Sólo los tokens del despacho del propio usuario. */
    private function tokens(Request $request)
    {
        return $request->user()->tokens()->where('name', 'like', TokenDespacho::PREFIJO.'%');
    }
}
