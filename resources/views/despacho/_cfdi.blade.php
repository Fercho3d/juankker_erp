{{-- CFDI del contribuyente: subir XML, contabilizar y resolver pendientes. --}}
@php
    $tipos = ['I' => __('Ingreso'), 'E' => __('Nota de crédito'), 'P' => __('Pago'), 'N' => __('Nómina'), 'T' => __('Traslado')];
    $filtros = ['todos' => __('Todos del mes'), 'pendiente' => __('Por revisar'), 'contabilizado' => __('Contabilizados'), 'ignorado' => __('No contabilizables'), 'cancelado' => __('Cancelados en el SAT')];
@endphp

<div class="grid md:grid-cols-3 gap-4 mb-5">
    <form method="POST" action="{{ route('despacho.importar', $c->id) }}" enctype="multipart/form-data" class="md:col-span-2 bg-white border border-gray-200 rounded-xl p-4">
        @csrf
        <div class="font-semibold text-gray-900 text-sm mb-1">{{ __('Subir XML') }}</div>
        <p class="text-xs text-gray-500 mb-3">{{ __('XML sueltos o un ZIP (el del SAT o el del ADD de CONTPAQi). Se quedan los que emitió o recibió este RFC y se contabilizan solos.') }}</p>
        <div class="flex flex-wrap gap-2">
            <input type="file" name="archivos[]" multiple accept=".xml,.zip" required class="text-sm flex-1 min-w-0">
            <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Subir y contabilizar') }}</button>
        </div>
    </form>
    <div class="bg-white border border-gray-200 rounded-xl p-4 space-y-2">
        @if($conSat)
            <form method="POST" action="{{ route('despacho.traer-sat', $c->id) }}">
                @csrf
                <button class="{{ $boton }} w-full bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Traer de mi Descarga SAT') }}</button>
            </form>
        @endif
        @php $conErpCliente = $vinculoErp?->estado === 'activo'; @endphp
        @if($c->operacion_erp || $conErpCliente)
            <form method="POST" action="{{ route('despacho.erp.sincronizar', $c->id) }}">
                @csrf
                <input type="hidden" name="mes" value="{{ sprintf('%04d-%02d', $ejercicio, min($periodo, 12)) }}">
                <button class="{{ $boton }} w-full bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Traer facturas y ventas del ERP (:mes)', ['mes' => sprintf('%02d/%04d', min($periodo, 12), $ejercicio)]) }}</button>
            </form>
        @elseif(! $vinculoErp && (! $rfcEmpresa || strcasecmp($rfcEmpresa, $c->rfc) === 0))
            <form method="POST" action="{{ route('despacho.erp.marcar', $c->id) }}">
                @csrf
                <input type="hidden" name="activo" value="1">
                <button class="{{ $boton }} w-full bg-white border border-gray-200 text-gray-700 hover:border-gray-400" title="{{ __('Las facturas que timbras y las ventas del punto de venta se vuelven pólizas de este RFC.') }}">{{ __('Es mi empresa: traer la operación del ERP') }}</button>
            </form>
        @endif
        @if($conErpCliente)
            <div class="text-xs text-gray-500">{{ __('Conectado con el ERP de :n (lo aceptó :u el :fecha).', ['n' => $vinculoErp->cliente?->name ?? '—', 'u' => $vinculoErp->aceptadoPor?->name ?? '—', 'fecha' => $vinculoErp->aceptado_at->format('d/m/Y')]) }}
                <form method="POST" action="{{ route('despacho.erp.desligar', $c->id) }}" class="inline" onsubmit="return confirm({{ Js::from(__('Dejarás de recibir lo nuevo de su ERP; lo ya contabilizado se queda. ¿Desconectar?')) }})">@csrf @method('DELETE')<button class="underline hover:text-gray-700">{{ __('Desconectar') }}</button></form>
            </div>
        @elseif(! $c->operacion_erp)
            <details class="text-sm" @if($vinculoErp || $errors->has('correo')) open @endif>
                <summary class="cursor-pointer text-gray-700 font-medium">{{ __('¿Tu cliente usa Juancker ERP? Conecta su cuenta') }}</summary>
                <p class="text-xs text-gray-500 mt-2">{{ __('Le llega un correo; cuando lo acepta, aquí traes sus facturas timbradas y sus ventas cobradas como pólizas. Tu cliente puede desconectarlo cuando quiera.') }}</p>
                @if($vinculoErp)
                    <div class="mt-2 text-xs {{ $vinculoErp->expira_at->isPast() ? 'text-red-700' : 'text-indigo-700' }}">
                        {{ $vinculoErp->expira_at->isPast()
                            ? __('La invitación a :correo venció: mándala otra vez.', ['correo' => $vinculoErp->correo])
                            : __('Invitación mandada a :correo; vence el :fecha.', ['correo' => $vinculoErp->correo, 'fecha' => $vinculoErp->expira_at->format('d/m/Y')]) }}
                        <form method="POST" action="{{ route('despacho.erp.desligar', $c->id) }}" class="inline">@csrf @method('DELETE')<button class="underline">{{ __('Cancelar') }}</button></form>
                    </div>
                @endif
                <form method="POST" action="{{ route('despacho.erp.invitar', $c->id) }}" class="flex gap-2 mt-2">
                    @csrf
                    <input type="email" name="correo" required value="{{ old('correo', $vinculoErp?->correo) }}" placeholder="{{ __('Correo con el que entra a su ERP') }}" class="flex-1 min-w-0 px-3 py-1.5 rounded-xl border border-gray-200 bg-white text-sm">
                    <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700 whitespace-nowrap">{{ $vinculoErp ? __('Reenviar') : __('Invitar') }}</button>
                </form>
                @error('correo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </details>
        @endif
        @if($nominaSinPoliza)
            <form method="POST" action="{{ route('despacho.nomina', $c->id) }}" onsubmit="return confirm({{ Js::from(__('Si ya registraste esa nómina a mano o desde tu sistema de nómina, se duplicaría. ¿Contabilizar los recibos?')) }})">
                @csrf
                <button class="{{ $boton }} w-full bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ trans_choice('{1} Contabilizar 1 recibo de nómina|[2,*] Contabilizar :n recibos de nómina', $nominaSinPoliza, ['n' => $nominaSinPoliza]) }}</button>
            </form>
        @endif
        @if($pendientes)
            <form method="POST" action="{{ route('despacho.contabilizar', $c->id) }}">
                @csrf
                <button class="{{ $boton }} w-full bg-white border border-gray-200 text-gray-700 hover:border-gray-400">{{ __('Reintentar los :n pendientes', ['n' => $pendientes]) }}</button>
            </form>
        @endif
        <p class="text-xs text-gray-500">{{ __('Los pendientes son los que necesitan que elijas la cuenta. Si marcas "recordar", los siguientes salen solos.') }}</p>
        @if($c->operacion_erp || $conErpCliente)
            <div class="text-xs text-gray-500">{{ __('Ventas de mostrador: una póliza de ingresos por día (efectivo a caja; tarjeta y transferencia a bancos). Las facturadas entran por su CFDI.') }}
                @if($c->operacion_erp)
                    <form method="POST" action="{{ route('despacho.erp.marcar', $c->id) }}" class="inline">@csrf<input type="hidden" name="activo" value="0"><button class="underline hover:text-gray-700">{{ __('Dejar de traer la operación del ERP') }}</button></form>
                @endif
            </div>
        @endif
    </div>
</div>

{{-- Lista 69-B del SAT (operaciones inexistentes) --}}
@php $propio69b = $efos[strtoupper($c->rfc)] ?? null; @endphp
@if(\App\Support\Contable\Lista69B::esRiesgo($propio69b))
    <div class="mb-4 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">
        <b>{{ __('Este contribuyente aparece en la lista 69-B del SAT como :s.', ['s' => __($propio69b->situacion)]) }}</b>
        {{ __('Sus clientes no pueden deducir sus facturas. Tiene que desvirtuarlo ante el SAT.') }}
    </div>
@endif
@if($proveedores69b->isNotEmpty())
    <div class="mb-4 bg-red-50 border border-red-200 rounded-xl p-4">
        <div class="font-semibold text-red-900 text-sm">{{ trans_choice('{1} 1 proveedor de :a está en la lista 69-B del SAT|[2,*] :n proveedores de :a están en la lista 69-B del SAT', $proveedores69b->count(), ['n' => $proveedores69b->count(), 'a' => $ejercicio]) }}</div>
        <p class="text-xs text-red-800 mt-1 mb-2 max-w-4xl">{{ __('Definitivo: sus facturas no tienen efectos fiscales; no se deducen ni se acredita su IVA, salvo que el contribuyente demuestre que la operación existió o se autocorrija. Presunto: el SAT ya lo notificó; conviene dejar de operar con él y guardar la evidencia de lo recibido.') }}</p>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-xs text-red-900/70 uppercase"><tr>
                    <th class="text-left py-1 pr-3">{{ __('Proveedor') }}</th><th class="text-left py-1 pr-3">{{ __('Situación') }}</th>
                    <th class="text-left py-1 pr-3">{{ __('Publicado') }}</th><th class="text-right py-1 pr-3">{{ __('CFDI') }}</th><th class="text-right py-1">{{ __('Total') }}</th>
                </tr></thead>
                <tbody>
                    @foreach($proveedores69b as $p)
                        <tr class="border-t border-red-100">
                            <td class="py-1 pr-3"><div class="text-gray-900">{{ $p->nombre }}</div><div class="text-xs text-gray-500">{{ $p->rfc }}</div></td>
                            <td class="py-1 pr-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $p->situacion === 'Definitivo' ? 'bg-red-600 text-white' : 'bg-amber-100 text-amber-800' }}">{{ __($p->situacion) }}</span></td>
                            @php $publicado = $p->situacion === 'Definitivo' ? ($p->definitivo_at ?? $p->presunto_at) : $p->presunto_at; @endphp
                            <td class="py-1 pr-3 whitespace-nowrap text-gray-700">{{ $publicado ? \Illuminate\Support\Carbon::parse($publicado)->format('d/m/Y') : '—' }}</td>
                            <td class="py-1 pr-3 text-right">{{ $p->cfdis }}</td>
                            <td class="py-1 text-right whitespace-nowrap">${{ $dinero($p->total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($lista69b)<p class="text-xs text-red-800/70 mt-2">{{ __('Lista del SAT actualizada al :f.', ['f' => $lista69b->actualizada_al]) }}</p>@endif
    </div>
@endif

{{-- Estatus en el SAT: lo cancelado después de contabilizarse ya no tiene efectos fiscales --}}
@error('estatus')<div class="mb-3 px-3 py-2 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg">{{ $message }}</div>@enderror
@if($canceladosContabilizados)
    <div class="mb-4 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl flex flex-wrap items-center justify-between gap-2">
        <span><b>{{ trans_choice('{1} 1 CFDI contabilizado está cancelado en el SAT.|[2,*] :n CFDI contabilizados están cancelados en el SAT.', $canceladosContabilizados, ['n' => $canceladosContabilizados]) }}</b>
            {{ __('Ya no tienen efectos fiscales y no cuentan en impuestos, DIOT ni cartera; quítalos de sus pólizas.') }}</span>
        <a href="{{ route('despacho.show', [$c->id, 'ver' => 'cfdi', 'estado' => 'cancelado']) }}" class="text-xs font-semibold text-red-700 hover:underline">{{ __('Ver cancelados') }}</a>
    </div>
@endif

<div class="flex flex-wrap items-center justify-between gap-2 mb-3">
<div class="flex flex-wrap gap-2">
    @foreach($filtros as $clave => $etiqueta)
        <a href="{{ route('despacho.show', [$c->id, 'ver' => 'cfdi', 'estado' => $clave, 'mes' => $ejercicio.'-'.str_pad($periodo, 2, '0', STR_PAD_LEFT)]) }}"
           class="px-3 py-1.5 rounded-full text-xs font-semibold border {{ $estado === $clave ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:border-gray-400' }}">
            {{ $etiqueta }}{{ match (true) { $clave === 'pendiente' && $pendientes => ' ('.$pendientes.')', $clave === 'cancelado' && $canceladosContabilizados => ' ('.$canceladosContabilizados.')', default => '' } }}
        </a>
    @endforeach
</div>
<form method="POST" action="{{ route('despacho.cfdi.estatus', $c->id) }}" class="flex items-center gap-2 print:hidden">@csrf
    <input type="hidden" name="mes" value="{{ $ejercicio.'-'.str_pad(min($periodo, 12), 2, '0', STR_PAD_LEFT) }}">
    @if($sinRevisarSat)<span class="text-xs text-gray-500">{{ trans_choice('{1} 1 sin revisar en el SAT|[2,*] :n sin revisar en el SAT', $sinRevisarSat, ['n' => $sinRevisarSat]) }}</span>@endif
    <button class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:border-gray-400" title="{{ __('Se revisan solos cada noche') }}">{{ __('Revisar estatus en el SAT') }}</button>
</form>
</div>

<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    @if($cfdis->isEmpty())
        <div class="p-8 text-center text-sm text-gray-500">
            {{ $estado === 'pendiente' ? __('No hay nada por revisar.') : ($estado === 'cancelado' ? __('Ningún CFDI está cancelado en el SAT.') : __('No hay CFDI en :mes.', ['mes' => $tituloMes])) }}
        </div>
    @else
        <table class="w-full text-sm tabla-tarjetas">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-3 py-2">{{ __('Fecha') }}</th>
                    <th class="text-left px-3 py-2">{{ __('Tipo') }}</th>
                    <th class="text-left px-3 py-2">{{ __('Cliente o proveedor') }}</th>
                    <th class="text-right px-3 py-2">{{ __('Total') }}</th>
                    <th class="text-left px-3 py-2">{{ __('Contabilidad') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($cfdis as $f)
                    <tr class="align-top">
                        <td class="px-3 py-2 whitespace-nowrap text-gray-700 font-semibold sm:font-normal">{{ $f->fecha->format('d/m/Y') }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            <span class="text-xs font-semibold {{ $f->direccion === 'emitida' ? 'text-emerald-700' : 'text-indigo-700' }}">{{ $f->direccion === 'emitida' ? __('Emitida') : __('Recibida') }}</span>
                            <div class="text-xs text-gray-500">{{ $tipos[$f->tipo_comprobante] ?? $f->tipo_comprobante }} · {{ $f->metodo_pago ?: '—' }} · {{ $f->uso_cfdi ?: '—' }}</div>
                            @if($f->estatus_sat === \App\Models\CfdiContable::CANCELADO)
                                <span class="inline-block mt-1 px-1.5 py-0.5 rounded bg-red-600 text-white text-[11px] font-semibold" title="{{ __('Revisado el :f', ['f' => $f->estatus_sat_at?->timezone('America/Mexico_City')->format('d/m/Y H:i')]) }}">{{ __('Cancelado en el SAT') }}</span>
                            @elseif($f->estatus_sat === \App\Models\CfdiContable::NO_ENCONTRADO)
                                <span class="inline-block mt-1 px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 text-[11px] font-semibold" title="{{ __('Si se timbró hace poco, el SAT puede tardar en tenerlo.') }}">{{ __('No encontrado en el SAT') }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            <div class="text-gray-900">{{ $f->nombreTercero() }}
                                @if($l = $efos[strtoupper((string) $f->rfcTercero())] ?? null)
                                    <span title="{{ __('Lista 69-B del SAT') }}" class="ml-1 px-1.5 py-0.5 rounded text-[11px] font-semibold whitespace-nowrap {{ $l->situacion === 'Definitivo' ? 'bg-red-600 text-white' : ($l->situacion === 'Presunto' ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600') }}">69-B · {{ __($l->situacion) }}</span>
                                @endif
                            </div>
                            <div class="text-xs text-gray-500">{{ $f->rfcTercero() }} · <span title="{{ $f->uuid }}">{{ substr($f->uuid, 0, 8) }}</span></div>
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap text-gray-900" data-etiqueta="{{ __('Total') }}">
                            ${{ $dinero($f->tipo_comprobante === 'P' ? ($f->pago['monto'] ?? 0) : $f->total) }}
                            @if($f->moneda && $f->moneda !== 'MXN')<div class="text-xs text-gray-500">{{ $f->moneda }}</div>@endif
                        </td>
                        <td class="px-3 py-2 min-w-[18rem]" data-etiqueta="{{ __('Contabilidad') }}">
                            @if($f->estado === 'contabilizado' && $f->poliza)
                                <a href="{{ route('despacho.show', [$c->id, 'ver' => 'polizas', 'mes' => $f->poliza->fecha->format('Y-m')]) }}#poliza-{{ $f->poliza->id }}"
                                   class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold">{{ __('Póliza') }} {{ $f->poliza->tipo }}-{{ $f->poliza->numero }}</a>
                                @php
                                    $ivaGasto = ($f->impuestos['iva16'] ?? 0) + ($f->impuestos['iva8'] ?? 0);
                                    $destinoProv = ($c->destinos_iva ?? [])[strtoupper((string) $f->rfc_emisor)] ?? null;
                                @endphp
                                @if($f->direccion === 'recibida' && in_array($f->tipo_comprobante, ['I', 'E'], true) && $ivaGasto > 0 && ($marcarDestinoIva || $f->destino_iva || $destinoProv))
                                    <form method="POST" action="{{ route('despacho.cfdi.destino-iva', [$c->id, $f->id]) }}" class="mt-1.5 flex flex-wrap items-center gap-1 text-xs">@csrf
                                        <label class="text-gray-500" for="destino-{{ $f->id }}">{{ __('IVA para') }}</label>
                                        <select id="destino-{{ $f->id }}" name="destino" class="{{ $input }} !py-0.5 text-xs" onchange="this.form.submit()">
                                            @foreach(['indistinto' => __('Gravados y exentos (proporción)'), 'gravados' => __('Sólo actos gravados'), 'exentos' => __('Sólo actos exentos')] as $clave => $etiqueta)
                                                <option value="{{ $clave }}" @selected(($f->destino_iva ?? $destinoProv ?? 'indistinto') === $clave)>{{ $etiqueta }}</option>
                                            @endforeach
                                        </select>
                                        <label class="inline-flex items-center gap-1 text-gray-500"><input type="checkbox" name="proveedor" value="1" @checked(! $f->destino_iva && $destinoProv) onchange="this.form.submit()"> {{ __('y todo este proveedor') }}</label>
                                    </form>
                                @endif
                                @if($f->estatus_sat === \App\Models\CfdiContable::CANCELADO)
                                    <form method="POST" action="{{ route('despacho.cfdi.quitar', [$c->id, $f->id]) }}" class="inline ml-2" onsubmit="return confirm({{ Js::from(__('¿Quitar este CFDI cancelado de la contabilidad? Se borra su póliza.')) }})">@csrf
                                        <button class="text-xs text-red-600 font-semibold hover:underline">{{ __('Quitar de la contabilidad') }}</button>
                                    </form>
                                @endif
                            @elseif($f->estado === 'ignorado')
                                <span class="text-xs text-gray-500">{{ $f->motivo }}</span>
                                @unless($f->estatus_sat === \App\Models\CfdiContable::CANCELADO)
                                    <form method="POST" action="{{ route('despacho.cfdi.reactivar', [$c->id, $f->id]) }}" class="inline">@csrf
                                        <button class="text-xs text-indigo-600 hover:underline">{{ __('Contabilizar') }}</button>
                                    </form>
                                @endunless
                            @else
                                <div class="text-xs text-amber-800 mb-1">{{ $f->motivo ?: __('Sin contabilizar.') }}</div>
                                <form method="POST" action="{{ route('despacho.cfdi.cuenta', [$c->id, $f->id]) }}" class="flex flex-wrap gap-1">
                                    @csrf
                                    <select name="cuenta_id" required class="{{ $input }} !py-1 text-xs max-w-[14rem]">
                                        <option value="">{{ __('Elige la cuenta…') }}</option>
                                        @foreach($afectables as $cta)<option value="{{ $cta->id }}">{{ $cta->codigo }} {{ $cta->nombre }}</option>@endforeach
                                    </select>
                                    @if($centros->isNotEmpty())
                                        <select name="centro_costo_id" class="{{ $input }} !py-1 text-xs max-w-[10rem]" title="{{ __('Centro de costo') }}">
                                            <option value="">{{ __('Sin centro de costo') }}</option>
                                            @foreach($centros as $centro)<option value="{{ $centro->id }}">{{ $centro->etiqueta() }}</option>@endforeach
                                        </select>
                                    @endif
                                    <select name="recordar" class="{{ $input }} !py-1 text-xs">
                                        <option value="">{{ __('Sólo esta') }}</option>
                                        <option value="tercero">{{ __('Recordar para este RFC') }}</option>
                                        @if($f->uso_cfdi)<option value="uso">{{ __('Recordar para el uso :u', ['u' => $f->uso_cfdi]) }}</option>@endif
                                    </select>
                                    <button class="px-3 py-1 rounded-lg bg-indigo-600 text-white text-xs font-semibold">{{ __('Contabilizar') }}</button>
                                </form>
                                <form method="POST" action="{{ route('despacho.cfdi.ignorar', [$c->id, $f->id]) }}" class="mt-1">@csrf
                                    <button class="text-xs text-gray-500 hover:underline">{{ __('No contabilizar') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
<div class="mt-4">{{ $cfdis->links() }}</div>
