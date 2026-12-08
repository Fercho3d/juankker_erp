@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php
    $estados = [
        'active' => [__('Activo'), 'text-emerald-700 bg-emerald-50 border-emerald-200'],
        'trial' => [__('En prueba'), 'text-blue-700 bg-blue-50 border-blue-200'],
        'free' => [__('Gratuito'), 'text-gray-700 bg-gray-50 border-gray-200'],
        'past_due' => [__('Pago pendiente'), 'text-amber-700 bg-amber-50 border-amber-200'],
        'cancelled' => [__('Cancelado'), 'text-rose-700 bg-rose-50 border-rose-200'],
    ];
    [$estado, $estadoClase] = $estados[$org->subscription_status] ?? [$org->subscription_status, 'text-gray-700 bg-gray-50 border-gray-200'];
    $fecha = $org->inTrial() ? $org->trial_ends_at : $org->subscription_ends_at;
@endphp
<div class="max-w-5xl mx-auto px-6 py-10">
    <h1 class="text-2xl font-bold text-gray-900 mb-6">{{ __('Mi suscripción') }}</h1>

    @if(session('status'))
        <div class="mb-6 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif
    @error('pago')
        <div class="mb-6 px-4 py-3 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl">{{ $message }}</div>
    @enderror

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 mb-8">
        <div class="grid sm:grid-cols-4 gap-4 items-start">
            <div><div class="text-sm text-gray-500">{{ __('Plan actual') }}</div><div class="text-lg font-bold">{{ __($org->planModel?->name ?? ucfirst((string) $org->plan)) }}</div></div>
            <div><div class="text-sm text-gray-500">{{ __('Estado') }}</div>
                <span class="inline-block mt-1 px-2.5 py-0.5 text-sm font-semibold rounded-full border {{ $estadoClase }}">{{ $estado }}</span></div>
            <div><div class="text-sm text-gray-500">{{ $org->inTrial() ? __('Prueba vence') : ($org->cancel_at_period_end ? __('Termina') : __('Renueva')) }}</div>
                <div class="text-lg font-bold">{{ $fecha?->format('d/m/Y') ?? '—' }}</div></div>
            <div><div class="text-sm text-gray-500">{{ __('Cobro') }}</div>
                <div class="text-lg font-bold">{{ $org->subscription_ciclo === 'anual' ? __('Anual') : ($org->subscription_ciclo ? __('Mensual') : '—') }}</div></div>
        </div>

        @if($org->inTrial())
            <p class="text-sm text-amber-700 mt-4">{{ trans_choice('Te queda :n día de prueba. Elige un plan para no perder acceso.|Te quedan :n días de prueba. Elige un plan para no perder acceso.', $org->trialDaysRemaining(), ['n' => $org->trialDaysRemaining()]) }}</p>
        @endif
        @if($org->subscription_status === 'past_due')
            <p class="text-sm text-amber-700 mt-4">{{ __('No se pudo cobrar tu última renovación. Actualiza tu tarjeta para no perder el acceso; mientras, seguimos reintentando el cobro.') }}</p>
        @endif
        @if($org->plan_siguiente)
            @php($siguiente = \App\Models\Plan::where('key', $org->plan_siguiente)->value('name') ?? $org->plan_siguiente)
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <p class="text-sm text-gray-600 m-0">{{ __('El :fecha tu plan cambiará a :plan (:ciclo). Hasta entonces conservas el actual.', ['fecha' => $org->subscription_ends_at?->format('d/m/Y'), 'plan' => __($siguiente), 'ciclo' => $org->ciclo_siguiente === 'anual' ? __('anual') : __('mensual')]) }}</p>
                <form method="POST" action="{{ route('subscription.mantener') }}">@csrf
                    <button class="px-3 py-1.5 text-sm font-semibold rounded-lg bg-gray-900 text-white hover:bg-gray-800 border-0 cursor-pointer">{{ __('Mantener mi plan actual') }}</button>
                </form>
            </div>
        @endif
        @if($org->cancel_at_period_end)
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <p class="text-sm text-gray-600 m-0">{{ \App\Models\Plan::gratisDisponible() ? __('Tu suscripción no se renovará: al terminar el periodo pasarás al plan gratuito.') : __('Tu suscripción no se renovará: al terminar el periodo tu cuenta queda en pausa hasta que vuelvas a contratar. Tu información se conserva.') }}</p>
                <form method="POST" action="{{ route('subscription.resume') }}">@csrf
                    <button class="px-3 py-1.5 text-sm font-semibold rounded-lg bg-gray-900 text-white hover:bg-gray-800 border-0 cursor-pointer">{{ __('Seguir con mi plan') }}</button>
                </form>
            </div>
        @endif

        @if($conStripe && $org->stripe_id)
            <form method="POST" action="{{ route('subscription.portal') }}" class="mt-5 pt-5 border-t border-gray-100">@csrf
                <button class="px-4 py-2 text-sm font-semibold rounded-lg border border-gray-300 text-gray-800 bg-white hover:border-gray-500 cursor-pointer">{{ __('Tarjeta, facturas y pagos') }}</button>
                <span class="text-xs text-gray-500 ml-2">{{ __('Se abre el portal seguro de Stripe.') }}</span>
            </form>
        @endif
        @if($org->stripe_subscription_id && ! $org->cancel_at_period_end && ! \App\Models\Plan::gratisDisponible())
            <form method="POST" action="{{ route('subscription.cancel') }}" class="mt-3"
                  onsubmit="return confirm({{ Js::from(__('¿Cancelar tu suscripción? Conservas tu plan hasta el final del periodo que ya pagaste.')) }})">@csrf
                <button class="text-sm text-gray-500 hover:text-rose-600 bg-transparent border-0 p-0 underline cursor-pointer">{{ __('Cancelar suscripción') }}</button>
            </form>
        @endif
    </div>

    <h2 class="text-lg font-semibold text-gray-900 mb-1">{{ __('Planes') }}</h2>
    <p class="text-sm text-gray-500 mb-4">{{ __('Precios en pesos mexicanos, IVA incluido. Pago anual: dos meses gratis.') }}</p>
    @if($descuento = $plans->max(fn ($p) => $p->descuento($org)))
        <p class="-mt-2 mb-4 text-sm font-semibold text-red-600">{{ __('Oferta de lanzamiento: hasta :p% de descuento', ['p' => $descuento]) }} · {{ \App\Models\Plan::ofertaVigente() ? __('Válida hasta el :fecha', ['fecha' => \App\Models\Plan::ofertaHastaTexto()]) : __('Te registraste antes del :fecha: te respetamos el precio de lanzamiento.', ['fecha' => \App\Models\Plan::ofertaHastaTexto()]) }}</p>
    @endif
    <div class="flex flex-wrap justify-center gap-4">
        @foreach($plans as $plan)
            @php($actual = $org->plan === $plan->key && ! $org->inTrial())
            <div class="w-full md:w-[calc(50%-0.5rem)] lg:w-[calc(33.333%-0.667rem)] bg-white rounded-2xl border {{ $actual ? 'border-blue-500 ring-1 ring-blue-500' : 'border-gray-200' }} shadow-sm p-5 flex flex-col">
                <h3 class="font-bold text-gray-900">{{ __($plan->name) }}</h3>
                <div class="my-2">
                    @if($plan->solo_anual)
                        <span class="text-2xl font-bold">${{ number_format((float) $plan->precio_anual, 0) }}</span><span class="text-sm text-gray-500">{{ __('/año') }}</span>
                    @else
                        @if($plan->enOferta($org))<div class="text-xs text-gray-500 line-through">${{ number_format($plan->precioMensualRegular(), 0) }}</div>@endif
                        <span class="text-2xl font-bold">${{ number_format($plan->precioMensual($org), 0) }}</span><span class="text-sm text-gray-500">{{ __('/mes') }}</span>
                    @endif
                    @unless($plan->isFree())<div class="text-xs text-gray-500">{{ __('IVA incluido') }}</div>@endunless
                </div>
                <ul class="text-xs text-gray-500 space-y-1 mb-4">
                    <li>{{ __(':n usuarios', ['n' => $plan->max_users]) }}</li>
                    @if(in_array('productos', $plan->modules ?? [], true))
                    <li>{{ __(':n productos', ['n' => $plan->max_products]) }} · {{ $plan->max_storage_gb }} GB</li>
                    @endif
                </ul>
                @unless($plan->isFree())<p class="text-xs text-gray-500 mb-3">+ {{ __('Adicional: facturación electrónica, :n timbres por $:p al año, IVA incluido', ['n' => number_format(config('services.pac.paquete.timbres')), 'p' => number_format(config('services.pac.paquete.precio'), 0)]) }}</p>@endunless
                <div class="mt-auto">
                    @if($actual)
                        <span class="block text-center text-sm font-semibold text-blue-600 py-2">{{ __('Plan actual') }}</span>
                    @elseif($plan->isFree())
                        <form method="POST" action="{{ route('subscription.confirm', $plan->key) }}" onsubmit="return confirm({{ Js::from(__('¿Pasar al plan gratuito? Si pagaste un periodo, lo conservas hasta que termine.')) }})">@csrf
                            <button class="w-full py-2 rounded-xl border border-gray-300 text-gray-800 text-sm font-semibold hover:border-gray-500 bg-white cursor-pointer">{{ __('Pasar al gratuito') }}</button>
                        </form>
                    @else
                        <a href="{{ route('subscription.upgrade', $plan->key) }}" class="block text-center w-full py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold hover:bg-gray-800 no-underline">{{ $org->esPremium() && ! $org->inTrial() ? __('Cambiar a este') : __('Contratar') }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
