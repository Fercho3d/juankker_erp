@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php($input = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm')
<div class="max-w-xl mx-auto px-6 py-10">
    <a href="{{ route('cfdi.index') }}" class="text-sm text-gray-500 no-underline hover:underline">← {{ __('Facturación') }}</a>
    <h1 class="text-2xl font-bold text-gray-900 mt-2 mb-1">{{ __('Activar facturación') }}</h1>
    <p class="text-sm text-gray-500 mb-5">{{ __('Con estos datos damos de alta tu RFC para facturar. La activación tarda aproximadamente :n días hábiles; te avisamos por correo cuando puedas timbrar.', ['n' => config('services.pac.dias_activacion')]) }}</p>

    <div class="mb-5 p-5 rounded-xl border border-blue-200 bg-blue-50">
        <div class="text-xs font-semibold uppercase tracking-wide text-blue-700">{{ __('Adicional a tu plan') }}</div>
        <div class="mt-1 text-lg font-bold text-gray-900">{{ __('Facturación electrónica: :n timbres por un año', ['n' => number_format($paquete['timbres'])]) }}</div>
        <div class="mt-1 text-2xl font-extrabold text-gray-900">${{ number_format($paquete['subtotal'], 0) }} <span class="text-sm font-medium text-gray-500">{{ __('+ IVA al año · total $:total', ['total' => number_format($paquete['total'], 2)]) }}</span></div>
        <ul class="mt-3 mb-0 pl-5 text-sm text-gray-700 list-disc">
            <li>{{ __('Un timbre por cada factura o cancelación; unas :n facturas al mes.', ['n' => number_format(intdiv($paquete['timbres'], 12))]) }}</li>
            <li>{{ __('Incluye el alta de tu RFC, la configuración y soporte durante 12 meses.') }}</li>
            <li>{{ __('Se paga una vez al año, con tarjeta, en el pago seguro de Stripe.') }}</li>
        </ul>
    </div>

    @if($solicitud?->pagada())
        <div class="px-4 py-3 mb-5 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ __('Ya pagaste tu paquete el :fecha y estamos dando de alta tu RFC. Si cambias algún dato, lo actualizamos.', ['fecha' => $solicitud->pagada_at->format('d/m/Y')]) }}</div>
    @elseif($solicitud)
        <div class="px-4 py-3 mb-5 text-sm text-blue-800 bg-blue-50 border border-blue-200 rounded-xl">{{ __('Ya tienes tus datos guardados del :fecha; sólo falta el pago.', ['fecha' => $solicitud->created_at->format('d/m/Y')]) }}</div>
    @endif
    @if($errors->any())
        <div class="px-4 py-3 mb-5 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl"><ul class="list-disc pl-5 m-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('cfdi.activar.store') }}" class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
        @csrf
        <label class="block text-sm font-semibold text-gray-700">RFC
            <input name="rfc" required maxlength="13" value="{{ old('rfc', $datos['rfc']) }}" class="{{ $input }} uppercase font-mono" placeholder="XAXX010101000"></label>
        <label class="block text-sm font-semibold text-gray-700">{{ __('Razón social') }}
            <input name="razon_social" required maxlength="254" value="{{ old('razon_social', $datos['razon_social']) }}" class="{{ $input }}">
            <span class="text-xs font-normal text-gray-500">{{ __('Exactamente como aparece en tu constancia de situación fiscal.') }}</span></label>
        <label class="block text-sm font-semibold text-gray-700">{{ __('Correo electrónico') }}
            <input name="correo" type="email" required maxlength="160" value="{{ old('correo', $datos['correo']) }}" class="{{ $input }}"></label>
        <label class="block text-sm font-semibold text-gray-700">{{ __('Número telefónico') }}
            <input name="telefono" type="tel" required maxlength="20" value="{{ old('telefono', $datos['telefono']) }}" class="{{ $input }}" placeholder="449 123 4567"></label>
        <label class="block text-sm font-semibold text-gray-700">{{ __('Nombre de la persona encargada') }}
            <input name="encargado" required maxlength="120" value="{{ old('encargado', $datos['encargado']) }}" class="{{ $input }}"></label>
        <button class="w-full py-2.5 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 border-0 cursor-pointer">{{ $solicitud?->pagada() ? __('Actualizar datos') : __('Continuar al pago · $:total', ['total' => number_format($paquete['total'], 2)]) }}</button>
    </form>
</div>
@endsection
