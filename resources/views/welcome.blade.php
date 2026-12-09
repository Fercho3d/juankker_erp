@extends('layouts.app')
@push('styles')<link rel="stylesheet" href="{{ asset('css/landing.css') }}?v=10">@endpush
@section('seo_titulo', __('Juancker ERP: punto de venta, facturación CFDI 4.0 y contabilidad en la nube'))
@section('seo_descripcion', __('ERP en la nube para México: punto de venta, inventario, CRM y facturación CFDI 4.0, y contabilidad para despachos con descarga del SAT, DIOT y contabilidad electrónica.'))

@section('content')
@php
    // Íconos de trazo (24x24), dibujados aquí para no depender de una fuente de íconos.
    $i = [
        'pos' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M7 20h10M12 16v4M7 8h10M7 12h5"/>',
        'caja' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
        'recibo' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'cfdi' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="m9 15 2 2 4-4"/>',
        'crm' => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        'sat' => '<path d="M4 20h16M7 16v-5M11 16V7M15 16v-3M19 16V9"/>',
        'equipo' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.7-3.3 3.3-5.5 6.5-5.5s5.8 2.2 6.5 5.5M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.8c1.9.8 3.1 2.6 3.5 5.2"/>',
        'ia' => '<path d="M10 3l1.6 4.4L16 9l-4.4 1.6L10 15l-1.6-4.4L4 9l4.4-1.6z"/><path d="M18 14l.8 2.2L21 17l-2.2.8L18 20l-.8-2.2L15 17l2.2-.8z"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'flecha' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'tablero' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'campana' => '<path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>',
        'nube' => '<path d="M7 18a4.5 4.5 0 0 1-.5-9A6 6 0 0 1 18 8a4 4 0 0 1 0 10z"/><path d="M12 11v6M9.5 14.5 12 17l2.5-2.5"/>',
        'rayo' => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
        'libro' => '<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 19.5V4.5M8 7h8M8 11h6"/>',
        'calc' => '<rect x="5" y="2.5" width="14" height="19" rx="2"/><path d="M8 6.5h8M8.5 11h.01M12 11h.01M15.5 11h.01M8.5 14.5h.01M12 14.5h.01M15.5 14.5h.01M8.5 18h.01M12 18h3.5"/>',
        'banco' => '<path d="M3 10 12 4l9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18"/>',
        'grafica' => '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 6-7"/>',
        'alerta' => '<path d="M12 3 2.5 20h19z"/><path d="M12 10v4M12 17h.01"/>',
        'edificio' => '<path d="M4 21V5l8-3v19M12 8l8 3v10M2 21h20M8 9h.01M8 13h.01M8 17h.01M16 14h.01M16 18h.01"/>',
        'portal' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'reloj' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'migrar' => '<path d="M4 7h13l-3-3M20 17H7l3 3"/>',
        'escudo' => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.3 7.5 9.5 4.3-1.2 7.5-4.9 7.5-9.5V6z"/><path d="m9 12 2 2 4-4"/>',
        'llave' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M15 8l2 2"/>',
        'candado' => '<rect x="4.5" y="10.5" width="15" height="10" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5M12 14.5v2"/>',
        'servidor' => '<rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/>',
        'lista' => '<path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
        'celular' => '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
        'correo' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6 8.5 7 8.5-7"/>',
        'luna' => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
        'descarga' => '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>',
        'codigo' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M13.5 5l-3 14"/>',
        'chat' => '<path d="M20 15a2 2 0 0 1-2 2H8l-4 4V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2z"/>',
        'subir' => '<path d="M12 21V9M7 14l5-5 5 5M4 4h16"/>',
    ];
    $svg = fn ($k, $w = 22) => '<svg width="'.$w.'" height="'.$w.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$i[$k].'</svg>';
    $correo = config('legal.correo');
    $solicitarDespacho = 'mailto:'.$correo.'?subject='.rawurlencode(__('Quiero el módulo de despacho contable'));
    // Con el plan Despacho activo se contrata desde el registro; sin él, por correo
    // Planes para despachos (clave despacho*) aparte de los del negocio
    $planesDespacho = $planes->filter(fn ($p) => str_starts_with($p->key, 'despacho') && ! $p->solo_anual);
    $planesNegocio = $planes->reject(fn ($p) => str_starts_with($p->key, 'despacho'));
    $planDespacho = $planesDespacho->first();
    // El primer plan del negocio con ERP, CRM y contabilidad: desde ahí es "todo en uno"
    $planTodo = __($planesNegocio->first(fn ($p) => ! array_diff(['crm', 'despacho', 'finanzas'], $p->modules ?? []))?->name ?? 'Profesional');
    $urlDespacho = $planDespacho ? '#planes-despacho' : $solicitarDespacho;
    $textoDespacho = $planDespacho ? __('Ver planes para despachos') : __('Solicitar el despacho');
    $precioDespacho = $planDespacho && $mostrarPrecios ? number_format($planesDespacho->min(fn ($p) => $p->precioMensual()), 0) : null;

    $sellos = [
        ['cfdi', __('CFDI 4.0')],
        ['sat', __('Contabilidad electrónica 1.3')],
        ['lista', __('DIOT 2025')],
        ['nube', __('Descarga masiva del SAT')],
        ['ia', __('Conector para Claude')],
        ['celular', __('Se instala como app')],
    ];
    $modulos = [
        ['pos', '#2563eb', __('Punto de venta'), __('Cobra en segundos con lector de código de barras o pantalla táctil, en efectivo o con tarjeta, e imprime el ticket.')],
        ['caja', '#0891b2', __('Productos e inventario'), __('Variantes por talla, color o lo que necesites, marcas, categorías y existencias que se descuentan solas con cada venta.')],
        ['recibo', '#7c3aed', __('Ventas y clientes'), __('El historial de cada venta y de cada cliente, con sus datos fiscales listos para facturar.')],
        ['tablero', '#4f46e5', __('Tablero de inicio'), __('Al entrar ves las ventas de hoy y del mes, lo más vendido, lo que se está acabando y tus pendientes.')],
        ['cfdi', '#059669', __('Facturación CFDI 4.0'), __('Factura desde la venta con un clic: XML, PDF con QR del SAT, cancelación con motivo y avisos cuando se acaban tus timbres.')],
        ['sat', '#0284c7', __('Tus facturas y declaraciones'), __('Desde el plan :plan: descarga del SAT tus facturas emitidas y recibidas y prepara tus declaraciones con los números a la mano.', ['plan' => $planTodo])],
        ['crm', '#ea580c', __('CRM y seguimiento'), __('Tu embudo de prospectos, los pendientes del día y el seguimiento por correo para que ninguna venta se enfríe.')],
        ['equipo', '#db2777', __('Equipo y permisos'), __('Invita a tu equipo y decide qué ve cada quien: cajero, almacén, vendedor o administrador.')],
    ];
    $flujo = [
        ['pos', __('Vendes'), __('en el punto de venta')],
        ['cfdi', __('Facturas'), __('con CFDI 4.0')],
        ['libro', __('Se contabiliza'), __('póliza por factura y por día')],
        ['calc', __('Declaras'), __('con el papel de trabajo listo')],
    ];
    $despacho = [
        ['campana', __('Tablero de pendientes'), __('Cada cliente con su declaración del mes, la fecha límite y sus alertas por prioridad. Resumen por correo los días 10 y 15.')],
        ['nube', __('Descarga masiva del SAT'), __('Con la e.firma de cada RFC, guardada cifrada, bajas sus facturas emitidas y recibidas sin entrar al portal.')],
        ['rayo', __('Contabilización automática'), __('Cada CFDI se vuelve póliza: ingresos, gastos, pagos, nómina, IEPS, impuestos locales y moneda extranjera. Lo que no se puede queda pendiente con su motivo.')],
        ['libro', __('Catálogo con código agrupador'), __('Plantillas por giro, saldos iniciales, cierre del ejercicio y reglas que recuerdan la cuenta de cada proveedor.')],
        ['sat', __('Contabilidad electrónica y DIOT'), __('XML 1.3 de catálogo, balanza y pólizas validados contra los esquemas oficiales, y el TXT de la DIOT.')],
        ['calc', __('Papel de trabajo de ISR e IVA'), __('Pagos provisionales de 601, 612, 606 y RESICO (también personas morales), con proporción de IVA, PTU y depreciación.')],
        ['banco', __('Conciliación bancaria'), __('Sube el estado de cuenta, liga cada movimiento con su póliza y concilia también cuentas en dólares.')],
        ['grafica', __('Reportes contables'), __('Balanza, auxiliares, diario y mayor, resultados, balance, flujo de efectivo, márgenes, cartera y centros de costo. A Excel o impresos.')],
        ['alerta', __('Estatus SAT y lista 69-B'), __('Revisa cada noche qué facturas se cancelaron y avisa si un proveedor aparece en la lista de operaciones simuladas.')],
        ['edificio', __('Activos, cuotas y nómina'), __('Depreciación con las tasas de ley, cuotas del IMSS e ISN del resumen del SUA y pólizas de nómina desde los recibos.')],
        ['portal', __('Portal para tus clientes'), __('Tus clientes ven sus resultados, impuestos y facturas con un enlace a su correo, sin cuenta y sin poder cambiar nada.')],
        ['reloj', __('Bitácora y respaldos'), __('Quién hizo qué y cuándo en cada cliente, y un ZIP con los XML y la contabilidad de cada ejercicio.')],
    ];
    $seguridad = [
        ['candado', __('Verificación en dos pasos'), __('Con una app de códigos en tu celular, o entra con un código que te llega al correo.')],
        ['llave', __('e.firma en bóveda cifrada'), __('Con una llave que no está en la base de datos ni en el código. Usarla pide confirmar tu identidad.')],
        ['escudo', __('Cada empresa ve sólo lo suyo'), __('Probamos cada pantalla atacándola desde otra cuenta para que nadie vea datos ajenos.')],
        ['servidor', __('En Amazon Web Services'), __('El sistema y tu información corren en servidores de AWS.')],
        ['lista', __('Bitácora de cambios'), __('Lo importante queda registrado con usuario, fecha y detalle.')],
        ['celular', __('Límite de dispositivos'), __('Cada usuario entra en dos navegadores a la vez, para que la contraseña no se comparta.')],
    ];
    $extras = [
        ['descarga', __('Instálalo como app'), __('En la computadora o el celular, sin tienda de apps.')],
        ['luna', __('Modo oscuro'), __('Claro, oscuro o el de tu sistema.')],
        ['portal', __('Español e inglés'), __('Cada usuario elige su idioma.')],
        ['celular', __('Hecho para el celular'), __('Cada pantalla se acomoda a tu teléfono.')],
    ];
    $preguntas = [
        [__('¿Necesito tarjeta para la prueba?'), __('No. Te registras con tu correo y usas el plan Básico durante 14 días. Los demás planes se contratan desde el primer día.')],
        [__('¿Qué pasa cuando termina la prueba?'), __('Para seguir usándolo contratas el plan que te acomode. Si no contratas, tu cuenta queda en pausa y tu información se conserva para cuando regreses.')],
        [__('¿Cuánto cuesta facturar?'), __('La facturación es un adicional de cualquier plan: un paquete de :n timbres por $:p al año con IVA incluido, con el alta de tu RFC, configuración y soporte incluidos. La pides y la pagas desde el sistema y queda lista en aproximadamente :d días hábiles.', ['n' => number_format($paquete['timbres']), 'p' => number_format($paquete['total'], 0), 'd' => config('services.pac.dias_activacion')])],
        [__('Soy contador, ¿cómo contrato el despacho?'), $planDespacho
            ? __('Con los planes para despachos: Despacho Inicial para el contador independiente (hasta 15 RFC) y Despacho para equipos (RFC ilimitados). Te registras, lo pagas y das de alta a tus clientes. Si quieres ayuda para migrar de CONTPAQi, escríbenos a :correo.', ['correo' => $correo])
            : __('El módulo de despacho contable se activa por solicitud: escríbenos a :correo, te lo dejamos listo y te ayudamos a dar de alta a tus clientes.', ['correo' => $correo])],
        [__('¿Puedo traer mi contabilidad de CONTPAQi?'), __('Sí. Sube los XML de contabilidad electrónica (catálogo, balanza y pólizas) y queda tu historial con sus saldos. Si prefieres, nos mandas el respaldo .bak desde el sistema y nosotros hacemos la migración.')],
        [__('¿Es seguro guardar la e.firma?'), __('Se guarda cifrada con una llave aparte de la base de datos, usarla exige verificación en dos pasos y te avisamos por correo cada vez que se da de alta o se quita. Sólo se usa para descargar las facturas del SAT.')],
        [__('¿Cómo funciona con Claude?'), __('Agregas el conector en Claude (web, escritorio o celular), autorizas tu cuenta y le preguntas por escrito. Con el ERP consulta ventas, existencias, clientes, facturas y el CRM, según tu plan; con el despacho, lo que falta por contabilizar, balanzas, impuestos, cartera y DIOT. Puedes desconectarlo cuando quieras.')],
        [__('¿Puedo cambiar de plan o cancelar?'), __('Sí, cuando quieras. Si subes de plan pagas sólo la diferencia por los días que faltan; si cancelas, conservas lo que ya pagaste hasta el final del periodo.')],
        [__('¿Mis datos están seguros?'), __('Cada empresa ve sólo su información, las contraseñas y llaves van cifradas, se respalda todos los días y el sistema corre en servidores de Amazon Web Services. Si hubiera un incidente de seguridad, los términos dicen qué hacemos y en cuánto tiempo te avisamos.')],
        [__('¿Pueden instalarlo en un servidor sólo para nosotros?'), __('Sí. Para empresas grandes lo instalamos en un servidor dedicado, con su propia base de datos, su llave de cifrado, su dominio y acceso restringido a su red. Se cotiza según el tamaño: escríbenos a :correo.', ['correo' => $correo])],
    ];
