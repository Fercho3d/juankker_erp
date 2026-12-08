{{-- Pestañas del área de facturación y contabilidad (las mismas del menú, sin el despacho). Sólo las que el perfil permite. --}}
@php
    $u = auth()->user();
    $pestañas = collect([
        [__('Resumen'), 'finanzas.index', ['finanzas.*'], 'contabilidad'],
        [__('Emitir facturas'), 'cfdi.index', ['cfdi.*'], 'cfdi'],
        [__('Facturas'), 'facturas.index', ['facturas.index', 'facturas.show', 'facturas.create', 'facturas.edit'], 'contabilidad'],
        [__('Descarga SAT'), 'sat.index', ['sat.*'], 'contabilidad'],
        [__('Declaraciones'), 'declaraciones.index', ['declaraciones.*', 'facturas.reporte-*'], 'contabilidad'],
    ])->filter(fn ($p) => $u?->puede($p[3]));
@endphp
@if($pestañas->count() > 1)
    <nav class="subnav" aria-label="{{ __('Facturación y contabilidad') }}">
        @foreach($pestañas as [$etiqueta, $ruta, $patrones])
            <a href="{{ route($ruta) }}" @class(['subnav-item', 'is-active' => request()->routeIs(...$patrones)]) @if(request()->routeIs(...$patrones)) aria-current="page" @endif>{{ $etiqueta }}</a>
        @endforeach
    </nav>
@endif
