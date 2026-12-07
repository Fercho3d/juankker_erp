{{-- Activos fijos del contribuyente: depreciación fiscal (papel de trabajo) y contable (pólizas). --}}
@php
    $mesAct = min($periodo, 12);
    $mesTexto = __($nombresMes[$mesAct]).' '.$ejercicio;
    $dinero = fn ($n) => '$'.number_format((float) $n, 2);
    $tipos = collect(\App\Support\Contable\Depreciacion::TIPOS)->map(fn ($t, $clave) => __($t[0]).' ('.(\App\Support\Contable\Depreciacion::tasaMaxima($clave, $c, $ejercicio) + 0).'%)');
@endphp

@if($errors->any())
    <div class="mb-3 px-3 py-2 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg">{{ $errors->first() }}</div>
@endif

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h2 class="font-semibold text-gray-900">{{ __('Activos fijos al cierre de :mes', ['mes' => $mesTexto]) }}</h2>
        <p class="text-xs text-gray-500 max-w-3xl">{{ __('Línea recta con las tasas máximas de la Ley del ISR, por meses completos de uso. La deducción fiscal topa los automóviles en $175,000 ($250,000 eléctricos o híbridos) y no está actualizada por INPC: la actualización se hace en la declaración anual. Las personas físicas (612 y 606 sin deducción ciega) y el RESICO de personas morales la restan en el pago provisional.') }}</p>
        @if($c->regimen_fiscal === '626' && strlen($c->rfc) === 12)
            <p class="text-xs text-indigo-700 mt-1 max-w-3xl">{{ __('RESICO de personas morales: tasas del art. 209 mientras las inversiones del año no pasen de $3,000,000 (desde 2027 son el doble).') }}</p>
        @endif
    </div>
    <form method="POST" action="{{ route('despacho.activos.polizas', $c->id) }}" class="print:hidden">@csrf
        <input type="hidden" name="mes" value="{{ sprintf('%04d-%02d', $ejercicio, $mesAct) }}">
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Registrar depreciación de enero a :mes', ['mes' => __($nombresMes[$mesAct])]) }}</button>
        <p class="text-xs text-gray-500 mt-1 text-right">{{ trans_choice('{0} Sin pólizas de depreciación en :a.|{1} 1 póliza de depreciación en :a; se rehace.|[2,*] :n pólizas de depreciación en :a; se rehacen.', $polizasDepreciacion, ['n' => $polizasDepreciacion, 'a' => $ejercicio]) }}</p>
    </form>
</div>

