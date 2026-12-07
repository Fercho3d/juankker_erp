{{-- Quién del lado del cliente puede ver esta contabilidad en el portal (sólo lectura). --}}
<div class="grid lg:grid-cols-3 gap-4">
    <section class="lg:col-span-2 bg-white border border-gray-200 rounded-xl p-4">
        <h2 class="font-semibold text-gray-900">{{ __('Portal del cliente') }}</h2>
        <p class="text-xs text-gray-500 mb-3 max-w-2xl">{{ __('Las personas de aquí pueden consultar, sin poder cambiar nada, el estado de resultados, el balance, los impuestos del mes y los CFDI de :c. Entran en :u con un enlace que les llega a su correo; no usan contraseña ni ocupan un usuario del ERP.', ['c' => $c->razon_social, 'u' => route('portal.login')]) }}</p>
        @if($accesosPortal->isEmpty())
            <p class="text-sm text-gray-500 py-4">{{ __('Todavía nadie tiene acceso.') }}</p>
        @else
            <table class="w-full text-sm">
                <thead class="text-xs text-gray-500 uppercase"><tr>
                    <th class="text-left py-2">{{ __('Nombre') }}</th><th class="text-left py-2">{{ __('Correo') }}</th><th class="text-left py-2">{{ __('Última visita') }}</th><th></th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($accesosPortal as $a)
                        <tr>
                            <td class="py-2 text-gray-900">{{ $a->nombre }}</td>
                            <td class="py-2 text-gray-600">{{ $a->email }}</td>
                            <td class="py-2 text-gray-600 whitespace-nowrap">{{ $a->ultimo_acceso_at ? $a->ultimo_acceso_at->timezone('America/Mexico_City')->format('d/m/Y H:i') : __('Nunca') }}</td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <form method="POST" action="{{ route('despacho.portal.store', $c->id) }}" class="inline">@csrf
                                    <input type="hidden" name="nombre" value="{{ $a->nombre }}"><input type="hidden" name="email" value="{{ $a->email }}">
                                    <button class="text-xs text-indigo-600 hover:underline">{{ __('Reenviar invitación') }}</button>
                                </form>
                                <form method="POST" action="{{ route('despacho.portal.destroy', $c->id) }}" class="inline ml-3" onsubmit="return confirm({{ Js::from(__('¿Quitarle el acceso a :n?', ['n' => $a->nombre])) }})">@csrf @method('DELETE')
                                    <input type="hidden" name="acceso" value="{{ $a->id }}">
                                    <button class="text-xs text-red-600 hover:underline">{{ __('Quitar acceso') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <form method="POST" action="{{ route('despacho.portal.store', $c->id) }}" class="bg-white border border-gray-200 rounded-xl p-4 space-y-2 self-start">@csrf
        <h3 class="font-semibold text-gray-900">{{ __('Dar acceso') }}</h3>
        <label class="block text-xs text-gray-600">{{ __('Nombre') }}
            <input type="text" name="nombre" value="{{ old('nombre') }}" required maxlength="120" class="{{ $input }} block w-full mt-0.5">
        </label>
        <label class="block text-xs text-gray-600">{{ __('Correo') }}
            <input type="email" name="email" value="{{ old('email') }}" required maxlength="190" class="{{ $input }} block w-full mt-0.5">
        </label>
        <p class="text-xs text-gray-500">{{ __('Le llega una invitación con un botón para entrar, que vence en 72 horas.') }}</p>
        <button class="{{ $boton }} bg-indigo-600 text-white hover:bg-indigo-700">{{ __('Dar acceso e invitar') }}</button>
    </form>
</div>
