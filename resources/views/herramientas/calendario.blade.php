@extends('layouts.app')
@section('seo_titulo', __('Calendario fiscal :a: fechas límite del SAT, IMSS e INFONAVIT · Juancker', ['a' => $año]))
@section('seo_descripcion', __('Todas las fechas de :a: pagos provisionales del día 17, DIOT, contabilidad electrónica, declaraciones anuales, PTU y aguinaldo. Recíbelas cada mes por correo, gratis.', ['a' => $año]))
@push('seo')<link rel="canonical" href="{{ route('herramientas.calendario') }}">@endpush
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@section('content')
@php
    use App\Support\Herramientas\CalendarioFiscal;
    $etiquetas = ['pm' => __('Personas morales'), 'pf' => __('Personas físicas'), 'patrones' => __('Patrones'), 'asalariados' => __('Asalariados')];
    $mesActual = $hoy->year === $año ? $hoy->month : 1;
@endphp
<div class="max-w-5xl mx-auto px-5 py-10">
    @include('herramientas._migas', ['actual' => __('Calendario fiscal')])
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900">{{ __('Calendario fiscal :a', ['a' => $año]) }}</h1>
    <p class="text-gray-500 mt-3">{{ __('Las fechas límite más comunes del SAT, el IMSS y el INFONAVIT. Si el día cae en fin de semana o día festivo, se corre al siguiente día hábil.') }}</p>
    <div class="flex gap-2 mt-4 text-sm">
        @foreach([$año - 1, $año, $año + 1] as $a)
            @continue($a < 2025 || $a > 2030)
            <a href="{{ route('herramientas.calendario', $a === (int) $hoy->year ? [] : ['año' => $a]) }}" class="px-3 py-1 rounded-full border {{ $a === $año ? 'bg-blue-600 text-white border-blue-600' : 'border-gray-300 text-gray-600 hover:border-blue-400' }}">{{ $a }}</a>
        @endforeach
    </div>

    {{-- Recordatorio por correo --}}
    <div id="recordatorio" class="mt-8 rounded-2xl border border-blue-200 bg-blue-50 p-6">
        <h2 class="text-lg font-semibold text-blue-900">📬 {{ __('Recibe cada mes lo que vence') }}</h2>
        <p class="text-sm text-blue-800 mt-1">{{ __('El día 1 de cada mes te mandamos las fechas límite. Gratis; te das de baja con un clic.') }}</p>
        @if(session('recordatorio'))
            <p class="mt-3 text-sm font-semibold text-emerald-700">{{ session('recordatorio') }}</p>
        @else
            <form method="POST" action="{{ route('herramientas.recordatorio.suscribir') }}" class="mt-4 space-y-3">
                @csrf
                <div class="flex flex-col sm:flex-row gap-3">
                    <label for="email" class="sr-only">{{ __('Correo') }}</label>
                    <input id="email" name="email" type="email" required maxlength="190" value="{{ old('email') }}" placeholder="{{ __('tu@correo.com') }}" class="flex-1 rounded-xl border border-gray-300 px-4 py-3">
                    <button class="rounded-xl bg-blue-600 text-white font-semibold px-6 py-3 hover:bg-blue-700">{{ __('Quiero recibirlo') }}</button>
                </div>
                <label class="flex items-start gap-2 text-sm text-blue-900">
                    <input type="checkbox" name="acepto" value="1" required class="mt-1" @checked(old('acepto'))>
                    <span>{{ __('Acepto recibir el calendario fiscal por correo y el') }} <a href="{{ route('legal.privacidad') }}" class="underline">{{ __('aviso de privacidad') }}</a>.</span>
                </label>
                @include('partials.turnstile')
                @if($errors->any())<p class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
            </form>
        @endif
    </div>

    <div class="mt-10 space-y-8">
        @foreach($meses as $mes => $obligaciones)
            <section id="mes-{{ $mes }}" class="{{ $mes < $mesActual ? 'opacity-60' : '' }}">
                <h2 class="text-xl font-semibold text-gray-900 capitalize">{{ CalendarioFiscal::mes($mes) }} {{ $año }}</h2>
                <ul class="mt-3 divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
                    @foreach($obligaciones as $o)
                        <li class="flex gap-4 p-4 {{ $o['fecha']->isSameDay($hoy) ? 'bg-amber-50' : '' }}">
                            <div class="w-14 shrink-0 text-center">
                                <span class="block text-2xl font-bold text-blue-700">{{ $o['fecha']->day }}</span>
                                <span class="block text-xs text-gray-500">{{ mb_substr(CalendarioFiscal::mes($o['fecha']->month), 0, 3) }}</span>
                            </div>
                            <div>
                                <p class="font-semibold text-gray-900">{{ $o['titulo'] }}</p>
                                <p class="text-sm text-gray-600">{{ $o['detalle'] }}</p>
                                <p class="mt-1 flex flex-wrap gap-1">
                                    @foreach($o['quien'] as $q)<span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">{{ $etiquetas[$q] ?? $q }}</span>@endforeach
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
    <p class="text-xs text-gray-400 mt-6">{{ __('Guía general con las reglas del Código Fiscal de la Federación, la Resolución Miscelánea Fiscal, la Ley del Seguro Social y la Ley Federal del Trabajo. No incluye impuestos estatales (como el de nómina) ni los periodos de vacaciones del SAT; confirma tus fechas con tu contador.') }}</p>

    @include('herramientas._pie', ['ctaTitulo' => __('Para despachos: el tablero que te dice qué falta'), 'ctaTexto' => __('Juancker muestra, por cliente, si la declaración del mes ya se presentó y qué alertas tiene, y te manda el resumen por correo los días 10 y 15.')])
</div>
@endsection
