@extends('portal.layout')
@section('titulo', $c->razon_social)

@php
    $dinero = fn ($n) => number_format((float) $n, 2);
    $pesos = fn ($n) => $n === null ? '—' : '$'.number_format((float) $n);
    $nombresMes = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $tituloMes = __($nombresMes[$periodo]).' '.$ejercicio;
    $mes = sprintf('%04d-%02d', $ejercicio, $periodo);
    $tabs = ['resultados' => __('Estado de resultados'), 'balance' => __('Balance general'), 'impuestos' => __('Impuestos'), 'cfdi' => __('Facturas')];
@endphp

@section('contenido')
@if($varios)<a href="{{ route('portal.inicio') }}" class="text-sm text-indigo-600 hover:underline print:hidden">← {{ __('Mis empresas') }}</a>@endif
<div class="flex flex-wrap items-end justify-between gap-4 mt-2 mb-4">
    <div>
        <h1 class="text-2xl font-bold">{{ $c->razon_social }}</h1>
        <p class="text-sm text-gray-500">{{ $c->rfc }} · {{ __('Contabilidad de :d', ['d' => $acceso->organization->name]) }}</p>
    </div>
    <form method="GET" class="flex items-center gap-2 print:hidden">
        <input type="hidden" name="ver" value="{{ $vista }}">
        <label class="text-sm text-gray-500">{{ __('Mes') }}</label>
        <input type="month" name="mes" value="{{ $mes }}" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm">
    </form>
</div>

<nav class="flex gap-1 border-b border-gray-200 mb-5 overflow-x-auto print:hidden">
    @foreach($tabs as $clave => $etiqueta)
        <a href="{{ route('portal.show', [$c->id, 'ver' => $clave, 'mes' => $mes]) }}"
           class="px-4 py-2 text-sm font-semibold border-b-2 -mb-px whitespace-nowrap {{ $vista === $clave ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-800' }}">{{ $etiqueta }}</a>
    @endforeach
</nav>

<div class="flex justify-between items-center mb-3">
    <p class="text-sm text-gray-500">
        @if($vista === 'resultados'){{ __('Acumulado de enero a :mes.', ['mes' => $tituloMes]) }}
        @elseif($vista === 'balance'){{ __('Al cierre de :mes.', ['mes' => $tituloMes]) }}
        @else{{ $tituloMes }}@endif
    </p>
    <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg text-sm bg-white border border-gray-200 text-gray-700 hover:border-gray-400 print:hidden">{{ __('Imprimir') }}</button>
</div>

@if($vista === 'resultados')
    @include('despacho._tabla_resultados', ['r' => $resultados])
@elseif($vista === 'balance')
    @include('despacho._tabla_balance', ['b' => $balance])
@elseif($vista === 'impuestos')
    @php($i = $hoja['isr'])
    @php($v = $hoja['iva'])
    <div class="grid sm:grid-cols-3 gap-4 mb-5">
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-sm text-gray-500">{{ __('ISR del mes') }}</div>
            <div class="text-2xl font-bold mt-1">{{ $pesos($i['a_cargo']) }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ $i['tipo'] === null ? __('Tu contador lo calcula aparte.') : __('Pago provisional a cargo') }}</div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-sm text-gray-500">{{ $v['a_favor'] ? __('IVA a favor') : __('IVA del mes') }}</div>
            <div class="text-2xl font-bold mt-1 {{ $v['a_favor'] ? 'text-emerald-700' : '' }}">{{ $pesos($v['a_favor'] ?: $v['a_cargo']) }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ __('Cobrado :c − acreditable :a', ['c' => $pesos($v['cobrado']), 'a' => $pesos($v['acreditable'])]) }}</div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-sm text-gray-500">{{ __('Retenciones a enterar') }}</div>
            <div class="text-2xl font-bold mt-1">{{ $pesos($hoja['retenciones']['isr'] + $hoja['retenciones']['iva'] + $hoja['retenciones']['isr_salarios']) }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ __('Sueldos, honorarios, arrendamiento y fletes') }}</div>
        </div>
    </div>
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="text-left px-3 py-2">{{ __('Mes') }}</th><th class="text-right px-3 py-2">{{ __('Ingresos para ISR') }}</th><th class="text-right px-3 py-2">{{ __('ISR a cargo') }}</th>
                <th class="text-right px-3 py-2">{{ __('IVA a cargo') }}</th><th class="text-right px-3 py-2">{{ __('IVA a favor') }}</th><th class="text-right px-3 py-2">{{ __('Retenciones') }}</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($hojas as $h)
                    <tr class="{{ $h['mes'] === $periodo ? 'font-semibold' : '' }}">
                        <td class="px-3 py-1.5">{{ __($nombresMes[$h['mes']]) }}</td>
                        <td class="px-3 py-1.5 text-right">{{ $pesos($h['isr']['ingresos'] ?? null) }}</td>
                        <td class="px-3 py-1.5 text-right">{{ $pesos($h['isr']['a_cargo']) }}</td>
                        <td class="px-3 py-1.5 text-right">{{ $pesos($h['iva']['a_cargo']) }}</td>
                        <td class="px-3 py-1.5 text-right">{{ $h['iva']['a_favor'] ? $pesos($h['iva']['a_favor']) : '' }}</td>
                        <td class="px-3 py-1.5 text-right">{{ $pesos($h['retenciones']['isr'] + $h['retenciones']['iva'] + $h['retenciones']['isr_salarios']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-xs text-gray-500 mt-2">{{ __('Cifras preliminares con las facturas contabilizadas. Tu contador las revisa y presenta las declaraciones; los importes finales son los de la declaración.') }}</p>
@else
    @php($tipos = ['I' => __('Ingreso'), 'E' => __('Nota de crédito'), 'P' => __('Pago'), 'N' => __('Nómina')])
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        @if($cfdis->isEmpty())
            <div class="p-8 text-center text-sm text-gray-500">{{ __('No hay facturas en :mes.', ['mes' => $tituloMes]) }}</div>
        @else
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                    <th class="text-left px-3 py-2">{{ __('Fecha') }}</th><th class="text-left px-3 py-2">{{ __('Tipo') }}</th>
                    <th class="text-left px-3 py-2">{{ __('Cliente o proveedor') }}</th><th class="text-right px-3 py-2">{{ __('Total') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($cfdis as $f)
                        <tr>
                            <td class="px-3 py-2 whitespace-nowrap text-gray-700">{{ $f->fecha->format('d/m/Y') }}</td>
                            <td class="px-3 py-2 whitespace-nowrap"><span class="text-xs font-semibold {{ $f->direccion === 'emitida' ? 'text-emerald-700' : 'text-indigo-700' }}">{{ $f->direccion === 'emitida' ? __('Emitida') : __('Recibida') }}</span>
                                <div class="text-xs text-gray-500">{{ $tipos[$f->tipo_comprobante] ?? $f->tipo_comprobante }}</div></td>
                            <td class="px-3 py-2"><div class="text-gray-900">{{ $f->nombreTercero() }}</div><div class="text-xs text-gray-500">{{ $f->rfcTercero() }}</div></td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">${{ $dinero($f->tipo_comprobante === 'P' ? ($f->pago['monto'] ?? 0) : $f->total) }}@if($f->moneda && ! in_array($f->moneda, ['MXN', 'XXX'], true)) <span class="text-xs text-gray-500">{{ $f->moneda }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="mt-3">{{ $cfdis->links() }}</div>
@endif
@endsection
