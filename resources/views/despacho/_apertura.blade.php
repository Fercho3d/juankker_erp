{{-- Saldos con los que arranca el contribuyente aquí, y el cierre del ejercicio. --}}
<div class="grid lg:grid-cols-2 gap-4">
    <section class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
        <h2 class="font-semibold text-gray-900">{{ __('Saldos iniciales') }}</h2>
        @if($apertura)
            <p class="text-sm text-gray-600">{{ $apertura->concepto }} · {{ __('póliza de diario :n de :mes', ['n' => $apertura->numero, 'mes' => __($nombresMes[$apertura->periodo]).' '.$apertura->ejercicio]) }}</p>
            @include('despacho._poliza_lineas', ['p' => $apertura])
            <form method="POST" action="{{ route('despacho.saldos.destroy', $c->id) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar los saldos iniciales?')) }})">
                @csrf @method('DELETE')
                <button class="text-sm text-red-600 hover:underline">{{ __('Borrar saldos iniciales') }}</button>
            </form>
            <p class="text-xs text-gray-500">{{ __('Para corregirlos, vuelve a cargarlos abajo: reemplazan a los actuales.') }}</p>
        @else
            <p class="text-sm text-gray-600">{{ __('Sin saldos iniciales la balanza arranca en cero. Cárgalos de la balanza del sistema anterior al cierre del mes previo al primero que llevas aquí.') }}</p>
        @endif

        <form method="POST" action="{{ route('despacho.saldos.store', $c->id) }}" enctype="multipart/form-data" class="space-y-2 pt-2 border-t border-gray-100">
            @csrf
            <label class="block text-sm text-gray-700">{{ __('Primer mes que se lleva aquí') }}
                <input type="month" name="mes" value="{{ old('mes', $apertura ? sprintf('%04d-%02d', $apertura->ejercicio, $apertura->periodo) : sprintf('%04d-%02d', $ejercicio, min($periodo, 12))) }}" required class="{{ $input }} ml-2">
            </label>
            <p class="text-xs text-gray-500">{{ __('Una cuenta por renglón: el código y su saldo (positivo del lado de su naturaleza), o saldo deudor y acreedor. También sirve la balanza completa exportada a Excel: se toma el saldo final. Las cuentas de mayor se saltan.') }}</p>
            <input type="file" name="archivo" accept=".csv,.txt" class="text-sm w-full">
            <textarea name="texto" rows="5" placeholder="102-01,150000.00&#10;201-01,40000.00&#10;301-01,110000.00" class="{{ $input }} w-full font-mono text-xs">{{ old('texto') }}</textarea>
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar saldos iniciales') }}</button>
        </form>
    </section>

    <section class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
        <h2 class="font-semibold text-gray-900">{{ __('Cierre del ejercicio :a', ['a' => $ejercicio]) }}</h2>
        <p class="text-sm text-gray-600">{{ __('Deja en cero ingresos, costos y gastos contra el resultado del ejercicio (periodo 13), y el 1 de enero lo pasa a resultado de ejercicios anteriores.') }}</p>
        @if($cierre)
            @if($desactualizado)
                <div class="px-3 py-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">{{ __('Hubo cambios en :a después del cierre: vuelve a generarlo.', ['a' => $ejercicio]) }}</div>
            @endif
            @include('despacho._poliza_lineas', ['p' => $cierre])
            @if($traspaso)
                <p class="text-sm text-gray-600 pt-2">{{ $traspaso->concepto }}</p>
                @include('despacho._poliza_lineas', ['p' => $traspaso])
            @endif
            <a href="{{ route('despacho.show', [$c->id, 'ver' => 'balanza', 'mes' => $ejercicio.'-13']) }}" class="text-sm text-indigo-600 hover:underline">{{ __('Ver balanza de cierre :a', ['a' => $ejercicio]) }}</a>
        @endif
        <form method="POST" action="{{ route('despacho.cierre', $c->id) }}" @if($cierre) onsubmit="return confirm({{ Js::from(__('Se reemplazan las pólizas de cierre y traspaso. ¿Seguir?')) }})" @endif>
            @csrf
            <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
            <button class="{{ $boton }} {{ $cierre && ! $desactualizado ? 'bg-white border border-gray-200 text-gray-700 hover:border-gray-400' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">
                {{ $cierre ? __('Volver a generar el cierre de :a', ['a' => $ejercicio]) : __('Generar cierre de :a', ['a' => $ejercicio]) }}
            </button>
        </form>
        <p class="text-xs text-gray-500">{{ __('Elige el año con el selector de mes de arriba.') }}</p>
    </section>
