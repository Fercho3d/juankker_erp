@extends('layouts.app')
@section('seo_titulo', __('Calculadora de declaración anual: ¿saldo a favor o a pagar? · Juancker'))
@section('seo_descripcion', __('Estima tu declaración anual de sueldos con deducciones personales, revisa si estás obligado a presentarla y hasta cuándo tienes. Gratis y sin registrarte.'))
@push('seo')
<link rel="canonical" href="{{ route('herramientas.anual') }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => __('Calculadora de declaración anual'), 'url' => route('herramientas.anual'), 'applicationCategory' => 'FinanceApplication', 'operatingSystem' => 'Web', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'MXN'], 'inLanguage' => 'es-MX'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php($p = fn ($v) => '$'.number_format($v, 2))
<div class="max-w-4xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('Declaración anual')])
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Calculadora de declaración anual') }}</h1>
    <p class="text-gray-500 mt-3">{{ __('Para quien recibe sueldo: estima si te sale saldo a favor o a pagar. Las personas físicas la presentan a más tardar el :f.', ['f' => $vence->day.' '.\App\Support\Herramientas\CalendarioFiscal::mes($vence->month).' '.$vence->year]) }}</p>

    <form method="POST" action="{{ route('herramientas.anual') }}" class="mt-8 grid sm:grid-cols-2 gap-4 rounded-2xl border border-gray-200 bg-white p-6">
        @csrf
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('Ejercicio') }}</span>
            <select name="ejercicio" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
                @foreach(array_reverse($ejercicios) as $e)<option value="{{ $e }}" @selected((int) old('ejercicio', request('ejercicio', $ejercicios[0])) === $e)>{{ $e }}</option>@endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('Ingresos gravados por sueldos en el año') }}</span>
            <input name="gravados" type="number" step="0.01" min="0" required value="{{ old('gravados', request('gravados')) }}" placeholder="240000" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
            <span class="text-xs text-gray-500">{{ __('Vienen en tus recibos de nómina o en la constancia de tu patrón.') }}</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('Ingresos exentos (opcional)') }}</span>
            <input name="exentos" type="number" step="0.01" min="0" value="{{ old('exentos', request('exentos')) }}" placeholder="0" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
            <span class="text-xs text-gray-500">{{ __('Parte exenta del aguinaldo, prima vacacional, etc. Cuenta para el tope de deducciones.') }}</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700">{{ __('ISR que te retuvieron') }}</span>
            <input name="retenido" type="number" step="0.01" min="0" required value="{{ old('retenido', request('retenido')) }}" placeholder="25000" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
        </label>
        <label class="block sm:col-span-2">
            <span class="text-sm font-medium text-gray-700">{{ __('Deducciones personales (opcional)') }}</span>
            <input name="deducciones" type="number" step="0.01" min="0" value="{{ old('deducciones', request('deducciones')) }}" placeholder="18000" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
            <span class="text-xs text-gray-500">{{ __('Médicos, dentistas, psicólogos, lentes, hospital, intereses reales de tu crédito hipotecario, primas de gastos médicos, donativos, funerales y transporte escolar obligatorio. Con factura a tu nombre y pagados con tarjeta o transferencia.') }}</span>
        </label>
        <div class="sm:col-span-2"><button class="rounded-xl bg-blue-600 text-white font-semibold px-6 py-3 hover:bg-blue-700">{{ __('Calcular') }}</button></div>
        @if($errors->any())<p class="sm:col-span-2 text-sm text-red-600">{{ $errors->first() }}</p>@endif
    </form>

    @if($resultado)
        @php($favor = $resultado['resultado'] < 0)
        <div class="mt-8 rounded-2xl p-6 {{ $favor ? 'bg-emerald-50 border border-emerald-200' : ($resultado['resultado'] > 0 ? 'bg-amber-50 border border-amber-200' : 'bg-gray-50 border border-gray-200') }}">
            <p class="text-sm {{ $favor ? 'text-emerald-700' : 'text-amber-700' }}">{{ $favor ? __('Saldo a favor estimado') : ($resultado['resultado'] > 0 ? __('ISR a cargo estimado') : __('Sin saldo')) }}</p>
            <p class="text-4xl font-bold {{ $favor ? 'text-emerald-900' : 'text-amber-900' }}">{{ $p(abs($resultado['resultado'])) }}</p>
            @if($favor)<p class="text-sm text-emerald-700 mt-2">{{ __('Lo pides en la misma declaración y el SAT lo deposita en la cuenta CLABE que indiques.') }}</p>@endif
        </div>
        <div class="mt-4 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="w-full text-sm">
                <tbody>
                    <tr><td class="p-3 text-gray-600">{{ __('Deducciones personales que cuentan') }}</td><td class="p-3 text-right">{{ $p($resultado['deducible']) }}</td></tr>
                    <tr class="border-t border-gray-100"><td class="p-3 text-gray-600">{{ __('Tope: 5 UMA anuales o 15% de tus ingresos, lo menor') }}</td><td class="p-3 text-right">{{ $p($resultado['tope']) }}</td></tr>
                    <tr class="border-t border-gray-100"><td class="p-3 text-gray-600">{{ __('Base del impuesto') }}</td><td class="p-3 text-right">{{ $p($resultado['base']) }}</td></tr>
                    <tr class="border-t border-gray-100"><td class="p-3 text-gray-600">{{ __('ISR del año (tarifa del art. 152)') }}</td><td class="p-3 text-right">{{ $p($resultado['isr']) }}</td></tr>
                    <tr class="border-t border-gray-100"><td class="p-3 text-gray-600">{{ __('Menos lo que te retuvieron') }}</td><td class="p-3 text-right">−{{ $p($resultado['retenido']) }}</td></tr>
                    @if($resultado['ahorro'] > 0)<tr class="border-t border-gray-100"><td class="p-3 text-emerald-700">{{ __('Lo que te ahorran tus deducciones') }}</td><td class="p-3 text-right text-emerald-700">{{ $p($resultado['ahorro']) }}</td></tr>@endif
                </tbody>
            </table>
        </div>
        <p class="text-xs text-gray-500 mt-3">{{ __('Estimación sólo para ingresos por sueldos. Las colegiaturas, las aportaciones voluntarias para el retiro y otros ingresos (honorarios, rentas, intereses) tienen reglas propias; la declaración oficial se presenta en el portal del SAT.') }}</p>
    @endif

    <section class="mt-12 text-gray-700">
        <h2 class="text-xl font-semibold text-gray-900">{{ __('¿Estoy obligado a presentar la declaración anual?') }}</h2>
        <p class="text-gray-600 mt-2">{{ __('Si sólo tienes sueldo, debes presentarla cuando:') }}</p>
        <ul class="list-disc pl-6 mt-2 space-y-1 text-gray-600">
            <li>{{ __('Tus ingresos del año pasaron de $400,000.') }}</li>
            <li>{{ __('Trabajaste para dos o más patrones al mismo tiempo.') }}</li>
            <li>{{ __('Dejaste de trabajar antes del 31 de diciembre.') }}</li>
            <li>{{ __('Recibiste indemnización o pagos por separación, o te pagó alguien que no está obligado a retenerte (como un organismo internacional o una embajada).') }}</li>
            <li>{{ __('Además del sueldo tuviste otros ingresos: honorarios, rentas, intereses o venta de bienes.') }}</li>
        </ul>
        <p class="text-gray-600 mt-3">{{ __('Aunque no estés obligado, conviene presentarla si tienes deducciones personales: muchas veces el resultado es saldo a favor.') }}</p>
        <h2 class="text-xl font-semibold text-gray-900 mt-8">{{ __('¿Prefieres que la haga un contador?') }}</h2>
        <p class="text-gray-600 mt-2">{{ __('Busca un despacho contable cerca de ti en nuestro directorio.') }} <a href="{{ route('directorio.index') }}" class="text-blue-600 hover:underline">{{ __('Ver el directorio de contadores') }}</a></p>
    </section>

    @include('herramientas._pie', ['ctaTitulo' => __('¿Tienes negocio o eres contador?'), 'ctaTexto' => __('Juancker descarga los CFDI del SAT con la e.firma, arma las pólizas y el papel de trabajo de ISR e IVA de cada mes.')])
</div>
@endsection
