@extends('layouts.superadmin')
@section('title', __('Cotizaciones'))

@section('content')
<div class="max-w-5xl space-y-4">
    @forelse($solicitudes as $s)
        <div class="bg-white rounded-2xl shadow-sm border {{ $s->atendida_at ? 'border-slate-200 opacity-60' : 'border-blue-300' }} p-5">
            <div class="flex flex-wrap justify-between gap-2">
                <div>
                    <div class="font-semibold text-slate-900">{{ $s->empresa ?: $s->nombre }} <span class="ml-1 text-xs font-normal px-2 py-0.5 rounded-full bg-slate-100">{{ __(\App\Models\SolicitudCotizacion::TIPOS[$s->tipo] ?? $s->tipo) }}</span></div>
                    <div class="text-sm text-slate-600">{{ $s->nombre }} · <a href="mailto:{{ $s->correo }}">{{ $s->correo }}</a>@if($s->telefono) · {{ $s->telefono }}@endif</div>
                </div>
                <div class="text-xs text-slate-500 text-right">{{ $s->created_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}
                    <form method="POST" action="{{ route('superadmin.cotizaciones.atender', $s) }}" class="mt-1">@csrf
                        <button class="text-xs font-semibold {{ $s->atendida_at ? 'text-slate-500' : 'text-blue-700' }}">{{ $s->atendida_at ? __('Marcar como pendiente') : __('Marcar como atendida') }}</button></form>
                </div>
            </div>
            <p class="mt-3 text-sm whitespace-pre-line bg-slate-50 rounded-lg p-3">{{ $s->mensaje }}</p>
        </div>
    @empty
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-500">{{ __('Todavía no hay solicitudes.') }}</div>
    @endforelse
</div>
@endsection
