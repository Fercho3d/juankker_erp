@extends('layouts.app')
@push('styles')<link rel="stylesheet" href="{{ asset('css/landing.css') }}?v=3">@endpush

@section('content')
@php
    // Íconos de trazo (24x24), dibujados aquí para no depender de una fuente de íconos.
    $i = [
        'pos' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M7 20h10M12 16v4M7 8h10M7 12h5"/>',
        'caja' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
        'recibo' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'cfdi' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="m9 15 2 2 4-4"/>',
        'crm' => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        'wa' => '<path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.4A8.4 8.4 0 1 1 21 11.5Z"/><path d="M9 9.5c.3 1.9 2.6 4.2 4.5 4.5l1.2-1.1 1.8.9"/>',
        'sat' => '<path d="M4 20h16M7 16v-5M11 16V7M15 16v-3M19 16V9"/>',
        'equipo' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.7-3.3 3.3-5.5 6.5-5.5s5.8 2.2 6.5 5.5M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.8c1.9.8 3.1 2.6 3.5 5.2"/>',
        'ia' => '<path d="M10 3l1.6 4.4L16 9l-4.4 1.6L10 15l-1.6-4.4L4 9l4.4-1.6z"/><path d="M18 14l.8 2.2L21 17l-2.2.8L18 20l-.8-2.2L15 17l2.2-.8z"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'flecha' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
    ];
    $svg = fn ($k, $w = 22) => '<svg width="'.$w.'" height="'.$w.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$i[$k].'</svg>';
    $modulos = [
        ['pos', '#2563eb', __('Punto de venta'), __('Cobra en segundos con lector de código de barras o pantalla táctil, en efectivo o con tarjeta, e imprime el ticket.')],
        ['caja', '#0891b2', __('Productos e inventario'), __('Variantes por talla, color o lo que necesites, marcas, categorías y existencias que se descuentan solas con cada venta.')],
        ['recibo', '#7c3aed', __('Ventas y clientes'), __('El historial de cada venta y de cada cliente, con sus datos fiscales listos para facturar.')],
        ['cfdi', '#059669', __('Facturación CFDI 4.0'), __('Factura desde la venta con un clic: XML, PDF con QR del SAT, cancelación con motivo y avisos cuando se acaban tus timbres.')],
        ['crm', '#ea580c', __('CRM y seguimiento'), __('Tu embudo de prospectos, los pendientes del día y el seguimiento por correo para que ninguna venta se enfríe.')],
        ['sat', '#0284c7', __('Contabilidad con el SAT'), __('Descarga tus facturas emitidas y recibidas directo del SAT y prepara tus declaraciones con los números a la mano.')],
        ['equipo', '#db2777', __('Equipo y permisos'), __('Invita a tu equipo y decide qué ve cada quien: cajero, almacén, vendedor o administrador.')],
        ['ia', '#ca8a04', __('Tu ERP dentro de Claude'), __('Conecta tu cuenta con Claude y pregúntale por escrito por tus ventas, clientes o pendientes, desde la computadora o el celular.')],
    ];
    $preguntas = [
        [__('¿Necesito tarjeta para la prueba?'), __('No. Te registras con tu correo y usas el plan Básico durante 14 días. Profesional, Enterprise y Facturación se contratan desde el primer día.')],
        [__('¿Qué pasa cuando termina la prueba?'), __('Para seguir usándolo contratas el plan que te acomode. Si no contratas, tu cuenta queda en pausa y tu información se conserva para cuando regreses.')],
        [__('¿Puedo facturar desde el primer día?'), __('Facturar requiere dar de alta tu RFC con el proveedor de timbrado. Lo pides desde el sistema con tu RFC y tus datos de contacto, nosotros lo tramitamos y te avisamos por correo cuando puedas timbrar.')],
        [__('¿Puedo cambiar de plan o cancelar?'), __('Sí, cuando quieras. Si subes de plan pagas sólo la diferencia por los días que faltan; si cancelas, conservas lo que ya pagaste hasta el final del periodo.')],
        [__('¿Mis datos están seguros?'), __('Cada empresa ve sólo su información, las contraseñas y llaves van cifradas y el sistema corre en servidores de Amazon Web Services.')],
    ];
@endphp

