@extends('layouts.app')
@section('seo_titulo', __('Directorio de contadores y despachos contables en México · Juancker'))
@section('seo_descripcion', __('Encuentra despachos contables por estado y municipio: Ciudad de México, Monterrey, Guadalajara, Querétaro, León, Aguascalientes y más.'))
@push('seo')<link rel="canonical" href="{{ route('directorio.index') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
<div class="max-w-5xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('Directorio de contadores')])
    @if(session('status'))<div class="mb-6 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</div>@endif
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Directorio de contadores y despachos contables') }}</h1>
    <p class="text-gray-500 mt-3">{{ __(':n despachos en :e estados. Elige tu estado o tu municipio.', ['n' => number_format(array_sum(array_column($estados, 'total'))), 'e' => count($estados)]) }}</p>

    <div class="mt-8 grid md:grid-cols-2 gap-4">
        @foreach($estados as $slug => $e)
            <div class="rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="text-lg font-semibold"><a href="{{ route('directorio.estado', $slug) }}" class="text-gray-900 hover:text-blue-600">{{ $e['nombre'] }}</a>
                    <span class="text-sm font-normal text-gray-500">· {{ trans_choice('{1} 1 despacho|[2,*] :n despachos', $e['total'], ['n' => number_format($e['total'])]) }}</span></h2>
                <p class="mt-2 text-sm leading-7">
                    @foreach(array_slice($e['municipios'], 0, 8, true) as $mslug => $m)
                        <a href="{{ route('directorio.municipio', [$slug, $mslug]) }}" class="text-blue-600 hover:underline">{{ $m['nombre'] }}</a><span class="text-gray-400"> ({{ number_format($m['total']) }})</span>@if(! $loop->last) · @endif
                    @endforeach
                    @if(count($e['municipios']) > 8) · <a href="{{ route('directorio.estado', $slug) }}" class="text-gray-500 hover:underline">{{ __('ver todos') }}</a>@endif
                </p>
            </div>
        @endforeach
    </div>
    @include('directorio._aviso')
    @include('herramientas._pie', ['ctaTitulo' => __('Herramientas para tu contabilidad')])
</div>
@endsection
