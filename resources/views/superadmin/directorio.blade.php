@extends('layouts.superadmin')
@section('title', __('Bajas del directorio'))

@section('content')
<div class="max-w-5xl space-y-6">
    @if(session('status'))<div class="rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</div>@endif
    <p class="text-sm text-slate-500">{{ __('Solicitudes ARCO del directorio de contadores. Si nadie las atiende, se aplican solas al cumplirse :n días hábiles (lo que promete el aviso de privacidad).', ['n' => \App\Models\DirectorioSolicitud::DIAS_HABILES]) }}</p>

    @forelse($pendientes as $s)
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <div class="flex flex-wrap justify-between gap-2">
                <div>
                    <div class="font-semibold text-slate-900">{{ $s->despacho }} <span class="text-slate-400 font-normal">#{{ $s->directorio_despacho_id }}</span></div>
                    <div class="text-xs text-slate-500">{{ $s->directorioDespacho?->direccion }} · {{ $s->directorioDespacho?->municipio }}, {{ $s->directorioDespacho?->estado }}</div>
                </div>
                <div class="text-xs text-right text-slate-500">{{ __('Recibida') }} {{ $s->created_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}<br>
                    <span class="font-semibold text-amber-700">{{ __('Vence') }} {{ $s->vence()->format('d/m/Y') }}</span></div>
            </div>
            <dl class="mt-3 grid sm:grid-cols-2 gap-x-6 gap-y-1 text-sm">
                <div><dt class="inline text-slate-500">{{ __('Pide') }}:</dt> <dd class="inline font-semibold">{{ __(\App\Models\DirectorioSolicitud::TIPOS[$s->tipo] ?? $s->tipo) }}</dd></div>
                <div><dt class="inline text-slate-500">{{ __('Motivo') }}:</dt> <dd class="inline">{{ __(\App\Models\DirectorioSolicitud::MOTIVOS[$s->motivo] ?? $s->motivo) }}</dd></div>
                <div><dt class="inline text-slate-500">{{ __('Solicitante') }}:</dt> <dd class="inline">{{ $s->solicitante_nombre }} · <a href="mailto:{{ $s->solicitante_correo }}">{{ $s->solicitante_correo }}</a></dd></div>
                <div><dt class="inline text-slate-500">IP:</dt> <dd class="inline font-mono text-xs">{{ $s->ip }}</dd></div>
            </dl>
            @if($s->motivo_detalle)<p class="mt-2 text-sm bg-slate-50 rounded-lg p-3">{{ $s->motivo_detalle }}</p>@endif
            <form method="POST" action="{{ route('superadmin.directorio.resolver', $s) }}" class="mt-4 flex flex-wrap items-center gap-2">
                @csrf
                <input name="resolucion" maxlength="500" placeholder="{{ __('Nota para el solicitante (obligatoria al rechazar)') }}" class="flex-1 min-w-[16rem] rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <button name="accion" value="ocultar" class="px-3 py-2 rounded-lg bg-slate-900 text-white text-sm">{{ __('Ocultar') }}</button>
                <button name="accion" value="eliminar" class="px-3 py-2 rounded-lg bg-red-600 text-white text-sm" onclick="return confirm({{ Js::from(__('¿Eliminar los datos de este despacho? Ya no se volverá a publicar.')) }})">{{ __('Eliminar datos') }}</button>
                <button name="accion" value="rechazar" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">{{ __('Rechazar') }}</button>
            </form>
        </div>
    @empty
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-500">{{ __('No hay solicitudes pendientes.') }}</div>
    @endforelse

    @if($resueltas->isNotEmpty())
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-500"><tr>
                    <th class="px-5 py-3">{{ __('Resuelta') }}</th><th class="px-5 py-3">{{ __('Despacho') }}</th><th class="px-5 py-3">{{ __('Solicitante') }}</th><th class="px-5 py-3">{{ __('Resultado') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($resueltas as $s)
                        <tr>
                            <td class="px-5 py-3 whitespace-nowrap">{{ $s->resuelta_at?->timezone('America/Mexico_City')->format('d/m/Y') }}</td>
                            <td class="px-5 py-3">{{ $s->despacho }}</td>
                            <td class="px-5 py-3">{{ $s->solicitante_correo }}</td>
                            <td class="px-5 py-3"><span class="font-semibold {{ $s->estado === 'rechazada' ? 'text-slate-500' : 'text-emerald-700' }}">{{ $s->estado === 'rechazada' ? __('Rechazada') : __(\App\Models\DirectorioSolicitud::TIPOS[$s->tipo] ?? $s->tipo) }}</span>
                                <div class="text-xs text-slate-400">{{ $s->resolucion }}</div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
