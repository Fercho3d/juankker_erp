<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\OAuth\ServidorOAuth;
use Illuminate\Console\Command;

class CrmOauthRevocar extends Command
{
    protected $signature = 'crm:oauth-revocar {email : Correo del usuario}';

    protected $description = 'Desconecta a Claude (conectores por OAuth) de la cuenta: borra sus tokens';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No existe ese usuario.');

            return self::FAILURE;
        }

        $this->info('Tokens borrados: '.ServidorOAuth::revocar($user).'. Para volver a usarlo hay que conectarlo otra vez desde Claude.');

        return self::SUCCESS;
    }
}
