@extends('layouts.superadmin')
@section('title', __('Migraciones de CONTPAQi'))

@section('content')
<p class="text-sm text-slate-500 mb-4 max-w-5xl">{{ __('Respaldos que mandaron los despachos. Descárgalo, revísalo con `php artisan contpaqi:respaldo <id>` y sigue docs/contpaqi-bak.md. Al marcarla terminada o rechazada se avisa por correo a quien la mandó; el archivo se borra solo a los :d días.', ['d' => \App\Models\MigracionContpaqi::DIAS_ARCHIVO]) }}</p>
<div class="space-y-4 max-w-5xl">
    @forelse($migraciones as $m)
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="font-semibold text-slate-900">#{{ $m->id }} · {{ $m->contribuyente?->razon_social }} <span class="font-mono text-slate-500">{{ $m->contribuyente?->rfc }}</span></div>
                    <div class="text-xs text-slate-500">{{ $m->organization?->name }} · {{ $m->user?->name }} &lt;{{ $m->user?->email }}&gt; · {{ $m->created_at->format('d/m/Y H:i') }}</div>
                    <div class="text-sm mt-1">{{ $m->nombre_archivo }} · {{ \App\Models\MigracionContpaqi::humano($m->tamano) }} · <span class="font-mono">{{ $m->tipo }}</span></div>
                    @if($m->comentario)<p class="text-sm text-slate-600 mt-1">“{{ $m->comentario }}”</p>@endif
                </div>
                <div class="flex items-center gap-3 text-sm">
                    @if($m->tieneArchivo())
                        <a href="{{ route('superadmin.contpaqi.descargar', $m) }}" class="font-semibold">{{ __('Descargar') }}</a>
                        @unless($m->abierta())
                            <form method="POST" action="{{ route('superadmin.contpaqi.archivo', $m) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar el archivo del respaldo? No se puede deshacer.')) }})">
                                @csrf @method('DELETE')
                                <button class="text-red-600">{{ __('Borrar archivo') }}</button>
                            </form>
                        @endunless
                    @else
                        <span class="text-slate-400">{{ __('Archivo borrado') }}</span>
                    @endif
                </div>
            </div>
            <form method="POST" action="{{ route('superadmin.contpaqi.update', $m) }}" class="mt-3 grid sm:grid-cols-[12rem_1fr_auto] gap-2 items-start">
                @csrf @method('PUT')
                <select name="estado" class="rounded-lg border-slate-300 text-sm">
                    @foreach(\App\Models\MigracionContpaqi::ESTADOS as $clave => $nombre)
                        @continue($clave === 'subiendo')
                        <option value="{{ $clave }}" @selected($m->estado === $clave)>{{ __($nombre) }}</option>
                    @endforeach
                </select>
                <textarea name="nota" rows="2" maxlength="2000" class="rounded-lg border-slate-300 text-sm" placeholder="{{ __('Nota para el despacho (sale en el correo y en su catálogo)') }}">{{ $m->nota }}</textarea>
                <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">{{ __('Guardar') }}</button>
            </form>
        </div>
    @empty
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-500">{{ __('No hay respaldos de CONTPAQi.') }}</div>
    @endforelse
</div>
@endsection