</div>

{{-- Revaluación de clientes y proveedores en moneda extranjera al cierre del mes elegido arriba --}}
@if($revaluacion)
    @php($rv = $revaluacion['calculo'])
    @php($mesRv = $revaluacion['corte']->format('Y-m'))
    <section class="mt-4 bg-white border border-gray-200 rounded-xl p-4 space-y-3" id="revaluacion">
        <div>
            <h2 class="font-semibold text-gray-900">{{ __('Revaluación de moneda extranjera al :f', ['f' => $revaluacion['corte']->format('d/m/Y')]) }}</h2>
            <p class="text-xs text-gray-500 max-w-3xl">{{ __('Las facturas de clientes y proveedores en otra moneda con saldo al cierre del mes, al tipo de cambio de cierre contra el de la factura. La diferencia va a utilidad o pérdida cambiaria en una póliza de diario del último día del mes y se revierte el día 1 del siguiente. Al cobrar o pagar, la diferencia contra el tipo de cambio de la factura ya se registra sola. El dólar se sugiere con el publicado en el DOF ese día (el FIX del día hábil anterior); cámbialo si usas otro. También revalúa las cuentas de banco en otra moneda (su saldo en divisas contra su saldo en pesos).') }}</p>
        </div>
        @if($revaluacion['guardada'])
            <p class="text-sm text-gray-700">
                @if($revaluacion['guardada']->poliza)
                    {{ __('Registrada: póliza de diario :n del :f, utilidad :u y pérdida :p.', ['n' => $revaluacion['guardada']->poliza->numero, 'f' => $revaluacion['guardada']->poliza->fecha->format('d/m/Y'),
                        'u' => $dinero($revaluacion['guardada']->utilidad), 'p' => $dinero($revaluacion['guardada']->perdida)]) }}
                    <a href="{{ route('despacho.show', [$c->id, 'ver' => 'polizas', 'mes' => $mesRv]) }}#poliza-{{ $revaluacion['guardada']->poliza_id }}" class="text-indigo-600 hover:underline">{{ __('Ver póliza') }}</a>
                @else
                    {{ __('Registrada sin diferencias: no hizo falta póliza.') }}
                @endif
            </p>
        @endif
        <form method="POST" action="{{ route('despacho.revaluacion.store', $c->id) }}" class="space-y-3">@csrf
            <input type="hidden" name="mes" value="{{ $mesRv }}">
            <div class="flex flex-wrap items-end gap-3">
                @foreach($revaluacion['tipos'] as $moneda => $tc)
                    <label class="text-xs text-gray-600">{{ __('Tipo de cambio :m al cierre', ['m' => $moneda]) }}
                        <input type="number" name="tc[{{ $moneda }}]" step="0.000001" min="0" value="{{ old('tc.'.$moneda, $tc) }}" required class="{{ $input }} block mt-0.5 w-36">
                    </label>
                @endforeach
                <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700" @if($rv['renglones'] === [] && ! $revaluacion['guardada']) disabled @endif
                    @if($revaluacion['guardada']) onclick="return confirm({{ Js::from(__('Se reemplazan la póliza de revaluación del mes y su reversa. ¿Seguir?')) }})" @endif>
                    {{ $revaluacion['guardada'] ? __('Volver a registrar') : __('Registrar revaluación') }}</button>
            </div>
        </form>
        @foreach($rv['avisos'] as $aviso)<p class="text-xs text-amber-700">{{ $aviso }}</p>@endforeach
        @if($rv['sin_tipo'])<p class="text-xs text-amber-700">{{ __('Captura el tipo de cambio de :m para calcularla.', ['m' => implode(', ', $rv['sin_tipo'])]) }}</p>@endif
        @if($rv['renglones'])
            <div class="overflow-x-auto border border-gray-100 rounded-lg">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr><th class="text-left px-3 py-1.5">{{ __('Cliente, proveedor o banco') }}</th><th class="text-right px-3 py-1.5">{{ __('Saldo') }}</th>
                            <th class="text-right px-3 py-1.5">{{ __('En libros') }}</th><th class="text-right px-3 py-1.5">{{ __('Al cierre') }}</th>
                            <th class="text-right px-3 py-1.5">{{ __('Utilidad (pérdida)') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($rv['renglones'] as $x)
                            <tr>
                                <td class="px-3 py-1.5"><span class="text-xs text-gray-500">{{ ['clientes' => __('Cliente'), 'proveedores' => __('Proveedor'), 'bancos' => __('Banco')][$x['lado']] }}</span> {{ $x['nombre'] }}
                                    <span class="text-xs text-gray-400">{{ $x['rfc'] }}@if($x['lado'] !== 'bancos') · {{ trans_choice(':n factura|:n facturas', $x['facturas'], ['n' => $x['facturas']]) }}@endif</span></td>
                                <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $x['moneda'] }} {{ $dinero($x['saldo']) }}</td>
                                <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($x['historico']) }}</td>
                                <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $dinero($x['revaluado']) }}</td>
                                <td class="px-3 py-1.5 text-right whitespace-nowrap {{ $x['diferencia'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $dinero($x['diferencia']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-gray-200 text-sm">
                        <tr><td colspan="4" class="px-3 py-1 text-right text-gray-600">{{ __('Utilidad cambiaria') }}</td><td class="px-3 py-1 text-right text-emerald-700">{{ $dinero($rv['utilidad']) }}</td></tr>
                        <tr><td colspan="4" class="px-3 py-1 text-right text-gray-600">{{ __('Pérdida cambiaria') }}</td><td class="px-3 py-1 text-right text-red-700">{{ $dinero($rv['perdida']) }}</td></tr>
                    </tfoot>
                </table>
            </div>
            <p class="text-xs text-gray-500">{{ __('La tabla usa el tipo de cambio de arriba; si lo cambias, se recalcula al registrar.') }}</p>
        @elseif(! $rv['sin_tipo'])
            <p class="text-sm text-gray-500">{{ __('Sin saldos en moneda extranjera al cierre del mes.') }}</p>
        @endif
        @if($revaluacion['guardada'])
            <form method="POST" action="{{ route('despacho.revaluacion.destroy', $c->id) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar la revaluación del mes con su póliza y su reversa?')) }})">@csrf @method('DELETE')
                <input type="hidden" name="mes" value="{{ $mesRv }}">
                <button class="text-xs text-red-600 hover:underline">{{ __('Borrar la revaluación del mes') }}</button>
            </form>
        @endif
    </section>
@endif

{{-- Respaldo del ejercicio para guardarlo fuera del sistema --}}
<section class="mt-4 bg-white border border-gray-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="font-semibold text-gray-900">{{ __('Respaldo del ejercicio :a', ['a' => $ejercicio]) }}</h2>
        <p class="text-xs text-gray-500 max-w-2xl">{{ __('Un ZIP que se abre sin el sistema: los XML de los CFDI por mes y, en Excel, el catálogo, las pólizas, los CFDI, los bancos, las cuotas patronales y la bitácora. La descarga queda en la bitácora.') }}</p>
    </div>
    <a href="{{ route('despacho.respaldo', [$c->id, 'ejercicio' => $ejercicio]) }}" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Descargar respaldo') }}</a>
</section>
