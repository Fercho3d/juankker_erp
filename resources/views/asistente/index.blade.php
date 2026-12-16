@extends('layouts.app')
@push('styles')<script src="https://cdn.tailwindcss.com"></script>
<style>
    .ia-md p{margin:.35rem 0}.ia-md ul{list-style:disc;padding-left:1.25rem;margin:.35rem 0}.ia-md ol{list-style:decimal;padding-left:1.25rem}
    .ia-md table{border-collapse:collapse;margin:.5rem 0;font-size:.85rem}.ia-md th,.ia-md td{border:1px solid #e5e7eb;padding:.25rem .5rem;text-align:left}
    .ia-md code{background:#f3f4f6;border-radius:.25rem;padding:0 .25rem}.ia-md h1,.ia-md h2,.ia-md h3{font-weight:600;margin:.5rem 0 .25rem}
</style>@endpush

@section('content')
<div class="max-w-6xl mx-auto px-4 py-6 grid md:grid-cols-[230px_1fr] gap-6">
    <aside class="space-y-3">
        <a href="{{ route('asistente.index') }}" class="block text-center px-3 py-2 rounded-xl bg-indigo-600 text-white text-sm font-medium">{{ __('Nueva conversación') }}</a>
        <a href="{{ route('asistente.saldo') }}" class="block rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm">
            <span class="text-gray-500">{{ __('Saldo de IA') }}</span>
            <span id="ia-saldo" class="block text-lg font-semibold {{ $saldo <= 0 ? 'text-red-600' : 'text-gray-900' }}">${{ number_format($saldo, 2) }}</span>
            <span class="block text-xs text-gray-500 mt-0.5">{{ __('Tu uso este mes') }}: <span id="ia-mes">${{ number_format($mes['costo'], 2) }} · {{ number_format($mes['tokens']) }} tokens</span></span>
        </a>
        <a href="{{ route('tareas.index') }}" class="block rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700">⏱ {{ __('Tareas programadas') }}</a>
        <nav class="space-y-1 text-sm">
            @foreach ($conversaciones as $c)
                <a href="{{ route('asistente.index', $c) }}" class="block truncate px-3 py-1.5 rounded-lg {{ $conversacion?->id === $c->id ? 'bg-indigo-50 text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">{{ $c->titulo ?: __('Conversación') }}</a>
            @endforeach
        </nav>
    </aside>

    <section class="bg-white rounded-2xl border border-gray-200 flex flex-col min-h-[70vh]">
        <header class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h1 class="font-semibold text-gray-900">{{ __('Asistente IA') }}</h1>
                <p id="ia-total" class="text-xs text-gray-500 {{ $total ? '' : 'hidden' }}">@if ($total){{ __('Esta conversación') }}: ${{ number_format($total['costo'], 2) }} · {{ number_format($total['tokens']) }} tokens · {{ trans_choice('{1} 1 respuesta|[2,*] :n respuestas', $total['respuestas'], ['n' => $total['respuestas']]) }}@endif</p>
                <p class="text-xs text-gray-500">{{ trans_choice('{0} Sin acceso a módulos del ERP|{1} Con 1 herramienta del ERP|[2,*] Con :n herramientas del ERP, según tu plan y tu perfil', $herramientas, ['n' => $herramientas]) }}</p>
            </div>
            @if ($conversacion)
                <form method="POST" action="{{ route('asistente.borrar', $conversacion) }}" onsubmit="return confirm({{ Js::from(__('¿Borrar esta conversación?')) }})">
                    @csrf @method('DELETE')
                    <button class="text-xs text-gray-500 hover:text-red-600">{{ __('Borrar') }}</button>
                </form>
            @endif
        </header>

        <div id="ia-mensajes" class="flex-1 overflow-y-auto px-5 py-4 space-y-4">
            @unless ($configurado)
                <div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-3">{{ __('El asistente de IA todavía no está configurado en este servidor.') }}</div>
            @endunless
            @if (! $conversacion)
                <div class="text-center text-gray-500 text-sm py-10 space-y-3" id="ia-vacio">
                    <p class="text-base text-gray-700">{{ __('Pregúntale a tu ERP o pídele que haga algo por ti.') }}</p>
                    <div class="flex flex-wrap justify-center gap-2">
                        @foreach ([__('¿Cuánto vendí esta semana contra la pasada?'), __('¿Qué productos se están agotando?'), __('¿Qué pendientes tengo hoy en el CRM?'), __('Cada lunes a las 8 mándame las ventas de la semana')] as $sugerencia)
                            <button type="button" class="ia-sugerencia px-3 py-1.5 rounded-full border border-gray-200 hover:border-indigo-300 text-gray-700">{{ $sugerencia }}</button>
                        @endforeach
                    </div>
                </div>
            @else
                @foreach ($conversacion->mensajes as $m)
                    @include('asistente._mensaje', ['m' => $m])
                @endforeach
            @endif
        </div>

        <form id="ia-form" class="border-t border-gray-100 p-3 flex gap-2 items-end">
            <textarea id="ia-texto" rows="2" maxlength="8000" required placeholder="{{ __('Escribe tu pregunta… (Enter para enviar)') }}"
                class="flex-1 resize-none px-3 py-2 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-indigo-400" {{ $configurado ? '' : 'disabled' }}></textarea>
            <button id="ia-enviar" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-medium disabled:opacity-50" {{ $configurado ? '' : 'disabled' }}>{{ __('Enviar') }}</button>
        </form>
    </section>
</div>

<script>
(() => {
    const form = document.getElementById('ia-form'), texto = document.getElementById('ia-texto'), lista = document.getElementById('ia-mensajes');
    const boton = document.getElementById('ia-enviar'), saldo = document.getElementById('ia-saldo');
    let conversacion = {{ Js::from($conversacion?->id) }};
    const esc = s => s.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const agregar = html => { lista.insertAdjacentHTML('beforeend', html); lista.scrollTop = lista.scrollHeight; };
    lista.scrollTop = lista.scrollHeight;
    document.querySelectorAll('.ia-sugerencia').forEach(b => b.addEventListener('click', () => { texto.value = b.textContent.trim(); texto.focus(); }));
    texto.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });

    form.addEventListener('submit', async e => {
        e.preventDefault();
        const t = texto.value.trim();
        if (!t) return;
        document.getElementById('ia-vacio')?.remove();
        agregar(`<div class="flex justify-end"><div class="max-w-[80%] rounded-2xl bg-indigo-600 text-white px-4 py-2 text-sm whitespace-pre-wrap">${esc(t)}</div></div>`);
        agregar(`<div id="ia-pensando" class="text-sm text-gray-400 animate-pulse">{{ __('Pensando…') }}</div>`);
        texto.value = ''; boton.disabled = true;
        try {
            const r = await fetch({{ Js::from(route('asistente.mensaje')) }}, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': {{ Js::from(csrf_token()) }}},
                body: JSON.stringify({texto: t, conversacion_id: conversacion}),
            });
            const d = await r.json();
            document.getElementById('ia-pensando')?.remove();
            if (!r.ok) { agregar(`<div class="text-sm text-red-600">${esc(d.message || {{ Js::from(__('No se pudo enviar.')) }})}</div>`); return; }
            if (!conversacion) { conversacion = d.conversacion_id; history.replaceState(null, '', d.url); }
            agregar(d.burbuja);
            const pesos = n => '$' + Number(n).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const num = n => Number(n).toLocaleString('es-MX');
            saldo.textContent = pesos(d.saldo);
            document.getElementById('ia-mes').textContent = `${pesos(d.mes.costo)} · ${num(d.mes.tokens)} tokens`;
            const total = document.getElementById('ia-total');
            total.textContent = `{{ __('Esta conversación') }}: ${pesos(d.total.costo)} · ${num(d.total.tokens)} tokens · ${d.total.respuestas} ${d.total.respuestas === 1 ? {{ Js::from(__('respuesta')) }} : {{ Js::from(__('respuestas')) }}}`;
            total.classList.remove('hidden');
        } catch (err) {
            document.getElementById('ia-pensando')?.remove();
            agregar(`<div class="text-sm text-red-600">{{ __('Se perdió la conexión. Intenta de nuevo.') }}</div>`);
        } finally { boton.disabled = false; texto.focus(); }
    });
})();
</script>
@endsection
