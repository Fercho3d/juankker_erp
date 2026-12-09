@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>@endpush

@php
    $input = 'w-full px-3 py-2 rounded-xl border border-gray-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $id = $contribuyente?->id ?? 1;
    $endpoints = [
        ['GET', '/contribuyentes', __('Tus clientes (RFC, razón social, régimen).'), ''],
        ['GET', '/contribuyentes/{id}', __('Un cliente con la declaración del mes por declarar y sus alertas.'), ''],
        ['GET', '/contribuyentes/{id}/cfdi', __('CFDI de un mes, paginados.'), 'mes, estado (pendiente|contabilizado|ignorado), direccion (emitida|recibida), tipo (I|E|P|N|T), per_page ≤ 200, page'],
        ['GET', '/contribuyentes/{id}/polizas', __('Pólizas de un periodo con sus movimientos, paginadas.'), 'mes (periodo 13 = cierre), per_page ≤ 100, page'],
        ['GET', '/contribuyentes/{id}/catalogo', __('Catálogo de cuentas con código agrupador.'), ''],
        ['GET', '/contribuyentes/{id}/balanza', __('Balanza de comprobación del mes.'), 'mes'],
        ['GET', '/contribuyentes/{id}/impuestos', __('Papel de trabajo de ISR e IVA del mes.'), 'mes'],
        ['GET', '/contribuyentes/{id}/reportes/{reporte}', __('resultados, balance, flujo, margenes, centros, cartera_clientes, cartera_proveedores, diot o activos.'), 'mes, acumulado (resultados y centros: 1 o 0)'],
        ['POST', '/contribuyentes/{id}/cfdi', __('Sube XML o ZIP y contabiliza lo que se pueda. Requiere permiso de escritura.'), 'archivos[] (multipart, hasta 200, 50 MB c/u)'],
        ['GET', '/pendientes', __('Tablero del despacho: declaración y alertas de cada cliente del mes a declarar.'), 'mes'],
        ['POST', '/contribuyentes/{id}/cfdi/{cfdi}/cuenta', __('Contabiliza un CFDI pendiente con la cuenta indicada y, si quieres, deja la regla. Requiere permiso de escritura.'), 'cuenta (código), recordar (tercero|uso), centro_costo'],
        ['POST', '/contribuyentes/{id}/contabilizar', __('Reintenta los CFDI pendientes. Requiere permiso de escritura.'), ''],
    ];
@endphp

