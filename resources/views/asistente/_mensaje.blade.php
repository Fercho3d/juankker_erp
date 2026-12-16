@if ($m->rol === 'user')
    <div class="flex justify-end"><div class="max-w-[80%] rounded-2xl bg-indigo-600 text-white px-4 py-2 text-sm whitespace-pre-wrap">{{ $m->texto }}</div></div>
@else
    <div class="flex"><div class="max-w-[85%] rounded-2xl bg-gray-50 border border-gray-100 px-4 py-2 text-sm text-gray-800 ia-md">
        {!! \Illuminate\Support\Str::markdown($m->texto, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
        @if ($m->herramientas)<div class="mt-1 text-xs text-gray-400">🔧 {{ implode(', ', $m->herramientas) }}</div>@endif
    </div></div>
@endif
