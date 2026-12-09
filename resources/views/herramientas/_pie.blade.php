<section class="mt-14 rounded-2xl bg-blue-600 text-white p-8 text-center">
    <h2 class="text-2xl font-bold">{{ $ctaTitulo ?? __('Todo esto, automático, en tu propio sistema') }}</h2>
    <p class="mt-2 text-blue-100 max-w-2xl mx-auto">{{ $ctaTexto ?? __('Juancker junta punto de venta, CRM y contabilidad: descarga tus CFDI del SAT, revisa a tus proveedores contra la lista 69-B y arma tus papeles de trabajo de ISR e IVA.') }}</p>
    <div class="mt-5 flex flex-wrap gap-3 justify-center">
        <a href="{{ route('register') }}" class="inline-block bg-white text-blue-700 font-semibold px-5 py-3 rounded-xl hover:bg-blue-50">{{ __('Probar 14 días gratis') }}</a>
        <a href="{{ route('welcome') }}#despacho" class="inline-block border border-white/60 text-white font-semibold px-5 py-3 rounded-xl hover:bg-white/10">{{ __('Para despachos contables') }}</a>
    </div>
</section>
@unless($sinLista ?? false)
<section class="mt-12">
    <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Más herramientas gratis') }}</h2>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        @foreach(\App\Http\Controllers\HerramientasController::lista() as [$ruta, $icono, $titulo, $texto])
            @continue(request()->routeIs($ruta))
            <a href="{{ route($ruta) }}" class="block rounded-xl border border-gray-200 bg-white p-4 hover:border-blue-400">
                <span class="text-xl" aria-hidden="true">{{ $icono }}</span>
                <span class="block font-semibold text-gray-900 mt-1">{{ $titulo }}</span>
                <span class="block text-sm text-gray-500 mt-1">{{ $texto }}</span>
            </a>
        @endforeach
    </div>
</section>
@endunless
