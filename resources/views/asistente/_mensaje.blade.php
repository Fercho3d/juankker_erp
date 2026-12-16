@if ($m->rol === 'user')
    <div class="flex justify-end"><div class="max-w-[80%] rounded-2xl bg-indigo-600 text-white px-4 py-2 text-sm whitespace-pre-wrap">{{ $m->texto }}</div></div>
@else
    <div class="flex"><div class="max-w-[85%] rounded-2xl bg-gray-50 border border-gray-100 px-4 py-2 text-sm text-gray-800 ia-md">
        {!! \Illuminate\Support\Str::markdown($m->texto, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
        @if ($m->herramientas || $m->costo !== null)
            <div class="mt-2 pt-1.5 border-t border-gray-100 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-gray-400">
                @if ($m->herramientas)<span>🔧 {{ implode(', ', $m->herramientas) }}</span>@endif
                @if ($m->costo !== null)
                    <span title="{{ __('Lo que se descontó de tu saldo de IA') }}">💰 ${{ number_format($m->costo, 2) }}</span>
                @endif
                @if ($m->tokens() > 0)
                    <span title="{{ __(':e de entrada, :s de salida, :c leídos de caché (más baratos)', ['e' => number_format($m->tokens_entrada), 's' => number_format($m->tokens_salida), 'c' => number_format($m->tokens_cache)]) }}">
                        🔢 {{ number_format($m->tokens()) }} tokens{{ $m->tokens_cache ? ' · '.number_format($m->tokens_cache).' '.__('en caché') : '' }}
                    </span>
                @endif
                @if ($m->modelo)<span>🤖 {{ \App\Support\Ia\ClienteIa::nombre($m->modelo) }}</span>@endif
            </div>
        @endif
    </div></div>
@endif
