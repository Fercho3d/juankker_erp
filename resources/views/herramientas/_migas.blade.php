<nav class="text-sm text-gray-500 mb-6" aria-label="{{ __('Ruta') }}">
    <a href="{{ route('welcome') }}" class="hover:text-blue-600">Juancker</a> ›
    <a href="{{ route('herramientas.index') }}" class="hover:text-blue-600">{{ __('Herramientas gratis') }}</a>
    @isset($actual) › <span class="text-gray-700">{{ $actual }}</span>@endisset
</nav>
