<?php

namespace App\Http\Controllers;

use App\Support\OAuth\ServidorOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La parte del OAuth que hablan las máquinas: metadatos (RFC 9728 y 8414),
 * registro dinámico de clientes (RFC 7591) y el canje de tokens.
 */
class OAuthController extends Controller
{
    /** Metadatos del recurso (RFC 9728): el MCP del CRM o, en su ruta, el del despacho. */
    public function recursoProtegido(Request $request): JsonResponse
    {
        $despacho = $request->is('.well-known/oauth-protected-resource/api/despacho/mcp');

        return response()->json([
            'resource' => url($despacho ? '/api/despacho/mcp' : '/api/mcp'),
            'authorization_servers' => [url('/')],
            'scopes_supported' => $despacho ? ['despacho', 'despacho:leer'] : ['crm', 'crm:leer'],
            'bearer_methods_supported' => ['header'],
            'resource_name' => $despacho ? 'Despacho contable de Juancker' : 'CRM de Juancker',
        ]);
    }

    public function servidorAutorizacion(): JsonResponse
    {
        return response()->json([
            'issuer' => url('/'),
            'authorization_endpoint' => route('oauth.autorizar'),
            'token_endpoint' => route('oauth.token'),
            'registration_endpoint' => route('oauth.registrar'),
            'scopes_supported' => array_keys(ServidorOAuth::ALCANCES),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
        ]);
    }

    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'redirect_uris' => 'required|array|min:1|max:5',
            'redirect_uris.*' => 'required|string|max:500',
            'client_name' => 'nullable|string|max:100',
            'token_endpoint_auth_method' => 'nullable|in:none,client_secret_post,client_secret_basic',
        ]);

        foreach ($datos['redirect_uris'] as $uri) {
            if (! ServidorOAuth::redireccionPermitida($uri)) {
                return $this->falla('invalid_redirect_uri', "Redirección no permitida: {$uri}");
            }
        }

        return response()->json(ServidorOAuth::registrar(
            $datos['client_name'] ?? 'Cliente MCP',
            $datos['redirect_uris'],
            $datos['token_endpoint_auth_method'] ?? 'client_secret_basic',
        ), 201);
    }

    public function token(Request $request): JsonResponse
    {
        [$clientId, $secreto] = $this->credenciales($request);
        $cliente = ServidorOAuth::cliente($clientId);
        if (! $cliente || ! ServidorOAuth::secretoValido($cliente, $secreto)) {
            return $this->falla('invalid_client', 'Cliente desconocido o credenciales inválidas.', 401);
        }

        $tokens = match ($request->input('grant_type')) {
            'authorization_code' => ServidorOAuth::canjearCodigo($cliente, (string) $request->input('code'),
                $request->input('redirect_uri'), $request->input('code_verifier')),
            'refresh_token' => ServidorOAuth::refrescar($cliente, (string) $request->input('refresh_token')),
            default => false,
        };

        if ($tokens === false) {
            return $this->falla('unsupported_grant_type', 'Sólo authorization_code y refresh_token.');
        }

        return $tokens
            ? response()->json($tokens, 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'])
            : $this->falla('invalid_grant', 'El código o el token de refresco no es válido o ya caducó.');
    }

    /** client_id y secreto, por HTTP Basic o en el cuerpo. */
    private function credenciales(Request $request): array
    {
        if ($request->getUser() !== null) {
            return [urldecode($request->getUser()), urldecode((string) $request->getPassword())];
        }

        return [$request->input('client_id'), $request->input('client_secret')];
    }

    private function falla(string $error, string $descripcion, int $estado = 400): JsonResponse
    {
        return response()->json(['error' => $error, 'error_description' => $descripcion], $estado, ['Cache-Control' => 'no-store']);
    }
}
