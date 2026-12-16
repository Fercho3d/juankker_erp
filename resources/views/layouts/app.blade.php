@php
    $tema = \App\Support\Theme::current();
    $temaResuelto = \App\Support\Theme::resolved();

    // Menú lateral por secciones: [etiqueta, ruta, activo, ícono, es Pro, módulo].
    // Sólo se ve lo que el perfil del usuario permite; una sección vacía no sale.
    $nav = [];
    if (auth()->check()) {
        $u = auth()->user();
        $secciones = [
            '' => [
                [__('Inicio'), 'dashboard', ['dashboard'], 'casa', false, null],
                [__('Asistente IA'), 'asistente.index', ['asistente.*'], 'ia', false, null],
                [__('Tareas programadas'), 'tareas.index', ['tareas.*'], 'agenda', false, null],
            ],
            __('Ventas') => [
                [__('Pendientes'), 'crm.pendientes', ['crm.pendientes'], 'agenda', true, 'crm'],
                [__('Correos'), 'crm.correos', ['crm.correos'], 'correo', true, 'crm'],
                ...(config('services.whatsapp.activo') ? [[__('WhatsApp con IA'), 'crm.whatsapp', ['crm.whatsapp'], 'campana', true, 'crm']] : []),
                [__('Embudo'), 'crm.tablero', ['crm.tablero', 'crm.leads.*', 'crm.papelera'], 'embudo', true, 'crm'],
                [__('Punto de venta'), 'pos.index', ['pos.*'], 'pos', true, 'pos'],
                [__('Ventas'), 'sales.index', ['sales.*'], 'recibo', true, 'ventas'],
            ],
            __('Catálogo') => [
                [__('Productos'), 'productos.index', ['productos.*'], 'paquete', false, 'productos'],
                [__('Inventario'), 'inventario.index', ['inventario.*'], 'almacen', true, 'inventario'],
                [__('Categorías'), 'categorias.index', ['categorias.*'], 'etiqueta', false, 'productos'],
                [__('Marcas'), 'marcas.index', ['marcas.*'], 'marca', false, 'productos'],
                [__('Atributos'), 'atributos-producto.index', ['atributos-producto.*'], 'atributos', false, 'productos'],
            ],
            __('Contactos') => [
                [__('Clientes'), 'clientes.index', ['clientes.*'], 'usuarios', false, 'clientes'],
                [__('Proveedores'), 'proveedores.index', ['proveedores.*'], 'camion', false, 'proveedores'],
            ],
            // Facturas y contabilidad son una sola área (mismas pestañas en `partials.tabs-facturacion`):
            // lo que se emite aquí y lo que baja del SAT alimenta el resumen y las declaraciones.
            __('Facturación y contabilidad') => [
                [__('Resumen'), 'finanzas.index', ['finanzas.*'], 'grafica', false, 'contabilidad'],
                [__('Emitir facturas'), 'cfdi.index', ['cfdi.*'], 'factura', true, 'cfdi'],
                [__('Facturas'), 'facturas.index', ['facturas.index', 'facturas.show', 'facturas.create', 'facturas.edit'], 'carpeta', false, 'contabilidad'],
                [__('Descarga SAT'), 'sat.index', ['sat.*'], 'descarga', ($u->isSuperadmin() || $u->organization?->allowsModule('finanzas')) ? false : 'plan', 'contabilidad'],
                [__('Declaraciones'), 'declaraciones.index', ['declaraciones.*', 'facturas.reporte-*'], 'calculadora', false, 'contabilidad'],
                [__('Despacho contable'), 'despacho.index', ['despacho.*'], 'libro', ($u->isSuperadmin() || $u->organization?->allowsModule('despacho')) ? false : 'plan', 'contabilidad'],
            ],
            __('Cuenta') => [
                [__('Equipo'), 'team.index', ['team.*'], 'equipo', false, 'equipo'],
                [__('Mi plan'), 'subscription.index', ['subscription.*'], 'tarjeta', false, 'plan'],
                [__('Mi contador'), 'mi-contador.index', ['mi-contador.*'], 'libro', false, 'plan'],
                [__('Conectar con Claude'), 'claude.conectar', ['claude.*'], 'ia', false, null],
                [__('Mi perfil'), 'profile.edit', ['profile.*'], 'usuario', false, null],
            ],
        ];
        // El superadmin sólo usa aquí su propia cuenta; lo demás está en su panel
        if ($u->isSuperadmin()) {
            $secciones = [__('Cuenta') => [
                [__('Panel de superadmin'), 'superadmin.dashboard', ['superadmin.*'], 'escudo', false, null],
                [__('Mi perfil'), 'profile.edit', ['profile.*'], 'usuario', false, null],
            ]];
        }
        foreach ($secciones as $seccion => $items) {
            $visibles = [];
            foreach ($items as [$etiqueta, $ruta, $patrones, $icono, $esPro, $modulo]) {
                if ($modulo === null || $u->puede($modulo)) {
                    $visibles[] = [$etiqueta, route($ruta), request()->routeIs(...$patrones), $icono, $esPro];
                }
            }
            if ($visibles) {
                $nav[$seccion] = $visibles;
            }
        }
    }

    $conCrm = auth()->check() && collect($nav)->flatten(1)->contains(fn ($item) => $item[1] === route('crm.pendientes'))
        && (auth()->user()->isSuperadmin() || (auth()->user()->organization?->esPremium() && auth()->user()->organization->allowsModule('crm')));
    $activo = collect($nav)->flatten(1)->first(fn ($item) => $item[2]);
    $titulo = $activo[0] ?? null;
    $version = fn (string $archivo) => asset($archivo).'?v='.@filemtime(public_path($archivo));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ $temaResuelto === \App\Support\Theme::Dark ? 'dark' : '' }}"
      data-theme="{{ $tema->value }}" style="color-scheme: {{ $temaResuelto->value }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php $tituloSeo = trim($__env->yieldContent('seo_titulo')); @endphp
    {{-- Las secciones en línea ya vienen escapadas por Blade --}}
    <title>@if($tituloSeo){!! $tituloSeo !!}@else{{ ($titulo ? $titulo.' · ' : '').config('app.name', 'Juancker ERP') }}@endif</title>
    @hasSection('seo_descripcion')<meta name="description" content="@yield('seo_descripcion')">@endif
    @auth<meta name="robots" content="noindex, nofollow">@endauth
    @stack('seo')
    @guest @include('partials.analytics') @endguest
    @include('partials.theme-script')
    @include('partials.pwa', ['colorBarra' => $temaResuelto === \App\Support\Theme::Dark ? '#0b0f17' : '#ffffff'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ $version('css/shell.css') }}">
    <link rel="stylesheet" href="{{ $version('css/dark.css') }}" media="screen">{{-- impresiones siempre en claro --}}
    @stack('styles')
