@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php
    $input = 'w-full px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $mesTexto = \Illuminate\Support\Carbon::create($ejercicio, $periodo, 1)->translatedFormat('F Y');
    $hoy = now('America/Mexico_City')->startOfDay();
    $dias = (int) $hoy->diffInDays($vence->copy()->startOfDay(), false);
    $colores = [
        \App\Support\Contable\Pendientes::ALTA => 'bg-red-50 text-red-800 border-red-200',
        \App\Support\Contable\Pendientes::MEDIA => 'bg-amber-50 text-amber-800 border-amber-200',
        \App\Support\Contable\Pendientes::BAJA => 'bg-gray-50 text-gray-600 border-gray-200',
    ];
@endphp

@section('content')
<div class="w-full px-4 sm:px-6 py-6">
    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('Despacho contable') }}</h1>
            <p class="text-sm text-gray-500 mt-0.5">{{ __('Lo que falta de cada cliente para cerrar y declarar el mes.') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <label class="text-xs text-gray-500">{{ __('Mes a declarar') }}
                <input type="month" name="mes" value="{{ sprintf('%04d-%02d', $ejercicio, $periodo) }}" class="{{ $input }} !py-1.5 mt-0.5" onchange="this.form.submit()">
            </label>
        </form>
    </div>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif

    @if($contribuyentes->isNotEmpty())
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="text-xs text-gray-500">{{ __('Declaraciones de :mes', ['mes' => $mesTexto]) }}</div>
                <div class="text-2xl font-bold text-gray-900 mt-1">{{ $resumen['presentadas'] }} <span class="text-base font-normal text-gray-400">/ {{ $resumen['clientes'] }}</span></div>
                <div class="h-1.5 bg-gray-100 rounded-full mt-2 overflow-hidden"><div class="h-full bg-emerald-500" style="width: {{ $resumen['clientes'] ? round($resumen['presentadas'] / $resumen['clientes'] * 100) : 0 }}%"></div></div>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="text-xs text-gray-500">{{ __('Vencen') }}</div>
                <div class="text-2xl font-bold mt-1 {{ $dias < 0 ? 'text-red-600' : ($dias <= 5 ? 'text-amber-600' : 'text-gray-900') }}">{{ $vence->format('d/m') }}</div>
                <div class="text-xs mt-1 {{ $dias < 0 ? 'text-red-600' : 'text-gray-500' }}">
                    {{ $dias < 0 ? trans_choice('{1} venció hace 1 día|[2,*] venció hace :n días', -$dias, ['n' => -$dias]) : ($dias === 0 ? __('vence hoy') : trans_choice('{1} falta 1 día|[2,*] faltan :n días', $dias, ['n' => $dias])) }}
                </div>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="text-xs text-gray-500">{{ __('Afectan los impuestos') }}</div>
                <div class="text-2xl font-bold mt-1 {{ $resumen['altas'] ? 'text-red-600' : 'text-gray-900' }}">{{ $resumen['altas'] }}</div>
                <div class="text-xs text-gray-500 mt-1">{{ __('CFDI por revisar, cancelados, 69-B, datos fiscales') }}</div>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="text-xs text-gray-500">{{ __('Todas las alertas') }}</div>
                <div class="text-2xl font-bold text-gray-900 mt-1">{{ $resumen['alertas'] }}</div>
                <div class="text-xs text-gray-500 mt-1">{{ __('de :n clientes', ['n' => $resumen['clientes']]) }}</div>
            </div>
        </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl overflow-hidden self-start">
            @if($contribuyentes->isEmpty())
                <div class="p-8 text-center text-sm text-gray-500">{{ __('Todavía no das de alta ningún cliente. Empieza con el formulario de la derecha.') }}</div>
            @else
                <table class="w-full text-sm tabla-tarjetas">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="text-left px-4 py-2">{{ __('Cliente') }}</th>
                            <th class="text-left px-4 py-2">{{ __('Declaración') }}</th>
                            <th class="text-left px-4 py-2">{{ __('Pendientes') }}</th>
                            <th class="text-right px-4 py-2 hidden sm:table-cell">{{ __('CFDI del mes') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($contribuyentes as $c)
                            @php($e = $estado[$c->id])
                            <tr class="hover:bg-gray-50 align-top">
                                <td class="px-4 py-3">
                                    <a href="{{ route('despacho.show', $c->id) }}" class="font-semibold text-indigo-600 hover:underline">{{ $c->razon_social }}</a>
                                    <div class="text-xs text-gray-500">{{ $c->rfc }}@if(! $c->activo) · {{ __('Inactivo') }}@endif</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap" data-etiqueta="{{ __('Declaración') }}">
                                    @if($d = $e['declaracion'])
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">{{ __('Presentada') }} {{ $d->presentada_el->format('d/m') }}</span>
                                        @if($d->isr !== null || $d->iva !== null)
                                            <div class="text-xs text-gray-500 mt-1">{{ __('ISR') }} ${{ number_format((float) $d->isr) }} · {{ __('IVA') }} ${{ number_format((float) $d->iva) }}</div>
                                        @endif
                                    @else
                                        <a href="{{ route('despacho.show', [$c->id, 'ver' => 'impuestos', 'mes' => sprintf('%04d-%02d', $ejercicio, $periodo)]) }}"
                                           class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $dias < 0 ? 'bg-red-600 text-white' : 'bg-amber-100 text-amber-800' }}">{{ $dias < 0 ? __('Vencida') : __('Por presentar') }}</a>
                                    @endif
                                </td>
                                <td class="px-4 py-3" data-etiqueta="{{ __('Pendientes') }}">
                                    @forelse(array_slice($e['alertas'], 0, 3) as $a)
                                        <a href="{{ route('despacho.show', [$c->id, 'ver' => $a['ver'], 'mes' => sprintf('%04d-%02d', $ejercicio, $periodo)]) }}" class="block mb-1 px-2 py-0.5 rounded border text-xs {{ $colores[$a['nivel']] }} hover:underline">{{ $a['texto'] }}</a>
                                    @empty
                                        <span class="text-xs text-emerald-700">{{ __('Al corriente') }}</span>
                                    @endforelse
                                    @if(count($e['alertas']) > 3)
                                        <details class="text-xs">
                                            <summary class="cursor-pointer text-indigo-600">{{ trans_choice('{1} 1 más|[2,*] :n más', count($e['alertas']) - 3, ['n' => count($e['alertas']) - 3]) }}</summary>
                                            @foreach(array_slice($e['alertas'], 3) as $a)
                                                <a href="{{ route('despacho.show', [$c->id, 'ver' => $a['ver'], 'mes' => sprintf('%04d-%02d', $ejercicio, $periodo)]) }}" class="block mt-1 px-2 py-0.5 rounded border {{ $colores[$a['nivel']] }} hover:underline">{{ $a['texto'] }}</a>
                                            @endforeach
                                        </details>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right text-gray-700 hidden sm:table-cell">{{ number_format($c->cfdis_mes_count) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="space-y-6 self-start">
            @if($negocio && $negocio['existente'])
                {{-- El RFC del negocio ya está en el despacho, pero sin traer la operación del ERP --}}
                <form method="POST" action="{{ route('despacho.erp.marcar', $negocio['existente']->id) }}" class="bg-indigo-50 border border-indigo-200 rounded-xl p-5 space-y-2">
                    @csrf
                    <input type="hidden" name="activo" value="1">
                    <h2 class="font-semibold text-gray-900">{{ __('Tu negocio del ERP') }}</h2>
                    <p class="text-xs text-gray-600">{{ __(':n ya está en tu despacho. Lígalo para que sus facturas timbradas y sus ventas del punto de venta se vuelvan pólizas.', ['n' => $negocio['existente']->razon_social]) }}</p>
                    <button class="w-full py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">{{ __('Ligar con mi ERP') }}</button>
                </form>
            @endif
            @if($topeRfc !== null && $rfcOcupados >= $topeRfc)
                <div class="bg-white border border-gray-200 rounded-xl p-5 space-y-2" id="alta-cliente">
                    <h2 class="font-semibold text-gray-900">{{ __('Agregar cliente') }}</h2>
                    <p class="text-sm text-gray-600">{{ trans_choice('{1} Tu plan incluye la contabilidad de 1 RFC y ya lo tienes.|[2,*] Tu plan incluye :n RFC y ya están ocupados.', $topeRfc, ['n' => $topeRfc]) }}</p>
                    @if(auth()->user()->puede('plan'))<a href="{{ route('subscription.index') }}" class="inline-block text-sm font-semibold text-indigo-600 hover:underline">{{ __('Cambiar de plan para llevar más RFC') }}</a>@endif
                </div>
            @else
            <form method="POST" action="{{ route('despacho.store') }}" class="bg-white border border-gray-200 rounded-xl p-5 space-y-3" id="alta-cliente">
                @csrf
                <h2 class="font-semibold text-gray-900">{{ __('Agregar cliente') }}</h2>
                @if($topeRfc !== null)<p class="text-xs text-gray-500">{{ __('Tu plan: :o de :n RFC.', ['o' => $rfcOcupados, 'n' => $topeRfc]) }}</p>@endif
                @if($negocio && ! $negocio['existente'])
                    <label class="flex items-start gap-2 rounded-lg bg-indigo-50 border border-indigo-200 p-3 text-sm text-gray-700">
                        <input type="checkbox" name="operacion_erp" value="1" class="mt-0.5" @checked(old('operacion_erp'))
                            onchange="if (this.checked) { const n = {{ Js::from($negocio) }}, f = this.form; if (n.rfc) f.rfc.value = n.rfc; f.razon_social.value = n.razon_social; if (n.regimen_fiscal) f.regimen_fiscal.value = n.regimen_fiscal; }">
                        <span><span class="font-semibold">{{ __('Es mi negocio del ERP') }}</span><br>
                            <span class="text-xs text-gray-500">{{ __('Llena sus datos y trae a su contabilidad las facturas que timbras y las ventas del punto de venta.') }}</span></span>
                    </label>
                @endif
                <label class="block text-sm text-gray-600">{{ __('RFC') }}
                    <input name="rfc" value="{{ old('rfc') }}" maxlength="13" required class="{{ $input }} uppercase mt-1">
                </label>
                @error('rfc')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <label class="block text-sm text-gray-600">{{ __('Razón social') }}
                    <input name="razon_social" value="{{ old('razon_social') }}" required class="{{ $input }} mt-1">
                </label>
                @error('razon_social')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <label class="block text-sm text-gray-600">{{ __('Régimen fiscal (opcional)') }}
                    <input name="regimen_fiscal" value="{{ old('regimen_fiscal') }}" maxlength="3" placeholder="612" class="{{ $input }} mt-1">
                </label>
                <label class="block text-sm text-gray-600">{{ __('Giro') }}
                    <select name="giro" class="{{ $input }} mt-1">
                        @foreach(\App\Support\Contable\Catalogo::GIROS as $clave => [$nombre, $para])
                            <option value="{{ $clave }}" @selected(old('giro', 'general') === $clave)>{{ __($nombre) }} — {{ __($para) }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="text-xs text-gray-500">{{ __('Arranca con un catálogo de cuentas con el código agrupador del SAT, con las cuentas propias del giro. Lo puedes cambiar o importar el tuyo.') }}</p>
                <button class="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-700">{{ __('Agregar') }}</button>
            </form>
            @endif

            <form method="POST" action="{{ route('despacho.resumen-correo') }}" class="bg-white border border-gray-200 rounded-xl p-5 space-y-2">
                @csrf
                <h2 class="font-semibold text-gray-900">{{ __('Resumen por correo') }}</h2>
                <p class="text-xs text-gray-500">{{ __('Los días 10 y 15 de cada mes: qué declaraciones faltan y qué falta de cada cliente. Sólo a ti.') }}</p>
                <input type="hidden" name="activo" value="{{ $recibeResumen ? 0 : 1 }}">
                <button class="w-full py-2 rounded-xl text-sm font-semibold {{ $recibeResumen ? 'bg-white border border-gray-200 text-gray-700 hover:border-gray-400' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">
                    {{ $recibeResumen ? __('Dejar de recibirlo') : __('Recibirlo') }}
                </button>
            </form>

            <a href="{{ route('despacho.api') }}" class="block bg-white border border-gray-200 rounded-xl p-5 hover:border-indigo-300">
                <h2 class="font-semibold text-gray-900">{{ __('API del despacho') }}</h2>
                <p class="text-xs text-gray-500 mt-1">{{ __('Tokens y documentación para consultar la contabilidad desde otro sistema.') }}</p>
            </a>
        </div>
    </div>
</div>
@endsection
