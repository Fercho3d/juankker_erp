@php
    $tema = \App\Support\Theme::current();
    $oscuro = \App\Support\Theme::resolved() === \App\Support\Theme::Dark;
@endphp
<!DOCTYPE html>
<html lang="es" class="{{ $oscuro ? 'dark' : '' }}" data-theme="{{ $tema->value }}" style="color-scheme: {{ $oscuro ? 'dark' : 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-script')
    @include('partials.pwa', ['colorBarra' => $oscuro ? '#0f172a' : '#1e3a8a'])
    <title>@yield('title', 'Panel') · Superadmin · Juancker ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config={theme:{extend:{colors:{brand:'#2563eb',navy:'#1e3a8a'}}}}</script>
    {{-- El mismo modo oscuro del ERP (reasigna la paleta de Tailwind) más lo propio del panel --}}
    <link rel="stylesheet" href="{{ asset('css/dark.css') }}?v={{ @filemtime(public_path('css/dark.css')) }}" media="screen">
    <style>
        html.dark .text-navy { color: #c7d2fe; }
        html.dark .text-brand { color: #93b4fd; }
        html.dark header.bg-navy { background: #0f172a; border-bottom: 1px solid #1f2837; }
        html.dark main .bg-navy { background: #3b5bdb; }
        html.dark .bg-blue-50.text-navy { background: #1e2a4a; }
        html.dark input:not([type=checkbox]):not([type=radio]), html.dark select, html.dark textarea {
            background: #0f1520; color: #e7eaf0; border-color: #334155;
        }
        .sa-tema button[aria-checked=true] { background: rgba(255, 255, 255, .18); color: #fff; }
    </style>
</head>
<body class="bg-slate-100 text-slate-800">
    @php
        // [ruta, patrones para marcarla activa, texto, pendientes]
        $menu = [
            'General' => [
                ['superadmin.dashboard', ['superadmin.dashboard'], 'Inicio', 0],
            ],
            'Cuentas' => [
                ['superadmin.index', ['superadmin.index', 'superadmin.show', 'superadmin.timbrado'], 'Empresas', 0],
                ['superadmin.usuarios', ['superadmin.usuarios*'], 'Usuarios', 0],
                ['superadmin.planes', ['superadmin.planes*'], 'Planes', 0],
            ],
            'Altas' => [
                ['superadmin.beta', ['superadmin.beta*'], 'Solicitudes beta', \App\Models\BetaRequest::where('status', 'pendiente')->count()],
                ['superadmin.invitations', ['superadmin.invitations*'], 'Invitaciones', 0],
                ['superadmin.timbrado.solicitudes', ['superadmin.timbrado.solicitudes'], 'Solicitudes de facturación', \App\Models\PacSolicitud::pendientes()->count()],
                ['superadmin.contpaqi', ['superadmin.contpaqi*'], 'Migraciones de CONTPAQi', \App\Models\MigracionContpaqi::whereIn('estado', ['recibida', 'en_proceso'])->count()],
                ['superadmin.directorio', ['superadmin.directorio*'], 'Bajas del directorio', \App\Models\DirectorioSolicitud::pendientes()->count()],
                ['superadmin.cotizaciones', ['superadmin.cotizaciones*'], 'Cotizaciones', \App\Models\SolicitudCotizacion::whereNull('atendida_at')->count()],
            ],
            'Datos' => [
                ['superadmin.uso', ['superadmin.uso'], 'Estadísticas de uso', 0],
                ['superadmin.ia', ['superadmin.ia'], 'IA: consumo y ganancia', 0],
            ],
        ];
    @endphp

    <header class="bg-navy text-white sticky top-0 z-30">
        <div class="px-4 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <button type="button" id="sa-toggle" aria-label="Mostrar u ocultar el menú" aria-controls="sa-menu"
                        class="lg:hidden p-2 -ml-2 rounded-lg text-slate-300 hover:text-white hover:bg-white/10">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <span class="w-7 h-7 rounded-lg bg-brand inline-block"></span>
                <span class="font-bold text-lg">Juancker</span>
                <span class="hidden sm:inline text-xs font-semibold text-blue-200 tracking-widest uppercase">Superadmin</span>
            </div>
            <div class="flex items-center gap-4 text-xs">
                <div class="sa-tema flex items-center rounded-lg bg-white/10 p-0.5" role="radiogroup" aria-label="Tema">
                    @foreach(\App\Support\Theme::cases() as $opcion)
                        <button type="button" role="radio" data-tema="{{ $opcion->value }}" aria-checked="{{ $tema === $opcion ? 'true' : 'false' }}"
                                title="{{ $opcion->label() }}" class="p-1.5 rounded-md text-slate-300 hover:text-white">
                            @include('partials.nav-icon', ['icon' => ['light' => 'sol', 'dark' => 'luna', 'system' => 'monitor'][$opcion->value], 'class' => 'w-4 h-4'])
                        </button>
                    @endforeach
                </div>
                <span class="hidden md:inline text-slate-300">{{ auth()->user()->email }}</span>
                <button type="button" data-instalar hidden class="text-blue-200 hover:text-white">Instalar la app</button>
                <a href="{{ route('profile.edit') }}" class="text-blue-200 hover:text-white">Mi cuenta</a>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="text-slate-300 hover:text-white">Cerrar sesión</button>
                </form>
            </div>
        </div>
    </header>

    <div class="lg:flex">
        <aside id="sa-menu" class="hidden lg:block lg:sticky lg:top-[56px] lg:h-[calc(100vh-56px)] w-full lg:w-60 shrink-0 bg-white border-r border-slate-200 overflow-y-auto">
            <nav class="p-3 space-y-5">
                @foreach($menu as $grupo => $items)
                    <div>
                        <p class="px-3 mb-1 text-[11px] font-semibold text-slate-400 uppercase tracking-wider">{{ $grupo }}</p>
                        @foreach($items as [$ruta, $patrones, $texto, $pendientes])
                            <a href="{{ route($ruta) }}"
                               class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs(...$patrones) ? 'bg-blue-50 text-navy' : 'text-slate-600 hover:bg-slate-100' }}">
                                <span>{{ $texto }}</span>
                                @if($pendientes > 0)
                                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">{{ $pendientes }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>
        </aside>

        <main class="flex-1 min-w-0">
            <div class="px-4 sm:px-8 py-6 max-w-7xl">
                <h1 class="text-xl font-bold text-navy mb-6">@yield('title', 'Panel')</h1>
                @if(session('status'))
                    <div class="mb-6 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="mb-6 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ $errors->first() }}</div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>
    <script>
        document.getElementById('sa-toggle').addEventListener('click', () => document.getElementById('sa-menu').classList.toggle('hidden'));

        // Tema: se aplica al momento y se guarda en el perfil (el mismo del resto del ERP)
        const sistemaOscuro = matchMedia('(prefers-color-scheme: dark)');
        const aplicarTema = (tema) => {
            const oscuro = tema === 'dark' || (tema === 'system' && sistemaOscuro.matches);
            const raiz = document.documentElement;
            raiz.dataset.theme = tema;
            raiz.classList.toggle('dark', oscuro);
            raiz.style.colorScheme = oscuro ? 'dark' : 'light';
            document.cookie = 'app_theme_resolved=' + (oscuro ? 'dark' : 'light') + ';path=/;max-age=31536000;SameSite=Lax';
            document.querySelectorAll('[data-tema]').forEach(b => b.setAttribute('aria-checked', b.dataset.tema === tema));
        };
        document.querySelectorAll('[data-tema]').forEach(b => b.addEventListener('click', () => {
            aplicarTema(b.dataset.tema);
            fetch(@js(route('preferences.theme')), {
                method: 'PUT',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                body: JSON.stringify({theme: b.dataset.tema}),
            }).catch(() => {});
        }));
        sistemaOscuro.addEventListener('change', () => document.documentElement.dataset.theme === 'system' && aplicarTema('system'));
    </script>
    @stack('scripts')
</body>
</html>
