@extends('layouts.app')

@push('styles')
    <script src="https://cdn.tailwindcss.com"></script>
@endpush

@section('content')
<div class="max-w-6xl mx-auto px-6 py-8">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('WhatsApp con IA') }}</h1>
        <p class="text-sm text-gray-500 mt-1 max-w-3xl">
            {{ __('Un asistente que contesta a tus clientes por WhatsApp con la información de tu negocio y, si tienes productos en el ERP, con sus precios y existencias. Cuando hace falta una persona, deja al cliente en el CRM y te avisa por correo.') }}
        </p>
    </div>

    @if (session('status'))
        <div class="px-4 py-3 mb-5 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="px-4 py-3 mb-5 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-xl">{{ $errors->first() }}</div>
    @endif

    <div class="grid lg:grid-cols-2 gap-6 items-start">

        {{-- Configuración --}}
        <form method="POST" action="{{ route('crm.whatsapp.update') }}" class="bg-white rounded-xl border border-gray-200 p-5 space-y-4">
            @csrf
            @method('PUT')
            <fieldset @disabled(! $puedeEditar) class="space-y-4 border-0 p-0 m-0">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Nombre del negocio') }}</label>
                    <input name="nombre_negocio" value="{{ old('nombre_negocio', $cuenta->nombre_negocio) }}" required maxlength="120"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Lo que el asistente sabe del negocio') }}</label>
                    <textarea name="info_negocio" rows="12" maxlength="20000" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono"
                              placeholder="{{ __("Giro, dirección y horarios\nProductos o servicios con precios\nFormas de pago y envíos\nPolíticas: cambios, garantías, apartados\nPreguntas frecuentes") }}">{{ old('info_negocio', $cuenta->info_negocio) }}</textarea>
                    <p class="text-xs text-gray-500 mt-1">{{ __('Sólo contesta con esto y con tu catálogo del ERP; lo que no esté aquí se lo pasa a una persona.') }}</p>
                </div>

                <details class="rounded-lg border border-gray-200 px-4 py-3" @if (! $cuenta->phone_number_id) open @endif>
                    <summary class="text-sm font-semibold text-gray-700 cursor-pointer">{{ __('Conexión con WhatsApp (Meta)') }}</summary>
                    <ol class="text-xs text-gray-600 mt-3 mb-4 pl-4 space-y-1">
                        <li>{{ __('En developers.facebook.com crea una app de tipo Negocio y agrégale el producto WhatsApp.') }}</li>
                        <li>{{ __('En Configuración del webhook pega esta URL y este token de verificación, y suscríbete al campo "messages":') }}
                            <div class="mt-1 font-mono text-gray-800 break-all select-all">{{ route('api.whatsapp.webhook') }}</div>
                            <div class="mt-1 font-mono text-gray-800 break-all select-all">{{ $cuenta->verify_token }}</div>
                        </li>
                        <li>{{ __('Copia aquí el identificador del número, un token de acceso y la clave secreta de la app (Configuración de la app → Básica).') }}</li>
                    </ol>
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">{{ __('Identificador del número de teléfono') }}</label>
                            <input name="phone_number_id" value="{{ old('phone_number_id', $cuenta->phone_number_id) }}" inputmode="numeric" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">{{ __('Token de acceso') }}</label>
                            <input name="token" type="password" autocomplete="off" placeholder="{{ $cuenta->token ? __('Guardado; escribe otro para cambiarlo') : '' }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">{{ __('Clave secreta de la app') }}</label>
                            <input name="app_secret" type="password" autocomplete="off" placeholder="{{ $cuenta->app_secret ? __('Guardada; escribe otra para cambiarla') : '' }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono">
                        </div>
                    </div>
                </details>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Avisar a') }}</label>
                        <input name="aviso_email" type="email" value="{{ old('aviso_email', $cuenta->aviso_email) }}" placeholder="{{ $cuenta->organization?->owner?->email }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">{{ __('Horas sin contestar al pasar a una persona') }}</label>
                        <input name="pausa_horas" type="number" step="0.5" min="0.5" max="168" value="{{ old('pausa_horas', round($cuenta->pausa_minutos / 60, 1)) }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm font-semibold text-gray-700">
                    <input type="hidden" name="activo" value="0">
                    <input type="checkbox" name="activo" value="1" @checked(old('activo', $cuenta->activo))>
                    {{ __('Contestar los mensajes de WhatsApp') }}
                </label>

                @if ($puedeEditar)
                    <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700 border-0 cursor-pointer">{{ __('Guardar') }}</button>
                @else
                    <p class="text-xs text-gray-500">{{ __('Sólo un administrador puede cambiar la configuración.') }}</p>
                @endif
            </fieldset>
        </form>

        {{-- Simulador --}}
        <section class="bg-white rounded-xl border border-gray-200 overflow-hidden lg:sticky lg:top-6">
            <header class="flex items-center justify-between gap-3 px-4 py-3 bg-emerald-700 text-white">
                <div>
                    <div class="text-sm font-bold">{{ $cuenta->nombre_negocio }}</div>
                    <div class="text-xs opacity-80">{{ __('Prueba: no se manda nada por WhatsApp') }}</div>
                </div>
                <button type="button" id="waReiniciar" class="px-3 py-1 text-xs font-semibold rounded-lg bg-white/15 hover:bg-white/25 text-white border-0 cursor-pointer">{{ __('Reiniciar') }}</button>
            </header>
            <div id="waChat" class="h-[28rem] overflow-y-auto px-4 py-4 space-y-2 bg-gray-50">
                @foreach ($prueba as $m)
                    <div class="flex {{ $m->rol === 'cliente' ? 'justify-end' : 'justify-start' }}">
                        <div data-texto="{{ $m->texto }}" class="wa-burbuja max-w-[80%] px-3 py-2 rounded-xl text-sm whitespace-pre-line {{ $m->rol === 'cliente' ? 'bg-emerald-100 text-gray-900' : 'bg-white border border-gray-200 text-gray-900' }}"></div>
                    </div>
                @endforeach
            </div>
            <form id="waForm" class="flex gap-2 p-3 border-t border-gray-200">
                <input id="waTexto" maxlength="1000" autocomplete="off" required placeholder="{{ __('Escribe como si fueras un cliente…') }}" class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
                <button class="px-4 py-2 bg-emerald-600 text-white text-sm font-semibold rounded-lg hover:bg-emerald-700 border-0 cursor-pointer">{{ __('Enviar') }}</button>
            </form>
        </section>
    </div>
