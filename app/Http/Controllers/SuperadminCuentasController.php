<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\SatCredencial;
use App\Models\User;
use App\Support\AvisoSeguridad;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;

/**
 * Superadmin: administración de las cuentas de todas las empresas (datos,
 * acceso, titular, prueba y usuarios). Nunca toca a otro superadmin y cada
 * acción queda en la actividad de la empresa afectada.
 */
class SuperadminCuentasController extends Controller
{
    /* ==================== USUARIOS ==================== */

    public function usuarios(Request $request)
    {
        $usuarios = User::query()->with('organization:id,name,owner_id', 'role:id,nombre')
            ->when($request->q, fn ($q, $t) => $q->where(fn ($q) => $q->where('name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%")))
            ->when($request->estado === 'activos', fn ($q) => $q->where('activo', true))
            ->when($request->estado === 'inactivos', fn ($q) => $q->where('activo', false))
            ->orderByDesc('last_login_at')->orderBy('name')
            ->paginate(30)->withQueryString();

        return view('superadmin.usuarios', compact('usuarios'));
    }

    public function actualizarUsuario(Request $request, User $user)
    {
        $this->noSuperadmin($user);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);
        // Se le avisa al correo de antes: así nadie se queda con una cuenta sin que su dueño lo sepa
        if (strcasecmp($data['email'], $user->email) !== 0) {
            AvisoSeguridad::enviar($user, __('Soporte cambió el correo de tu cuenta a :correo', ['correo' => $data['email']]));
        }
        $user->update($data);
        $this->bitacora('superadmin_usuario_editado', $user);

        return back()->with('status', __('Usuario actualizado.'));
    }

    public function alternarUsuario(User $user)
    {
        $this->noSuperadmin($user);
        $user->update(['activo' => ! $user->activo]);
        $this->bitacora($user->activo ? 'superadmin_usuario_activado' : 'superadmin_usuario_desactivado', $user);

        return back()->with('status', $user->activo
            ? __(':nombre ya puede entrar.', ['nombre' => $user->name])
            : __(':nombre ya no puede entrar.', ['nombre' => $user->name]));
    }

    public function enviarContrasena(User $user)
    {
        $this->noSuperadmin($user);
        $estado = rescue(fn () => Password::sendResetLink(['email' => $user->email]), 'error');
        $this->bitacora('superadmin_enlace_contrasena', $user);

        return $estado === Password::RESET_LINK_SENT
            ? back()->with('status', __('Le mandamos a :email el enlace para cambiar su contraseña.', ['email' => $user->email]))
            : back()->withErrors(['usuario' => __('No se pudo mandar el enlace; intenta en unos minutos.')]);
    }

    public function quitarDosPasos(User $user)
    {
        $this->noSuperadmin($user);
        // Igual que `dos-pasos:quitar`: su e.firma guardada se va con los dos pasos
        $conEfirma = SatCredencial::where('user_id', $user->id)->exists();
        SatCredencial::where('user_id', $user->id)->delete();
        $user->forceFill(['dos_pasos_at' => null, 'dos_pasos_secreto' => null, 'dos_pasos_paso' => null])->save();
        $this->bitacora('superadmin_dos_pasos_quitado', $user);
        AvisoSeguridad::enviar($user, $conEfirma
            ? __('Soporte quitó la verificación en dos pasos de tu cuenta y borró tu e.firma guardada')
            : __('Soporte quitó la verificación en dos pasos de tu cuenta'));

        return back()->with('status', __('Se quitó la verificación en dos pasos de :nombre.', ['nombre' => $user->name]));
    }

    /* ==================== EMPRESAS ==================== */

    public function actualizarEmpresa(Request $request, Organization $organization)
    {
        $data = $request->validate(['name' => 'required|string|max:255']);
        $organization->update($data + ['is_active' => $request->boolean('is_active')]);
        $this->bitacora('superadmin_empresa_editada', $organization, $organization);

        return back()->with('status', __('Empresa actualizada.'));
    }

    public function transferirTitular(Request $request, Organization $organization)
    {
        $request->validate(['owner_id' => 'required|integer']);
        $nuevo = $organization->users()->where('is_superadmin', false)->where('activo', true)->find($request->owner_id);
        if (! $nuevo) {
            return back()->withErrors(['owner_id' => __('Elige un usuario activo de esta empresa.')]);
        }
        $organization->update(['owner_id' => $nuevo->id]);
        $this->bitacora('superadmin_titular_cambiado', $nuevo);

        return back()->with('status', __(':nombre es ahora el titular de la cuenta.', ['nombre' => $nuevo->name]));
    }

    /* ==================== APOYO ==================== */

    private function noSuperadmin(User $user): void
    {
        abort_if($user->isSuperadmin(), 403);
    }

    /** Lo deja en la actividad de la empresa afectada (no en la del superadmin). */
    private function bitacora(string $accion, Model $sujeto, ?Organization $org = null): void
    {
        AuditLog::create([
            'organization_id' => $org?->id ?? $sujeto->organization_id,
            'user_id' => Auth::id(),
            'action' => $accion,
            'subject_type' => $sujeto->getMorphClass(),
            'subject_id' => $sujeto->getKey(),
            'ip' => request()->ip(),
        ]);
    }
}
