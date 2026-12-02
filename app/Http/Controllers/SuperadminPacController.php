<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Mail\FacturacionActivadaMail;
use App\Models\PacCuenta;
use App\Models\PacSolicitud;
use App\Support\Pac\CatalogosSat;
use App\Support\Pac\Pac;
use App\Support\Pac\PacError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpCfdi\Credentials\Credential;
use Throwable;

/**
 * Superadmin: alta del timbrado de una empresa (cuando su RFC ya está dado de
 * alta con el PAC): credenciales, CSD, paquete de timbres y el switch que lo
 * habilita. Las llaves no se vuelven a mostrar; vacío deja la que estaba.
 */
class SuperadminPacController extends Controller
{
    /** Solicitudes de activación pendientes de todas las empresas. */
    public function solicitudes()
    {
        return view('superadmin.timbrado-solicitudes', [
            'solicitudes' => PacSolicitud::pendientes()->with('organization')->oldest()->get(),
        ]);
    }

    public function edit(Organization $organization)
    {
        $solicitud = PacSolicitud::where('organization_id', $organization->id)->latest('id')->first();

        return view('superadmin.timbrado', [
            'organization' => $organization,
            // Cuenta nueva: arranca con el RFC y la razón social que mandó la empresa.
            'cuenta' => $organization->pacCuenta ?? new PacCuenta(['proveedor' => 'dinvbox', 'ambiente' => 'pruebas', 'modo' => 'txt', 'serie' => 'A',
                'folio_siguiente' => 1, 'rfc' => $solicitud?->rfc, 'razon_social' => $solicitud?->razon_social]),
            'solicitud' => $solicitud,
            'regimenes' => CatalogosSat::REGIMENES,
        ]);
    }

    public function update(Request $request, Organization $organization)
    {
        $datos = $request->validate([
            'proveedor' => ['required', Rule::in(array_keys(PacCuenta::PROVEEDORES))],
            'ambiente' => ['required', Rule::in(PacCuenta::AMBIENTES)],
            'modo' => ['required', Rule::in(PacCuenta::MODOS)],
            'rfc' => ['required', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u'],
            'razon_social' => 'required|string|max:254',
            'regimen_fiscal' => ['required', Rule::in(array_keys(CatalogosSat::REGIMENES))],
            'codigo_postal' => 'required|digits:5',
            'serie' => 'required|string|max:25',
            'folio_siguiente' => 'required|integer|min:1',
            'usuario' => 'nullable|string|max:255',
            'secreto' => 'nullable|string|max:1000',
            'csd_cer' => 'nullable|file|max:10',
            'csd_key' => 'nullable|file|max:10',
            'csd_password' => 'nullable|string|max:255',
            'timbres_contratados' => 'required|integer|min:0',
            'vigencia_hasta' => 'nullable|date',
        ]);

        $cuenta = $organization->pacCuenta ?? new PacCuenta(['organization_id' => $organization->id, 'alta_at' => now()]);
        $cuenta->fill(collect($datos)->except(['usuario', 'secreto', 'csd_cer', 'csd_key', 'csd_password'])->all() + ['activo' => $request->boolean('activo')]);
        foreach (['usuario', 'secreto'] as $llave) {
            if (filled($datos[$llave] ?? null)) {
                $cuenta->{$llave} = $datos[$llave];
            }
        }
        if ($request->hasFile('csd_cer') || $request->hasFile('csd_key')) {
            $this->guardarCsd($request, $cuenta);
        }
        // Un paquete nuevo (más timbres) vuelve a armar las alertas de consumo.
        if ($cuenta->isDirty('timbres_contratados') && $cuenta->porcentajeUsado() < 80) {
            $cuenta->forceFill(['alerta_80_at' => null, 'alerta_95_at' => null]);
        }
        $seActiva = $cuenta->activo && ($cuenta->isDirty('activo') || ! $cuenta->exists);
        $cuenta->save();
        if ($seActiva) {
            $this->atenderSolicitudes($cuenta);
        }

        return back()->with('status', $cuenta->activo ? __('Timbrado guardado y habilitado.') : __('Timbrado guardado; está deshabilitado.'));
    }

    /** Al habilitar el timbrado: cierra las solicitudes y le avisa a quien la pidió. */
    private function atenderSolicitudes(PacCuenta $cuenta): void
    {
        PacSolicitud::where('organization_id', $cuenta->organization_id)->pendientes()->get()->each(function (PacSolicitud $s) use ($cuenta) {
            $s->update(['estado' => 'atendida', 'atendida_at' => now()]);
            rescue(fn () => Mail::to($s->correo)->send(new FacturacionActivadaMail($cuenta, $s->encargado)), null, false);
        });
    }

    /** Valida que el CSD sea de sello (no FIEL), del mismo RFC y que la contraseña abra la llave. */
    private function guardarCsd(Request $request, PacCuenta $cuenta): void
    {
        if (! $request->hasFile('csd_cer') || ! $request->hasFile('csd_key') || ! $request->filled('csd_password')) {
            throw ValidationException::withMessages(['csd_cer' => __('Para cambiar el CSD sube el .cer, el .key y su contraseña.')]);
        }
        $cer = (string) file_get_contents($request->file('csd_cer')->getRealPath());
        $key = (string) file_get_contents($request->file('csd_key')->getRealPath());
        try {
            $csd = Credential::create($cer, $key, $request->input('csd_password'));
        } catch (Throwable) {
            throw ValidationException::withMessages(['csd_key' => __('No se pudo abrir el CSD: revisa que el .key corresponda al .cer y la contraseña.')]);
        }
        if (! $csd->isCsd() || strtoupper($csd->rfc()) !== strtoupper($cuenta->rfc)) {
            throw ValidationException::withMessages(['csd_cer' => __('El certificado no es un CSD del RFC :rfc.', ['rfc' => $cuenta->rfc])]);
        }

        $cuenta->forceFill([
            'csd_cer' => base64_encode($cer), 'csd_key' => base64_encode($key), 'csd_password' => $request->input('csd_password'),
            'csd_no_certificado' => $csd->certificate()->serialNumber()->bytes(),
            'csd_vigencia' => $csd->certificate()->validToDateTime()->format('Y-m-d'),
        ]);
    }

    public function probar(Organization $organization)
    {
        $cuenta = $organization->pacCuenta;
        if (! $cuenta) {
            return back()->withErrors(['pac' => __('Primero guarda los datos de timbrado.')]);
        }

        try {
            return back()->with('status', Pac::para($cuenta)->probarConexion($cuenta));
        } catch (PacError $e) {
            return back()->withErrors(['pac' => $e->getMessage()]);
        } catch (Throwable $e) {
            // El error crudo va al log, no a la pantalla.
            report($e);

            return back()->withErrors(['pac' => __('No se pudo conectar con el PAC. El detalle quedó en el log.')]);
        }
    }
}
