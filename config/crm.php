<?php

/*
| Envío diario automático a prospectos (`crm:enviar-diario`). Sólo corre para
| la organización dueña del buzón (`CRM_ENVIO_ORGANIZACION`). Cada campaña
| activa escribe a su público con su propio cupo; `:lista` se reemplaza según
| el sector del prospecto y `:empresa` con su nombre como va en un saludo.
|
| Públicos: `con_web` (página propia o correo con dominio propio) y `sin_web`
| (sin página y con correo de Gmail, Hotmail, etc.).
*/

/** Firma del primer correo: se sustituye en `:firma`. */
$firma = <<<'TXT'
    Saludos,
    Fernando Salas
    Juancker · Desarrollo de software
    Tel. 449 932 6936 · contacto@juancker.com
    https://juancker.com
    TXT;

return [
    'envio_diario' => [
        'firma' => $firma,
        'pausa_segundos' => (int) env('CRM_AUTOENVIO_PAUSA', 20),

        // Buzones que no llegan a quien decide una compra.
        'omitir_correos' => ['reclutamiento', 'rrhh', 'rh@', 'empleo', 'vacante', 'curriculum', 'bolsadetrabajo'],
    ],

    'campanas' => [
        // La primera campaña: empresas con página o dominio propio.
        'software' => [
            'por_dia' => (int) env('CRM_AUTOENVIO_POR_DIA', 10),
            'publico' => 'con_web',
            'asunto' => 'Juancker · Desarrollo de software a la medida',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker.

                Desarrollamos sistemas que concentran :lista en un solo lugar, ya sea partiendo de un ERP que tenemos en producción o construyéndolos a la medida de su forma de trabajar. La idea es automatizar su operación para que el equipo deje de capturar lo mismo dos veces.

                Al estar aquí mismo en Aguascalientes, la atención es directa y en persona.

                Me gustaría agendar una reunión breve, en sus oficinas o en línea, para conocer cómo trabajan hoy y ver en qué les podemos ayudar.

                Quedo atento a sus comentarios.

                :firma
                TXT,
            'listas' => [
                'Construcción' => 'compras, inventario, nómina y costos por obra',
                'Manufactura' => 'compras, producción, inventario y facturación CFDI 4.0',
                'Comercio al por mayor' => 'inventario, compras, ventas y facturación CFDI 4.0',
                'Comercio al por menor' => 'punto de venta, inventario, compras y facturación CFDI 4.0',
                'Transporte' => 'gastos por unidad, cuentas por cobrar y facturación CFDI 4.0',
            ],
            'seguimiento' => [
                2 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Les escribí hace unos días para presentarme: soy Fernando Salas, de Juancker, y desarrollamos sistemas que concentran :lista en un solo lugar.

                    Sé que el correo se pierde entre lo urgente, por eso lo retomo. ¿Tendrían un espacio para una reunión breve, en persona o en línea, en los próximos días?

                    Quedo atento a sus comentarios.

                    Saludos,
                    Fernando Salas
                    Juancker · Software a la medida
                    Tel. 449 932 6936
                    TXT,
                3 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Este es mi último correo, no quiero ser insistente.

                    Si más adelante necesitan ordenar :lista, con gusto los visito: basta con responder este correo o llamar al 449 932 6936.

                    Que tengan buena semana.

                    Fernando Salas
                    Juancker · Software a la medida
                    TXT,
            ],
        ],

        // Mismo público que la de software. Apagada hasta tener el demo listo.
        'whatsapp' => [
            'por_dia' => (int) env('CRM_WHATSAPP_POR_DIA', 0),
            'publico' => 'con_web',
            'asunto' => 'Juancker · Atención por WhatsApp con inteligencia artificial',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker, aquí en Aguascalientes.

                Instalamos asistentes de WhatsApp con inteligencia artificial que contestan a sus clientes al momento, a cualquier hora: :lista. Cuando la conversación necesita a una persona, se la pasan a su equipo con todo el contexto.

                El asistente aprende de sus precios, productos y políticas, y su equipo deja de contestar lo mismo todo el día.

                ¿Les interesaría verlo funcionando? En 15 minutos, en sus oficinas o en línea, les muestro un ejemplo con información de su giro.

                Quedo atento a sus comentarios.

                :firma
                TXT,
            'listas' => [
                'Construcción' => 'cotizaciones, servicios y citas para visita de obra',
                'Manufactura' => 'cotizaciones, estatus de pedidos y tiempos de entrega',
                'Comercio al por mayor' => 'precios, existencias, pedidos y estatus de entrega',
                'Comercio al por menor' => 'precios, existencias, horarios y apartados',
                'Transporte' => 'cotizaciones, rastreo de envíos y horarios',
            ],
            'seguimiento' => [
                2 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Les escribí hace unos días: instalamos asistentes de WhatsApp con inteligencia artificial que contestan a sus clientes :lista al momento, y le pasan a su equipo lo que necesita a una persona.

                    ¿Tendrían 15 minutos esta semana o la próxima para verlo funcionando, en persona o en línea?

                    Saludos,
                    Fernando Salas
                    Juancker · Desarrollo de software
                    Tel. 449 932 6936
                    TXT,
                3 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Este es mi último correo, no quiero ser insistente.

                    Si más adelante quieren que WhatsApp conteste :lista sin ocupar a nadie del equipo, basta con responder este correo o llamar al 449 932 6936.

                    Que tengan buena semana.

                    Fernando Salas
                    Juancker · Desarrollo de software
                    TXT,
            ],
        ],

        // Negocios sin página propia y con correo gratuito. Sale en su propio
        // horario (ver Kernel), aparte del envío de las 09:30.
        'pagina_web' => [
            'por_dia' => (int) env('CRM_PAGINA_WEB_POR_DIA', 10),
            'publico' => 'sin_web',
            'asunto' => 'Una página web para :empresa',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker, aquí en Aguascalientes.

                Por lo que vi en el directorio de empresas, su negocio aún no tiene página web propia. Hoy la mayoría de los clientes buscan en Google antes de llamar o visitar, y ahí esperan encontrar :lista.

                Les podemos ayudar con:

                - Una página web sencilla y profesional, que se ve bien en el celular
                - Correo institucional con el nombre de su negocio (por ejemplo, ventas@sunegocio.com), en lugar de una cuenta gratuita
                - Botón directo a su WhatsApp y su ubicación en Google Maps

                Queda lista en pocos días y nosotros nos encargamos de todo: el dominio, el hospedaje y el correo.

                Si les interesa, con gusto les preparo una muestra de cómo se vería la suya, sin compromiso.

                :firma
                TXT,
            'listas' => [
                'Comercio al por menor' => 'qué venden, sus horarios y cómo llegar',
                'Comercio al por mayor' => 'su catálogo, sus condiciones de mayoreo y cómo hacer un pedido',
                'Manufactura' => 'qué fabrican, con qué clientes trabajan y cómo pedir una cotización',
                'Restaurantes y hoteles' => 'su menú, sus horarios y cómo reservar',
                'Talleres y reparación' => 'sus servicios, sus horarios y cómo llegar',
                'Construcción' => 'sus obras, sus servicios y cómo pedir una cotización',
                'Transporte' => 'sus rutas, sus servicios y cómo pedir una cotización',
            ],
            'seguimiento' => [
                2 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Les escribí hace unos días para ofrecerles una página web sencilla para su negocio, con correo institucional a su nombre y botón directo a WhatsApp.

                    Mi oferta de prepararles una muestra sin compromiso sigue en pie. ¿Se las mando?

                    Saludos,
                    Fernando Salas
                    Juancker · Desarrollo de software
                    Tel. 449 932 6936
                    TXT,
                3 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Este es mi último correo, no quiero ser insistente.

                    Si más adelante quieren que sus clientes los encuentren en Google con :lista, basta con responder este correo o llamar al 449 932 6936.

                    Que tengan buena semana.

                    Fernando Salas
                    Juancker · Desarrollo de software
                    TXT,
            ],
        ],
    ],

    /*
    | Seguimiento automático (`crm:seguimiento`) a quien recibió el primer correo
    | y no contestó: sale en el mismo hilo, con el texto de la campaña con la que
    | salió el primero. Se detiene si el prospecto responde, cambia de etapa o
    | alguien lo atiende.
    */
    'seguimiento' => [
        'por_dia' => (int) env('CRM_SEGUIMIENTO_POR_DIA', 20),

        // Días desde el primer correo para cada toque.
        'dias' => [2 => 3, 3 => 7],
    ],
];
