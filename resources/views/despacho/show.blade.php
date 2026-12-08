@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php
    $input = 'px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $boton = 'px-4 py-2 rounded-xl text-sm font-semibold transition-colors';
    $mes = sprintf('%04d-%02d', $ejercicio, $periodo);
    $dinero = fn ($n) => number_format((float) $n, 2);
    $nombresMes = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre', 'cierre del ejercicio'];
    $tituloMes = __($nombresMes[$periodo]).' '.$ejercicio;
    $tabs = ['cfdi' => __('CFDI'), 'polizas' => __('Pólizas'), 'catalogo' => __('Catálogo'), 'balanza' => __('Balanza'), 'reportes' => __('Reportes'), 'bancos' => __('Bancos'), 'impuestos' => __('Impuestos'), 'activos' => __('Activos fijos'), 'ptu' => __('PTU'), 'apertura' => __('Saldos y cierre'), 'sat' => __('SAT'), 'portal' => __('Portal del cliente'), 'bitacora' => __('Bitácora')];
@endphp

@section('content')
<div class="despacho w-full px-4 sm:px-6 py-6">
    <a href="{{ route('despacho.index') }}" class="text-sm text-indigo-600 hover:underline print:hidden">← {{ __('Despacho contable') }}</a>
    <div class="flex flex-wrap items-end justify-between gap-4 mt-2 mb-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $c->razon_social }}</h1>
            <p class="text-sm text-gray-500">{{ $c->rfc }}@if($c->regimen_fiscal) · {{ __('Régimen') }} {{ $c->regimen_fiscal }}@endif</p>
        </div>
        @if(! in_array($pestaña, ['catalogo', 'portal'], true))
            <form method="GET" class="flex items-center gap-2 print:hidden">
                <input type="hidden" name="ver" value="{{ $pestaña }}">
                @if($pestaña === 'reportes')
                    @foreach(request()->only(['reporte', 'acumulado', 'cuenta', 'desde']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                @endif
                @if($pestaña === 'bancos' && request('cuenta'))<input type="hidden" name="cuenta" value="{{ request('cuenta') }}">@endif
                @if($pestaña === 'cfdi')<input type="hidden" name="estado" value="{{ $estado === 'pendiente' ? 'todos' : $estado }}">@endif
                <label class="text-sm text-gray-500">{{ __('Mes') }}</label>
                <input type="month" name="mes" value="{{ sprintf('%04d-%02d', $ejercicio, min($periodo, 12)) }}" onchange="this.form.submit()" class="{{ $input }}">
            </form>
        @endif
    </div>

    {{-- En el celular las 13 pestañas no caben: un selector --}}
    <label class="sm:hidden block mb-4 print:hidden">
        <span class="sr-only">{{ __('Sección') }}</span>
        <select class="{{ $input }} w-full font-semibold" onchange="location.href = this.value">
            @foreach($tabs as $clave => $etiqueta)
                <option value="{{ route('despacho.show', [$c->id, 'ver' => $clave, 'mes' => $mes]) }}" @selected($pestaña === $clave)>{{ $etiqueta }}@if($clave === 'cfdi' && $pendientes) ({{ $pendientes }})@endif</option>
            @endforeach
        </select>
    </label>
    <nav class="hidden sm:flex gap-1 border-b border-gray-200 mb-5 overflow-x-auto print:hidden">
        @foreach($tabs as $clave => $etiqueta)
            <a href="{{ route('despacho.show', [$c->id, 'ver' => $clave, 'mes' => $mes]) }}"
               class="px-4 py-2 text-sm font-semibold border-b-2 -mb-px whitespace-nowrap {{ $pestaña === $clave ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
                {{ $etiqueta }}
                @if($clave === 'cfdi' && $pendientes)<span class="ml-1 px-1.5 rounded-full bg-amber-100 text-amber-800 text-xs">{{ $pendientes }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ implode(' ', $errors->all()) }}</div>
    @endif

    @includeWhen($pestaña === 'cfdi', 'despacho._cfdi')
    @includeWhen($pestaña === 'polizas', 'despacho._polizas')
    @includeWhen($pestaña === 'catalogo', 'despacho._catalogo')
    @includeWhen($pestaña === 'balanza', 'despacho._balanza')
    @includeWhen($pestaña === 'reportes', 'despacho._reportes')
    @includeWhen($pestaña === 'bancos', 'despacho._bancos')
    @includeWhen($pestaña === 'impuestos', 'despacho._impuestos')
    @includeWhen($pestaña === 'activos', 'despacho._activos')
    @includeWhen($pestaña === 'ptu', 'despacho._ptu')
    @includeWhen($pestaña === 'apertura', 'despacho._apertura')
    @includeWhen($pestaña === 'sat', 'despacho._sat')
    @includeWhen($pestaña === 'portal', 'despacho._portal')
    @includeWhen($pestaña === 'bitacora', 'despacho._bitacora')
</div>
@endsection
