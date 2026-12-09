<?php

namespace App\Http\Controllers;

use App\Support\OAuth\ServidorOAuth;
use Illuminate\Http\Request;

/**
 * La pantalla donde el usuario, ya con su sesión del ERP, autoriza a Claude a
 * usar su ERP (con el CRM) o su despacho contable (según el recurso que pide). Si no hay sesión, `auth` lo manda al login y lo regresa aquí.
 */
class OAuthAutorizacionController extends Controller
{
    public function mostrar(Request $request)
    {
        $cliente = $this->validar($request);

        return view('oauth.autorizar', [
            'cliente' => $cliente,
            'destino' => parse_url($request->input('redirect_uri'), PHP_URL_HOST),
            'parametros' => $request->only(['client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource']),
            'alcance' => $alcance = ServidorOAuth::alcancePedido($request->input('resource'), $request->input('scope')),
            'producto' => $producto = str_starts_with($alcance, 'despacho') ? 'despacho' : 'crm',
            'sinAcceso' => ! self::tieneAcceso($request->user(), $alcance),
        ]);
    }

    public function decidir(Request $request)
    {
        $cliente = $this->validar($request);
        $redireccion = $request->input('redirect_uri');

        if ($request->input('decision') !== 'permitir') {
            return redirect()->away($this->conParametros($redireccion, ['error' => 'access_denied', 'state' => $request->input('state')]));
        }

        $alcance = $request->validate(['alcance' => 'required|in:'.implode(',', array_keys(ServidorOAuth::ALCANCES))])['alcance'];
        abort_unless(self::tieneAcceso($request->user(), $alcance), 403, __('Tu plan o tu perfil no incluye lo que pide esta conexión.'));
        $codigo = ServidorOAuth::emitirCodigo($cliente, $request->user(), $redireccion, $request->input('code_challenge'), $alcance);

        return redirect()->away($this->conParametros($redireccion, ['code' => $codigo, 'state' => $request->input('state')]));
    }

    /**
     * Despacho: el plan lo trae y el perfil puede usar la contabilidad. ERP: hay
     * al menos una herramienta que su plan y su perfil permiten.
     */
    private static function tieneAcceso(\App\Models\User $user, string $alcance): bool
    {
        return str_starts_with($alcance, 'despacho')
            ? $user->puede('contabilidad') && (bool) $user->organization?->allowsModule('despacho')
            : \App\Mcp\HerramientasCrm::lista($user) !== [];
    }

    /**
     * Con un cliente o una redirección que no cuadran no se redirige a ningún
     * lado (podría ser un intento de robar el código): se muestra el error.
     */
    private function validar(Request $request): object
    {
        $cliente = ServidorOAuth::cliente($request->input('client_id'));
        abort_unless($cliente && ServidorOAuth::redireccionDelCliente($cliente, $request->input('redirect_uri')), 400,
            __('La aplicación que te mandó aquí no está registrada o su dirección de regreso no coincide.'));
        abort_unless($request->input('response_type', 'code') === 'code'
            && $request->input('code_challenge_method') === 'S256'
            && strlen((string) $request->input('code_challenge')) >= 43, 400,
            __('La solicitud de autorización está incompleta (falta PKCE S256).'));

        return $cliente;
    }

    private function conParametros(string $uri, array $parametros): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query(array_filter($parametros, fn ($v) => $v !== null));
    }
}
