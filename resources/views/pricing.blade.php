@extends('layouts.app')
@section('seo_titulo', __('Planes y precios del ERP · Juancker'))
@section('seo_descripcion', __('Planes de Juancker ERP en pesos mexicanos: punto de venta, inventario, CRM y facturación CFDI 4.0. Prueba el plan Básico 14 días sin tarjeta.'))
@push('seo')<link rel="canonical" href="{{ route('pricing') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php($orgPrecio = auth()->user()?->organization)
<div class="max-w-7xl mx-auto px-6 py-12">
    @if(session('premium_required'))
        <div class="mb-6 px-4 py-3 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl">🔒 {{ session('premium_required') }}</div>
    @endif
    @if(session('status'))
        <div class="mb-6 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif
    @if(session('subscription_expired'))
        <div class="mb-6 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ __('Tu suscripción expiró. Elige un plan para reactivar tu ERP.') }}</div>
    @endif

    <div class="text-center mb-12">
        <span class="text-blue-600 text-sm font-semibold tracking-widest uppercase">{{ __('Planes') }}</span>
        <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mt-2">{{ __('Un plan para cada etapa de tu empresa') }}</h1>
        <p class="text-gray-500 mt-3">{{ __('El plan Básico lo pruebas 14 días gratis, sin tarjeta. Los demás se contratan desde el primer día.') }}</p>
        @if($descuento = $plans->max(fn ($p) => $p->descuento($orgPrecio)))
        <p class="mt-2 text-sm font-semibold text-red-600">{{ __('Oferta de lanzamiento: hasta :p% de descuento', ['p' => $descuento]) }} · {{ \App\Models\Plan::ofertaVigente() ? __('Válida hasta el :fecha', ['fecha' => \App\Models\Plan::ofertaHastaTexto()]) : __('Te registraste antes del :fecha: te respetamos el precio de lanzamiento.', ['fecha' => \App\Models\Plan::ofertaHastaTexto()]) }}</p>
    @endif
    </div>

    {{-- Planes de negocio y, aparte, los de despachos. Centrados aunque haya menos planes que columnas. --}}
    @foreach([[null, null, $plans->reject(fn ($p) => str_starts_with($p->key, 'despacho'))], [__('Para despachos contables'), __('La contabilidad de todos tus clientes, con CRM incluido.'), $plans->filter(fn ($p) => str_starts_with($p->key, 'despacho'))]] as [$grupo, $bajada, $lista])
    @continue($lista->isEmpty())
    @if($grupo)
        <div id="planes-despacho" class="mt-20 pt-14 mb-10 border-t border-gray-200 text-center scroll-mt-20">
            <span class="inline-flex w-12 h-12 items-center justify-center rounded-2xl bg-emerald-50 text-2xl">🏢</span>
            <h2 class="mt-4 text-2xl md:text-3xl font-bold text-gray-900">{{ $grupo }}</h2>
            <p class="mt-2 text-gray-500">{{ $bajada }}</p>
        </div>
    @endif
    <div class="flex flex-wrap justify-center gap-6">
        @foreach($lista as $plan)
            <div class="w-full md:w-[calc(50%-0.75rem)] {{ $lista->count() >= 4 ? 'lg:w-[calc(25%-1.125rem)]' : 'lg:w-[calc(33.333%-1rem)]' }} bg-white rounded-2xl border {{ $plan->destacado ? 'border-blue-500 shadow-lg ring-1 ring-blue-500' : 'border-gray-200 shadow-sm' }} p-6 flex flex-col">
                @if($plan->destacado)<span class="self-start px-2.5 py-0.5 rounded-full bg-blue-600 text-white text-xs font-semibold mb-3">{{ __('Más popular') }}</span>@endif
                <h3 class="text-lg font-bold text-gray-900">{{ __($plan->name) }}</h3>
                <p class="text-sm text-gray-500 mb-4 min-h-[2.5rem]">{{ __($plan->tagline ?? '') }}</p>
                @if($showPrices)
                    <div class="mb-4">
                        @if($plan->solo_anual)
                            <span class="text-3xl font-bold text-gray-900">${{ number_format((float) $plan->precio_anual, 0) }}</span>
                            <span class="text-gray-500 text-sm">{{ __('/año') }}</span>
                        @else
                            @if($plan->enOferta($orgPrecio))<div class="text-sm text-gray-500 line-through">${{ number_format($plan->precioMensualRegular(), 0) }}</div>@endif
                            <span class="text-3xl font-bold text-gray-900">${{ number_format($plan->precioMensual($orgPrecio), 0) }}</span>
                            <span class="text-gray-500 text-sm">{{ __('/mes') }}</span>
                            @if($plan->enOferta($orgPrecio))<span class="ml-1 px-2 py-0.5 rounded-full bg-red-600 text-white text-xs font-semibold">−{{ $plan->descuento($orgPrecio) }}%</span>@endif
                        @endif
                        @unless($plan->isFree())<div class="text-xs text-gray-500">{{ __('IVA incluido') }}</div>@endunless
                        @if(! $plan->isFree() && ! $plan->solo_anual)
                            <div class="mt-2 text-sm text-gray-700">{{ __('o $:monto al año', ['monto' => number_format($plan->precioAnual($orgPrecio), 0)]) }}
                                <span class="ml-1 px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-semibold">{{ __('1 mes gratis') }}</span></div>
                        @endif
                    </div>
                @endif
                <ul class="space-y-2 text-sm text-gray-600 mb-6 flex-1">
                    <li>👥 {{ __('Hasta :n usuarios', ['n' => $plan->max_users]) }}</li>
                    @if(in_array('productos', $plan->modules ?? [], true))
                    <li>📦 {{ __(':n productos', ['n' => $plan->max_products]) }}</li>
                    @endif
                    <li>☁️ {{ __(':n GB de almacenamiento', ['n' => $plan->max_storage_gb]) }}</li>
                    @foreach(($plan->features ?? []) as $f)<li>✓ {{ __($f) }}</li>@endforeach
                </ul>
                @unless($plan->isFree())<p class="-mt-3 mb-5 text-xs text-gray-500">+ {{ __('Adicional: facturación electrónica, :n timbres por $:p al año, IVA incluido', ['n' => number_format(config('services.pac.paquete.timbres')), 'p' => number_format(config('services.pac.paquete.precio'), 0)]) }}</p>@endunless
                @auth
                    @if($plan->isFree())
                        <form method="POST" action="{{ route('subscription.confirm', $plan->key) }}">
                            @csrf
                            <button class="w-full py-2.5 rounded-xl bg-gray-900 text-white hover:bg-gray-800 font-semibold transition">{{ __('Usar plan gratis') }}</button>
                        </form>
                    @else
                        <a href="{{ route('subscription.upgrade', $plan->key) }}" class="block text-center w-full py-2.5 rounded-xl {{ $plan->destacado ? 'bg-blue-600 text-white hover:bg-blue-700' : 'bg-gray-900 text-white hover:bg-gray-800' }} font-semibold transition">{{ __('Elegir :plan', ['plan' => __($plan->name)]) }}</a>
                    @endif
                @else
                    <a href="{{ $plan->urlRegistro() }}" class="block text-center w-full py-2.5 rounded-xl {{ $plan->destacado ? 'bg-blue-600 text-white hover:bg-blue-700' : 'bg-gray-900 text-white hover:bg-gray-800' }} font-semibold transition">{{ $plan->conPrueba() ? __('Probar 14 días gratis') : __('Contratar') }}</a>
                @endauth
            </div>
        @endforeach
    </div>
    @endforeach

    {{-- Instalación aparte para empresas grandes: se cotiza (igual que en la portada). --}}
    <div id="servidor-dedicado" class="mt-14 grid md:grid-cols-2 gap-6 items-center bg-white rounded-2xl border border-dashed border-gray-300 p-6">
        <div>
            <h2 class="text-xl font-bold text-gray-900">{{ __('Servidor dedicado') }}</h2>
            <p class="text-sm text-gray-500 mt-2 mb-4">{{ __('Para empresas grandes o con muchos usuarios que necesitan su propia instalación y controles de seguridad adicionales.') }}</p>
            <a href="{{ route('cotizar', ['tipo' => 'servidor']) }}" class="inline-block px-5 py-2.5 rounded-xl bg-gray-900 text-white hover:bg-gray-800 font-semibold text-sm">{{ __('Solicitar cotización') }}</a>
        </div>
        <ul class="space-y-2 text-sm text-gray-600">
            <li>✓ {{ __('Servidor y base de datos sólo para su empresa') }}</li>
            <li>✓ {{ __('Llave de cifrado propia para la e.firma y los certificados') }}</li>
            <li>✓ {{ __('Su propio dominio, por ejemplo erp.suempresa.com') }}</li>
            <li>✓ {{ __('Acceso restringido a la red de su empresa o a su VPN') }}</li>
            <li>✓ {{ __('Usuarios y RFC según lo que necesite') }}</li>
            <li>✓ {{ __('Respaldos, mantenimiento y nivel de servicio por contrato') }}</li>
        </ul>
    </div>

    {{-- Desarrollo a la medida (igual que en la portada) --}}
    <div id="a-la-medida" class="mt-6 grid md:grid-cols-2 gap-6 items-center bg-white rounded-2xl border border-dashed border-gray-300 p-6 scroll-mt-20">
        <div>
            <h2 class="text-xl font-bold text-gray-900">{{ __('Desarrollo a la medida') }}</h2>
            <p class="text-sm text-gray-500 mt-2 mb-4">{{ __('¿Tu empresa necesita algo que ningún sistema trae? Lo desarrollamos, dentro de Juancker o como un sistema aparte, con el mismo equipo que hizo este ERP.') }}</p>
            <a href="{{ route('cotizar', ['tipo' => 'desarrollo']) }}" class="inline-block px-5 py-2.5 rounded-xl bg-gray-900 text-white hover:bg-gray-800 font-semibold text-sm">{{ __('Cotizar un desarrollo') }}</a>
        </div>
        <ul class="space-y-2 text-sm text-gray-600">
            <li>✓ {{ __('Módulos, reportes y pantallas a la medida dentro de Juancker') }}</li>
            <li>✓ {{ __('Integración con los sistemas que ya usas: API, archivos o bases de datos') }}</li>
            <li>✓ {{ __('Sistemas y aplicaciones web hechos para tu empresa') }}</li>
            <li>✓ {{ __('Automatización de procesos, también con inteligencia artificial') }}</li>
            <li>✓ {{ __('Migración de datos desde tu sistema anterior') }}</li>
        </ul>
    </div>
</div>
<p class="text-center text-xs text-gray-500 py-8">
    <a href="{{ route('legal.terminos') }}" class="hover:underline">{{ __('Términos y condiciones') }}</a> ·
    <a href="{{ route('legal.privacidad') }}" class="hover:underline">{{ __('Aviso de privacidad') }}</a> ·
    <a href="{{ route('legal.cancelaciones') }}" class="hover:underline">{{ __('Cancelaciones y reembolsos') }}</a>
</p>
@endsection
