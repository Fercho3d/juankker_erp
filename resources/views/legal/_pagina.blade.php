{{-- Marco común de las páginas legales: título, fecha y navegación entre ellas. --}}
@extends('layouts.app')
@section('seo_titulo', trim($__env->yieldContent('titulo')).' · '.config('legal.nombre_comercial'))
@push('seo')<link rel="canonical" href="{{ url()->current() }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-3xl mx-auto px-6 py-12">
    <nav class="flex flex-wrap gap-2 mb-8 text-sm">
        @foreach (['legal.terminos' => __('Términos y condiciones'), 'legal.privacidad' => __('Aviso de privacidad'), 'legal.cancelaciones' => __('Cancelaciones y reembolsos')] as $ruta => $nombre)
            <a href="{{ route($ruta) }}" class="px-3 py-1.5 rounded-full border no-underline {{ request()->routeIs($ruta) ? 'border-blue-500 text-blue-700 bg-blue-50' : 'border-gray-200 text-gray-600 hover:border-gray-400' }}">{{ $nombre }}</a>
        @endforeach
    </nav>
    <h1 class="text-3xl font-bold text-gray-900 mb-2">@yield('titulo')</h1>
    <p class="text-sm text-gray-500 mb-8">{{ config('legal.nombre_comercial') }} · {{ __('Última actualización: :fecha', ['fecha' => trim($__env->yieldContent('actualizado')) ?: config('legal.actualizado')]) }}</p>
    <div class="legal text-gray-700 leading-relaxed space-y-4">
        @yield('texto')
    </div>
    <div class="mt-10 p-5 rounded-xl bg-white border border-gray-200 text-sm text-gray-600">
        <b class="text-gray-900">{{ __('Contacto') }}</b><br>
        {{ config('legal.responsable') }} ({{ config('legal.nombre_comercial') }})<br>
        <a href="mailto:{{ config('legal.correo') }}">{{ config('legal.correo') }}</a> · {{ __('Tel. :tel', ['tel' => config('legal.telefono')]) }}
    </div>
</div>
<style>
    .legal h2 { font-size: 1.15rem; font-weight: 700; color: var(--text-main); margin-top: 2rem; }
    .legal b, .legal strong { color: var(--text-main); }
    .legal ul { list-style: disc; padding-left: 1.4rem; }
    .legal li { margin: .25rem 0; }
</style>
@endsection
