<?php

namespace App\Console\Commands;

use App\Support\ArchivoEnv;
use Illuminate\Console\Command;

/** Guarda las llaves de Cloudflare Turnstile en el .env sin que pasen por otro lado. */
class CaptchaConfigurar extends Command
{
    protected $signature = 'captcha:configurar';

    protected $description = 'Configura el captcha (Cloudflare Turnstile) del login y de la e.firma';

    public function handle(): int
    {
        $sitio = trim((string) $this->ask('Site key (pública)'));
        $secreta = trim((string) $this->secret('Secret key (no se muestra)'));
        if ($sitio === '' || $secreta === '') {
            $this->error('Faltan llaves.');

            return self::FAILURE;
        }

        ArchivoEnv::guardar(['TURNSTILE_SITE_KEY' => $sitio, 'TURNSTILE_SECRET' => $secreta]);
        $this->call('config:clear');
        if (app()->isProduction()) {
            $this->call('config:cache');
        }
        $this->info('Captcha activo en el login y en la confirmación de la e.firma.');

        return self::SUCCESS;
    }
}
