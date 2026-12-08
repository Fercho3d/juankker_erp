@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="w-full max-w-xl px-4 sm:px-6 py-8">
    @if(! $v)
        <h1 class="text-xl font-bold text-gray-900">{{ __('Esta invitación ya no es válida') }}</h1>
        <p class="text-sm text-gray-500 mt-2">{{ __('Venció, ya se usó o el despacho la canceló. Pide a tu contador que te mande otra.') }}</p>
        <a href="{{ route('mi-contador.index') }}" class="inline-block mt-4 text-sm text-indigo-600 hover:underline">{{ __('Ir a Mi contador') }}</a>
    @else
        <div class="bg-white border border-gray-200 rounded-2xl p-6">
            <div class="text-xs font-semibold uppercase tracking-wide text-indigo-600">{{ __('Conectar con tu contador') }}</div>
            <h1 class="text-xl font-bold text-gray-900 mt-1">{{ __(':d quiere llevar tu contabilidad con tu ERP', ['d' => $v->organization->name]) }}</h1>
            <p class="text-sm text-gray-600 mt-3">{{ __('Lo invitó :u para el contribuyente :n (:rfc).', ['u' => $v->user?->name ?? '—', 'n' => $v->contribuyente->razon_social, 'rfc' => $v->contribuyente->rfc]) }}</p>

            <div class="grid sm:grid-cols-2 gap-3 mt-5 text-sm">
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900">
                    <b class="block mb-1">{{ __('Recibe') }}</b>
                    <ul class="list-disc pl-4 space-y-0.5">
                        <li>{{ __('Las facturas que timbras en el ERP') }}</li>
                        <li>{{ __('Las ventas cobradas del punto de venta') }}</li>
                    </ul>
                </div>
                <div class="p-3 rounded-xl bg-gray-50 border border-gray-200 text-gray-700">
                    <b class="block mb-1">{{ __('No ve ni cambia') }}</b>
                    <ul class="list-disc pl-4 space-y-0.5">
                        <li>{{ __('Tus clientes, productos ni precios') }}</li>
                        <li>{{ __('Tu CRM, tu equipo ni tu plan') }}</li>
                    </ul>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-3">{{ __('Puedes desconectarlo cuando quieras en Mi contador. Lo que ya esté en tu contabilidad se queda con el despacho.') }}</p>

            @if($impedimento)
                <div class="mt-5 px-4 py-3 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl">{{ $impedimento }}</div>
            @endif
            <div class="flex flex-wrap gap-2 mt-5">
                <form method="POST" action="{{ route('mi-contador.decidir', $token) }}">
                    @csrf <input type="hidden" name="decision" value="aceptar">
                    <button class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50" @disabled($impedimento)>{{ __('Aceptar y conectar') }}</button>
                </form>
                @if(! $impedimento || strcasecmp($v->correo, auth()->user()->email) === 0)
                    <form method="POST" action="{{ route('mi-contador.decidir', $token) }}">
                        @csrf <input type="hidden" name="decision" value="rechazar">
                        <button class="px-4 py-2 rounded-xl border border-gray-200 text-gray-700 text-sm hover:border-gray-400">{{ __('Rechazar') }}</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
