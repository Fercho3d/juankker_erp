@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="w-full max-w-3xl px-4 sm:px-6 py-6">
    <h1 class="text-2xl font-bold text-gray-900">{{ __('Mi contador') }}</h1>
    <p class="text-sm text-gray-500 mt-0.5 mb-6">{{ __('Los despachos contables que reciben las facturas que timbras y las ventas cobradas de tu ERP para llevar tu contabilidad. No ven nada más de tu cuenta.') }}</p>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif

    @foreach($invitaciones as $v)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-indigo-50 border border-indigo-200 rounded-xl text-sm text-indigo-900">
            <span>{{ __(':d te invitó a conectar tu ERP con :rfc.', ['d' => $v->organization->name, 'rfc' => $v->contribuyente->rfc]) }}</span>
            <span class="text-xs">{{ __('Ábrela desde el enlace del correo que te llegó.') }}</span>
        </div>
    @endforeach

    <div class="bg-white border border-gray-200 rounded-xl">
        @forelse($conectados as $v)
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 {{ $loop->first ? '' : 'border-t border-gray-100' }}">
                <div>
                    <div class="font-semibold text-gray-900">{{ $v->organization->name }}</div>
                    <div class="text-xs text-gray-500 mt-0.5">
                        {{ __('RFC :rfc · conectado el :fecha por :u', ['rfc' => $v->contribuyente->rfc, 'fecha' => $v->aceptado_at->format('d/m/Y'), 'u' => $v->aceptadoPor?->name ?? '—']) }}
                    </div>
                </div>
                <form method="POST" action="{{ route('mi-contador.desconectar', $v->id) }}" onsubmit="return confirm({{ Js::from(__('El despacho ya no recibirá lo nuevo de tu ERP; lo que ya tiene en tu contabilidad se queda. ¿Desconectar?')) }})">
                    @csrf @method('DELETE')
                    <button class="px-3 py-1.5 rounded-xl border border-red-200 text-red-700 text-sm hover:bg-red-50">{{ __('Desconectar') }}</button>
                </form>
            </div>
        @empty
            <div class="p-6 text-sm text-gray-500 text-center">
                {{ __('Ningún despacho recibe tu ERP. Si tu contador usa Juancker, pídele que te invite desde su despacho con tu correo.') }}
            </div>
        @endforelse
    </div>
</div>
@endsection
