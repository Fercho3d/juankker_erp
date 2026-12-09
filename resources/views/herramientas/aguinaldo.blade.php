@extends('layouts.app')
@section('seo_titulo', __('Calculadora de aguinaldo :a con ISR: parte exenta y retención · Juancker', ['a' => $año]))
@section('seo_descripcion', __('Calcula tu aguinaldo :a: cuánto te toca por días trabajados, cuánto está exento (30 UMA) y el ISR que te retienen por el método de la ley y el del reglamento.', ['a' => $año]))
@push('seo')
<link rel="canonical" href="{{ route('herramientas.aguinaldo') }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => __('Calculadora de aguinaldo'), 'url' => route('herramientas.aguinaldo'), 'applicationCategory' => 'FinanceApplication', 'operatingSystem' => 'Web', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'MXN'], 'inLanguage' => 'es-MX'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php($p = fn ($v) => '$'.number_format($v, 2))
<div class="max-w-4xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('Aguinaldo')])
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Calculadora de aguinaldo :a', ['a' => $año]) }}</h1>
    <p class="text-gray-500 mt-3">{{ __('Por ley te toca al menos 15 días de salario, a más tardar el 20 de diciembre. Si no trabajaste todo el año, la parte proporcional.') }}</p>

    <form method="POST" action="{{ route('herramientas.aguinaldo') }}" class="mt-8 grid sm:grid-cols-3 gap-4 rounded-2xl border border-gray-200 bg-white p-6">
        @csrf
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('Sueldo mensual bruto') }}</span>
            <input name="sueldo" type="number" step="0.01" min="1" required value="{{ old('sueldo', request('sueldo')) }}" placeholder="15000" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('Días de aguinaldo') }}</span>
            <input name="dias" type="number" min="15" max="365" required value="{{ old('dias', request('dias', 15)) }}" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('Días trabajados en el año') }}</span>
            <input name="trabajados" type="number" min="1" max="365" required value="{{ old('trabajados', request('trabajados', 365)) }}" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
        </label>
        <div class="sm:col-span-3">
            <button class="rounded-xl bg-blue-600 text-white font-semibold px-6 py-3 hover:bg-blue-700">{{ __('Calcular') }}</button>
        </div>
        @if($errors->any())<p class="sm:col-span-3 text-sm text-red-600">{{ $errors->first() }}</p>@endif
    </form>

    @if($resultado)
        <div class="mt-8 grid sm:grid-cols-3 gap-4">
            <div class="rounded-2xl bg-blue-50 border border-blue-200 p-5">
                <p class="text-sm text-blue-700">{{ __('Aguinaldo bruto') }}</p>
                <p class="text-3xl font-bold text-blue-900">{{ $p($resultado['aguinaldo']) }}</p>
                <p class="text-xs text-blue-700 mt-1">{{ __(':d días × :s diarios × :t/365 días trabajados', ['d' => $resultado['dias'], 's' => $p($resultado['diario']), 't' => $resultado['dias_trabajados']]) }}</p>
            </div>
            <div class="rounded-2xl bg-emerald-50 border border-emerald-200 p-5">
                <p class="text-sm text-emerald-700">{{ __('Exento de ISR') }}</p>
                <p class="text-3xl font-bold text-emerald-900">{{ $p($resultado['exento']) }}</p>
                <p class="text-xs text-emerald-700 mt-1">{{ __('Hasta 30 UMA: :t', ['t' => $p($resultado['tope_exento'])]) }}</p>
            </div>
            <div class="rounded-2xl bg-amber-50 border border-amber-200 p-5">
                <p class="text-sm text-amber-700">{{ __('Gravado') }}</p>
                <p class="text-3xl font-bold text-amber-900">{{ $p($resultado['gravado']) }}</p>
                <p class="text-xs text-amber-700 mt-1">{{ __('Lo que pasa de las 30 UMA') }}</p>
            </div>
        </div>
        <div class="mt-4 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600"><tr><th class="text-left p-3">{{ __('Método de retención') }}</th><th class="text-right p-3">{{ __('ISR') }}</th><th class="text-right p-3">{{ __('Recibes') }}</th></tr></thead>
                <tbody>
                    <tr class="border-t border-gray-100"><td class="p-3">{{ __('Ley del ISR (art. 96)') }}<br><span class="text-xs text-gray-500">{{ __('Se suma al sueldo del mes y se calcula con la tarifa mensual.') }}</span></td><td class="p-3 text-right">{{ $p($resultado['isr_ley']) }}</td><td class="p-3 text-right font-semibold">{{ $p($resultado['neto_ley']) }}</td></tr>
                    <tr class="border-t border-gray-100"><td class="p-3">{{ __('Reglamento del ISR (art. 174)') }}<br><span class="text-xs text-gray-500">{{ __('Reparte el aguinaldo en el año para sacar una tasa; tu patrón puede elegirlo.') }}</span></td><td class="p-3 text-right">{{ $p($resultado['isr_reglamento']) }}</td><td class="p-3 text-right font-semibold">{{ $p($resultado['neto_reglamento']) }}</td></tr>
                </tbody>
            </table>
        </div>
        <p class="text-xs text-gray-500 mt-3">{{ __('Es una estimación con la tarifa del ISR y la UMA de :a ($:u diarios); no incluye el subsidio para el empleo. Si te retienen de más, lo recuperas en tu declaración anual.', ['a' => $año, 'u' => number_format($uma['diaria'], 2)]) }}
            <a href="{{ route('herramientas.anual') }}" class="text-blue-600 hover:underline">{{ __('Calcula tu declaración anual') }}</a></p>
    @endif

    <section class="mt-12 space-y-4 text-gray-700">
        <h2 class="text-xl font-semibold text-gray-900">{{ __('Preguntas frecuentes del aguinaldo') }}</h2>
        <div><h3 class="font-semibold">{{ __('¿Cuánto aguinaldo me toca?') }}</h3><p class="text-gray-600">{{ __('Al menos 15 días de salario (artículo 87 de la Ley Federal del Trabajo). Si tu contrato da más días, usa esos. Si entraste o saliste a mitad de año, te toca la parte proporcional a los días trabajados.') }}</p></div>
        <div><h3 class="font-semibold">{{ __('¿Cuánto está libre de impuestos?') }}</h3><p class="text-gray-600">{{ __('Hasta 30 veces la UMA diaria (artículo 93, fracción XIV, de la Ley del ISR): :t en :a. Por lo que pase de ahí se paga ISR.', ['t' => $p(30 * $uma['diaria']), 'a' => $año]) }}</p></div>
        <div><h3 class="font-semibold">{{ __('¿Cuándo me lo tienen que pagar?') }}</h3><p class="text-gray-600">{{ __('Antes del 20 de diciembre. Si no te lo pagan, puedes acudir a la Procuraduría Federal de la Defensa del Trabajo (PROFEDET).') }}</p></div>
    </section>

    @include('herramientas._pie', ['ctaTitulo' => __('¿Tienes empleados?'), 'ctaTexto' => __('En la contabilidad de Juancker, los recibos de nómina timbrados se convierten solos en la póliza del periodo, con el ISR retenido listo para el papel de trabajo.')])
</div>
@endsection
