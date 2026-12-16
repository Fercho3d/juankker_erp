<?php

/*
| Asistente de IA del ERP (Claude en Amazon Bedrock) y su cobro.
|
| Cada respuesta cuesta lo que AWS cobra por los tokens (precios_usd) por el
| tipo de cambio del DOF del día y por el margen. Lo que paga la empresa sale
| primero del cupo mensual de su plan y luego del saldo que recargó. La
| diferencia entre lo cobrado y el costo es la ganancia (superadmin → IA).
*/
return [
    // bedrock: Claude por bedrock-runtime con una llave de Bedrock
    // (AWS_BEARER_TOKEN_BEDROCK). anthropic: la API de Anthropic (ANTHROPIC_API_KEY).
    'proveedor' => env('IA_PROVEEDOR', 'bedrock'),
    'region' => env('IA_AWS_REGION', 'us-west-2'),
    // Perfil de inferencia de Bedrock: us (centros de datos de EE. UU.) o global.
    'perfil' => env('IA_PERFIL', 'us'),
    'bedrock_api_key' => env('AWS_BEARER_TOKEN_BEDROCK'),

    // Haiku 5.5: el más económico (US$0.10 / US$0.50 por millón). Para más
    // razonamiento: claude-sonnet-5-5 (US$2 / US$10) o claude-opus-5-5.
    'modelo' => env('IA_MODELO', 'claude-haiku-5-5'),
    'esfuerzo' => env('IA_ESFUERZO', 'medium'), // low | medium | high
    'max_tokens' => 16000,
    'vueltas' => 12, // llamadas a herramientas por mensaje, como tope

    // Dólares por millón de tokens: entrada, salida, lectura de caché, escritura de caché.
    // Revisa que coincidan con lo que te cobra AWS: https://aws.amazon.com/bedrock/pricing/
    'precios_usd' => [
        'opus' => [4.00, 20.00, 0.20, 5.00],
        'sonnet' => [2.00, 10.00, 0.10, 2.50],
        'haiku' => [0.10, 0.50, 0.01, 0.125],
    ],
    // Haiku cobra más cuando la petición pasa de 100 mil tokens de entrada.
    'umbral_largo' => 100_000,
    'precios_usd_largo' => [
        'haiku' => [0.50, 2.50, 0.05, 0.625],
    ],

    // Lo que se cobra = costo en pesos × margen (IVA incluido en el saldo).
    'margen' => (float) env('IA_MARGEN', 3),
    // Si el DOF no tiene el del día.
    'tipo_cambio' => (float) env('IA_TIPO_CAMBIO', 18.5),

    // Pesos de IA incluidos cada mes, por plan. No se acumulan de un mes a otro.
    'cupo_mensual' => [
        'gratis' => 0,
        'basico' => 30,
        'facturacion' => 30,
        'emprendedor' => 60,
        'despacho_inicial' => 60,
        'profesional' => 150,
        'despacho' => 150,
        'enterprise' => 500,
        'interno' => 1000, // Juancker
    ],

    // Recargas en pesos, IVA incluido. El saldo recargado no vence.
    'paquetes' => [100, 250, 500, 1000],
];
