<?php

return [

    // Google Analytics 4 (sólo páginas públicas, sin sesión). Vacío = no se carga.
    'google' => [
        'analytics' => env('GOOGLE_ANALYTICS_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Cobro de los planes del ERP con Stripe (Checkout, portal y webhook).
    // `php artisan stripe:configurar` llena las tres llaves y la del portal.
    // Timbrado CFDI. La cuenta de cada empresa con el PAC está en `pac_cuentas`;
    // PAC_DRIVER=fake fuerza el PAC simulado (desarrollo y pruebas).
    'pac' => [
        'driver' => env('PAC_DRIVER'),
        // Adicional de cualquier plan: se paga al pedir la activación (precio con IVA incluido).
        'paquete' => ['timbres' => 3001, 'precio' => 5899.0], // IVA incluido
        'dias_activacion' => 7, // días hábiles aproximados para dar de alta un RFC (se le dice al cliente)
        'alertas' => [80, 95], // % de timbres usados en que se avisa por correo
        // Dinvbox (Facturación Moderna). El demo es público, de su documentación:
        // timbra sin validez fiscal y no gasta timbres. Igual que FregoLaravel.
        'dinvbox' => [
            'pruebas' => env('DINVBOX_URL_PRUEBAS', 'https://t1demo.facturacionmoderna.com/timbrado/wsdl'),
            'produccion' => env('DINVBOX_URL_PRODUCCION', 'https://t1.dinvbox.mx/timbrado/wsdl'),
            // El certificado TLS del demo está vencido (dic 2026); producción siempre se verifica.
            'verificar_tls_pruebas' => env('DINVBOX_VERIFICAR_TLS_PRUEBAS', false),
            'demo' => ['rfc' => 'TCM970625MB1', 'usuario' => 'UsuarioPruebasWS', 'password' => 'b9ec2afa3361a59af4b4d102d3f704eabdf097d4'],
        ],
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'portal' => env('STRIPE_PORTAL_CONFIG'),
        'moneda' => 'mxn',
        'iva' => 0.16,
        // Días que se conserva el acceso con un pago rechazado mientras Stripe reintenta.
        'gracia_dias' => 7,
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5'),
        'correos_por_dia' => env('IA_CORREOS_POR_DIA', 10),
    ],

    // Asistente de WhatsApp (API Cloud de Meta + Claude). Cada empresa guarda su
    // número y sus llaves en `whatsapp_cuentas`; aquí sólo va lo común.
    'whatsapp' => [
        // Apagado hasta tener la llave de Anthropic: sin ella el asistente no contesta.
        'activo' => (bool) env('WHATSAPP_IA_ACTIVO', false),
        'graph' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),
        'modelo' => env('WHATSAPP_IA_MODEL', 'claude-haiku-5-5'),
        'por_cliente' => env('WHATSAPP_RESPUESTAS_POR_CLIENTE', 40),
        'por_empresa' => env('WHATSAPP_RESPUESTAS_POR_EMPRESA', 400),
    ],

    // Envío a prospectos desde el ERP con el mailer `prospeccion`. Ese buzón es
    // de una sola empresa, así que sólo esa organización puede usarlo.
    'crm_envio' => [
        'organizacion' => env('CRM_ENVIO_ORGANIZACION'),
        'remitente' => env('CRM_MAIL_USERNAME'),
        'nombre' => env('CRM_MAIL_NOMBRE'),
        'por_dia' => env('CRM_ENVIOS_POR_DIA', 90),
        'reserva_manual' => env('CRM_ENVIOS_MANUALES', 15),
        'imap_host' => env('CRM_IMAP_HOST', 'imap.migadu.com'),
        'imap_password' => env('CRM_MAIL_PASSWORD'),
    ],

    // Aviso interno cuando una empresa se registra en el ERP.
    'avisos' => [
        'registro' => env('ADMIN_NOTIFY_EMAIL'),
        // Cuando un prospecto contesta en persona; sin valor, va al mismo de registro.
        'respuestas' => env('AVISO_RESPUESTAS_EMAIL'),
    ],

    // API del DENUE (INEGI) para los comandos de prospección.
    'denue' => [
        'token' => env('DENUE_TOKEN'),
    ],

    'turnstile' => [
        'site' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET'),
    ],

];
