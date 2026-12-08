@extends('layouts.superadmin')
@section('title', 'Usuarios')

@section('content')
    <form method="GET" class="flex flex-wrap gap-3 mb-6">
        <input name="q" value="{{ request('q') }}" placeholder="Nombre o correo…"
               class="px-4 py-2 rounded-xl border border-slate-300 text-sm w-72">
        <select name="estado" class="px-4 py-2 rounded-xl border border-slate-300 text-sm">
            <option value="">Todos</option>
            <option value="activos" @selected(request('estado')==='activos')>Activos</option>
            <option value="inactivos" @selected(request('estado')==='inactivos')>Inactivos</option>
        </select>
        <button class="px-5 py-2 rounded-xl bg-navy text-white text-sm font-semibold">Buscar</button>
    </form>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-500 text-left">
                <tr><th class="px-5 py-3">Usuario</th><th class="px-5 py-3">Empresa</th><th class="px-5 py-3">Perfil</th><th class="px-5 py-3">Último acceso</th><th class="px-5 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($usuarios as $u)
                    <tr class="{{ $u->activo ? '' : 'bg-slate-50 text-slate-400' }}">
                        <td class="px-5 py-3">
                            {{ $u->name }}
                            @unless($u->activo)<span class="ml-1 px-1.5 py-0.5 rounded bg-red-50 text-red-700 text-[10px] font-bold">INACTIVO</span>@endunless
                            <div class="text-xs text-slate-400">{{ $u->email }}@if($u->tieneDosPasos()) · dos pasos @endif</div>
                        </td>
                        <td class="px-5 py-3">
                            @if($u->organization)
                                <a href="{{ route('superadmin.show', $u->organization) }}" class="hover:underline">{{ $u->organization->name }}</a>
                                @if($u->organization->owner_id === $u->id)<span class="ml-1 px-1.5 py-0.5 rounded bg-blue-50 text-navy text-[10px] font-bold">TITULAR</span>@endif
                            @else — @endif
                        </td>
                        <td class="px-5 py-3">{{ $u->isSuperadmin() ? 'Superadmin' : ($u->role?->nombre ?? 'Administrador') }}</td>
                        <td class="px-5 py-3 text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? 'Nunca' }}</td>
                        <td class="px-5 py-3 text-right">@include('superadmin._acciones-usuario')</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-8 text-center text-slate-400">Sin usuarios.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $usuarios->links() }}</div>
@endsection
