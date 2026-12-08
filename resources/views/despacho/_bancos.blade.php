{{-- Conciliación bancaria: estado de cuenta de una cuenta de bancos contra sus pólizas, al mes elegido arriba. --}}
@if(! $cuentaBanco)
    <div class="bg-white border border-gray-200 rounded-xl p-8 text-center text-sm text-gray-500">
        {{ __('No hay cuentas de bancos en el catálogo. Agrega una subcuenta de bancos (código agrupador 102) en la pestaña Catálogo.') }}
    </div>
@else
    @php
        $k = $conciliacion;
        $mesBanco = sprintf('%04d-%02d', $ejercicio, min($periodo, 12));
        $base = ['ver' => 'bancos', 'mes' => $mesBanco, 'cuenta' => $cuentaBanco->id];
        $estados = ['auto' => __('Automática'), 'manual' => __('A mano'), 'registrada' => __('Póliza nueva')];
        $moneda = $k['moneda']; // null = pesos
        $enCuenta = fn ($m) => \App\Support\Contable\BancosDivisas::importe($m, $cuentaBanco);
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3 mb-4 print:hidden">
        <div class="space-y-1">
        <form method="GET" class="flex items-end gap-2">
            <input type="hidden" name="ver" value="bancos"><input type="hidden" name="mes" value="{{ $mesBanco }}">
            <label class="text-xs text-gray-600">{{ __('Cuenta de bancos') }}
                <select name="cuenta" class="{{ $input }} block mt-0.5" onchange="this.form.submit()">
                    @foreach($cuentasBanco as $cta)<option value="{{ $cta->id }}" @selected($cta->id === $cuentaBanco->id)>{{ $cta->codigo }} {{ $cta->nombre }}{{ $cta->moneda ? ' ('.$cta->moneda.')' : '' }}</option>@endforeach
                </select>
            </label>
        </form>
        {{-- Moneda de la cuenta: en divisas se concilia y se revalúa en esa moneda --}}
        <details class="text-xs print:hidden" @if($errors->has('moneda')) open @endif>
            <summary class="cursor-pointer text-indigo-600">{{ __('Moneda: :m', ['m' => $moneda ?? 'MXN']) }}</summary>
            <form method="POST" action="{{ route('despacho.bancos.moneda', $c->id) }}" class="mt-2 p-3 bg-white border border-gray-200 rounded-xl space-y-2 max-w-sm">@csrf
                <input type="hidden" name="cuenta" value="{{ $cuentaBanco->id }}">
                <p class="text-gray-500">{{ __('Si la cuenta es en dólares u otra moneda, el estado de cuenta y su saldo van en esa moneda; las pólizas siguen en pesos con su importe en divisas, y al cierre del mes se revalúa (Saldos y cierre).') }}</p>
                <select name="moneda" class="{{ $input }} w-full">
                    <option value="MXN">{{ __('Pesos (MXN)') }}</option>
                    @foreach(\App\Support\Contable\BancosDivisas::MONEDAS as $mon)<option value="{{ $mon }}" @selected($moneda === $mon)>{{ $mon }}</option>@endforeach
                </select>
                <label class="block text-gray-600">{{ __('Saldo inicial en esa moneda (si la cuenta tiene saldo de apertura)') }}
                    <input type="number" step="0.01" min="0" name="saldo_inicial" value="{{ old('saldo_inicial') }}" class="{{ $input }} w-full mt-0.5">
                </label>
                <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Guardar moneda') }}</button>
            </form>
        </details>
        </div>
        <div class="flex gap-2 sm:mt-4">
            <form method="POST" action="{{ route('despacho.bancos.emparejar', $c->id) }}">@csrf<input type="hidden" name="cuenta" value="{{ $cuentaBanco->id }}">
                <button class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400" title="{{ __('Liga los movimientos con el mismo importe y fecha cercana (:d días).', ['d' => \App\Support\Contable\ConciliacionBancaria::DIAS]) }}">{{ __('Conciliar automáticamente') }}</button>
            </form>
            <button type="button" onclick="window.print()" class="{{ $boton }} bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Imprimir') }}</button>
        </div>
    </div>
    <p class="hidden print:block text-lg font-bold mb-2">{{ __('Conciliación bancaria') }} · {{ $cuentaBanco->codigo }} {{ $cuentaBanco->nombre }} · {{ __('Al cierre de :mes.', ['mes' => __($nombresMes[min($periodo, 12)]).' '.$ejercicio]) }}</p>

    <div class="grid lg:grid-cols-2 gap-4 mb-6">
        {{-- Conciliación al cierre del mes --}}
        <div class="bg-white border border-gray-200 rounded-xl p-4 self-start">
            <h2 class="font-semibold text-gray-900 mb-3 print:hidden">{{ __('Conciliación al cierre de :mes', ['mes' => __($nombresMes[min($periodo, 12)]).' '.$ejercicio]) }}</h2>
            @if(! $k['inicio'])
                <p class="text-sm text-gray-500">{{ __('Sube el estado de cuenta de esta cuenta para empezar.') }}</p>
            @else
                @if($moneda)
                    <p class="text-xs text-gray-500 mb-2">{{ __('Importes en :m. En pesos, los libros dicen :p.', ['m' => $moneda, 'p' => $dinero($k['librosPesos'])]) }}</p>
                @endif
                @if($k['sinDivisas'])
                    <p class="text-xs text-amber-700 mb-2">{{ trans_choice('{1} 1 movimiento de esta cuenta no trae su importe en :m: captúralo abajo.|[2,*] :n movimientos de esta cuenta no traen su importe en :m: captúralos abajo.', $k['sinDivisas'], ['n' => $k['sinDivisas'], 'm' => $moneda]) }}</p>
                @endif
                <table class="w-full text-sm">
                    <tr><td class="py-1 text-gray-700">{{ __('Saldo según libros') }}</td><td class="py-1 pl-3 text-right font-semibold whitespace-nowrap">{{ $dinero($k['libros']) }}</td></tr>
                    <tr><td class="py-1 text-gray-600">− {{ __('Depósitos registrados que el banco aún no refleja') }}</td><td class="py-1 pl-3 text-right whitespace-nowrap">{{ $dinero($k['depositosTransito']) }}</td></tr>
                    <tr><td class="py-1 text-gray-600">+ {{ __('Retiros y cheques registrados que el banco aún no cobra') }}</td><td class="py-1 pl-3 text-right whitespace-nowrap">{{ $dinero($k['retirosTransito']) }}</td></tr>
                    <tr><td class="py-1 text-gray-600">+ {{ __('Depósitos del banco sin registrar') }}</td><td class="py-1 pl-3 text-right whitespace-nowrap">{{ $dinero($k['depositosBanco']) }}</td></tr>
                    <tr><td class="py-1 text-gray-600">− {{ __('Retiros del banco sin registrar') }}</td><td class="py-1 pl-3 text-right whitespace-nowrap">{{ $dinero($k['retirosBanco']) }}</td></tr>
                    <tr class="border-t border-gray-200"><td class="py-1.5 font-semibold">{{ __('Saldo que debe tener el banco') }}</td><td class="py-1.5 pl-3 text-right font-semibold whitespace-nowrap">{{ $dinero($k['calculado']) }}</td></tr>
                    <tr>
                        <td class="py-1 text-gray-700">{{ __('Saldo según estado de cuenta') }}</td>
                        <td class="py-1 text-right">
                            <form method="POST" action="{{ route('despacho.bancos.saldo', $c->id) }}" class="inline-flex items-center gap-1 print:hidden">@csrf
                                <input type="hidden" name="cuenta" value="{{ $cuentaBanco->id }}"><input type="hidden" name="mes" value="{{ $mesBanco }}">
                                <input type="number" step="0.01" name="saldo" value="{{ $k['banco'] }}" required class="w-28 px-2 py-1 rounded-lg border border-gray-200 text-sm text-right" placeholder="{{ __('Captúralo') }}">
                                <button class="text-xs text-indigo-600 hover:underline">{{ __('Guardar') }}</button>
                            </form>
                            <span class="hidden print:inline">{{ $k['banco'] === null ? '—' : $dinero($k['banco']) }}</span>
                        </td>
                    </tr>
                    @if($k['diferencia'] !== null)
                        <tr class="border-t-2 border-gray-300 font-bold {{ $k['diferencia'] == 0 ? 'text-emerald-700' : 'text-red-700' }}">
                            <td class="py-2">{{ $k['diferencia'] == 0 ? __('Conciliada, sin diferencia') : __('Diferencia por aclarar') }}</td><td class="py-2 text-right">{{ $dinero($k['diferencia']) }}</td>
                        </tr>
                    @endif
                </table>
                <p class="text-xs text-gray-500 mt-2">{{ __('Se concilia desde el :f, mes del primer estado de cuenta subido; lo registrado antes se da por cobrado.', ['f' => \Illuminate\Support\Carbon::parse($k['inicio'])->format('d/m/Y')]) }}</p>
            @endif
        </div>

        {{-- Subir estado de cuenta --}}
        <form method="POST" action="{{ route('despacho.bancos.importar', $c->id) }}" enctype="multipart/form-data" class="bg-white border border-gray-200 rounded-xl p-4 self-start print:hidden">@csrf
            <input type="hidden" name="cuenta" value="{{ $cuentaBanco->id }}">
            <h2 class="font-semibold text-gray-900 mb-1">{{ __('Subir estado de cuenta') }}</h2>
            <p class="text-xs text-gray-500 mb-3">{{ __('El CSV o Excel (.xlsx) que exporta el banco, con columnas de fecha, descripción, depósitos, retiros y saldo (o una de importe con signo). Lo que ya se había subido no se duplica.') }}</p>
            <input type="file" name="archivo" accept=".csv,.txt,.xlsx" class="block w-full text-sm text-gray-600 mb-2">
            <details class="mb-3">
                <summary class="text-xs text-indigo-600 cursor-pointer">{{ __('O pégalo') }}</summary>
                <textarea name="texto" rows="5" class="{{ $input }} w-full mt-2 font-mono text-xs" placeholder="Fecha,Descripción,Retiros,Depósitos,Saldo&#10;03/11/2026,COMISION,116.00,,9884.00">{{ old('texto') }}</textarea>
            </details>
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Subir y conciliar') }}</button>
        </form>
    </div>

    {{-- Renglones del estado de cuenta del mes --}}
    <h2 class="font-semibold text-gray-900 mb-2">{{ __('Estado de cuenta de :mes', ['mes' => $tituloMes]) }}</h2>
    <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Fecha') }}</th><th class="text-left px-3 py-2">{{ __('Descripción') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Depósito') }}</th><th class="text-right px-3 py-2">{{ __('Retiro') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Saldo') }}</th><th class="text-left px-3 py-2">{{ __('Conciliación') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($renglones as $b)
                    <tr class="align-top">
                        <td class="px-3 py-2 whitespace-nowrap">{{ $b->fecha->format('d/m/Y') }}</td>
                        <td class="px-3 py-2 text-gray-700">{{ $b->descripcion }}@if($b->referencia)<span class="block text-xs text-gray-400">{{ $b->referencia }}</span>@endif</td>
                        <td class="px-3 py-2 text-right">{{ $b->deposito > 0 ? $dinero($b->deposito) : '' }}</td>
                        <td class="px-3 py-2 text-right">{{ $b->retiro > 0 ? $dinero($b->retiro) : '' }}</td>
                        <td class="px-3 py-2 text-right text-gray-500">{{ $b->saldo !== null ? $dinero($b->saldo) : '' }}</td>
                        <td class="px-3 py-2 min-w-[16rem]">
                            @if($b->conciliacion)
                                <span class="px-2 py-0.5 rounded-full text-xs bg-emerald-50 text-emerald-700">{{ $estados[$b->conciliacion] ?? $b->conciliacion }}</span>
                                @foreach($b->movimientos->pluck('poliza')->unique('id')->filter() as $p)
                                    <a href="{{ route('despacho.show', [$c->id, 'ver' => 'polizas', 'mes' => sprintf('%04d-%02d', $p->ejercicio, min($p->periodo, 12))]) }}" class="text-xs text-indigo-600 hover:underline ml-1">{{ $p->nombreTipo() }} {{ $p->numero }}</a>
                                @endforeach
                                <form method="POST" action="{{ route('despacho.bancos.desvincular', [$c->id, $b->id]) }}" class="inline print:hidden">@csrf @method('DELETE')
                                    <button class="text-xs text-gray-400 hover:text-red-600 ml-1">{{ __('Quitar liga') }}</button>
                                </form>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-xs bg-amber-50 text-amber-800">{{ __('Pendiente') }}</span>
                                @php
                                    $importe = $b->importe();
                                    $sugerencias = $libres->filter(fn ($m) => ($enCuenta($m) ?? 0) * $importe > 0)
                                        ->sortBy([fn ($a, $z) => (abs($enCuenta($a)) != abs($importe)) <=> (abs($enCuenta($z)) != abs($importe)),
                                            fn ($a, $z) => abs(\Illuminate\Support\Carbon::parse($a->fecha_poliza)->diffInDays($b->fecha)) <=> abs(\Illuminate\Support\Carbon::parse($z->fecha_poliza)->diffInDays($b->fecha))])
                                        ->take(12);
                                @endphp
                                <details class="mt-1 print:hidden">
                                    <summary class="text-xs text-indigo-600 cursor-pointer">{{ __('Conciliar') }}</summary>
                                    <div class="mt-2 space-y-3">
                                        @if($sugerencias->isNotEmpty())
                                            <form method="POST" action="{{ route('despacho.bancos.vincular', [$c->id, $b->id]) }}" class="space-y-1">@csrf
                                                <p class="text-xs font-semibold text-gray-600">{{ __('Ligar con lo registrado (pueden ser varios que sumen :i):', ['i' => $dinero(abs($importe))]) }}</p>
                                                @foreach($sugerencias as $m)
                                                    <label class="flex items-start gap-2 text-xs text-gray-700">
                                                        <input type="checkbox" name="movimientos[]" value="{{ $m->id }}" class="mt-0.5">
                                                        <span>{{ \Illuminate\Support\Carbon::parse($m->fecha_poliza)->format('d/m') }} · {{ __(\App\Models\Poliza::TIPOS[$m->tipo_poliza] ?? $m->tipo_poliza) }} {{ $m->numero_poliza }} · <strong>{{ $dinero(abs($enCuenta($m))) }}</strong>
                                                            <span class="text-gray-500">{{ \Illuminate\Support\Str::limit($m->concepto ?: $m->concepto_poliza, 60) }}</span></span>
                                                    </label>
                                                @endforeach
                                                <button class="mt-1 px-3 py-1 rounded-lg text-xs font-semibold bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Ligar') }}</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('despacho.bancos.registrar', [$c->id, $b->id]) }}" class="space-y-1">@csrf
                                            <p class="text-xs font-semibold text-gray-600">{{ $importe > 0 ? __('Registrar como ingreso contra:') : __('Registrar como gasto contra:') }}</p>
                                            <select name="contra" required class="w-full px-2 py-1 rounded-lg border border-gray-200 text-xs">
                                                <option value="">{{ __('Elige la cuenta') }}</option>
                                                @foreach($contras as $cta)<option value="{{ $cta->id }}">{{ $cta->codigo }} {{ $cta->nombre }}</option>@endforeach
                                            </select>
                                            <input type="text" name="concepto" maxlength="300" placeholder="{{ $b->descripcion }}" class="w-full px-2 py-1 rounded-lg border border-gray-200 text-xs">
                                            <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="iva" value="1"> {{ __('Incluye IVA 16%') }}</label>
                                            @if($moneda)
                                                <label class="block text-xs text-gray-600">{{ __('Tipo de cambio :m del día', ['m' => $moneda]) }}
                                                    <input type="number" step="0.000001" min="0" name="tipo_cambio" required value="{{ $tiposDelDia[$b->fecha->toDateString()] ?? '' }}" class="w-full px-2 py-1 rounded-lg border border-gray-200 text-xs mt-0.5">
                                                </label>
                                            @endif
                                            <button class="px-3 py-1 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Registrar póliza') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('despacho.bancos.destroy', [$c->id, $b->id]) }}" onsubmit="return confirm('{{ __('¿Borrar este renglón del estado de cuenta?') }}')">@csrf @method('DELETE')
                                            <button class="text-xs text-gray-400 hover:text-red-600">{{ __('Borrar renglón') }}</button>
                                        </form>
                                    </div>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-8 text-center text-gray-500">{{ __('No hay movimientos del estado de cuenta en :mes.', ['mes' => $tituloMes]) }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Partidas en conciliación (también para imprimir) --}}
    @if($k['inicio'] && ($k['enTransito']->isNotEmpty() || $k['sinRegistrar']->isNotEmpty()))
        <div class="grid lg:grid-cols-2 gap-4">
            <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto self-start">
                <p class="px-3 py-2 bg-gray-50 text-sm font-semibold text-gray-700">{{ __('Registrado y no reflejado en el banco') }}</p>
                <table class="w-full text-sm">
                    @forelse($k['enTransito'] as $m)
                        <tr class="border-t border-gray-100">
                            <td class="px-3 py-1.5 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($m->fecha_poliza)->format('d/m/Y') }}</td>
                            <td class="px-3 py-1.5 text-gray-700">{{ __(\App\Models\Poliza::TIPOS[$m->tipo_poliza] ?? $m->tipo_poliza) }} {{ $m->numero_poliza }} · {{ \Illuminate\Support\Str::limit($m->concepto, 50) }}</td>
                            <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $m->cargo > 0 ? '+' : '−' }} {{ $enCuenta($m) === null ? '?' : $dinero(abs($enCuenta($m))) }}</td>
                        </tr>
                    @empty
                        <tr><td class="px-3 py-3 text-gray-400">—</td></tr>
                    @endforelse
                </table>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto self-start">
                <p class="px-3 py-2 bg-gray-50 text-sm font-semibold text-gray-700">{{ __('En el banco y sin registrar') }}</p>
                <table class="w-full text-sm">
                    @forelse($k['sinRegistrar'] as $b)
                        <tr class="border-t border-gray-100">
                            <td class="px-3 py-1.5 whitespace-nowrap">{{ $b->fecha->format('d/m/Y') }}</td>
                            <td class="px-3 py-1.5 text-gray-700">{{ \Illuminate\Support\Str::limit($b->descripcion, 60) }}</td>
                            <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $b->deposito > 0 ? '+' : '−' }} {{ $dinero(abs($b->importe())) }}</td>
                        </tr>
                    @empty
                        <tr><td class="px-3 py-3 text-gray-400">—</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    @endif

    {{-- Cuenta en divisas: movimientos de póliza sin su importe en la moneda de la cuenta --}}
    @if($moneda && $sinDivisas->isNotEmpty())
        <div class="bg-white border border-amber-200 rounded-xl overflow-x-auto mt-6 print:hidden">
            <p class="px-3 py-2 bg-amber-50 text-sm font-semibold text-amber-900">{{ __('Movimientos sin importe en divisas') }}</p>
            <p class="px-3 pt-2 text-xs text-gray-500">{{ __('Pólizas manuales, importadas o de antes de marcar la moneda. Escribe cuánto fue en :m; el tipo de cambio sale solo.', ['m' => $moneda]) }}</p>
            <table class="w-full text-sm">
                @foreach($sinDivisas as $m)
                    <tr class="border-t border-gray-100">
                        <td class="px-3 py-1.5 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($m->fecha_poliza)->format('d/m/Y') }}</td>
                        <td class="px-3 py-1.5 text-gray-700">{{ __(\App\Models\Poliza::TIPOS[$m->tipo_poliza] ?? $m->tipo_poliza) }} {{ $m->numero_poliza }} · {{ \Illuminate\Support\Str::limit($m->concepto ?: $m->concepto_poliza, 50) }}</td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $m->cargo > 0 ? '+' : '−' }} {{ $dinero(abs($m->cargo - $m->abono)) }} MXN</td>
                        <td class="px-3 py-1.5">
                            <form method="POST" action="{{ route('despacho.bancos.divisas', [$c->id, $m->id]) }}" class="flex items-center gap-1">@csrf
                                <input type="number" step="0.01" min="0.01" name="importe" required placeholder="{{ $moneda }}" class="w-28 px-2 py-1 rounded-lg border border-gray-200 text-sm text-right">
                                <button class="text-xs text-indigo-600 hover:underline">{{ __('Guardar') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif
@endif
