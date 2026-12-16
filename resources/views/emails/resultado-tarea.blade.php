@extends('emails.layout', ['title' => $tarea->nombre])

@section('content')
    <h1 style="font-size:22px;margin:0 0 6px;">{{ $tarea->nombre }}</h1>
    <p style="margin:0 0 18px;color:#64748b;font-size:13px;">{{ $tarea->descripcionFrecuencia() }} · {{ $ejecucion->termino_at?->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>
    @if ($ejecucion->estado === 'error')
        <p style="margin:0 0 16px;color:#b91c1c;">{{ __('La tarea no terminó bien:') }}</p>
    @endif
    <div style="color:#1f2937;">
        @include('tareas._datos', ['datos' => $datos])
    </div>
    <p style="margin:24px 0 0;color:#94a3b8;font-size:12px;">{{ __('Cambia o pausa tus tareas en :u', ['u' => route('tareas.index')]) }}</p>
@endsection
