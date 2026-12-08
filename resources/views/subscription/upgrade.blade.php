@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-lg mx-auto px-6 py-12">
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-1 text-center">{{ __('Plan :plan', ['plan' => __($plan->name)]) }}</h1>
        <ul class="text-sm text-gray-600 space-y-1 mb-6 text-center">
            <li>{{ __(':n usuarios', ['n' => $plan->max_users]) }}</li>
            @if(in_array('productos', $plan->modules ?? [], true))
            <li>{{ __(':n productos', ['n' => $plan->max_products]) }} · {{ $plan->max_storage_gb }} GB</li>
            @endif
        </ul>

        @error('pago')
            <div class="mb-5 px-4 py-3 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl">{{ $message }}</div>
        @enderror

        <form method="POST" action="{{ route('subscription.confirm', $plan->key) }}">@csrf
            <div class="space-y-3 mb-6">
                @foreach($montos as $ciclo => $m)
                    @php($nombre = $ciclo === 'anual' ? __('Anual') : __('Mensual'))
                    <label class="flex items-center gap-3 p-4 rounded-xl border border-gray-200 cursor-pointer has-[:checked]:border-blue-500 has-[:checked]:ring-1 has-[:checked]:ring-blue-500">
                        <input type="radio" name="ciclo" value="{{ $ciclo }}" @checked(old('ciclo', in_array($org->subscription_ciclo, $plan->ciclos(), true) ? $org->subscription_ciclo : array_key_first($montos->all())) === $ciclo)>
                        <span class="flex-1">
                            <span class="font-semibold text-gray-900">{{ $nombre }}</span>
                            @if($ciclo === 'anual' && ! $plan->solo_anual)<span class="ml-2 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-full px-2 py-0.5">{{ __('2 meses gratis') }}</span>@endif
                            @if($plan->solo_anual)<span class="ml-2 text-xs font-semibold text-gray-600 bg-gray-50 border border-gray-200 rounded-full px-2 py-0.5">{{ __('Contrato anual') }}</span>@endif
                            <span class="block text-xs text-gray-500">{{ __('Incluye IVA de $:iva', ['iva' => number_format($m['total'] - $m['subtotal'], 2)]) }}</span>
                        </span>
                        <span class="text-right"><span class="block text-lg font-bold">${{ number_format($m['total'], 2) }}</span>
                            <span class="text-xs text-gray-500">{{ $ciclo === 'anual' ? __('al año') : __('al mes') }}</span></span>
                    </label>
                @endforeach
            </div>
            <button class="w-full py-3 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 border-0 cursor-pointer">
                {{ $org->stripe_subscription_id ? __('Cambiar mi plan') : __('Pagar con tarjeta') }}
            </button>
        </form>
        <p class="text-xs text-gray-500 text-center mt-3">
            {{ $baja
                ? __('Conservas tu plan actual hasta tu renovación del :fecha; desde ese día pasas a este plan y pagas su precio.', ['fecha' => $org->subscription_ends_at?->format('d/m/Y')])
                : ($org->stripe_subscription_id
                    ? __('Si subes de plan, te descontamos lo que no usaste de tu plan actual y hoy sólo pagas la diferencia por los días que faltan. Tu fecha de renovación no cambia.')
                    : __('Pago seguro con Stripe. Se renueva solo y puedes cancelar cuando quieras.')) }}
        </p>
        <a href="{{ route('subscription.index') }}" class="block text-center text-sm text-gray-500 mt-4 hover:underline">{{ __('Volver') }}</a>
    </div>
</div>
@endsection
