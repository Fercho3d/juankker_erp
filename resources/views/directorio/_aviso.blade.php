<section class="mt-12 rounded-2xl border border-gray-200 bg-white p-6 text-sm text-gray-600">
    <h2 class="font-semibold text-gray-900">{{ __('¿Es tu despacho?') }}</h2>
    <p class="mt-1">{{ __('Los datos vienen del Directorio Estadístico Nacional de Unidades Económicas (DENUE) del INEGI, que es público. Para corregirlos o quitar tu despacho, usa "¿Es tu despacho? Corregir o quitar" en su ficha, o escríbenos a :c. Lo atendemos en máximo 2 días hábiles.', ['c' => config('legal.correo')]) }}</p>
    <p class="mt-2">{{ __('Juancker no recomienda ni avala a ningún despacho de esta lista.') }}</p>
</section>
<section class="mt-8 rounded-2xl bg-slate-900 text-white p-8">
    <h2 class="text-2xl font-bold">{{ __('Software para despachos contables') }}</h2>
    <p class="mt-2 text-slate-300 max-w-2xl">{{ __('La contabilidad de todos tus clientes en un solo lugar: descarga masiva del SAT con la e.firma de cada RFC, pólizas automáticas desde los CFDI, contabilidad electrónica, DIOT y un portal para que tus clientes vean sus números. Con CRM incluido.') }}</p>
    <div class="mt-5 flex flex-wrap gap-3">
        <a href="{{ route('welcome') }}#despacho" class="inline-block bg-white text-slate-900 font-semibold px-5 py-3 rounded-xl hover:bg-slate-100">{{ __('Conocer Juancker para despachos') }}</a>
        <a href="{{ route('pricing') }}#planes-despacho" class="inline-block border border-white/40 font-semibold px-5 py-3 rounded-xl hover:bg-white/10">{{ __('Ver precios') }}</a>
    </div>
</section>
