@extends('layouts.app')
@section('seo_titulo', __('Tipo de cambio del dólar hoy en el DOF (FIX Banxico) · Juancker'))
@section('seo_descripcion', __('El tipo de cambio oficial del dólar publicado en el Diario Oficial de la Federación para solventar obligaciones en moneda extranjera. Historial de los últimos 30 días.'))
@push('seo')<link rel="canonical" href="{{ route('herramientas.tipo-cambio') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php($f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->day.' '.\App\Support\Herramientas\CalendarioFiscal::mes(\Illuminate\Support\Carbon::parse($d)->month).' '.\Illuminate\Support\Carbon::parse($d)->year)
<div class="max-w-4xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('Tipo de cambio')])
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Tipo de cambio del dólar en el DOF') }}</h1>
    <p class="text-gray-500 mt-3">{{ __('El que publica el Banco de México en el Diario Oficial de la Federación y sirve para solventar obligaciones en dólares y para la contabilidad.') }}</p>

    @if($hoy)
        <div class="mt-8 grid sm:grid-cols-2 gap-4">
            <div class="rounded-2xl bg-blue-50 border border-blue-200 p-6">
                <p class="text-sm text-blue-700">{{ __('Publicado el :f', ['f' => $f($hoy->fecha)]) }}</p>
                <p class="text-5xl font-bold text-blue-900 mt-1">${{ number_format($hoy->valor, 4) }}</p>
                <p class="text-sm text-blue-700 mt-1">{{ __('pesos por dólar') }}</p>
            </div>
            @if($promedio)
                <div class="rounded-2xl bg-white border border-gray-200 p-6">
                    <p class="text-sm text-gray-600">{{ __('Promedio del mes hasta hoy') }}</p>
                    <p class="text-4xl font-bold text-gray-900 mt-1">${{ number_format($promedio, 4) }}</p>
                </div>
            @endif
        </div>
        <div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600"><tr><th class="text-left p-3">{{ __('Fecha de publicación') }}</th><th class="text-right p-3">{{ __('Pesos por dólar') }}</th></tr></thead>
                <tbody>
                    @foreach($filas as $fila)
                        <tr class="border-t border-gray-100"><td class="p-3">{{ $f($fila->fecha) }}</td><td class="p-3 text-right font-mono">{{ number_format($fila->valor, 4) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="mt-8 text-gray-500">{{ __('Estamos trayendo el tipo de cambio del DOF; vuelve en unos minutos.') }}</p>
    @endif
    <p class="text-xs text-gray-400 mt-4">{{ __('Fuente: indicadores del Sistema de Información del DOF. Los fines de semana y días inhábiles no hay publicación: se usa la del último día hábil anterior.') }}</p>

    @include('herramientas._pie', ['ctaTitulo' => __('¿Facturas o compras en dólares?'), 'ctaTexto' => __('Juancker trae solo el tipo de cambio del DOF, registra la diferencia cambiaria de cada pago y revalúa tus saldos en dólares al cierre del mes.')])
</div>
@endsection
