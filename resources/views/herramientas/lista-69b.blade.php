@extends('layouts.app')
@section('seo_titulo', __('Consulta la lista 69-B del SAT por RFC o nombre (EFOS) · Juancker'))
@section('seo_descripcion', __('Revisa gratis si un proveedor está en la lista 69-B del SAT de empresas que facturan operaciones simuladas: presunto, definitivo, desvirtuado o sentencia favorable. Actualizada todos los días.'))
@push('seo')
<link rel="canonical" href="{{ route('herramientas.lista69b') }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => __('Consulta de la lista 69-B'), 'url' => route('herramientas.lista69b'), 'applicationCategory' => 'FinanceApplication', 'operatingSystem' => 'Web', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'MXN'], 'inLanguage' => 'es-MX'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php
    $colores = ['Presunto' => 'bg-amber-100 text-amber-800', 'Definitivo' => 'bg-red-100 text-red-800', 'Desvirtuado' => 'bg-emerald-100 text-emerald-800', 'Sentencia Favorable' => 'bg-emerald-100 text-emerald-800'];
    $fecha = fn ($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d/m/Y') : '—';
@endphp
<div class="max-w-4xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('Lista 69-B')])
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Consulta de la lista 69-B del SAT') }}</h1>
    <p class="text-gray-500 mt-3">{{ __('Las empresas que facturan operaciones simuladas (EFOS). Si un proveedor está como definitivo, sus facturas no sirven para deducir ni para acreditar el IVA.') }}</p>

    <form method="POST" action="{{ route('herramientas.lista69b') }}" class="mt-8 flex flex-col sm:flex-row gap-3">
        @csrf
        <label for="q" class="sr-only">{{ __('RFC o nombre') }}</label>
        <input id="q" name="q" value="{{ old('q', $buscado) }}" required minlength="4" maxlength="120" autocomplete="off"
               placeholder="{{ __('RFC (ABC123456XY1) o nombre de la empresa') }}"
               class="flex-1 rounded-xl border border-gray-300 px-4 py-3 text-lg uppercase focus:border-blue-500 focus:outline-none">
        <button class="rounded-xl bg-blue-600 text-white font-semibold px-6 py-3 hover:bg-blue-700">{{ __('Buscar') }}</button>
    </form>
    @error('q')<p class="text-sm text-red-600 mt-2">{{ $message }}</p>@enderror
    @if($estado)
        <p class="text-xs text-gray-400 mt-2">{{ __('Lista del SAT actualizada al :f, con :n contribuyentes. La revisamos todos los días.', ['f' => $estado->actualizada_al ?? '—', 'n' => number_format($estado->registros)]) }}</p>
    @endif

    @if($resultados !== null)
        <div class="mt-8">
            @if($resultados->isEmpty())
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6">
                    <p class="text-lg font-semibold text-emerald-800">✅ {{ __('“:q” no aparece en la lista 69-B.', ['q' => $buscado]) }}</p>
                    <p class="text-emerald-700 mt-1 text-sm">{{ __('Revisa también que el RFC esté bien escrito y que el proveedor esté al corriente en su opinión de cumplimiento.') }}</p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach($resultados as $r)
                        <div class="rounded-2xl border border-gray-200 bg-white p-5">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="font-mono font-semibold text-gray-900">{{ $r->rfc }}</span>
                                <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $colores[$r->situacion] ?? 'bg-gray-100 text-gray-700' }}">{{ __($r->situacion) }}</span>
                            </div>
                            <p class="text-gray-700 mt-1">{{ $r->nombre }}</p>
                            <p class="text-xs text-gray-500 mt-2">
                                {{ __('Presunto') }}: {{ $fecha($r->presunto_at) }} · {{ __('Definitivo') }}: {{ $fecha($r->definitivo_at) }}
                                · {{ __('Desvirtuado') }}: {{ $fecha($r->desvirtuado_at) }} · {{ __('Sentencia favorable') }}: {{ $fecha($r->sentencia_at) }}
                            </p>
                        </div>
                    @endforeach
                    @if($resultados->count() >= 25)<p class="text-sm text-gray-500">{{ __('Hay más coincidencias: escribe el RFC o más del nombre.') }}</p>@endif
                </div>
            @endif
        </div>
    @endif

    <section class="mt-12 grid md:grid-cols-2 gap-4">
        @foreach([
            ['Presunto', __('El SAT detectó que no tiene personal, activos o capacidad para lo que factura y se lo notificó. Conviene dejar de operar con él.')],
            ['Definitivo', __('No desvirtuó los hechos: sus facturas no tienen efectos fiscales. Quien las dedujo debe probar que la operación existió o corregir su situación.')],
            ['Desvirtuado', __('Demostró ante el SAT que sus operaciones son reales y salió de la lista.')],
            ['Sentencia Favorable', __('Un tribunal le dio la razón y salió de la lista.')],
        ] as [$s, $texto])
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $colores[$s] }}">{{ __($s) }}</span>
                <span class="text-sm text-gray-500 ml-1">{{ number_format($totales[$s] ?? 0) }}</span>
                <p class="text-sm text-gray-600 mt-2">{{ $texto }}</p>
            </div>
        @endforeach
    </section>
    <p class="text-xs text-gray-400 mt-6">{{ __('Fuente: datos abiertos del SAT, artículo 69-B del Código Fiscal de la Federación. Es una consulta informativa; la publicación oficial es la del DOF y el portal del SAT.') }}</p>

    @include('herramientas._pie', ['ctaTitulo' => __('Revisa a todos tus proveedores de una vez'), 'ctaTexto' => __('En la contabilidad de Juancker, los CFDI que recibe cada RFC se cruzan con la lista 69-B todos los días: si un proveedor aparece, sale como pendiente urgente con lo que se le pagó en el año.')])
</div>
@endsection
