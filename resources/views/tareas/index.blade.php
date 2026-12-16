@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php($input = 'w-full px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-8 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">{{ __('Tareas programadas') }}</h1>
        <p class="text-sm text-gray-600 mt-1">{{ __('Cosas que el ERP hace solo y te manda por correo: reportes y recordatorios (sin costo) o instrucciones para el asistente de IA (gastan saldo de IA). Corren en segundo plano, varias a la vez.') }}</p>
    </div>

    @if (session('status'))
        <div class="rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm px-4 py-3">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm px-4 py-3">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('tareas.store') }}" class="bg-white rounded-2xl border border-gray-200 p-6 space-y-4" id="tarea-form">
        @csrf
        <h2 class="font-semibold text-gray-900">{{ __('Nueva tarea') }}</h2>
        <div class="grid sm:grid-cols-2 gap-4">
            <label class="text-sm space-y-1"><span class="text-gray-600">{{ __('Nombre') }}</span>
                <input name="nombre" required maxlength="120" value="{{ old('nombre') }}" class="{{ $input }}" placeholder="{{ __('Ventas de la semana') }}"></label>
            <label class="text-sm space-y-1"><span class="text-gray-600">{{ __('Qué hace') }}</span>
                <select name="tipo" id="tarea-tipo" class="{{ $input }}">
                    @foreach (\App\Models\TareaProgramada::TIPOS as $k => $v)<option value="{{ $k }}" @selected(old('tipo') === $k)>{{ __($v) }}</option>@endforeach
                </select></label>
            <label class="text-sm space-y-1" data-tipo="reporte"><span class="text-gray-600">{{ __('Reporte') }}</span>
                <select name="herramienta" class="{{ $input }}">
                    @foreach ($reportes as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach
                </select></label>
            <label class="text-sm space-y-1" data-tipo="reporte"><span class="text-gray-600">{{ __('Periodo (para ventas)') }}</span>
                <select name="periodo" class="{{ $input }}">
                    @foreach (\App\Support\Tareas\Programador::PERIODOS as $k => $v)<option value="{{ $k }}" @selected($k === 'semana')>{{ __($v) }}</option>@endforeach
                </select></label>
            <label class="text-sm space-y-1 sm:col-span-2 hidden" data-tipo="ia recordatorio"><span class="text-gray-600">{{ __('Instrucciones o texto del recordatorio') }}</span>
                <textarea name="instrucciones" rows="3" maxlength="4000" class="{{ $input }}" placeholder="{{ __('Revisa las ventas de ayer, compáralas con el mismo día de la semana pasada y dime qué productos subieron o bajaron más.') }}">{{ old('instrucciones') }}</textarea></label>
            <label class="text-sm space-y-1"><span class="text-gray-600">{{ __('Cuándo') }}</span>
                <select name="frecuencia" id="tarea-frecuencia" class="{{ $input }}">
                    @foreach (\App\Models\TareaProgramada::FRECUENCIAS as $k => $v)<option value="{{ $k }}" @selected(($k === 'semanal' && ! old('frecuencia')) || old('frecuencia') === $k)>{{ __($v) }}</option>@endforeach
                </select></label>
            <div class="grid grid-cols-2 gap-3">
                <label class="text-sm space-y-1"><span class="text-gray-600">{{ __('Hora') }}</span>
                    <input type="time" name="hora" value="{{ old('hora', '08:00') }}" class="{{ $input }}"></label>
                <label class="text-sm space-y-1" id="tarea-dia"><span class="text-gray-600">{{ __('Día') }}</span>
                    <select name="dia" class="{{ $input }}">
                        @foreach ([1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'] as $n => $d)<option value="{{ $n }}" data-semana>{{ __($d) }}</option>@endforeach
                        @foreach (range(1, 28) as $n)<option value="{{ $n }}" data-mes hidden>{{ $n }}</option>@endforeach
                    </select></label>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="avisar_correo" value="1" checked> {{ __('Mandarme el resultado por correo') }}</label>
        <button class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-medium">{{ __('Programar') }}</button>
        <p class="text-xs text-gray-500">{{ __('También puedes pedírselo al asistente: "cada lunes a las 8 mándame las ventas de la semana".') }}</p>
    </form>

    <section class="space-y-3">
        @forelse ($tareas as $t)
            <div class="bg-white rounded-2xl border border-gray-200 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="font-semibold text-gray-900">{{ $t->nombre }}
                            <span class="ml-2 text-xs px-2 py-0.5 rounded-full {{ $t->tipo === 'ia' ? 'bg-violet-100 text-violet-700' : 'bg-gray-100 text-gray-600' }}">{{ __(\App\Models\TareaProgramada::TIPOS[$t->tipo] ?? $t->tipo) }}</span>
                            @unless ($t->activa)<span class="ml-1 text-xs px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">{{ __('En pausa') }}</span>@endunless
                        </div>
                        <div class="text-sm text-gray-500">{{ $t->descripcionFrecuencia() }}
                            @if ($t->proxima_at) · {{ __('próxima: :f', ['f' => $t->proxima_at->setTimezone('America/Mexico_City')->format('d/m/Y H:i')]) }}@endif
                        </div>
                        @if ($t->tipo === 'reporte')<div class="text-sm text-gray-600 mt-1">{{ __(\App\Models\TareaProgramada::REPORTES[$t->herramienta] ?? $t->herramienta) }}</div>
                        @else<div class="text-sm text-gray-600 mt-1">{{ \Illuminate\Support\Str::limit($t->instrucciones, 160) }}</div>@endif
                    </div>
                    <div class="flex gap-2 text-sm">
                        <form method="POST" action="{{ route('tareas.ejecutar', $t) }}">@csrf<button class="px-3 py-1.5 rounded-xl border border-gray-300">{{ __('Correr ahora') }}</button></form>
                        <form method="POST" action="{{ route('tareas.alternar', $t) }}">@csrf<button class="px-3 py-1.5 rounded-xl border border-gray-300">{{ $t->activa ? __('Pausar') : __('Reanudar') }}</button></form>
                        <form method="POST" action="{{ route('tareas.destroy', $t) }}" onsubmit="return confirm({{ Js::from(__('¿Eliminar esta tarea?')) }})">@csrf @method('DELETE')<button class="px-3 py-1.5 rounded-xl border border-red-200 text-red-700">{{ __('Eliminar') }}</button></form>
                    </div>
                </div>
                @if ($t->ejecuciones->isNotEmpty())
                    <details class="mt-3 text-sm">
                        <summary class="cursor-pointer text-indigo-600">{{ __('Últimas ejecuciones') }}</summary>
                        <div class="mt-2 space-y-3">
                            @foreach ($t->ejecuciones as $e)
                                <div class="border-l-2 pl-3 {{ $e->estado === 'error' ? 'border-red-300' : ($e->estado === 'ok' ? 'border-emerald-300' : 'border-gray-300') }}">
                                    <div class="text-xs text-gray-500">{{ $e->created_at->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }} · {{ ['en_cola' => __('En cola'), 'corriendo' => __('Corriendo'), 'ok' => __('Lista'), 'error' => __('Con error')][$e->estado] ?? $e->estado }}@if ($e->costo) · ${{ number_format($e->costo, 2) }} {{ __('de IA') }}@endif</div>
                                    @if ($e->resultado)<div class="mt-1 text-gray-700 max-h-64 overflow-auto">@include('tareas._datos', ['datos' => json_decode($e->resultado, true)])</div>@endif
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500 text-center py-6">{{ __('Todavía no tienes tareas programadas.') }}</p>
        @endforelse
    </section>
</div>
<script>
(() => {
    const tipo = document.getElementById('tarea-tipo'), frec = document.getElementById('tarea-frecuencia'), dia = document.getElementById('tarea-dia');
    const pintar = () => {
        document.querySelectorAll('#tarea-form [data-tipo]').forEach(el => el.classList.toggle('hidden', !el.dataset.tipo.split(' ').includes(tipo.value)));
        dia.classList.toggle('invisible', !['semanal', 'mensual'].includes(frec.value));
        const sel = dia.querySelector('select');
        sel.querySelectorAll('[data-semana]').forEach(o => o.hidden = frec.value !== 'semanal');
        sel.querySelectorAll('[data-mes]').forEach(o => o.hidden = frec.value !== 'mensual');
        if (sel.selectedOptions[0]?.hidden) sel.querySelector(frec.value === 'mensual' ? '[data-mes]' : '[data-semana]').selected = true;
    };
    tipo.addEventListener('change', pintar); frec.addEventListener('change', pintar); pintar();
})();
</script>
@endsection