@section('content')
<div class="w-full px-4 sm:px-6 py-6 max-w-5xl">
    <div class="mb-6">
        <a href="{{ route('despacho.index') }}" class="text-sm text-indigo-600 hover:underline">← {{ __('Despacho contable') }}</a>
        <h1 class="text-2xl font-bold text-gray-900 mt-1">{{ __('API del despacho') }}</h1>
        <p class="text-sm text-gray-500 mt-0.5">{{ __('Consulta la contabilidad de tus clientes desde otro sistema, una hoja de cálculo o un script.') }}</p>
    </div>

    @if(session('status'))
        <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ $errors->first() }}</div>
    @endif

    @if($tokenNuevo)
        <div class="mb-6 p-4 rounded-xl border border-amber-300 bg-amber-50">
            <div class="text-sm font-semibold text-amber-900">{{ __('Tu token nuevo') }}</div>
            <p class="text-xs text-amber-800 mt-0.5">{{ __('Guárdalo en un lugar seguro. Quien lo tenga puede leer la contabilidad de tus clientes.') }}</p>
            <div class="flex gap-2 mt-2">
                <input id="token-nuevo" readonly value="{{ $tokenNuevo }}" class="{{ $input }} font-mono text-xs" onclick="this.select()">
                <button type="button" class="px-3 rounded-xl bg-amber-600 text-white text-sm font-semibold hover:bg-amber-700"
                    onclick="navigator.clipboard.writeText(document.getElementById('token-nuevo').value); this.textContent = {{ Js::from(__('Copiado')) }}">{{ __('Copiar') }}</button>
            </div>
        </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-6 mb-8">
        <form method="POST" action="{{ route('despacho.api.tokens.store') }}" class="bg-white border border-gray-200 rounded-xl p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-900">{{ __('Crear token') }}</h2>
            <label class="block text-xs text-gray-500">{{ __('Nombre') }}
                <input name="nombre" required maxlength="60" value="{{ old('nombre') }}" placeholder="{{ __('Ej. Hoja de cálculo de nóminas') }}" class="{{ $input }} mt-0.5">
            </label>
            <label class="block text-xs text-gray-500">{{ __('Vence en') }}
                <select name="vigencia" class="{{ $input }} mt-0.5">
                    @foreach(\App\Http\Controllers\DespachoApiTokensController::VIGENCIAS as $dias)
                        <option value="{{ $dias }}" @selected((int) old('vigencia', 90) === $dias)>{{ $dias ? trans_choice(':n día|:n días', $dias, ['n' => $dias]) : __('No vence') }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="escritura" value="1" class="mt-1" @checked(old('escritura'))>
                <span>{{ __('Puede subir XML') }}<span class="block text-xs text-gray-500">{{ __('Sin esto, el token sólo consulta.') }}</span></span>
            </label>
            <button class="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-700">{{ __('Crear token') }}</button>
            <p class="text-xs text-gray-500">{{ __('El token actúa como tú: ve los clientes que tú ves y deja de servir si pierdes el acceso a la contabilidad. Te avisamos por correo cada vez que se crea o revoca uno.') }}</p>
        </form>

        <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl p-5">
            <h2 class="font-semibold text-gray-900 mb-3">{{ __('Tus tokens') }}</h2>
            @if($tokens->isEmpty())
                <p class="text-sm text-gray-500">{{ __('Todavía no tienes tokens.') }}</p>
            @else
                <table class="w-full text-sm tabla-tarjetas">
                    <thead><tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-2 pr-3">{{ __('Nombre') }}</th><th class="py-2 pr-3">{{ __('Permiso') }}</th>
                        <th class="py-2 pr-3">{{ __('Último uso') }}</th><th class="py-2 pr-3">{{ __('Vence') }}</th><th></th>
                    </tr></thead>
                    <tbody>
                    @foreach($tokens as $t)
                        <tr class="border-b border-gray-50">
                            <td class="py-2 pr-3 font-medium text-gray-900" data-etiqueta="{{ __('Nombre') }}">{{ \Illuminate\Support\Str::after($t->name, \App\Support\TokenDespacho::PREFIJO) }}</td>
                            <td class="py-2 pr-3 text-gray-600" data-etiqueta="{{ __('Permiso') }}">{{ in_array(\App\Support\TokenDespacho::ESCRIBIR, $t->abilities, true) ? __('Consulta y sube XML') : __('Sólo consulta') }}</td>
                            <td class="py-2 pr-3 text-gray-600" data-etiqueta="{{ __('Último uso') }}">{{ $t->last_used_at?->timezone('America/Mexico_City')->format('d/m/Y H:i') ?? __('Nunca') }}</td>
                            <td class="py-2 pr-3 {{ $t->expires_at?->isPast() ? 'text-red-600' : 'text-gray-600' }}" data-etiqueta="{{ __('Vence') }}">{{ $t->expires_at ? ($t->expires_at->isPast() ? __('Vencido') : $t->expires_at->timezone('America/Mexico_City')->format('d/m/Y')) : __('No vence') }}</td>
                            <td class="py-2 text-right">
                                <form method="POST" action="{{ route('despacho.api.tokens.destroy', $t->id) }}" onsubmit="return confirm({{ Js::from(__('¿Revocar este token? Lo que lo use dejará de funcionar.')) }})">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-semibold text-red-600 hover:underline">{{ __('Revocar') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-5 space-y-3 mb-6">
        <h2 class="font-semibold text-gray-900">{{ __('Conectar con Claude (MCP)') }}</h2>
        <p class="text-sm text-gray-700">{{ __('Pregúntale a Claude por la contabilidad de tus clientes ("¿qué me falta para cerrar noviembre?", "clasifica los CFDI pendientes de este RFC") y deja que elija las cuentas por ti, con tu revisión. Usa la misma información y permisos que esta API; no presenta declaraciones ni manda nada al SAT.') }}</p>
        <div>
            <div class="text-xs font-semibold text-gray-600 mb-1">{{ __('Dirección del servidor MCP') }}</div>
            <div class="flex gap-2">
                <input id="mcp-url" readonly value="{{ url('/api/despacho/mcp') }}" class="{{ $input }} font-mono text-xs" onclick="this.select()">
                <button type="button" class="px-3 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
                    onclick="navigator.clipboard.writeText(document.getElementById('mcp-url').value); this.textContent = {{ Js::from(__('Copiado')) }}">{{ __('Copiar') }}</button>
            </div>
        </div>
        <ol class="text-sm text-gray-700 list-decimal pl-5 space-y-1">
            <li>{{ __('En Claude (web, escritorio o celular): Configuración → Conectores → Agregar conector personalizado, y pega la dirección. Claude te traerá aquí para que le des permiso (consultar, o consultar y contabilizar).') }}</li>
            <li>{{ __('En Claude Code, con un token de esta página:') }}
                <pre class="mt-1 text-xs bg-gray-900 text-gray-100 rounded-lg p-3 overflow-x-auto">claude mcp add --transport http juancker-despacho {{ url('/api/despacho/mcp') }} \
  --header "Authorization: Bearer TU_TOKEN"</pre>
            </li>
        </ol>
        <p class="text-xs text-gray-500">{{ __('Las conexiones de Claude aparecen en "Tus tokens" como oauth:…; al revocarlas, Claude se desconecta. Todo lo que contabiliza queda en la bitácora del cliente.') }}</p>
    </div>

    <div class="bg-white border border-gray-200 rounded-xl p-5 space-y-4">
        <h2 class="font-semibold text-gray-900">{{ __('Cómo se usa') }}</h2>
        <p class="text-sm text-gray-600">{{ __('Manda el token en el encabezado Authorization y pide JSON. Los meses van como AAAA-MM; sin mes, se usa el del último CFDI del cliente. Hasta 60 consultas por minuto.') }}</p>
        <pre class="text-xs bg-gray-900 text-gray-100 rounded-xl p-4 overflow-x-auto">curl -H "Authorization: Bearer TU_TOKEN" -H "Accept: application/json" \
     {{ $base }}/contribuyentes

curl -H "Authorization: Bearer TU_TOKEN" -H "Accept: application/json" \
     "{{ $base }}/contribuyentes/{{ $id }}/balanza?mes={{ now()->subMonth()->format('Y-m') }}"

curl -H "Authorization: Bearer TU_TOKEN" -H "Accept: application/json" \
     -F "archivos[]=@factura.xml" -F "archivos[]=@mes.zip" \
     {{ $base }}/contribuyentes/{{ $id }}/cfdi</pre>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                    <th class="py-2 pr-3">{{ __('Método') }}</th><th class="py-2 pr-3">{{ __('Ruta') }}</th><th class="py-2 pr-3">{{ __('Qué regresa') }}</th><th class="py-2">{{ __('Parámetros') }}</th>
                </tr></thead>
                <tbody>
                @foreach($endpoints as [$metodo, $ruta, $que, $params])
                    <tr class="border-b border-gray-50 align-top">
                        <td class="py-2 pr-3 font-mono text-xs {{ $metodo === 'POST' ? 'text-amber-700' : 'text-emerald-700' }}">{{ $metodo }}</td>
                        <td class="py-2 pr-3 font-mono text-xs text-gray-900 whitespace-nowrap">{{ $ruta }}</td>
                        <td class="py-2 pr-3 text-gray-600">{{ $que }}</td>
                        <td class="py-2 font-mono text-xs text-gray-500">{{ $params }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="text-sm text-gray-600 space-y-1">
            <p><strong>{{ __('Respuestas') }}:</strong> {{ __('los datos van en data; las listas paginadas traen meta (pagina, total, ultima_pagina) y links (siguiente, anterior).') }}</p>
            <p><strong>{{ __('Errores') }}:</strong> {{ __('401 sin token o vencido, 403 sin permiso (token de sólo consulta, perfil sin contabilidad o plan sin despacho), 404 si el cliente no es tuyo, 422 si un parámetro no es válido y 429 si pasas el límite.') }}</p>
            <p>{{ __('Lo que se sube por la API queda en la bitácora del cliente.') }}</p>
        </div>
    </div>
</div>
@endsection