</div>

<script>
(() => {
    const chat = document.getElementById('waChat');
    const form = document.getElementById('waForm');
    const campo = document.getElementById('waTexto');
    const csrf = {{ Js::from(csrf_token()) }};
    const t = {
        persona: {{ Js::from(__('La conversación pasó a una persona. Reinicia para seguir probando.')) }},
        escribiendo: {{ Js::from(__('escribiendo…')) }},
        error: {{ Js::from(__('No se pudo contestar.')) }},
    };

    // Texto escapado, con *negritas* y _cursivas_ como en WhatsApp
    const formato = (texto) => texto.replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c])
        .replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/(^|\s)_([^_\n]+)_/g, '$1<i>$2</i>');

    const burbuja = (texto, rol) => {
        const fila = document.createElement('div');
        fila.className = 'flex ' + (rol === 'cliente' ? 'justify-end' : 'justify-start');
        const b = document.createElement('div');
        b.className = 'max-w-[80%] px-3 py-2 rounded-xl text-sm whitespace-pre-line ' + ({
            cliente: 'bg-emerald-100 text-gray-900',
            asistente: 'bg-white border border-gray-200 text-gray-900',
            aviso: 'bg-amber-50 border border-amber-200 text-amber-800 text-xs',
        })[rol];
        b.innerHTML = formato(texto);
        fila.appendChild(b);
        chat.appendChild(fila);
        chat.scrollTop = chat.scrollHeight;
        return fila;
    };

    document.querySelectorAll('.wa-burbuja').forEach((b) => b.innerHTML = formato(b.dataset.texto));
    chat.scrollTop = chat.scrollHeight;

    const pedir = (metodo, cuerpo) => fetch({{ Js::from(route('crm.whatsapp.probar')) }}, {
        method: metodo,
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
        body: cuerpo ? JSON.stringify(cuerpo) : null,
    }).then((r) => r.json());

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const texto = campo.value.trim();
        if (!texto) return;
        campo.value = '';
        burbuja(texto, 'cliente');
        const espera = burbuja(t.escribiendo, 'aviso');
        try {
            const r = await pedir('POST', {texto});
            espera.remove();
            if (r.respuesta) burbuja(r.respuesta, 'asistente');
            if (r.persona) burbuja(t.persona, 'aviso');
            else if (!r.respuesta) burbuja(r.error || r.message || t.error, 'aviso');
        } catch {
            espera.remove();
            burbuja(t.error, 'aviso');
        }
        campo.focus();
    });

    document.getElementById('waReiniciar').addEventListener('click', async () => {
        await pedir('DELETE');
        chat.innerHTML = '';
        campo.focus();
    });
})();
</script>
@endsection
