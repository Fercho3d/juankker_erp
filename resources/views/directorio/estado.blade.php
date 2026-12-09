@extends('layouts.app')
@section('seo_titulo', __('Contadores en :e: despachos contables por municipio · Juancker', ['e' => $estado['nombre']]))
@section('seo_descripcion', __(':n despachos contables en :e. Busca por municipio y encuentra un contador cerca de ti.', ['n' => $estado['total'], 'e' => $estado['nombre']]))
@push('seo')<link rel="canonical" href="{{ route('directorio.estado', $slug) }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-5xl mx-auto px-5 py-10">
    <nav class="text-sm text-gray-500 mb-6"><a href="{{ route('directorio.index') }}" class="hover:text-blue-600">{{ __('Directorio de contadores') }}</a> › <span class="text-gray-700">{{ $estado['nombre'] }}</span></nav>
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Contadores en :e', ['e' => $estado['nombre']]) }}</h1>
    <p class="text-gray-500 mt-3">{{ trans_choice('{1} 1 despacho contable|[2,*] :n despachos contables', $estado['total'], ['n' => number_format($estado['total'])]) }}</p>
    <div class="mt-8 grid sm:grid-cols-2 md:grid-cols-3 gap-3">
        @foreach($estado['municipios'] as $mslug => $m)
            <a href="{{ route('directorio.municipio', [$slug, $mslug]) }}" class="block rounded-xl border border-gray-200 bg-white p-4 hover:border-blue-400">
                <span class="font-semibold text-gray-900">{{ $m['nombre'] }}</span>
                <span class="block text-sm text-gray-500">{{ trans_choice('{1} 1 despacho|[2,*] :n despachos', $m['total'], ['n' => number_format($m['total'])]) }}</span>
            </a>
        @endforeach
    </div>
    @include('directorio._aviso')
</div>
@endsection