<div class="lp">
    {{-- Portada --}}
    <section class="lp-hero">
        <div class="lp-wrap lp-hero-grid">
            <div>
                <span class="lp-chip">{{ __('ERP en la nube para negocios en México') }}</span>
                <h1>{{ __('Vende, controla tu inventario y factura') }} <span>{{ __('desde un solo sistema.') }}</span></h1>
                <p class="lp-lede">{{ __('Punto de venta, inventario, clientes, CRM y facturación CFDI 4.0. Sin instalar nada y desde cualquier dispositivo.') }}</p>
                <div class="lp-acciones">
                    <a href="{{ route('register') }}" class="lp-btn lp-btn-primario">{{ __('Prueba gratis 14 días') }} {!! $svg('flecha', 18) !!}</a>
                    @if($planes->isNotEmpty())<a href="#planes" class="lp-btn lp-btn-sec">{{ __('Ver planes y precios') }}</a>@endif
                </div>
                <ul class="lp-confianza">
                    <li>{!! $svg('check', 16) !!} {{ __('Sin tarjeta para la prueba') }}</li>
                    <li>{!! $svg('check', 16) !!} {{ __('Facturación CFDI 4.0') }}</li>
                    <li>{!! $svg('check', 16) !!} {{ __('Soporte en Aguascalientes') }}</li>
                </ul>
            </div>

            {{-- Muestra del sistema (ilustrativa) --}}
            <div class="lp-panel" aria-hidden="true">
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
        </div>
    </section>

    {{-- Módulos --}}
    <section class="lp-seccion" id="modulos">
        <div class="lp-wrap">
            <div class="lp-cabeza">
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
                    <p>{{ __('Precios en pesos mexicanos más IVA. Pago anual: dos meses gratis. El plan Básico lo pruebas 14 días gratis.') }}</p>
                </div>
                @if($mostrarPrecios && ($descuento = $planes->max(fn ($p) => $p->descuento())))
                    <div class="lp-oferta">
                        <b>{{ __('Oferta de lanzamiento: hasta :p% de descuento', ['p' => $descuento]) }}</b>
                        <span>{{ __('Regístrate antes del :fecha y conserva el precio de lanzamiento mientras mantengas tu suscripción, aunque contrates al terminar tu prueba.', ['fecha' => \App\Models\Plan::ofertaHastaTexto()]) }}</span>
                    </div>
                @endif
                <div class="lp-planes">
                    @php($hayOferta = $planes->contains(fn ($p) => $p->enOferta()))
                    @foreach($planes->reject->solo_anual as $plan)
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
                                        <b>${{ number_format((float) $plan->precio_anual, 0) }}</b><span>{{ __('/año + IVA') }}</span>
                                    @else
                                        @if($plan->enOferta())<s class="lp-precio-antes">${{ number_format($plan->precioMensualRegular(), 0) }}</s>@endif
                                        <b>${{ number_format($plan->precioMensual(), 0) }}</b><span>{{ __('/mes + IVA') }}</span>
                                    @endif
                                </div>
                                <p class="lp-plan-anual">@if(! $plan->isFree()){{ __('o $:monto al año', ['monto' => number_format($plan->precioAnual(), 0)]) }}@if($plan->enOferta()) <em class="lp-descuento">−{{ $plan->descuento() }}%</em>@endif @endif</p>
                            @endif
                            <ul>
                                <li>{!! $svg('check', 16) !!} {{ trans_choice(':n usuario|:n usuarios', $plan->max_users, ['n' => number_format($plan->max_users)]) }}</li>
                                <li>{!! $svg('check', 16) !!} {{ __(':n productos', ['n' => number_format($plan->max_products)]) }}</li>
                                @foreach(($plan->features ?? []) as $f)<li>{!! $svg('check', 16) !!} {{ __($f) }}</li>@endforeach
                            </ul>
                            <a href="{{ $plan->urlRegistro() }}" class="lp-btn {{ $plan->destacado ? 'lp-btn-primario' : 'lp-btn-sec' }}">
                                {{ $plan->isFree() ? __('Empezar gratis') : ($plan->conPrueba() ? __('Probar 14 días gratis') : __('Contratar')) }}
                            </a>
                        </article>
                    @endforeach
                </div>

                {{-- Los timbres se venden aparte: paquete anual, sirve solo o junto con un plan. --}}
                @foreach($planes->filter->solo_anual as $plan)
                    <article class="lp-timbres" id="timbres">
                        <div>
                            <span class="lp-chip">{{ __('Timbres aparte') }}</span>
                            <h3 style="margin-top: .8rem">{{ __($plan->name) }}</h3>
                            <p class="lp-timbres-texto">{{ __('Los planes Profesional y Enterprise traen el módulo de facturación; los timbres se contratan aparte con este paquete. También sirve solo, si únicamente necesitas facturar.') }}</p>
                            @if($mostrarPrecios)
                                <div class="lp-precio"><b>${{ number_format((float) $plan->precio_anual, 0) }}</b><span>{{ __('/año + IVA') }}</span></div>
                            @endif
                        </div>
                        <div>
                            <ul>@foreach(($plan->features ?? []) as $f)<li>{!! $svg('check', 16) !!} {{ __($f) }}</li>@endforeach</ul>
                            <a href="{{ $plan->urlRegistro() }}" class="lp-btn lp-btn-sec">{{ __('Contratar timbres') }}</a>
                        </div>
                    </article>
                @endforeach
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
            <a href="{{ route('register') }}" class="lp-btn lp-btn-blanco">{{ __('Crear mi cuenta gratis') }} {!! $svg('flecha', 18) !!}</a>
        </div>
    </section>

    <p class="lp-legal">
        <a href="{{ route('legal.terminos') }}">{{ __('Términos y condiciones') }}</a> ·
        <a href="{{ route('legal.privacidad') }}">{{ __('Aviso de privacidad') }}</a> ·
        <a href="{{ route('legal.cancelaciones') }}">{{ __('Cancelaciones y reembolsos') }}</a> ·
        <a href="https://juancker.com">juancker.com</a>
    </p>
</div>
@endsection
