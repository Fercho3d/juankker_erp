<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mcp\HerramientasCrm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Servidor MCP (transporte HTTP "streamable", respuestas JSON sin SSE y sin
 * sesión). El del CRM (`/api/mcp`, token de `crm:token`) y el del despacho
 * (`/api/despacho/mcp`, tokens del despacho): la ruta dice qué herramientas
 * usa con `->defaults('herramientas', …)`.
 */
class McpController extends Controller
{
    private const VERSIONES = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __invoke(Request $request): JsonResponse|Response
    {
        $mensaje = $request->json()->all();
        if (($mensaje['jsonrpc'] ?? null) !== '2.0' || ! is_string($mensaje['method'] ?? null)) {
            return $this->error($mensaje['id'] ?? null, -32600, 'Solicitud JSON-RPC inválida.');
        }

        // Notificaciones (sin id): no llevan respuesta.
        if (! array_key_exists('id', $mensaje)) {
            return response('', 202);
        }

        $params = (array) ($mensaje['params'] ?? []);
        $h = $this->herramientas($request);

        return match ($mensaje['method']) {
            'initialize' => $this->resultado($mensaje['id'], $this->inicio($params, $h)),
            'ping' => $this->resultado($mensaje['id'], (object) []),
            'tools/list' => $this->resultado($mensaje['id'], ['tools' => $h::lista($request->user())]),
            'tools/call' => $this->llamar($request, $mensaje['id'], $params, $h),
            default => $this->error($mensaje['id'], -32601, "Método no soportado: {$mensaje['method']}"),
        };
    }

    /** GET abriría un flujo SSE; este servidor no lo usa. */
    public function sinFlujo(): Response
    {
        return response('', 405, ['Allow' => 'POST']);
    }

    /** @return class-string<HerramientasCrm|\App\Mcp\HerramientasDespacho> */
    private function herramientas(Request $request): string
    {
        return $request->route()?->defaults['herramientas'] ?? HerramientasCrm::class;
    }

    private function inicio(array $params, string $h): array
    {
        $pedida = $params['protocolVersion'] ?? null;

        return [
            'protocolVersion' => in_array($pedida, self::VERSIONES, true) ? $pedida : self::VERSIONES[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
        ] + $h::info();
    }

    private function llamar(Request $request, mixed $id, array $params, string $h): JsonResponse
    {
        $nombre = $params['name'] ?? null;
        if (! is_string($nombre) || ! $h::existe($nombre)) {
            return $this->error($id, -32602, 'Herramienta desconocida: '.(is_string($nombre) ? $nombre : '(sin nombre)'));
        }

        return $this->resultado($id, $h::llamar($request->user(), $nombre, (array) ($params['arguments'] ?? [])));
    }

    private function resultado(mixed $id, mixed $resultado): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado], 200, [], JSON_UNESCAPED_UNICODE);
    }

    private function error(mixed $id, int $codigo, string $mensaje): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensaje]], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
