{{-- Pestañas comunes de Facturación: emitir, facturas del SAT y su descarga. Sólo las que el perfil permite. --}}
@php
    $u = auth()->user();
    $pestañas = collect([
        [__('Emitir facturas'), 'cfdi.index', ['cfdi.*'], 'cfdi'],
        [__('Facturas del SAT'), 'facturas.index', ['facturas.index', 'facturas.show', 'facturas.create', 'facturas.edit'], 'contabilidad'],
        [__('Descarga SAT'), 'sat.index', ['sat.*'], 'contabilidad'],
    ])->filter(fn ($p) => $u?->puede($p[3]));
@endphp
@if($pestañas->count() > 1)
    <nav class="subnav" aria-label="{{ __('Facturación') }}">
        @foreach($pestañas as [$etiqueta, $ruta, $patrones])
            <a href="{{ route($ruta) }}" @class(['subnav-item', 'is-active' => request()->routeIs(...$patrones)]) @if(request()->routeIs(...$patrones)) aria-current="page" @endif>{{ $etiqueta }}</a>
        @endforeach
    </nav>
@endif
