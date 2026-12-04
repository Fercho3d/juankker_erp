@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php
    $input = 'px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $boton = 'px-4 py-2 rounded-xl text-sm font-semibold transition-colors';
@endphp

@section('content')
<div class="w-full max-w-5xl px-4 sm:px-6 py-6">
    <a href="{{ route('despacho.show', [$c->id, 'ver' => 'sat']) }}" class="text-sm text-indigo-600 hover:underline">← {{ $c->razon_social }}</a>
    <h1 class="text-2xl font-bold text-gray-900 mt-2">{{ __('Descarga masiva del SAT') }}</h1>
    <p class="text-sm text-gray-500 mb-5">{{ $c->rfc }} · {{ __('Sus CFDI emitidos y recibidos directo del SAT, con su e.firma. Al terminar se importan y se contabilizan solos.') }}</p>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ implode(' ', $errors->all()) }}</div>
    @endif

    <div class="grid md:grid-cols-2 gap-4 mb-6">
        <section class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ __('e.firma del contribuyente') }}</h2>
            @if($efirma)
                <p class="text-sm text-gray-700">{{ $efirma->rfc }}@if($efirma->nombre) · {{ $efirma->nombre }}@endif</p>
                <p class="text-sm {{ $efirma->vigente() ? 'text-gray-600' : 'text-red-700 font-semibold' }}">
                    {{ $efirma->vigente() ? __('Vigente hasta :f', ['f' => $efirma->vigencia?->format('d/m/Y')]) : __('Venció el :f: sube la nueva.', ['f' => $efirma->vigencia?->format('d/m/Y')]) }}
                </p>
                <p class="text-xs text-gray-500">{{ __('Guardada el :f, cifrada. No se puede descargar ni ver.', ['f' => $efirma->consentimiento_at->format('d/m/Y H:i')]) }}</p>
                <form method="POST" action="{{ route('despacho.efirma.destroy', $c->id) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar la e.firma de este contribuyente del servidor?')) }})">
                    @csrf @method('DELETE')
                    <button class="text-sm text-red-600 hover:underline">{{ __('Borrar e.firma') }}</button>
                </form>
            @endif
            <form method="POST" action="{{ route('despacho.efirma.store', $c->id) }}" enctype="multipart/form-data" class="space-y-2 {{ $efirma ? 'pt-3 border-t border-gray-100' : '' }}">
                @csrf
                @if($efirma)<p class="text-xs text-gray-500">{{ __('Para reemplazarla, sube la nueva:') }}</p>@endif
                <label class="block text-xs text-gray-600">{{ __('Certificado (.cer)') }} <input type="file" name="cer_file" accept=".cer" required class="block text-sm mt-1"></label>
                <label class="block text-xs text-gray-600">{{ __('Llave privada (.key)') }} <input type="file" name="key_file" accept=".key" required class="block text-sm mt-1"></label>
                <input type="password" name="key_password" required autocomplete="new-password" placeholder="{{ __('Contraseña de la llave') }}" class="{{ $input }} w-full">
                <label class="flex gap-2 text-xs text-gray-600">
                    <input type="checkbox" name="acepto_resguardo" value="1" required class="mt-0.5">
                    <span>{{ __('El contribuyente me autorizó por escrito a guardar su e.firma aquí para descargar sus CFDI. Se guarda cifrada y sólo se usa para eso.') }}</span>
                </label>
                <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar e.firma') }}</button>
            </form>
        </section>

        <section class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
            <h2 class="font-semibold text-gray-900">{{ __('Nueva solicitud') }}</h2>
            @if(! $efirma)
                <p class="text-sm text-gray-500">{{ __('Primero guarda la e.firma de este contribuyente.') }}</p>
            @else
                <form method="POST" action="{{ route('despacho.descarga.store', $c->id) }}" class="space-y-2">
                    @csrf
                    <select name="tipo" class="{{ $input }} w-full">
                        <option value="ambas">{{ __('Emitidas y recibidas') }}</option>
                        <option value="recibida" @selected(old('tipo') === 'recibida')>{{ __('Sólo recibidas') }}</option>
                        <option value="emitida" @selected(old('tipo') === 'emitida')>{{ __('Sólo emitidas') }}</option>
                    </select>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="text-xs text-gray-600">{{ __('Desde') }}<input type="date" name="desde" required value="{{ old('desde', now()->startOfMonth()->subMonth()->toDateString()) }}" class="{{ $input }} w-full"></label>
                        <label class="text-xs text-gray-600">{{ __('Hasta') }}<input type="date" name="hasta" required value="{{ old('hasta', now()->subDay()->toDateString()) }}" class="{{ $input }} w-full"></label>
                    </div>
                    <p class="text-xs text-gray-500">{{ __('Sólo CFDI vigentes. El SAT acepta pocas solicitudes iguales por día: pide periodos completos.') }}</p>
                    <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Solicitar al SAT') }}</button>
                </form>
            @endif
        </section>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        @if($descargas->isEmpty())
            <div class="p-8 text-center text-sm text-gray-500">{{ __('Todavía no hay solicitudes.') }}</div>
        @else
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">{{ __('Solicitada') }}</th>
                        <th class="text-left px-3 py-2">{{ __('Tipo') }}</th>
                        <th class="text-left px-3 py-2">{{ __('Periodo') }}</th>
                        <th class="text-left px-3 py-2">{{ __('Estado') }}</th>
                        <th class="text-right px-3 py-2">{{ __('CFDI') }}</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($descargas as $d)
                        <tr>
                            <td class="px-3 py-2 whitespace-nowrap">{{ $d->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-3 py-2">{{ $d->tipo === 'emitida' ? __('Emitidas') : __('Recibidas') }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">{{ $d->desde->format('d/m/Y') }} – {{ $d->hasta->format('d/m/Y') }}</td>
                            <td class="px-3 py-2">{{ $d->nombreEstado() }}@if($d->mensaje)<span class="block text-xs text-gray-500">{{ $d->mensaje }}</span>@endif</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if($d->estado === 'descargada' || $d->estado === 'error'){{ __(':n nuevos, :r ya estaban', ['n' => $d->nuevos, 'r' => $d->repetidos]) }}@endif
                            </td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if($d->estado === 'en_proceso')
                                    <form method="POST" action="{{ route('despacho.descarga.verificar', [$c->id, $d->id]) }}" class="inline">@csrf
                                        <button class="text-indigo-600 hover:underline">{{ __('Verificar') }}</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('despacho.descarga.destroy', [$c->id, $d->id]) }}" class="inline ml-2">@csrf @method('DELETE')
                                    <button class="text-gray-400 hover:text-red-600" title="{{ __('Quitar del historial') }}">✕</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="mt-3">{{ $descargas->links() }}</div>
</div>
@endsection
