<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mcp\HerramientasCrm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Servidor MCP del CRM (transporte HTTP "streamable", respuestas JSON sin
 * SSE y sin sesión). Se autentica con el mismo token de `crm:token`.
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

        return match ($mensaje['method']) {
            'initialize' => $this->resultado($mensaje['id'], $this->inicio($params)),
            'ping' => $this->resultado($mensaje['id'], (object) []),
            'tools/list' => $this->resultado($mensaje['id'], ['tools' => HerramientasCrm::lista($request->user())]),
            'tools/call' => $this->llamar($request, $mensaje['id'], $params),
            default => $this->error($mensaje['id'], -32601, "Método no soportado: {$mensaje['method']}"),
        };
    }

    /** GET abriría un flujo SSE; este servidor no lo usa. */
    public function sinFlujo(): Response
    {
        return response('', 405, ['Allow' => 'POST']);
    }

    private function inicio(array $params): array
    {
        $pedida = $params['protocolVersion'] ?? null;

        return [
            'protocolVersion' => in_array($pedida, self::VERSIONES, true) ? $pedida : self::VERSIONES[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'juancker-crm', 'title' => 'CRM de Juancker', 'version' => '1.0.0'],
            'instructions' => 'CRM de prospección por correo. Las fechas van en hora de la Ciudad de México. '
                .'Ninguna herramienta manda correos: los envíos salen solos de lunes a sábado (9:30, 9:45 y 10:15) '
                .'y dejar_borrador sólo deja el texto para revisarlo. Antes de cambiar algo, revisa la ficha con ver_prospecto.',
        ];
    }

    private function llamar(Request $request, mixed $id, array $params): JsonResponse
    {
        $nombre = $params['name'] ?? null;
        if (! is_string($nombre) || ! HerramientasCrm::existe($nombre)) {
            return $this->error($id, -32602, 'Herramienta desconocida: '.(is_string($nombre) ? $nombre : '(sin nombre)'));
        }

        return $this->resultado($id, HerramientasCrm::llamar($request->user(), $nombre, (array) ($params['arguments'] ?? [])));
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
