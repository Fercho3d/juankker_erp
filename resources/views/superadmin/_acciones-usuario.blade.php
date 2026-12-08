{{-- Acciones del superadmin sobre un usuario (nunca sobre otro superadmin). --}}
@if($u->isSuperadmin())
    <span class="text-xs text-slate-400">Superadmin</span>
@else
    <div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-1 text-xs font-semibold">
        @if($u->activo)
            <form method="POST" action="{{ route('superadmin.impersonate', $u) }}">@csrf
                <button class="text-brand hover:underline">Entrar como</button>
            </form>
        @endif
        <form method="POST" action="{{ route('superadmin.usuarios.contrasena', $u) }}"
              onsubmit="return confirm(@js('¿Mandar a '.$u->email.' un enlace para cambiar su contraseña?'))">@csrf
            <button class="text-slate-600 hover:underline">Enlace de contraseña</button>
        </form>
        @if($u->tieneDosPasos())
            <form method="POST" action="{{ route('superadmin.usuarios.dos-pasos', $u) }}"
                  onsubmit="return confirm(@js('¿Quitar la verificación en dos pasos de '.$u->name.'? Hazlo sólo si ya confirmaste su identidad por otro medio. También se borra su e.firma guardada y se le avisa por correo.'))">@csrf @method('DELETE')
                <button class="text-slate-600 hover:underline">Quitar dos pasos</button>
            </form>
        @endif
        <form method="POST" action="{{ route('superadmin.usuarios.activo', $u) }}"
              @if($u->activo) onsubmit="return confirm(@js('¿Desactivar a '.$u->name.'? Ya no podrá entrar.'))" @endif>@csrf
            <button class="{{ $u->activo ? 'text-red-600' : 'text-emerald-700' }} hover:underline">{{ $u->activo ? 'Desactivar' : 'Activar' }}</button>
        </form>
        <details class="relative">
            <summary class="cursor-pointer text-slate-600 hover:underline list-none">Editar</summary>
            <form method="POST" action="{{ route('superadmin.usuarios.update', $u) }}"
                  class="absolute right-0 z-10 mt-2 w-72 p-4 bg-white border border-slate-200 rounded-xl shadow-lg space-y-2 font-normal text-left">
                @csrf @method('PUT')
                <label class="block text-xs text-slate-500">Nombre
                    <input name="name" value="{{ $u->name }}" required class="mt-1 w-full px-3 py-1.5 rounded-lg border border-slate-300 text-sm text-slate-800">
                </label>
                <label class="block text-xs text-slate-500">Correo
                    <input type="email" name="email" value="{{ $u->email }}" required class="mt-1 w-full px-3 py-1.5 rounded-lg border border-slate-300 text-sm text-slate-800">
                </label>
                <button class="px-3 py-1.5 rounded-lg bg-navy text-white text-xs font-semibold">Guardar</button>
            </form>
        </details>
    </div>
@endif
