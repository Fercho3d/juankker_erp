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

    // Haiku 4.5 (US$1 / US$5 por millón): el más económico que la cuenta de AWS
    // tiene habilitado. Cuando AWS habilite Haiku 5.5 (US$0.10 / US$0.50), pon
    // IA_MODELO=claude-haiku-5-5 en el .env.
    'modelo' => env('IA_MODELO', 'claude-haiku-4-5-20251001-v1:0'),
    'esfuerzo' => env('IA_ESFUERZO', 'medium'), // low | medium | high
    'max_tokens' => 16000,
    'vueltas' => 12, // llamadas a herramientas por mensaje, como tope

    // Dólares por millón de tokens: entrada, salida, lectura de caché, escritura de caché.
    // Revisa que coincidan con lo que te cobra AWS: https://aws.amazon.com/bedrock/pricing/
    // Se usa la primera clave contenida en el nombre del modelo: las versiones
    // específicas van antes que la familia.
    'precios_usd' => [
        'haiku-4-5' => [1.00, 5.00, 0.10, 1.25],
        'sonnet-4' => [3.00, 15.00, 0.30, 3.75],
        'opus-4' => [5.00, 25.00, 0.50, 6.25],
        'opus' => [4.00, 20.00, 0.20, 5.00],
        'sonnet' => [2.00, 10.00, 0.10, 2.50],
        'haiku' => [0.10, 0.50, 0.01, 0.125],
    ],
    // Haiku 5.5 cobra más cuando la petición pasa de 100 mil tokens de entrada.
    'umbral_largo' => 100_000,
    'precios_usd_largo' => [
        'haiku-5' => [0.50, 2.50, 0.05, 0.625],
    ],

    // Lo que se cobra = costo de AWS en pesos × margen × IVA. Con 1.3 la ganancia
    // es 30 % sobre lo que cobra AWS (cubre el servidor, la base de datos y el
    // sistema); el IVA se suma aparte porque el saldo se vende con IVA incluido.
    'margen' => (float) env('IA_MARGEN', 1.3),
    'iva' => (float) env('IA_IVA', 1.16),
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