@endphp

<div class="lp">
    {{-- Portada --}}
    <section class="lp-hero">
        <div class="lp-wrap lp-hero-grid">
            <div>
                <span class="lp-chip">{!! $svg('ia', 15) !!} {{ __('ERP + CRM + Contabilidad, todo en uno') }}</span>
                <h1>{{ __('Vende, factura y lleva la contabilidad') }} <span>{{ __('en un solo sistema.') }}</span></h1>
                <p class="lp-lede">{{ __('Punto de venta, inventario, CRM y facturación CFDI 4.0 para tu negocio, y un módulo completo para despachos contables que llevan muchos RFC. Sin instalar nada.') }}</p>
                <div class="lp-acciones">
                    <a href="{{ route('register') }}" class="lp-btn lp-btn-primario">{{ __('Prueba gratis 14 días') }} {!! $svg('flecha', 18) !!}</a>
                    <a href="#despacho" class="lp-btn lp-btn-sec">{!! $svg('edificio', 18) !!} {{ __('Soy contador') }}</a>
                </div>
                <ul class="lp-confianza">
                    <li>{!! $svg('check', 16) !!} {{ __('Sin tarjeta para la prueba') }}</li>
                    <li>{!! $svg('check', 16) !!} {{ __('Conectado al SAT') }}</li>
                    <li>{!! $svg('check', 16) !!} {{ __('Soporte en Aguascalientes') }}</li>
                </ul>
            </div>

            {{-- Muestra del sistema (ilustrativa) --}}
            <div class="lp-escena" aria-hidden="true">
                <div class="lp-panel">
                    <div class="lp-panel-barra"><i></i><i></i><i></i><span>{{ __('Resumen de hoy') }}</span></div>
                    <div class="lp-panel-kpis">
                        <div><small>{{ __('Ventas') }}</small><b>$18,420</b><em class="sube">+12%</em></div>
                        <div><small>{{ __('Tickets') }}</small><b>64</b><em>{{ __('hoy') }}</em></div>
                        <div><small>{{ __('Facturas') }}</small><b>11</b><em>{{ __('timbradas') }}</em></div>
                    </div>
                    <div class="lp-panel-grafica">@foreach([38, 52, 44, 66, 58, 74, 90] as $h)<span style="height: {{ $h }}%"></span>@endforeach</div>
                    <div class="lp-panel-lista">
                        <div><span class="punto rojo"></span>{{ __('Aceite 5W30 · quedan 3') }}<em>{{ __('Stock bajo') }}</em></div>
                        <div><span class="punto verde"></span>{{ __('Factura A-128 · $2,436.00') }}<em>{{ __('Timbrada') }}</em></div>
                        <div><span class="punto azul"></span>{{ __('Prospecto: Refaccionaria del Centro') }}<em>{{ __('Llamar hoy') }}</em></div>
                    </div>
                </div>
                <div class="lp-flota lp-flota-1"><span style="--c: #059669">{!! $svg('libro', 18) !!}</span><div><b>{{ __('Póliza I-214') }}</b><small>{{ __('Contabilizada sola') }}</small></div></div>
                <div class="lp-flota lp-flota-2"><span style="--c: #7c3aed">{!! $svg('nube', 18) !!}</span><div><b>{{ __('148 CFDI del SAT') }}</b><small>{{ __('Descargados anoche') }}</small></div></div>
            </div>
        </div>
    </section>

    {{-- Lo que cumple --}}
    <div class="lp-sellos">
        <div class="lp-wrap">
            @foreach($sellos as [$icono, $texto])<span>{!! $svg($icono, 18) !!} {{ $texto }}</span>@endforeach
        </div>
    </div>

    {{-- Todo en uno --}}
    <section class="lp-seccion lp-todo" id="todo-en-uno">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <span class="lp-kicker">{{ __('Todo en uno') }}</span>
                <h2>{{ __('ERP, CRM y contabilidad en un solo sistema') }}</h2>
                <p>{{ __('Lo que normalmente son tres programas, con tres licencias y la misma información capturada tres veces, aquí es una sola cuenta desde el plan :plan.', ['plan' => $planTodo]) }}</p>
            </div>
            <div class="lp-pilares">
                <article style="--c: #2563eb">
                    <span>{!! $svg('pos', 30) !!}</span>
                    <h3>{{ __('ERP') }}</h3>
                    <p>{{ __('Punto de venta, inventario, ventas, clientes y facturación CFDI 4.0.') }}</p>
                </article>
                <b class="lp-pilares-mas" aria-hidden="true">+</b>
                <article style="--c: #ea580c">
                    <span>{!! $svg('crm', 30) !!}</span>
                    <h3>{{ __('CRM') }}</h3>
                    <p>{{ __('Embudo de prospectos, pendientes del día y seguimiento por correo.') }}</p>
                </article>
                <b class="lp-pilares-mas" aria-hidden="true">+</b>
                <article style="--c: #059669">
                    <span>{!! $svg('libro', 30) !!}</span>
                    <h3>{{ __('Contabilidad') }}</h3>
                    <p>{{ __('Facturas del SAT, pólizas automáticas, impuestos y reportes.') }}</p>
                </article>
            </div>
            <ul class="lp-todo-beneficios">
                <li>{!! $svg('check', 18) !!} {{ __('El prospecto que ganas en el CRM pasa a ser cliente de ventas.') }}</li>
                <li>{!! $svg('check', 18) !!} {{ __('Lo que vendes y facturas entra solo a la contabilidad.') }}</li>
                <li>{!! $svg('check', 18) !!} {{ __('Un solo acceso para tu equipo, con permisos por área.') }}</li>
            </ul>
        </div>
    </section>

    {{-- Para quién --}}
    <section class="lp-seccion">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <h2>{{ __('Un sistema, dos formas de usarlo') }}</h2>
                <p>{{ __('Para el negocio que vende todos los días y para el contador que lleva la contabilidad de muchos.') }}</p>
            </div>
            <div class="lp-publicos">
                <a href="#negocio" class="lp-publico" style="--c: #2563eb">
                    <span class="lp-publico-ico">{!! $svg('pos', 28) !!}</span>
                    <h3>{{ __('Para tu negocio') }}</h3>
                    <p>{{ __('Vende, controla tu inventario, da seguimiento a tus clientes y factura sin cambiar de sistema.') }}</p>
                    <ul>
                        <li>{!! $svg('check', 16) !!} {{ __('Punto de venta e inventario') }}</li>
                        <li>{!! $svg('check', 16) !!} {{ __('Facturación CFDI 4.0') }}</li>
                        <li>{!! $svg('check', 16) !!} {{ __('CRM y equipo con permisos') }}</li>
                    </ul>
                    <b>{{ __('Ver módulos') }} {!! $svg('flecha', 16) !!}</b>
                </a>
                <a href="#despacho" class="lp-publico" style="--c: #059669">
                    <span class="lp-publico-ico">{!! $svg('edificio', 28) !!}</span>
                    <h3>{{ __('Para despachos contables') }}</h3>
                    <p>{{ __('Todos tus RFC en un tablero: descarga del SAT, pólizas automáticas, impuestos y reportes.') }}</p>
                    <ul>
                        <li>{!! $svg('check', 16) !!} {{ __('Contabilización desde los CFDI') }}</li>
                        <li>{!! $svg('check', 16) !!} {{ __('Contabilidad electrónica y DIOT') }}</li>
                        <li>{!! $svg('check', 16) !!} {{ __('Migración desde CONTPAQi') }}</li>
                    </ul>
                    <b>{{ __('Ver el despacho') }} {!! $svg('flecha', 16) !!}</b>
                </a>
            </div>
        </div>
    </section>

    {{-- Módulos del negocio --}}
    <section class="lp-seccion lp-alt" id="negocio">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <span class="lp-kicker">{{ __('Para tu negocio') }}</span>
                <h2>{{ __('Todo lo que tu negocio usa cada día') }}</h2>
                <p>{{ __('Empieza con lo básico y activa más módulos conforme creces.') }}</p>
            </div>
            <div class="lp-modulos">
                @foreach($modulos as [$icono, $color, $titulo, $texto])
                    <article class="lp-modulo" style="--c: {{ $color }}">
                        <span class="lp-modulo-ico">{!! $svg($icono) !!}</span>
                        <h3>{{ $titulo }}</h3>
                        <p>{{ $texto }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Del ticket a la declaración --}}
    <section class="lp-seccion">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <h2>{{ __('Del ticket a la declaración, sin capturar dos veces') }}</h2>
                <p>{{ __('Liga tu negocio con el módulo de despacho: las facturas timbradas y las ventas cobradas entran solas a la contabilidad.') }}</p>
            </div>
            <ol class="lp-flujo">
                @foreach($flujo as $n => [$icono, $titulo, $texto])
                    <li>
                        <span class="lp-flujo-ico">{!! $svg($icono, 26) !!}<b>{{ $n + 1 }}</b></span>
                        <h3>{{ $titulo }}</h3>
                        <p>{{ $texto }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Despacho contable --}}
    <section class="lp-despacho" id="despacho">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <span class="lp-kicker">{{ __('Para despachos contables') }}</span>
                <h2>{{ __('La contabilidad de todos tus clientes, en un solo tablero') }}</h2>
                <p>{{ __('Del XML a la declaración: descarga, contabiliza, revisa y entrega, con todo lo que pide el SAT.') }}</p>
            </div>
            <div class="lp-dgrid">
                @foreach($despacho as [$icono, $titulo, $texto])
                    <article class="lp-ditem">
                        <span>{!! $svg($icono) !!}</span>
                        <div><h3>{{ $titulo }}</h3><p>{{ $texto }}</p></div>
                    </article>
                @endforeach
            </div>

            <div class="lp-migra">
                <span class="lp-migra-ico">{!! $svg('migrar', 30) !!}</span>
                <div>
                    <h3>{{ __('¿Vienes de CONTPAQi?') }}</h3>
                    <p>{{ __('Sube los XML de contabilidad electrónica y quedan tu catálogo, saldos y pólizas. O mándanos el respaldo .bak desde el sistema y nosotros hacemos la migración.') }}</p>
                </div>
                <a href="{{ $urlDespacho }}" class="lp-btn lp-btn-blanco">{!! $svg($planDespacho ? 'flecha' : 'correo', 18) !!} {{ $textoDespacho }}</a>
            </div>
            <p class="lp-despacho-nota">
                @if($precioDespacho)
                    {{ __('Planes para despachos desde $:p al mes, con IVA y CRM incluidos. ¿Dudas? Escríbenos a :correo.', ['p' => $precioDespacho, 'correo' => $correo]) }}
                @elseif($planDespacho)
                    {{ __('Contrata el plan Despacho desde el registro. ¿Dudas? Escríbenos a :correo.', ['correo' => $correo]) }}
                @else
                    {{ __('El módulo de despacho se activa por solicitud. Escríbenos a :correo y lo dejamos listo con tus clientes.', ['correo' => $correo]) }}
                @endif
            </p>
        </div>
    </section>

    {{-- Comparativa --}}
    @php
        $deVenta = $planesNegocio->reject(fn ($p) => $p->solo_anual || $p->isFree());
        $desde = $mostrarPrecios && $deVenta->isNotEmpty() ? number_format($deVenta->min(fn ($p) => $p->precioMensual()), 0) : null;
        $usuariosErp = $deVenta->max('max_users');
        $filas = [
            [__('ERP, CRM y contabilidad'), __('En una sola cuenta desde el plan :plan', ['plan' => $planTodo]), __('Un programa por área (Comercial, Contabilidad, Nóminas…), cada uno con su licencia'), __('Un programa por área (SAE, COI, NOI…), cada uno con su licencia')],
            [__('ERP: ventas, inventario y punto de venta'), __('Incluido'), __('CONTPAQi Comercial, licencia aparte'), __('Aspel SAE, licencia aparte')],
            [__('Contabilidad de varios RFC'), $planDespacho ? __('Hasta 10 en Enterprise; ilimitados en el plan Despacho') : __('Incluida en el módulo de despacho'), __('CONTPAQi Contabilidad, licencia aparte'), __('Aspel COI, licencia aparte')],
            [__('Dónde se usa'), __('En el navegador y el celular, sin instalar nada'), __('Programa para Windows; en la nube con Escritorio Virtual, que se paga aparte'), __('Programa para Windows')],
            [__('Usuarios incluidos'), $usuariosErp ? __('Hasta :n en un plan', ['n' => $usuariosErp]) : '—', __('1 por licencia; cada usuario extra de Contabilidad cuesta $1,960 al año'), __('1 por licencia; cada usuario extra de COI cuesta $1,719 al año')],
            [__('Precio de lista'), $desde ? __('Desde $:p al mes', ['p' => $desde]).($precioDespacho ? ' · '.__('despachos desde $:p', ['p' => $precioDespacho]) : '') : __('Ver planes'),
                __('Comercial Pro desde $11,704 + Contabilidad $7,180 al año'), __('SAE $13,410 + COI $6,763 al año')],
        ];
    @endphp
    <section class="lp-seccion" id="comparativa">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <span class="lp-kicker">{{ __('Comparativa') }}</span>
                <h2>{{ __('Un sistema en lugar de varios programas') }}</h2>
                <p>{{ __('Así se compara con armarlo con los programas de escritorio más usados en México.') }}</p>
            </div>
            <div class="lp-comparar">
                <table>
                    <thead>
                        <tr><th></th><th class="es-juancker">Juancker</th><th>CONTPAQi</th><th>Aspel</th></tr>
                    </thead>
                    <tbody>
                        @foreach($filas as [$que, $nosotros, $contpaqi, $aspel])
                            <tr>
                                <th scope="row">{{ $que }}</th>
                                <td class="es-juancker">{!! $svg('check', 16) !!} {{ $nosotros }}</td>
                                <td>{{ $contpaqi }}</td>
                                <td>{{ $aspel }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="lp-comparar-nota">{{ __('Precios de lista 2026 con IVA (calculado sobre el precio antes de IVA), publicados por CONTPAQi, Aspel y sus distribuidores, consultados en diciembre de 2026; pueden cambiar. CONTPAQi y Aspel son marcas de sus respectivos dueños.') }}</p>
        </div>
    </section>

    {{-- Claude --}}
    <section class="lp-seccion lp-alt" id="claude">
        <div class="lp-wrap lp-claude">
            <div>
                <span class="lp-kicker">{{ __('Inteligencia artificial') }}</span>
                <h2>{{ __('Tu ERP y tu despacho, dentro de Claude') }}</h2>
                <p class="lp-claude-texto">{{ __('Conecta tu cuenta con Claude como conector y pregúntale por escrito, desde la computadora o el celular. Lee tus datos con los mismos permisos que tienes en el sistema.') }}</p>
                <ul class="lp-claude-lista">
                    <li><span style="--c: #ea580c">{!! $svg('crm', 18) !!}</span><div><b>{{ __('ERP y CRM') }}</b>{{ __('Ventas del periodo, lo más vendido, lo que se está agotando, clientes, facturas emitidas y tus prospectos; da de alta clientes y registra actividades por ti.') }}</div></li>
                    <li><span style="--c: #059669">{!! $svg('edificio', 18) !!}</span><div><b>{{ __('Despacho') }}</b>{{ __('Qué falta por contabilizar, balanzas, impuestos, reportes, cartera y DIOT; con tu permiso elige cuentas y sube XML.') }}</div></li>
                    <li><span style="--c: #2563eb">{!! $svg('codigo', 18) !!}</span><div><b>{{ __('API') }}</b>{{ __('Y si tienes sistemas propios, la misma información por API con tokens de sólo lectura o de escritura.') }}</div></li>
                </ul>
            </div>
            <div class="lp-chat" aria-hidden="true">
                <div class="lp-chat-barra">{!! $svg('ia', 16) !!} Claude <em>{{ __('conectado a Juancker') }}</em></div>
                <p class="yo">{{ __('¿Qué clientes tienen pendiente la declaración de noviembre?') }}</p>
                <div class="el">
                    <p>{{ __('Revisé el tablero del despacho. Son 3:') }}</p>
                    <ul>
                        <li><b>Ferretería Robles</b> · {{ __('12 CFDI sin contabilizar') }}</li>
                        <li><b>Café La Estación</b> · {{ __('falta conciliar el banco') }}</li>
                        <li><b>Transportes Aguila</b> · {{ __('lista para presentar') }}</li>
                    </ul>
                    <p>{{ __('¿Contabilizo los pendientes de Ferretería Robles?') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Seguridad --}}
    <section class="lp-seccion" id="seguridad">
        <div class="lp-wrap">
            <div class="lp-cabeza">
                <h2>{{ __('Tu información, bien guardada') }}</h2>
                <p>{{ __('Manejas facturas, e.firmas y la contabilidad de tus clientes: la seguridad no es opcional.') }}</p>
            </div>
            <div class="lp-seguridad">
                @foreach($seguridad as [$icono, $titulo, $texto])
                    <article><span>{!! $svg($icono) !!}</span><h3>{{ $titulo }}</h3><p>{{ $texto }}</p></article>
                @endforeach
            </div>
            <div class="lp-extras">
                @foreach($extras as [$icono, $titulo, $texto])
                    <div><span>{!! $svg($icono, 20) !!}</span><b>{{ $titulo }}</b><small>{{ $texto }}</small></div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Cómo empiezas --}}
    <section class="lp-seccion lp-alt">
        <div class="lp-wrap">
            <div class="lp-cabeza"><h2>{{ __('Empiezas hoy mismo') }}</h2></div>
            <ol class="lp-pasos">
                <li><b>1</b><h3>{{ __('Crea tu cuenta') }}</h3><p>{{ __('Con tu correo, en un minuto y sin tarjeta.') }}</p></li>
                <li><b>2</b><h3>{{ __('Carga tus productos') }}</h3><p>{{ __('Uno por uno o todos de una vez, con sus precios y existencias.') }}</p></li>
                <li><b>3</b><h3>{{ __('Vende y factura') }}</h3><p>{{ __('Cobra en el punto de venta y factura desde la misma venta.') }}</p></li>
            </ol>
        </div>
    </section>

    {{-- Planes y precios --}}
    @if($planes->isNotEmpty())
        <section class="lp-seccion" id="planes">
            <div class="lp-wrap">
                <div class="lp-cabeza">
                    <h2>{{ __('Planes y precios') }}</h2>
                    <p>{{ __('Precios en pesos mexicanos, IVA incluido. Pago anual: dos meses gratis. El plan Básico lo pruebas 14 días gratis.') }}</p>
                </div>
                @if($mostrarPrecios && ($descuento = $planes->max(fn ($p) => $p->descuento())))
                    <div class="lp-oferta">
                        <b>{{ __('Oferta de lanzamiento: hasta :p% de descuento', ['p' => $descuento]) }}</b>
                        <span>{{ __('Regístrate antes del :fecha y conserva el precio de lanzamiento mientras mantengas tu suscripción, aunque contrates al terminar tu prueba.', ['fecha' => \App\Models\Plan::ofertaHastaTexto()]) }}</span>
                    </div>
                @endif
                @php $hayOferta = $planes->contains(fn ($p) => $p->enOferta()); @endphp
                @foreach([
                    ['planes-negocio', 'pos', __('Para tu negocio'), __('Del punto de venta a la contabilidad de tu empresa.'), $planesNegocio->reject->solo_anual],
                    ['planes-despacho', 'edificio', __('Para despachos contables'), __('La contabilidad de todos tus clientes, con CRM incluido.'), $planesDespacho],
                ] as [$ancla, $icono, $grupo, $bajada, $lista])
                @continue($lista->isEmpty())
                {{-- Con un solo grupo no hace falta separarlo --}}
                @if($planesDespacho->isNotEmpty())
                <div class="lp-planes-grupo" id="{{ $ancla }}">
                    <span class="lp-planes-grupo-icono">{!! $svg($icono, 24) !!}</span>
                    <h3>{{ $grupo }}</h3>
                    <p>{{ $bajada }}</p>
                </div>
                @endif
                <div class="lp-planes">
                    @foreach($lista as $plan)
                        <article class="lp-plan {{ $plan->destacado ? 'destacado' : '' }}">
                            @if($plan->destacado)<span class="lp-plan-etiqueta">{{ __('El más elegido') }}</span>@endif
                            <h3>{{ __($plan->name) }}</h3>
                            @if($plan->tagline)<p class="lp-plan-tag">{{ __($plan->tagline) }}</p>@endif
                            @if($mostrarPrecios)
                                <div class="lp-precio">
                                    @if($hayOferta && ! $plan->enOferta())<s class="lp-precio-antes" style="visibility: hidden" aria-hidden="true">$0</s>@endif
                                    @if($plan->isFree())
                                        <b>$0</b><span>{{ __('para siempre') }}</span>
                                    @elseif($plan->solo_anual)
                                        <b>${{ number_format((float) $plan->precio_anual, 0) }}</b><span>{{ __('/año') }}</span>
                                    @else
                                        @if($plan->enOferta())<s class="lp-precio-antes">${{ number_format($plan->precioMensualRegular(), 0) }}</s>@endif
                                        <b>${{ number_format($plan->precioMensual(), 0) }}</b><span>{{ __('/mes') }}</span>
                                    @endif
                                </div>
                                <p class="lp-plan-iva">@unless($plan->isFree()){{ __('IVA incluido') }}@endunless</p>
                                <p class="lp-plan-anual">@if(! $plan->isFree() && ! $plan->solo_anual){{ __('o $:monto al año, un mes gratis', ['monto' => number_format($plan->precioAnual(), 0)]) }}@if($plan->enOferta()) <em class="lp-descuento">−{{ $plan->descuento() }}%</em>@endif @endif</p>
                            @endif
                            <ul>
                                <li>{!! $svg('check', 16) !!} {{ trans_choice(':n usuario|:n usuarios', $plan->max_users, ['n' => number_format($plan->max_users)]) }}</li>
                                @if(in_array('productos', $plan->modules ?? [], true))
                                <li>{!! $svg('check', 16) !!} {{ __(':n productos', ['n' => number_format($plan->max_products)]) }}</li>
                                @endif
                                @foreach(($plan->features ?? []) as $f)<li>{!! $svg('check', 16) !!} {{ __($f) }}</li>@endforeach
                            </ul>
                            @if($mostrarPrecios && ! $plan->isFree())
                                <p class="lp-plan-adicional">{!! $svg('cfdi', 15) !!} <span>{{ __('Adicional: facturación electrónica, :n timbres por $:p al año, IVA incluido', ['n' => number_format($paquete['timbres']), 'p' => number_format($paquete['total'], 0)]) }}</span></p>
                            @endif
                            <a href="{{ $plan->urlRegistro() }}" class="lp-btn {{ $plan->destacado ? 'lp-btn-primario' : 'lp-btn-sec' }}">
                                {{ $plan->isFree() ? __('Empezar gratis') : ($plan->conPrueba() ? __('Probar 14 días gratis') : __('Contratar')) }}
                            </a>
                        </article>
                    @endforeach
                </div>
                @endforeach

                {{-- Instalación aparte para empresas grandes: se cotiza, no se contrata en línea. --}}
                <article class="lp-dedicado" id="servidor-dedicado">
                    <div>
                        <span class="lp-dedicado-icono">{!! $svg('servidor', 26) !!}</span>
                        <h3>{{ __('Servidor dedicado') }}</h3>
                        <p>{{ __('Para empresas grandes o con muchos usuarios que necesitan su propia instalación y controles de seguridad adicionales.') }}</p>
                        <a href="{{ route('cotizar', ['tipo' => 'servidor']) }}" class="lp-btn lp-btn-sec">{{ __('Solicitar cotización') }}</a>
                    </div>
                    <ul>
                        @foreach([
                            __('Servidor y base de datos sólo para su empresa'),
                            __('Llave de cifrado propia para la e.firma y los certificados'),
                            __('Su propio dominio, por ejemplo erp.suempresa.com'),
                            __('Acceso restringido a la red de su empresa o a su VPN'),
                            __('Usuarios y RFC según lo que necesite'),
                            __('Respaldos, mantenimiento y nivel de servicio por contrato'),
                        ] as $f)<li>{!! $svg('check', 16) !!} {{ $f }}</li>@endforeach
                    </ul>
                </article>

                {{-- Desarrollo a la medida: se cotiza por correo, como el servidor dedicado. --}}
                <article class="lp-dedicado" id="a-la-medida">
                    <div>
                        <span class="lp-dedicado-icono">{!! $svg('codigo', 26) !!}</span>
                        <h3>{{ __('Desarrollo a la medida') }}</h3>
                        <p>{{ __('¿Tu empresa necesita algo que ningún sistema trae? Lo desarrollamos, dentro de Juancker o como un sistema aparte, con el mismo equipo que hizo este ERP.') }}</p>
                        <a href="{{ route('cotizar', ['tipo' => 'desarrollo']) }}" class="lp-btn lp-btn-sec">{{ __('Cotizar un desarrollo') }}</a>
                    </div>
                    <ul>
                        @foreach([
                            __('Módulos, reportes y pantallas a la medida dentro de Juancker'),
                            __('Integración con los sistemas que ya usas: API, archivos o bases de datos'),
                            __('Sistemas y aplicaciones web hechos para tu empresa'),
                            __('Automatización de procesos, también con inteligencia artificial'),
                            __('Migración de datos desde tu sistema anterior'),
                        ] as $f)<li>{!! $svg('check', 16) !!} {{ $f }}</li>@endforeach
                    </ul>
                </article>

            </div>
        </section>
    @endif

    {{-- Preguntas --}}
    <section class="lp-seccion lp-alt" id="preguntas">
        <div class="lp-wrap lp-faq">
            <div class="lp-cabeza"><h2>{{ __('Preguntas frecuentes') }}</h2></div>
            @foreach($preguntas as [$p, $r])
                <details><summary>{{ $p }}</summary><p>{{ $r }}</p></details>
            @endforeach
        </div>
    </section>

    {{-- Cierre --}}
    <section class="lp-cierre">
        <div class="lp-wrap">
            <h2>{{ __('Pruébalo con tu propio negocio') }}</h2>
            <p>{{ __('14 días del plan Básico, sin tarjeta y sin compromiso.') }}</p>
            <div class="lp-cierre-acciones">
                <a href="{{ route('register') }}" class="lp-btn lp-btn-blanco">{{ __('Crear mi cuenta gratis') }} {!! $svg('flecha', 18) !!}</a>
                <a href="{{ $urlDespacho }}" class="lp-btn lp-btn-linea">{!! $svg('edificio', 18) !!} {{ $textoDespacho }}</a>
            </div>
        </div>
    </section>

    <p class="lp-legal">
        <a href="{{ route('herramientas.index') }}">{{ __('Herramientas fiscales gratis') }}</a> ·
        <a href="{{ route('directorio.index') }}">{{ __('Directorio de contadores') }}</a> ·
        <a href="{{ route('legal.terminos') }}">{{ __('Términos y condiciones') }}</a> ·
        <a href="{{ route('legal.privacidad') }}">{{ __('Aviso de privacidad') }}</a> ·
        <a href="{{ route('legal.cancelaciones') }}">{{ __('Cancelaciones y reembolsos') }}</a> ·
        <a href="https://juancker.com">juancker.com</a>
    </p>
