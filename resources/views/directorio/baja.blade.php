@extends('layouts.app')
@section('seo_titulo', __('Quitar o corregir un despacho del directorio · Juancker'))
@push('seo')<meta name="robots" content="noindex">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php($campo = 'w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm')
@section('content')
<div class="max-w-xl mx-auto px-5 py-10">
    <nav class="text-sm text-gray-500 mb-6"><a href="{{ route('directorio.index') }}" class="hover:text-blue-600">{{ __('Directorio de contadores') }}</a> › <span class="text-gray-700">{{ __('Solicitar baja') }}</span></nav>
    <div class="rounded-2xl border border-gray-200 bg-white p-7">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Quitar o corregir un despacho') }}</h1>
        <p class="mt-1 font-semibold text-gray-700">{{ \App\Support\Herramientas\Directorio::nombre($despacho->nombre) }}</p>
        <p class="text-sm text-gray-500">{{ $despacho->direccion ? \App\Support\Herramientas\Directorio::nombre($despacho->direccion).' · ' : '' }}{{ $despacho->municipio }}, {{ $despacho->estado }}</p>

        <div class="mt-4 text-sm text-gray-600 space-y-2">
            <p>{{ __('Estos datos son públicos y vienen del DENUE del INEGI. Puedes pedirnos (derechos ARCO):') }}</p>
            <p><b>{{ __('Ocultar') }}:</b> {{ __('la ficha deja de verse en el directorio. Se puede revertir.') }}</p>
            <p><b>{{ __('Eliminar') }}:</b> {{ __('borramos el nombre y el domicilio de nuestra base y no los volvemos a tomar del DENUE.') }}</p>
            <p>{{ __('Para corregir un dato, elige "Los datos están mal" y dinos cuál. La atendemos en máximo :n días hábiles y te avisamos por correo.', ['n' => \App\Models\DirectorioSolicitud::DIAS_HABILES]) }}</p>
        </div>

        <form method="POST" action="{{ route('directorio.baja.store', $despacho->id) }}" class="mt-6 space-y-4">
            @csrf
            <fieldset>
                <legend class="text-sm font-semibold text-gray-700 mb-1">{{ __('¿Qué pides?') }}</legend>
                @foreach(\App\Models\DirectorioSolicitud::TIPOS as $clave => $texto)
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="radio" name="tipo" value="{{ $clave }}" @checked(old('tipo', 'ocultar') === $clave)> {{ __($texto) }}</label>
                @endforeach
            </fieldset>
            <div>
                <label for="motivo" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('¿Por qué?') }}</label>
                <select id="motivo" name="motivo" required class="{{ $campo }} bg-white">
                    <option value="" disabled @selected(! old('motivo'))>{{ __('Elige una opción') }}</option>
                    @foreach(\App\Models\DirectorioSolicitud::MOTIVOS as $clave => $texto)
                        <option value="{{ $clave }}" @selected(old('motivo') === $clave)>{{ __($texto) }}</option>
                    @endforeach
                </select>
                <textarea name="motivo_detalle" rows="3" maxlength="500" placeholder="{{ __('Detalle (opcional): qué dato está mal, desde cuándo cerró…') }}" class="{{ $campo }} mt-2">{{ old('motivo_detalle') }}</textarea>
            </div>
            <div>
                <label for="solicitante_nombre" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Tu nombre') }}</label>
                <input id="solicitante_nombre" name="solicitante_nombre" required maxlength="120" value="{{ old('solicitante_nombre') }}" class="{{ $campo }}">
            </div>
            <div>
                <label for="solicitante_correo" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Tu correo (ahí te avisamos)') }}</label>
                <input id="solicitante_correo" name="solicitante_correo" type="email" required maxlength="190" value="{{ old('solicitante_correo') }}" class="{{ $campo }}">
            </div>
            @include('partials.turnstile')
            @if($errors->any())<p class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
            <button class="w-full rounded-xl bg-blue-600 text-white font-semibold px-5 py-3 hover:bg-blue-700">{{ __('Enviar solicitud') }}</button>
            <p class="text-xs text-gray-500">{{ __('Usamos tu nombre y correo sólo para atender esta solicitud; guardamos el acuse como lo pide la ley.') }} <a href="{{ route('legal.privacidad') }}" class="underline">{{ __('Aviso de privacidad') }}</a></p>
        </form>
    </div>
</div>
@endsection
