<?php

namespace App\Http\Controllers;

use App\Mcp\HerramientasCrm;
use App\Support\OAuth\ServidorOAuth;
use Illuminate\Http\Request;

/**
 * "Conectar con Claude": la dirección de cada conector que el plan y el perfil
 * permiten, con lo que puede hacer, y el botón para desconectarlo.
 */
class ClaudeConectorController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $despacho = $user->puede('contabilidad') && (bool) $user->organization?->allowsModule('despacho');

        return view('claude.conectar', [
            'erp' => collect(HerramientasCrm::lista($user))->map(fn ($h) => [$h['name'], $h['description'], ! $h['annotations']['readOnlyHint']]),
            'despacho' => $despacho,
            'conexiones' => $user->tokens()->where(fn ($q) => $q->where('name', 'like', 'oauth:%')->orWhere('name', 'like', 'despacho:oauth:%'))->count(),
        ]);
    }

    public function desconectar(Request $request)
    {
        ServidorOAuth::revocar($request->user());

        return back()->with('status', __('Claude quedó desconectado de tu cuenta.'));
    }
}
