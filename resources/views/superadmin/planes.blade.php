@extends('layouts.superadmin')
@section('title', 'Planes')

@section('content')
    {{-- Visibilidad global --}}
    <form method="POST" action="{{ route('superadmin.settings.update') }}" class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 mb-6 flex flex-wrap items-center gap-6">
        @csrf @method('PUT')
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_plans" value="1" @checked($showPlans)> Mostrar página de planes</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_prices" value="1" @checked($showPrices)> Mostrar precios</label>
        <button class="px-4 py-2 rounded-lg bg-navy text-white text-sm font-semibold">Guardar</button>
    </form>

    {{-- Lista de planes --}}
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto mb-8">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-500 text-left">
                <tr>
                    <th class="px-5 py-3">Plan</th><th class="px-5 py-3">Precio</th>
                    <th class="px-5 py-3">Usuarios</th><th class="px-5 py-3">Sucursales</th>
                    <th class="px-5 py-3">Productos</th><th class="px-5 py-3">Estado</th><th></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($plans as $p)
                    <tr class="{{ $p->trashed() ? 'opacity-40' : '' }}">
                        <td class="px-5 py-3 font-medium">{{ $p->name }} <span class="text-xs text-slate-400">({{ $p->key }})</span></td>
                        <td class="px-5 py-3">${{ number_format((float) $p->price, 2) }}</td>
                        <td class="px-5 py-3">{{ $p->max_users }}</td>
                        <td class="px-5 py-3">{{ $p->max_branches }}</td>
                        <td class="px-5 py-3">{{ $p->max_products }}</td>
                        <td class="px-5 py-3">{{ $p->activo ? 'Activo' : 'Inactivo' }} · {{ $p->visible ? 'Visible' : 'Oculto' }}</td>
                        <td class="px-5 py-3 text-right">
                            @unless($p->trashed())
                                <form method="POST" action="{{ route('superadmin.planes.destroy', $p) }}" onsubmit="return confirm('¿Desactivar plan?')">
                                    @csrf @method('DELETE')
                                    <button class="text-red-500 text-xs hover:underline">Desactivar</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Editar planes --}}
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 max-w-3xl mb-6">
        <h2 class="font-semibold text-navy mb-3">{{ __('Editar planes') }}</h2>
        @foreach($plans->reject->trashed() as $p)
            <details class="border-t border-slate-100 py-3">
                <summary class="cursor-pointer text-sm font-medium">{{ $p->name }} <span class="text-xs text-slate-400">({{ $p->key }}{{ $p->solo_anual ? ' · '.__('sólo anual') : '' }})</span></summary>
                <div class="pt-4">@include('superadmin._plan-form', ['plan' => $p])</div>
            </details>
        @endforeach
    </div>

    {{-- Crear plan --}}
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 max-w-3xl">
        <h2 class="font-semibold text-navy mb-4">Nuevo plan</h2>
        @include('superadmin._plan-form', ['plan' => null])
    </div>
@endsection
