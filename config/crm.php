<?php

/*
| Envío diario automático a prospectos (`crm:enviar-diario`). Sólo corre para
| la organización dueña del buzón (`CRM_ENVIO_ORGANIZACION`). Cada campaña
| activa escribe a su público con su propio cupo; `:lista` se reemplaza según
| el sector del prospecto y `:empresa` con su nombre como va en un saludo.
|
| Públicos: `con_web` (página propia o correo con dominio propio), `sin_web`
| (sin página y con correo de Gmail, Hotmail, etc.) y `todos`. `giros` acota a
| esos giros y `excluir_giros` los deja fuera.
*/

/*
| Segmentos por giro (texto del DENUE, se compara con LIKE): cada uno tiene su
| campaña con su propia oferta, y las genéricas no les escriben.
*/
$girosAutotransporte = ['autotransporte', 'mudanzas', 'grúa'];
$girosAgentesDeCarga = ['intermediación para el transporte de carga', 'agencias aduanales'];
$girosContables = ['contabilidad'];

/*
| Enfoque: la zona de Guadalajara contesta unas diez veces más que
| Aguascalientes (dic 2026), así que las campañas con `primero` le escriben
| antes que a nadie; después van los locales si la campaña los pone primero.
*/
$zonaGuadalajara = ['Guadalajara', 'Zapopan', 'San Pedro Tlaquepaque', 'Tlaquepaque', 'Tonalá', 'Tlajomulco de Zúñiga', 'El Salto'];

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
            'por_dia' => (int) env('CRM_AUTOENVIO_POR_DIA', 5),
            'publico' => 'con_web',
            'excluir_giros' => [...$girosAutotransporte, ...$girosAgentesDeCarga, ...$girosContables],
            // Primero la zona de Guadalajara, luego Aguascalientes (atención en
            // persona), y no a donde queda demasiado lejos para ir.
            'primero' => $zonaGuadalajara,
            'locales_primero' => true,
            'excluir_municipios' => ['Puerto Vallarta'],
            'asunto' => 'Juancker · Desarrollo de software a la medida',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker.

                Desarrollamos sistemas que concentran :lista en un solo lugar, ya sea partiendo de un ERP que tenemos en producción o construyéndolos a la medida de su forma de trabajar. La idea es automatizar su operación para que el equipo deje de capturar lo mismo dos veces.

                Además, lo potenciamos con inteligencia artificial: un asistente al que su equipo le pregunta por escrito («¿qué pedidos faltan de facturar?») y contesta con los datos del sistema, y un chatbot de WhatsApp que atiende a sus clientes a cualquier hora.

                :atencion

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

        // Despachos contables: los planes Despacho Inicial y Despacho. En el DENUE
        // no traen sector, así que la lista va con '*' (cualquier sector).
        // `:precio` sale de `plan` y dice la fecha de la oferta sólo si sigue.
        'despachos' => [
            'por_dia' => (int) env('CRM_DESPACHOS_POR_DIA', 10),
            'publico' => 'todos',
            'giros' => $girosContables,
            'plan' => 'despacho_inicial',
            'primero' => $zonaGuadalajara,
            'locales_primero' => true,
            'asunto' => 'Juancker · Contabilidad de sus clientes en la nube',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker.

                Tenemos en producción un sistema contable en la nube hecho para despachos. En un solo lugar llevan :lista:

                - Descarga masiva del SAT con la e.firma de cada RFC y pólizas automáticas desde los CFDI
                - Contabilidad electrónica (catálogo, balanza y pólizas), DIOT y papel de trabajo de ISR e IVA
                - Conciliación bancaria, estados financieros y un tablero con lo que falta declarar de cada cliente
                - Un portal donde cada cliente consulta sus resultados e impuestos

                Si hoy trabajan con CONTPAQi, el catálogo, los saldos y las pólizas se pasan desde los XML de contabilidad electrónica.

                :precio

                :atencion

                ¿Les parece una demostración de 20 minutos en línea, con un RFC de ejemplo?

                Quedo atento a sus comentarios.

                :firma
                TXT,
            'listas' => [
                '*' => 'la contabilidad de todos sus clientes',
            ],
            'seguimiento' => [
                2 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Les escribí hace unos días: soy Fernando Salas, de Juancker. Tenemos un sistema contable en la nube para despachos que concentra :lista, con la descarga del SAT y las pólizas automáticas.

                    ¿Tendrían 20 minutos esta semana o la siguiente para enseñárselo en línea con un RFC de ejemplo?

                    Quedo atento a sus comentarios.

                    Saludos,
                    Fernando Salas
                    Juancker · Desarrollo de software
                    Tel. 449 932 6936
                    TXT,
                3 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Este es mi último correo, no quiero ser insistente.

                    Si más adelante quieren llevar :lista en un solo sistema, pueden verlo en https://erp.juancker.com o responder este correo y con gusto se los enseño.

                    Que tengan buena semana.

                    Fernando Salas
                    Juancker · Desarrollo de software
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

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker, :cerca.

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
        // Transportistas: se les ofrece el desarrollo a la medida (no un producto
        // con nombre), con ejemplos de lo que se les puede construir.
        'transporte_carga' => [
            'por_dia' => (int) env('CRM_TRANSPORTE_POR_DIA', 3),
            'publico' => 'todos',
            'giros' => $girosAutotransporte,
            'primero' => $zonaGuadalajara,
            'locales_primero' => true,
            'asunto' => 'Juancker · Sistema para empresas de autotransporte',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker.

                Desarrollamos sistemas a la medida para empresas de autotransporte, hechos sobre su forma de trabajar para concentrar :lista en un solo lugar. Por ejemplo:

                - Viajes y cotizaciones sobre sus rutas, con tarifa, costos y diésel
                - Operadores, tractores y cajas, con la liquidación de cada operador
                - Mantenimiento de las unidades en taller
                - La factura CFDI 4.0 de cada viaje y su cobranza

                Empezamos por lo que hoy más les cuesta y lo vamos ampliando, sin que tengan que cambiar todo de golpe.

                Además, lo potenciamos con inteligencia artificial: un asistente al que su equipo le pregunta por escrito («¿qué viajes faltan de facturar?») y contesta con los datos del sistema, y un chatbot de WhatsApp que atiende a sus clientes a cualquier hora.

                :atencion

                ¿Les parece una reunión breve, en sus oficinas o en línea, para conocer cómo controlan hoy sus viajes y ver qué les conviene automatizar?

                Quedo atento a sus comentarios.

                :firma
                TXT,
            'listas' => [
                'Transporte' => 'viajes, operadores, diésel y facturación',
            ],
            'seguimiento' => [
                2 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Les escribí hace unos días: soy Fernando Salas, de Juancker. Desarrollamos sistemas a la medida para empresas de autotransporte que concentran :lista en un solo lugar.

                    ¿Tendrían un espacio esta semana o la siguiente para platicar cómo trabajan hoy, en persona o en línea?

                    Quedo atento a sus comentarios.

                    Saludos,
                    Fernando Salas
                    Juancker · Software a la medida
                    Tel. 449 932 6936
                    TXT,
                3 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Este es mi último correo, no quiero ser insistente.

                    Si más adelante quieren llevar :lista en un solo sistema hecho a su medida, basta con responder este correo o llamar al 449 932 6936.

                    Que tengan buena semana.

                    Fernando Salas
                    Juancker · Software a la medida
                    TXT,
            ],
        ],

        // Agentes de carga y agencias aduanales: también desarrollo a la medida.
        'agentes_carga' => [
            'por_dia' => (int) env('CRM_AGENTES_CARGA_POR_DIA', 2),
            'publico' => 'todos',
            'giros' => $girosAgentesDeCarga,
            'primero' => $zonaGuadalajara,
            'locales_primero' => true,
            'asunto' => 'Juancker · Sistema para agentes de carga',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker.

                Desarrollamos sistemas a la medida para agentes de carga y agencias aduanales, hechos sobre su forma de trabajar para concentrar :lista en un solo lugar. Por ejemplo:

                - Embarques y contenedores, con su lista de continuidad
                - Costos por proveedor y utilidad de cada embarque
                - Facturación CFDI 4.0 con timbrado, solicitudes de pago y cobranza
                - Un portal donde sus clientes y proveedores consultan lo suyo

                Empezamos por lo que hoy más les cuesta y lo vamos ampliando, sin que tengan que cambiar todo de golpe.

                Además, lo potenciamos con inteligencia artificial: un asistente al que su equipo le pregunta por escrito («¿qué embarques siguen sin cobrar?») y contesta con los datos del sistema, y un chatbot de WhatsApp que atiende a sus clientes a cualquier hora.

                :atencion

                ¿Les parece una reunión breve, en sus oficinas o en línea, para conocer cómo controlan hoy sus embarques y ver qué les conviene automatizar?

                Quedo atento a sus comentarios.

                :firma
                TXT,
            'listas' => [
                'Transporte' => 'embarques, costos por proveedor y facturación',
            ],
            'seguimiento' => [
                2 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Les escribí hace unos días: soy Fernando Salas, de Juancker. Desarrollamos sistemas a la medida para agentes de carga que concentran :lista en un solo lugar.

                    ¿Tendrían un espacio esta semana o la siguiente para platicar cómo trabajan hoy, en persona o en línea?

                    Quedo atento a sus comentarios.

                    Saludos,
                    Fernando Salas
                    Juancker · Software a la medida
                    Tel. 449 932 6936
                    TXT,
                3 => <<<'TXT'
                    Buen día, equipo :empresa:

                    Este es mi último correo, no quiero ser insistente.

                    Si más adelante quieren llevar :lista en un solo sistema hecho a su medida, basta con responder este correo o llamar al 449 932 6936.

                    Que tengan buena semana.

                    Fernando Salas
                    Juancker · Software a la medida
                    TXT,
            ],
        ],

        // Negocios sin página propia y con correo gratuito. Sale en su propio
        // horario (ver Kernel), aparte del envío de las 09:30.
        'pagina_web' => [
            'por_dia' => (int) env('CRM_PAGINA_WEB_POR_DIA', 20),
            'publico' => 'sin_web',
            'primero' => $zonaGuadalajara,
            'excluir_giros' => [...$girosAutotransporte, ...$girosAgentesDeCarga, ...$girosContables],
            'asunto' => 'Una página web para :empresa',
            'cuerpo' => <<<'TXT'
                Buen día, equipo :empresa:

                Soy Fernando Salas, desarrollador de software; actualmente estoy liderando mi empresa Juancker, :cerca.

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
    | Muestra de página web (`crm:muestra-web`) para quien contesta a la campaña
    | `pagina_web`. Contenido de ejemplo por sector; lo demás sale del prospecto.
    */
    'muestra_web' => [
        'sectores' => [
            'Comercio al por menor' => ['color' => '#2563eb', 'titular' => 'Lo que necesita, en un solo lugar', 'servicios' => [
                ['Surtido completo', 'Encuentre lo que busca sin dar vueltas.'],
                ['Precios justos', 'Calidad al precio correcto, todos los días.'],
                ['Pedidos por WhatsApp', 'Pregunte, aparte y pase a recoger.'],
                ['Atención personalizada', 'Le orientamos para que se lleve lo correcto.'],
            ]],
            'Comercio al por mayor' => ['color' => '#0f766e', 'titular' => 'Surtimos a su negocio', 'servicios' => [
                ['Precios de mayoreo', 'Mejores condiciones mientras más compra.'],
                ['Entregas programadas', 'Llevamos su pedido hasta su negocio.'],
                ['Pedidos por WhatsApp', 'Mande su lista y se la cotizamos.'],
                ['Cotizaciones rápidas', 'Respuesta el mismo día.'],
            ]],
            'Manufactura' => ['color' => '#334155', 'titular' => 'Fabricamos con calidad y a tiempo', 'servicios' => [
                ['Producción a la medida', 'Adaptamos cada pedido a lo que necesita.'],
                ['Control de calidad', 'Revisamos cada pieza antes de entregar.'],
                ['Cotizaciones rápidas', 'Envíenos sus especificaciones y le respondemos.'],
                ['Entregas puntuales', 'Cumplimos los tiempos que acordamos.'],
            ]],
            'Restaurantes y hoteles' => ['color' => '#b91c1c', 'titular' => 'Lo esperamos con la mesa puesta', 'servicios' => [
                ['Nuestro menú', 'Platillos preparados al momento.'],
                ['Para llevar', 'Haga su pedido por WhatsApp y pase por él.'],
                ['Reservaciones', 'Aparte su mesa para usted y los suyos.'],
                ['Eventos', 'Celebre con nosotros: cotice su evento.'],
            ]],
            'Talleres y reparación' => ['color' => '#c2410c', 'titular' => 'Lo dejamos funcionando como nuevo', 'servicios' => [
                ['Diagnóstico', 'Le decimos qué tiene y cuánto cuesta antes de empezar.'],
                ['Reparación y mantenimiento', 'Trabajo garantizado.'],
                ['Refacciones', 'Conseguimos la pieza que necesita.'],
                ['Presupuesto sin compromiso', 'Pídalo por WhatsApp.'],
            ]],
            'Construcción' => ['color' => '#a16207', 'titular' => 'Construimos lo que imagina', 'servicios' => [
                ['Obra nueva', 'Del proyecto a la entrega de llaves.'],
                ['Remodelaciones', 'Renovamos casas, locales y oficinas.'],
                ['Proyectos a la medida', 'Diseñamos según su espacio y presupuesto.'],
                ['Presupuesto sin compromiso', 'Visitamos su obra y le cotizamos.'],
            ]],
            'Transporte' => ['color' => '#1d4ed8', 'titular' => 'Su carga, a tiempo y segura', 'servicios' => [
                ['Fletes locales y foráneos', 'Llevamos su mercancía a donde la necesite.'],
                ['Carga y descarga', 'Personal y equipo para maniobras.'],
                ['Seguimiento del envío', 'Le avisamos en cada etapa del viaje.'],
                ['Cotización inmediata', 'Díganos origen y destino.'],
            ]],
        ],
        'otro' => ['color' => '#4338ca', 'titular' => 'Atención directa y de confianza', 'servicios' => [
            ['Atención personalizada', 'Le atendemos como se merece.'],
            ['Cotizaciones rápidas', 'Respuesta el mismo día.'],
            ['Pedidos por WhatsApp', 'Escríbanos y le ayudamos.'],
            ['Experiencia', 'Conocemos bien nuestro oficio.'],
        ]],
        // Prefijos del giro del DENUE que sobran en un titular.
        'prefijos_giro' => ['Comercio al por menor de ', 'Comercio al por mayor de ', 'Comercio al por menor en ', 'Fabricación de ', 'Elaboración de ', 'Reparación y mantenimiento de ', 'Servicios de '],
    ],

    /*
    | Seguimiento automático (`crm:seguimiento`) a quien recibió el primer correo
    | y no contestó: sale en el mismo hilo, con el texto de la campaña con la que
    | salió el primero. Se detiene si el prospecto responde, cambia de etapa o
    | alguien lo atiende.
    */
    'seguimiento' => [
        'por_dia' => (int) env('CRM_SEGUIMIENTO_POR_DIA', 60),

        // Días desde el primer correo para cada toque.
        'dias' => [2 => 3, 3 => 7],
    ],

    /*
    | A quién vale la pena llamar cuando no contesta los correos: empresas
    | locales medianas de giros donde decide el dueño. Al resto no se le agenda
    | llamada. Las llamadas van en los días y horas libres para citas.
    */
    // Tarjeta de servicios al estilo del flyer (ERP, IA, ciberseguridad) al final
    // del primer correo, en HTML. Apagada sale sólo en las pruebas.
    'tarjeta' => [
        'activa' => (bool) env('CRM_TARJETA', false),
        'sin' => ['pagina_web'],
    ],

    'llamadas' => [
        // Apagado: por ahora todo es por correo y sólo se llama a quien ya
        // confirmó una reunión (eso se agenda a mano).
        'activas' => (bool) env('CRM_LLAMADAS', false),
        'sectores' => ['Transporte', 'Comercio al por mayor', 'Construcción'],
        'personal_min' => 31,
        'personal_max' => 250,
        'dias' => [2, 3, 5],          // martes, miércoles y viernes (ISO)
        'horas' => ['11:00', '11:30', '12:00', '12:30'],
        'por_semana' => 10,
        'sin_llamadas' => ['12-24', '12-25', '12-31', '01-01'], // mes-día
        'dias_habiles_despues' => 10, // tras el primer correo: ya salieron los 3
    ],

    /*
    | MCP del CRM por OAuth (Claude en la web, escritorio y celular). Sólo se
    | aceptan redirecciones a estos hosts por https, y a localhost por http.
    */
    'mcp' => [
        'oauth' => [
            'hosts' => ['claude.ai', 'claude.com'],
            'acceso_minutos' => (int) env('MCP_OAUTH_ACCESO_MINUTOS', 480),
            'refresco_dias' => (int) env('MCP_OAUTH_REFRESCO_DIAS', 60),
        ],
    ],
];