</head>

<body class="shell-body {{ auth()->check() ? 'has-sidebar' : 'is-guest' }}"
      data-ruta-tema="{{ route('preferences.theme') }}" data-ruta-idioma="{{ route('preferences.locale') }}">

@auth
    <aside class="shell-sidebar" id="shell-sidebar" aria-label="{{ __('Menú principal') }}">
        <div class="shell-brand">
            <a href="{{ auth()->user()->inicio() }}" class="shell-brand-link">
                <span class="shell-logo" aria-hidden="true">J</span>
                <span class="shell-brand-name">Juancker <span>ERP</span></span>
            </a>
            <button type="button" class="shell-icon-btn shell-only-mobile" data-shell-close aria-label="{{ __('Cerrar menú') }}">
                @include('partials.nav-icon', ['icon' => 'cerrar'])
            </button>
        </div>

        <nav class="shell-nav">
            @foreach ($nav as $seccion => $items)
                <div class="shell-nav-section">
                    @if ($seccion !== '')<p class="shell-nav-label">{{ $seccion }}</p>@endif
                    @foreach ($items as [$etiqueta, $href, $esActivo, $icono, $esPro])
                        <a href="{{ $href }}" class="shell-link {{ $esActivo ? 'is-active' : '' }}"
                           @if ($esActivo) aria-current="page" @endif aria-label="{{ $etiqueta }}">
                            @include('partials.nav-icon', ['icon' => $icono])
                            <span class="shell-link-text">{{ $etiqueta }}</span>
                            @if ($esPro) @include('partials.pro-badge', ['porPlan' => $esPro === 'plan']) @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
    </aside>

    <div class="shell-tip" role="tooltip" hidden></div>
    <div class="shell-backdrop" data-shell-close></div>

    <div class="shell-main">
        <header class="shell-header">
            <button type="button" class="shell-icon-btn shell-only-mobile" data-shell-open aria-label="{{ __('Abrir menú') }}"
                    aria-controls="shell-sidebar" aria-expanded="false">
                @include('partials.nav-icon', ['icon' => 'menu'])
            </button>
            {{-- Contraer/expandir el menú a sólo íconos (escritorio); se recuerda. --}}
            <button type="button" class="shell-icon-btn shell-collapse-btn shell-only-desktop" data-shell-collapse
                    aria-controls="shell-sidebar" title="{{ __('Contraer menú') }}" aria-label="{{ __('Contraer menú') }}"
                    data-titulo-contraer="{{ __('Contraer menú') }}" data-titulo-expandir="{{ __('Expandir menú') }}">
                @include('partials.nav-icon', ['icon' => 'panel'])
            </button>

            <h1 class="shell-title">{{ $titulo ?? config('app.name') }}</h1>

            @if ($conCrm)
                <a href="{{ route('crm.respuestas') }}" class="shell-icon-btn shell-bell" aria-label="{{ __('Respuestas de prospectos') }}"
                   data-respuestas="{{ route('crm.respuestas.nuevas') }}" data-respuestas-titulo="{{ __('Te contestaron un correo') }}">
                    @include('partials.nav-icon', ['icon' => 'campana'])
                    <span class="shell-bell-count" hidden></span>
                </a>
            @endif

            <div class="shell-toggles">
                @include('partials.locale-toggle')
                @include('partials.theme-toggle')
            </div>

            <div class="shell-user" data-shell-menu>
                <button type="button" class="shell-user-btn" data-shell-menu-btn aria-haspopup="true" aria-expanded="false">
                    <span class="shell-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="shell-user-name">
                        <span>{{ auth()->user()->name }}</span>
                        <small>{{ auth()->user()->organization->name ?? __('Sin organización') }}</small>
                    </span>
                    @include('partials.nav-icon', ['icon' => 'abajo', 'class' => 'shell-icon shell-caret'])
                </button>

                <div class="shell-menu" role="menu" hidden>
                    <div class="shell-menu-head">
                        <p>{{ auth()->user()->name }}</p>
                        <small>{{ auth()->user()->email }}</small>
                    </div>
                    <div class="shell-menu-prefs">
                        <div><span>{{ __('Idioma') }}</span> @include('partials.locale-toggle')</div>
                        <div><span>{{ __('Tema') }}</span> @include('partials.theme-toggle')</div>
                    </div>
                    <a href="{{ route('profile.edit') }}" class="shell-menu-item" role="menuitem">
                        @include('partials.nav-icon', ['icon' => 'usuario']) {{ __('Mi perfil') }}
                    </a>
                    @if (! auth()->user()->isSuperadmin() && auth()->user()->puede('equipo'))
                        <a href="{{ route('team.index') }}" class="shell-menu-item" role="menuitem">
                            @include('partials.nav-icon', ['icon' => 'equipo']) {{ __('Equipo') }}
                        </a>
                    @endif
                    @if (! auth()->user()->isSuperadmin() && auth()->user()->puede('plan'))
                        <a href="{{ route('subscription.index') }}" class="shell-menu-item" role="menuitem">
                            @include('partials.nav-icon', ['icon' => 'tarjeta']) {{ __('Mi plan') }}
                        </a>
                    @endif
                    <button type="button" class="shell-menu-item" role="menuitem" data-instalar hidden>
                        @include('partials.nav-icon', ['icon' => 'descarga']) {{ __('Instalar la app') }}
                    </button>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="shell-menu-item is-danger" role="menuitem">
                            @include('partials.nav-icon', ['icon' => 'salir']) {{ __('Cerrar sesión') }}
                        </button>
                    </form>
                </div>
            </div>
        </header>

        @include('partials.trial-banner')
        @include('partials.viendo-como')

        <main class="shell-content">
            @yield('content')
        </main>
    </div>
@else
    <header class="shell-guestbar">
        <a href="{{ url('/') }}" class="shell-brand-link">
            <span class="shell-logo" aria-hidden="true">J</span>
            <span class="shell-brand-name">Juancker <span>ERP</span></span>
        </a>
        <div class="shell-guestbar-end">
            <div class="shell-toggles is-guest">
                @include('partials.locale-toggle')
                @include('partials.theme-toggle')
            </div>
            <button type="button" class="shell-guest-link" data-instalar hidden>{{ __('Instalar la app') }}</button>
            <a href="{{ route('herramientas.index') }}" class="shell-guest-link">{{ __('Herramientas') }}</a>
            <a href="{{ route('pricing') }}" class="shell-guest-link">{{ __('Planes') }}</a>
            <a href="{{ route('login') }}" class="shell-guest-link">{{ __('Iniciar sesión') }}</a>
            <a href="{{ route('register') }}" class="shell-guest-cta">{{ __('Prueba gratis') }}</a>
        </div>
    </header>

    <main class="shell-content">
        @yield('content')
    </main>
@endauth

<script src="{{ $version('js/shell.js') }}" defer></script>
@stack('scripts')
</body>
</html>