<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto mb-6">
    @if(empty($activos))
        <p class="p-6 text-sm text-gray-500 text-center">{{ __('Todavía no hay activos fijos. Dalos de alta abajo o desde sus facturas de inversión.') }}</p>
    @else
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Activo') }}</th><th class="text-left px-3 py-2">{{ __('Inicio de uso') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Monto original') }}</th><th class="text-right px-3 py-2">{{ __('Tasa') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Deducción del ejercicio') }}</th><th class="text-right px-3 py-2">{{ __('Deducido acumulado') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Por deducir') }}</th><th class="print:hidden"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($activos as $r)
                    @php($a = $r['activo'])
                    <tr class="{{ $a->baja_at ? 'text-gray-400' : '' }}">
                        <td class="px-3 py-2">
                            <div class="font-medium {{ $a->baja_at ? '' : 'text-gray-900' }}">{{ $a->descripcion }}</div>
                            <div class="text-xs text-gray-500">{{ __(\App\Support\Contable\Depreciacion::TIPOS[$a->tipo][0] ?? $a->tipo) }}
                                @if($a->baja_at) · {{ __('Baja el :f', ['f' => $a->baja_at->format('d/m/Y')]) }}@endif
                                @if($r['base'] < $a->moi) · {{ __('Deducible hasta :m', ['m' => $dinero($r['base'])]) }}@endif
                            </div>
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $a->inicio_uso->format('d/m/Y') }}</td>
                        <td class="px-3 py-2 text-right">{{ $dinero($a->moi) }}</td>
                        <td class="px-3 py-2 text-right">{{ $a->tasa + 0 }}%</td>
                        <td class="px-3 py-2 text-right">{{ $dinero($r['del_ejercicio']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $dinero($r['acumulada']) }}</td>
                        <td class="px-3 py-2 text-right">{{ $dinero($r['pendiente']) }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap print:hidden">
                            @unless($a->baja_at)
                                <form method="POST" action="{{ route('despacho.activos.baja', $c->id) }}" class="inline-flex items-center gap-1">@csrf
                                    <input type="hidden" name="activo" value="{{ $a->id }}">
                                    <input type="date" name="baja_at" required class="px-2 py-1 rounded-lg border border-gray-200 text-xs" title="{{ __('Fecha de venta o baja') }}">
                                    <button class="text-xs text-gray-600 hover:underline">{{ __('Dar de baja') }}</button>
                                </form>
                            @endunless
                            <form method="POST" action="{{ route('despacho.activos.destroy', $c->id) }}" class="inline ml-2" onsubmit="return confirm({{ Js::from(__('¿Borrar :d? Si sólo se vendió, mejor dalo de baja.', ['d' => $a->descripcion])) }})">@csrf @method('DELETE')
                                <input type="hidden" name="activo" value="{{ $a->id }}">
                                <button class="text-xs text-red-600 hover:underline">{{ __('Borrar') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t-2 border-gray-300 font-semibold">
                <tr>
                    <td class="px-3 py-2" colspan="2">{{ __('Total') }}</td>
                    <td class="px-3 py-2 text-right">{{ $dinero(collect($activos)->sum(fn ($r) => $r['activo']->moi)) }}</td><td></td>
                    <td class="px-3 py-2 text-right">{{ $dinero(collect($activos)->sum('del_ejercicio')) }}</td>
                    <td class="px-3 py-2 text-right">{{ $dinero(collect($activos)->sum('acumulada')) }}</td>
                    <td class="px-3 py-2 text-right">{{ $dinero(collect($activos)->sum('pendiente')) }}</td><td class="print:hidden"></td>
                </tr>
            </tfoot>
        </table>
    @endif
</div>

@if($facturasInversion->isNotEmpty())
    <div class="bg-white border border-amber-200 rounded-xl p-4 mb-6 print:hidden">
        <h3 class="font-semibold text-gray-900">{{ __('Facturas de inversión de :a sin activo', ['a' => $ejercicio]) }}</h3>
        <p class="text-xs text-gray-500 mb-3">{{ __('CFDI recibidos con uso I01 a I08. Revisa el tipo y la fecha en que se empezó a usar, y dalos de alta.') }}</p>
        <div class="divide-y divide-gray-100">
            @foreach($facturasInversion as $f)
                <form method="POST" action="{{ route('despacho.activos.store', $c->id) }}" class="py-2 flex flex-wrap items-end gap-2">@csrf
                    <input type="hidden" name="cfdi_contable_id" value="{{ $f->id }}">
                    <input type="hidden" name="fecha_adquisicion" value="{{ $f->fecha->toDateString() }}">
                    <div class="min-w-[220px] flex-1">
                        <div class="text-sm text-gray-900">{{ $f->nombre_emisor ?: $f->rfc_emisor }}</div>
                        <div class="text-xs text-gray-500">{{ $f->fecha->format('d/m/Y') }} · {{ $f->uso_cfdi }} · {{ $dinero(\App\Support\Contable\Depreciacion::montoDeFactura($f)) }} {{ __('sin IVA') }}</div>
                    </div>
                    <label class="text-xs text-gray-600">{{ __('Descripción') }}
                        <input name="descripcion" required maxlength="300" value="{{ $f->nombre_emisor ?: $f->rfc_emisor }}" class="{{ $input }} block w-56 mt-0.5">
                    </label>
                    <label class="text-xs text-gray-600">{{ __('Tipo') }}
                        <select name="tipo" class="{{ $input }} block w-56 mt-0.5">
                            @foreach($tipos as $clave => $nombre)
                                <option value="{{ $clave }}" @selected($clave === \App\Support\Contable\Depreciacion::tipoDelUso($f->uso_cfdi))>{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs text-gray-600">{{ __('Monto original') }}
                        <input type="number" name="moi" step="0.01" min="0.01" required value="{{ \App\Support\Contable\Depreciacion::montoDeFactura($f) }}" class="{{ $input }} block w-32 mt-0.5">
                    </label>
                    <label class="text-xs text-gray-600">{{ __('Inicio de uso') }}
                        <input type="date" name="inicio_uso" required value="{{ $f->fecha->toDateString() }}" class="{{ $input }} block mt-0.5">
                    </label>
                    <button class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Dar de alta') }}</button>
                </form>
            @endforeach
        </div>
    </div>
@endif

<form method="POST" action="{{ route('despacho.activos.store', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end print:hidden">@csrf
    <h3 class="font-semibold text-gray-900 sm:col-span-2 lg:col-span-4">{{ __('Agregar activo fijo') }}</h3>
    <label class="block text-xs text-gray-600 sm:col-span-2">{{ __('Descripción') }}
        <input name="descripcion" required maxlength="300" value="{{ old('descripcion') }}" class="{{ $input }} block w-full mt-0.5">
    </label>
    <label class="block text-xs text-gray-600 sm:col-span-2">{{ __('Tipo') }}
        <select name="tipo" class="{{ $input }} block w-full mt-0.5">
            @foreach($tipos as $clave => $nombre)
                <option value="{{ $clave }}" @selected(old('tipo') === $clave)>{{ $nombre }}</option>
            @endforeach
        </select>
    </label>
    <label class="block text-xs text-gray-600">{{ __('Monto original sin IVA') }}
        <input type="number" name="moi" step="0.01" min="0.01" required value="{{ old('moi') }}" class="{{ $input }} block w-full mt-0.5">
    </label>
    <label class="block text-xs text-gray-600">{{ __('Fecha de adquisición') }}
        <input type="date" name="fecha_adquisicion" required value="{{ old('fecha_adquisicion') }}" class="{{ $input }} block w-full mt-0.5">
    </label>
    <label class="block text-xs text-gray-600">{{ __('Inicio de uso') }}
        <input type="date" name="inicio_uso" required value="{{ old('inicio_uso') }}" class="{{ $input }} block w-full mt-0.5">
    </label>
    <label class="block text-xs text-gray-600">{{ __('Tasa anual % (vacío = la máxima)') }}
        <input type="number" name="tasa" step="0.01" min="0.01" max="100" value="{{ old('tasa') }}" class="{{ $input }} block w-full mt-0.5">
    </label>
    <div class="sm:col-span-2 lg:col-span-4">
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Agregar') }}</button>
    </div>
</form>
