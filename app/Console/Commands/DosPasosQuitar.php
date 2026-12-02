<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\SatCredencial;
use App\Models\User;
use App\Support\AvisoSeguridad;
use Illuminate\Console\Command;

/**
 * Para quien perdió su celular: quita la verificación en dos pasos y, por
 * seguridad, también su e.firma guardada (la vuelve a subir al reactivarla).
 * Sólo después de confirmar su identidad por otro medio.
 */
class DosPasosQuitar extends Command
{
    protected $signature = 'dos-pasos:quitar {correo}';

    protected $description = 'Quita la verificación en dos pasos de un usuario (y su e.firma guardada)';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('correo'))->first();
        if (! $user?->tieneDosPasos()) {
            $this->error('Ese usuario no existe o no tiene la verificación en dos pasos activa.');

            return self::FAILURE;
        }

        $conEfirma = SatCredencial::where('user_id', $user->id)->exists();
        $this->warn("Usuario: {$user->name} <{$user->email}>".($conEfirma ? ' — también se borrará su e.firma guardada.' : ''));
        if (! $this->confirm('¿Ya confirmaste su identidad por otro medio (llamada, identificación)?')) {
            return self::FAILURE;
        }

        SatCredencial::where('user_id', $user->id)->delete();
        $user->forceFill(['dos_pasos_secreto' => null, 'dos_pasos_at' => null, 'dos_pasos_paso' => null])->save();
        AuditLog::create(['organization_id' => $user->organization_id, 'user_id' => null, 'action' => 'dos_pasos_quitado_por_soporte',
            'subject_type' => User::class, 'subject_id' => $user->id]);
        AvisoSeguridad::enviar($user, 'Soporte quitó la verificación en dos pasos de tu cuenta'.($conEfirma ? ' y borró tu e.firma guardada' : ''));
        $this->info('Listo. Se le avisó por correo.');

        return self::SUCCESS;
    }
}
