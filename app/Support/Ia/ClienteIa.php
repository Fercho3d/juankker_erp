<?php

namespace App\Support\Ia;

use Anthropic\Bedrock\Client as BedrockClient;
use Anthropic\Client;
use RuntimeException;

/**
 * El cliente de Claude: Bedrock (bedrock-runtime, con llave de Bedrock) o la
 * API de Anthropic, según `ia.proveedor`. Los modelos 5.x en Bedrock sólo
 * se llaman por perfil de inferencia: `us.anthropic.claude-haiku-5-5`.
 */
class ClienteIa
{
    public static function configurado(): bool
    {
        return config('ia.proveedor') === 'bedrock'
            ? (bool) config('ia.bedrock_api_key')
            : (bool) config('services.anthropic.key');
    }

    /** El id del modelo como lo pide el proveedor (en Bedrock, con el perfil de inferencia). */
    public static function modelo(): string
    {
        $modelo = (string) config('ia.modelo');

        return config('ia.proveedor') === 'bedrock' && ! str_contains($modelo, 'anthropic.')
            ? config('ia.perfil').'.anthropic.'.$modelo
            : $modelo;
    }

    public static function crear(): Client
    {
        if (! self::configurado()) {
            throw new RuntimeException('Falta la llave de IA (AWS_BEARER_TOKEN_BEDROCK o ANTHROPIC_API_KEY).');
        }

        return config('ia.proveedor') === 'bedrock'
            ? BedrockClient::withApiKey(config('ia.bedrock_api_key'), config('ia.region'))
            : new Client(apiKey: config('services.anthropic.key'));
    }

    /** «Claude Haiku 4.5» a partir de un id como us.anthropic.claude-haiku-4-5-20251001-v1:0. */
    public static function nombre(?string $modelo): string
    {
        if ($modelo && preg_match('/claude-([a-z]+)-(\d+)(?:-(\d{1,2}))?(?!\d)/', $modelo, $m)) {
            return 'Claude '.ucfirst($m[1]).' '.$m[2].(isset($m[3]) && $m[3] !== '' ? '.'.$m[3] : '');
        }

        return (string) $modelo;
    }
}
