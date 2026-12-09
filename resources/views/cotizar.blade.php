@extends('layouts.app')
@section('seo_titulo', __('Cotiza un desarrollo a la medida o un servidor dedicado · Juancker'))
@section('seo_descripcion', __('Sistemas, integraciones y módulos a la medida para tu empresa, o tu propia instalación de Juancker ERP. Cuéntanos qué necesitas y te mandamos una propuesta.'))
@push('seo')<link rel="canonical" href="{{ route('cotizar') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php($campo = 'w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm')
@section('content')
<div class="max-w-5xl mx-auto px-5 py-12 grid md:grid-cols-5 gap-10">
    <div class="md:col-span-2">
        <span class="text-blue-600 text-sm font-semibold tracking-widest uppercase">{{ __('Cotización') }}</span>
        <h1 class="text-3xl font-bold text-gray-900 mt-2">{{ __('Cuéntanos qué necesitas') }}</h1>
        <p class="text-gray-500 mt-3">{{ __('Te respondemos en un día hábil con preguntas o con una propuesta.') }}</p>
        <h2 class="mt-8 font-semibold text-gray-900">{{ __('Desarrollo a la medida') }}</h2>
        <ul class="mt-2 space-y-1.5 text-sm text-gray-600">
            <li>✓ {{ __('Módulos, reportes y pantallas a la medida dentro de Juancker') }}</li>
            <li>✓ {{ __('Integración con los sistemas que ya usas: API, archivos o bases de datos') }}</li>
            <li>✓ {{ __('Sistemas y aplicaciones web hechos para tu empresa') }}</li>
            <li>✓ {{ __('Automatización de procesos, también con inteligencia artificial') }}</li>
            <li>✓ {{ __('Migración de datos desde tu sistema anterior') }}</li>
        </ul>
        <h2 class="mt-6 font-semibold text-gray-900">{{ __('Servidor dedicado') }}</h2>
        <p class="mt-2 text-sm text-gray-600">{{ __('Para empresas grandes o con muchos usuarios que necesitan su propia instalación y controles de seguridad adicionales.') }}</p>
    </div>

    <div class="md:col-span-3 rounded-2xl border border-gray-200 bg-white p-7">
        @if(session('status'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3">{{ session('status') }}</div>
        @else
            <form method="POST" action="{{ route('cotizar.store') }}" class="space-y-4">
                @csrf
                <fieldset>
                    <legend class="text-sm font-semibold text-gray-700 mb-1">{{ __('¿Qué quieres cotizar?') }}</legend>
                    @foreach(\App\Models\SolicitudCotizacion::TIPOS as $clave => $texto)
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 mr-4"><input type="radio" name="tipo" value="{{ $clave }}" @checked(old('tipo', $tipo) === $clave)> {{ __($texto) }}</label>
                    @endforeach
                </fieldset>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div><label for="nombre" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Tu nombre') }}</label>
                        <input id="nombre" name="nombre" required maxlength="120" value="{{ old('nombre') }}" class="{{ $campo }}"></div>
                    <div><label for="empresa" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Empresa') }}</label>
                        <input id="empresa" name="empresa" maxlength="160" value="{{ old('empresa') }}" class="{{ $campo }}"></div>
                    <div><label for="correo" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Correo') }}</label>
                        <input id="correo" name="correo" type="email" required maxlength="190" value="{{ old('correo') }}" class="{{ $campo }}"></div>
                    <div><label for="telefono" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Teléfono (opcional)') }}</label>
                        <input id="telefono" name="telefono" type="tel" maxlength="30" value="{{ old('telefono') }}" class="{{ $campo }}"></div>
                </div>
                <div><label for="mensaje" class="block text-sm font-semibold text-gray-700 mb-1">{{ __('¿Qué necesitas?') }}</label>
                    <textarea id="mensaje" name="mensaje" rows="6" required minlength="10" maxlength="3000" placeholder="{{ __('Qué hace hoy tu empresa, qué sistemas usa, qué quieres lograr y para cuándo.') }}" class="{{ $campo }}">{{ old('mensaje') }}</textarea></div>
                <label class="flex items-start gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="acepto" value="1" required class="mt-1" @checked(old('acepto'))>
                    <span>{{ __('Acepto el') }} <a href="{{ route('legal.privacidad') }}" class="underline">{{ __('aviso de privacidad') }}</a>.</span>
                </label>
                @include('partials.turnstile')
                @if($errors->any())<p class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
                <button class="w-full rounded-xl bg-blue-600 text-white font-semibold px-5 py-3 hover:bg-blue-700">{{ __('Pedir cotización') }}</button>
            </form>
        @endif
    </div>
</div>
@endsection
