<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titulo', __('Portal de tu contabilidad')) · Juancker</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen">
    <header class="bg-white border-b border-gray-200 print:hidden">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-3">
            <span class="font-semibold text-gray-900">{{ __('Portal de tu contabilidad') }}</span>
            @if(session(\App\Support\PortalCliente::SESION))
                <form method="POST" action="{{ route('portal.salir') }}" class="flex items-center gap-3">@csrf
                    <span class="hidden sm:inline text-sm text-gray-500">{{ session(\App\Support\PortalCliente::SESION) }}</span>
                    <button class="text-sm text-indigo-600 hover:underline">{{ __('Salir') }}</button>
                </form>
            @endif
        </div>
    </header>
    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-6">
        @if(session('status'))
            <div class="mb-4 px-4 py-3 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 px-4 py-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl">{{ implode(' ', $errors->all()) }}</div>
        @endif
        @yield('contenido')
    </main>
</body>
</html>
