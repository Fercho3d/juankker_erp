@extends('layouts.app')
@section('seo_titulo', __('INPC :a: tabla del índice nacional de precios y factor de actualización · Juancker', ['a' => $años[0]]))
@section('seo_descripcion', __('Tabla del INPC mes por mes y calculadora del factor de actualización entre dos meses (art. 17-A del CFF). Con los datos que publica el INEGI en el DOF.'))
@push('seo')<link rel="canonical" href="{{ route('herramientas.inpc') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php
    use App\Support\Herramientas\CalendarioFiscal;
    $periodos = array_reverse(array_keys($todos));
    $nombre = fn ($p) => CalendarioFiscal::mes((int) substr($p, 5, 2)).' '.substr($p, 0, 4);
@endphp
<div class="max-w-5xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('INPC')])
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('INPC y factor de actualización') }}</h1>
    <p class="text-gray-500 mt-3">{{ __('El Índice Nacional de Precios al Consumidor que publica el INEGI. Último dato: :p.', ['p' => $nombre($periodos[0])]) }}</p>

    <form method="GET" action="{{ route('herramientas.inpc') }}" class="mt-8 rounded-2xl border border-gray-200 bg-white p-6 grid sm:grid-cols-3 gap-4 items-end">
        <label class="block"><span class="text-sm font-medium text-gray-700">{{ __('Mes más antiguo') }}</span>
            <select name="desde" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
                @foreach($periodos as $p)<option value="{{ $p }}" @selected(($factor['desde'] ?? $periodos[12] ?? null) === $p)>{{ $nombre($p) }}</option>@endforeach
            </select></label>
        <label class="block"><span class="text-sm font-medium text-gray-700">{{ __('Mes más reciente') }}</span>
            <select name="hasta" class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2">
                @foreach($periodos as $p)<option value="{{ $p }}" @selected(($factor['hasta'] ?? $periodos[0]) === $p)>{{ $nombre($p) }}</option>@endforeach
            </select></label>
        <button class="rounded-xl bg-blue-600 text-white font-semibold px-6 py-2.5 hover:bg-blue-700">{{ __('Calcular factor') }}</button>
    </form>
    @if($factor)
        <div class="mt-4 rounded-2xl bg-blue-50 border border-blue-200 p-6">
            <p class="text-sm text-blue-700">{{ __('Factor de actualización de :d a :h', ['d' => $nombre($factor['desde']), 'h' => $nombre($factor['hasta'])]) }}</p>
            <p class="text-4xl font-bold text-blue-900">{{ number_format($factor['valor'], 4) }}</p>
            <p class="text-xs text-blue-700 mt-1">{{ __('INPC :h ÷ INPC :d, truncado a diezmilésimos. Las contribuciones se actualizan con el INPC del mes anterior al más reciente y el del mes anterior al que debió pagarse.', ['h' => number_format($todos[$factor['hasta']], 3), 'd' => number_format($todos[$factor['desde']], 3)]) }}</p>
        </div>
    @endif

    <div class="mt-8 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr><th class="text-left p-3">{{ __('Mes') }}</th>@foreach($años as $a)<th class="text-right p-3">{{ $a }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach(range(1, 12) as $m)
                    <tr class="border-t border-gray-100">
                        <td class="p-3 capitalize">{{ CalendarioFiscal::mes($m) }}</td>
                        @foreach($años as $a)
                            @php($v = $todos[sprintf('%d-%02d', $a, $m)] ?? null)
                            <td class="p-3 text-right font-mono">{{ $v ? number_format($v, 3) : '—' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="border-t border-gray-200 bg-gray-50">
                    <td class="p-3 font-semibold">{{ __('Inflación anual') }}</td>
                    @foreach($años as $a)
                        @php($dic = $todos[$a.'-12'] ?? null)
                        @php($ant = $todos[($a - 1).'-12'] ?? null)
                        <td class="p-3 text-right font-semibold">{{ $dic && $ant ? number_format(($dic / $ant - 1) * 100, 2).'%' : '—' }}</td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
    <p class="text-xs text-gray-400 mt-4">{{ __('Base segunda quincena de julio 2018 = 100. Fuente: INEGI, publicado en el DOF. Lo actualizamos solos cada mes.') }}</p>

    @include('herramientas._pie', ['ctaTitulo' => __('Actualizaciones y ajustes, sin hoja de cálculo'), 'ctaTexto' => __('Juancker trae el INPC del DOF cada mes y lo usa para actualizar declaraciones pagadas tarde y en los ajustes del IVA del artículo 5-A.')])
</div>
@endsection
