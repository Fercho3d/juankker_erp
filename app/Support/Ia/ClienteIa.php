<?php

namespace App\Support\Ia;

use Anthropic\Bedrock\MantleClient;
use Anthropic\Client;
use RuntimeException;

/** El cliente de Claude: Bedrock (Mantle) o la API de Anthropic, según `ia.proveedor`. */
class ClienteIa
{
    public static function configurado(): bool
    {
        return config('ia.proveedor') === 'bedrock'
            ? (bool) config('ia.bedrock_api_key')
            : (bool) config('services.anthropic.key');
    }

    /** El id del modelo como lo pide el proveedor (Bedrock lleva el prefijo `anthropic.`). */
    public static function modelo(): string
    {
        $modelo = (string) config('ia.modelo');

        return config('ia.proveedor') === 'bedrock' && ! str_contains($modelo, 'anthropic.') ? 'anthropic.'.$modelo : $modelo;
    }

    public static function crear(): MantleClient|Client
    {
        if (! self::configurado()) {
            throw new RuntimeException('Falta la llave de IA (AWS_BEARER_TOKEN_BEDROCK o ANTHROPIC_API_KEY).');
        }

        return config('ia.proveedor') === 'bedrock'
            ? new MantleClient(apiKey: config('ia.bedrock_api_key'), awsRegion: config('ia.region'))
            : new Client(apiKey: config('services.anthropic.key'));
    }
}
