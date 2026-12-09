@extends('layouts.app')
@section('seo_titulo', $pagina > 1
    ? __('Contadores en :m, :e (página :p) · Juancker', ['m' => $municipio['nombre'], 'e' => $estado['nombre'], 'p' => $pagina])
    : __('Contadores en :m, :e: :n despachos contables · Juancker', ['m' => $municipio['nombre'], 'e' => $estado['nombre'], 'n' => number_format($municipio['total'])]))
@section('seo_descripcion', __('Lista de despachos contables en :m, :e, con su domicilio. Encuentra un contador para tu negocio o tu declaración anual.', ['m' => $municipio['nombre'], 'e' => $estado['nombre']]))
@push('seo')
<link rel="canonical" href="{{ route('directorio.municipio', [$slugEstado, $slug] + ($pagina > 1 ? ['pagina' => $pagina] : [])) }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => __('Contadores en :m, :e', ['m' => $municipio['nombre'], 'e' => $estado['nombre']]),
    'itemListElement' => collect($municipio['despachos'])->values()->map(fn ($d, $i) => ['@type' => 'ListItem', 'position' => ($pagina - 1) * \App\Http\Controllers\DirectorioController::POR_PAGINA + $i + 1, 'item' => array_filter(['@type' => 'AccountingService', 'name' => $d['nombre'],
        'address' => $d['direccion'] ? ['@type' => 'PostalAddress', 'streetAddress' => $d['direccion'], 'addressLocality' => $municipio['nombre'], 'addressRegion' => $estado['nombre'], 'addressCountry' => 'MX'] : null])])->all()],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-5xl mx-auto px-5 py-10">
    <nav class="text-sm text-gray-500 mb-6">
        <a href="{{ route('directorio.index') }}" class="hover:text-blue-600">{{ __('Directorio de contadores') }}</a> ›
        <a href="{{ route('directorio.estado', $slugEstado) }}" class="hover:text-blue-600">{{ $estado['nombre'] }}</a> ›
        <span class="text-gray-700">{{ $municipio['nombre'] }}</span>
    </nav>
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Contadores en :m, :e', ['m' => $municipio['nombre'], 'e' => $estado['nombre']]) }}</h1>
    <p class="text-gray-500 mt-3">{{ trans_choice('{1} 1 despacho contable registrado en el DENUE del INEGI.|[2,*] :n despachos contables registrados en el DENUE del INEGI.', $municipio['total'], ['n' => number_format($municipio['total'])]) }}</p>

    <ul class="mt-8 grid md:grid-cols-2 gap-3">
        @foreach($municipio['despachos'] as $d)
            <li class="rounded-xl border border-gray-200 bg-white p-4">
                <p class="font-semibold text-gray-900">{{ $d['nombre'] }}</p>
                @if($d['direccion'])
                    <p class="text-sm text-gray-600 mt-1">📍 {{ $d['direccion'] }}</p>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($d['nombre'].', '.$d['direccion'].', '.$municipio['nombre'].', '.$estado['nombre']) }}" target="_blank" rel="noopener nofollow" class="text-sm text-blue-600 hover:underline">{{ __('Ver en el mapa') }}</a>
                @endif
                <a href="{{ route('directorio.baja', $d['id']) }}" rel="nofollow" class="block text-xs text-gray-400 hover:text-gray-600 mt-1">{{ __('¿Es tu despacho? Corregir o quitar') }}</a>
            </li>
        @endforeach
    </ul>

    @if($paginas > 1)
        <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('Páginas') }}">
            @for($p = 1; $p <= $paginas; $p++)
                <a href="{{ route('directorio.municipio', [$slugEstado, $slug] + ($p > 1 ? ['pagina' => $p] : [])) }}" @if($p === $pagina) aria-current="page" @endif
                    class="px-3 py-1.5 rounded-lg border {{ $p === $pagina ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-blue-400' }}">{{ $p }}</a>
            @endfor
        </nav>
    @endif

    @if($vecinos->isNotEmpty())
        <h2 class="text-lg font-semibold text-gray-900 mt-10">{{ __('Otros municipios de :e', ['e' => $estado['nombre']]) }}</h2>
        <p class="mt-2 text-sm leading-7">
            @foreach($vecinos as $mslug => $m)
                <a href="{{ route('directorio.municipio', [$slugEstado, $mslug]) }}" class="text-blue-600 hover:underline">{{ $m['nombre'] }}</a>@if(! $loop->last) · @endif
            @endforeach
        </p>
    @endif
    @include('directorio._aviso')
</div>
@endsection
