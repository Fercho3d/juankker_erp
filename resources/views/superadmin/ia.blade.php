@extends('layouts.superadmin')
@section('title', 'IA: consumo y ganancia')

@section('content')
    <form class="flex items-center gap-3 mb-6 text-sm">
        <label class="text-slate-500">Mes</label>
        <input type="month" name="mes" value="{{ $mes }}" class="px-3 py-1.5 rounded-xl border border-slate-200" onchange="this.form.submit()">
        <span class="text-slate-500">Modelo <code>{{ $modelo }}</code> · margen {{ $margen }}× · TC ${{ number_format($tipoCambio, 4) }}
            @unless ($configurado) · <span class="text-red-600 font-semibold">Falta la llave de Bedrock (AWS_BEARER_TOKEN_BEDROCK)</span>@endunless
        </span>
    </form>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        @foreach ([['Cobrado a empresas', $total['cobrado']], ['Costo AWS (MXN)', $total['costo_mxn']], ['Ganancia', $total['cobrado'] - $total['costo_mxn']], ['Recargas pagadas', $recargas]] as [$t, $v])
            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <div class="text-xs text-slate-500">{{ $t }}</div>
                <div class="text-2xl font-bold text-navy mt-1">${{ number_format($v, 2) }}</div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-500 text-left">
                <tr>
                    <th class="px-5 py-3">Empresa</th><th class="px-5 py-3">Plan</th><th class="px-5 py-3">Llamadas</th>
                    <th class="px-5 py-3">Tokens (entrada / salida)</th><th class="px-5 py-3">Costo AWS</th>
                    <th class="px-5 py-3">Cobrado</th><th class="px-5 py-3">Ganancia</th><th class="px-5 py-3">Saldo + cupo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($filas as $f)
                    <tr>
                        <td class="px-5 py-3 font-medium">{{ $f->organization->name ?? '—' }}</td>
                        <td class="px-5 py-3 capitalize">{{ $f->organization->plan ?? '' }}</td>
                        <td class="px-5 py-3">{{ number_format($f->llamadas) }}</td>
                        <td class="px-5 py-3">{{ number_format($f->entrada) }} / {{ number_format($f->salida) }}</td>
                        <td class="px-5 py-3">US${{ number_format((float) $f->costo_usd, 4) }}<br><span class="text-slate-500">${{ number_format((float) $f->costo_mxn, 2) }}</span></td>
                        <td class="px-5 py-3">${{ number_format((float) $f->cobrado, 2) }}</td>
                        <td class="px-5 py-3 font-semibold text-emerald-700">${{ number_format((float) $f->cobrado - (float) $f->costo_mxn, 2) }}</td>
                        <td class="px-5 py-3">${{ number_format((float) ($f->organization->ia_saldo ?? 0) + (float) ($f->organization->ia_cupo ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Nadie ha usado el asistente este mes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
