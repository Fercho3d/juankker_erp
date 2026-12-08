<?php

namespace App\Console\Commands;

use App\Mail\ResumenDespachoMail;
use App\Models\Contribuyente;
use App\Models\DeclaracionDespacho;
use App\Models\User;
use App\Support\Contable\Pendientes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Manda a quien lo pidió (`users.resumen_despacho`) el tablero de pendientes del
 * mes por declarar: qué declaraciones faltan y qué falta de cada cliente. No
 * manda nada si todo está presentado y sin alertas.
 */
class DespachoResumenPendientes extends Command
{
    protected $signature = 'despacho:resumen-pendientes {--simular : Sólo muestra a quién le llegaría}';

    protected $description = 'Resumen por correo de las declaraciones y pendientes del despacho';

    public function handle(): int
    {
        app()->setLocale('es');
        [$ejercicio, $periodo] = Pendientes::mesPorDeclarar();
        $vence = DeclaracionDespacho::vence($ejercicio, $periodo);
        $usuarios = User::where('resumen_despacho', true)->activos()->whereNotNull('organization_id')->with('organization')->get()
            ->filter(fn (User $u) => $u->organization?->esPremium() && $u->organization->allowsModule('despacho') && $u->puede('contabilidad'));
        $porOrg = [];

        foreach ($usuarios as $user) {
            $porOrg[$user->organization_id] ??= $this->clientes($user->organization_id, $ejercicio, $periodo);
            $clientes = $porOrg[$user->organization_id];
            $pendiente = $clientes->contains(fn ($f) => ! $f['declaracion'] || $f['alertas']);
            $this->line(sprintf('%s: %d clientes, %d sin declarar%s', $user->email, $clientes->count(), $clientes->whereNull('declaracion')->count(), $pendiente ? '' : ' (nada que avisar)'));
            if ($pendiente && ! $this->option('simular')) {
                Mail::to($user->email)->send(new ResumenDespachoMail($user, $clientes, $ejercicio, $periodo, $vence));
            }
        }

        return self::SUCCESS;
    }

    private function clientes(int $orgId, int $ejercicio, int $periodo)
    {
        $contribuyentes = Contribuyente::deOrganizacion($orgId)->where('activo', true)->orderBy('razon_social')->get();

        return Pendientes::de($contribuyentes, $ejercicio, $periodo)
            ->map(fn ($e, $id) => ['contribuyente' => $contribuyentes->firstWhere('id', $id)] + $e)->values();
    }
}