</div>
@endsection

@push('seo')
@php
    $urlPortada = url('/');
    $imagen = asset('og-portada.png');
    $tituloSeo = __('Juancker ERP: punto de venta, facturación CFDI 4.0 y contabilidad en la nube');
    $descripcionSeo = __('ERP en la nube para México: punto de venta, inventario, CRM y facturación CFDI 4.0, y contabilidad para despachos con descarga del SAT, DIOT y contabilidad electrónica.');
    $software = [
        '@type' => 'SoftwareApplication', 'name' => 'Juancker ERP', 'url' => $urlPortada, 'image' => $imagen,
        'applicationCategory' => 'BusinessApplication', 'applicationSubCategory' => 'ERP',
        'operatingSystem' => 'Web, Windows, macOS, Android, iOS', 'inLanguage' => ['es-MX', 'en'],
        'description' => $descripcionSeo, 'publisher' => ['@id' => 'https://juancker.com/#organizacion'],
    ];
    $mensuales = $mostrarPrecios ? $planes->reject(fn ($p) => $p->solo_anual || $p->isFree())->map(fn ($p) => (float) $p->precioMensual())->filter() : collect();
    if ($mensuales->isNotEmpty()) {
        $software['offers'] = ['@type' => 'AggregateOffer', 'priceCurrency' => 'MXN', 'lowPrice' => $mensuales->min(),
            'highPrice' => $mensuales->max(), 'offerCount' => $mensuales->count(), 'url' => rtrim($urlPortada, '/').'/#planes'];
    }
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'Organization', '@id' => 'https://juancker.com/#organizacion', 'name' => 'Juancker', 'url' => 'https://juancker.com',
            'logo' => asset('pwa/icono-512.png'), 'email' => config('legal.correo'),
            'address' => ['@type' => 'PostalAddress', 'addressRegion' => 'Aguascalientes', 'addressCountry' => 'MX']],
        ['@type' => 'WebSite', 'name' => 'Juancker ERP', 'url' => $urlPortada, 'inLanguage' => 'es-MX'],
        $software,
        ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $preguntas)],
    ]];
@endphp
    <link rel="canonical" href="{{ $urlPortada }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Juancker ERP">
    <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'es_MX' }}">
    <meta property="og:url" content="{{ $urlPortada }}">
    <meta property="og:title" content="{{ $tituloSeo }}">
    <meta property="og:description" content="{{ $descripcionSeo }}">
    <meta property="og:image" content="{{ $imagen }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ __('Juancker ERP: vende, factura y lleva la contabilidad en un solo sistema') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $tituloSeo }}">
    <meta name="twitter:description" content="{{ $descripcionSeo }}">
    <meta name="twitter:image" content="{{ $imagen }}">
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush

