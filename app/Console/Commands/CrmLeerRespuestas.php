<?php

namespace App\Console\Commands;

use App\Support\RespuestasDeProspectos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;

class CrmLeerRespuestas extends Command
{
    protected $signature = 'crm:leer-respuestas {--dias=7 : Cuántos días hacia atrás revisar}';

    protected $description = 'Registra en la bitácora del CRM los correos que los prospectos mandan al buzón de la empresa';

    private const ULTIMA_LECTURA = 'crm:leer-respuestas:ultima';

    /** Horas sin poder leer el buzón antes de tratarlo como error. */
    private const HORAS_DE_GRACIA = 2;

    /**
     * El servidor de correo a veces no contesta un momento. Cada vuelta revisa
     * los últimos días completos, así que perder una no pierde respuestas: se
     * reintenta y sólo se reporta como error si lleva horas sin poder leer.
     */
    private function conectar(string $buzon, string $password): Client
    {
        $ultimo = null;
        foreach ([0, 5, 15] as $espera) {
            sleep($espera);
            try {
                $cliente = (new ClientManager)->make([
                    'host' => config('services.crm_envio.imap_host'), 'port' => 993, 'encryption' => 'ssl', 'validate_cert' => true,
                    'username' => $buzon, 'password' => $password, 'protocol' => 'imap', 'timeout' => 20,
                ]);
                $cliente->connect();

                return $cliente;
            } catch (Throwable $e) {
                $ultimo = $e;
            }
        }

        throw $ultimo ?? new RuntimeException('Sin conexión al buzón');
    }

    private function sinConexion(Throwable $e): int
    {
        $ultima = Cache::get(self::ULTIMA_LECTURA);
        if ($ultima && now()->timestamp - $ultima < self::HORAS_DE_GRACIA * 3600) {
            Log::warning('El buzón no contestó; se reintenta en la siguiente vuelta.', ['error' => $e->getMessage()]);
            $this->warn('El buzón no contestó; se reintenta en la siguiente vuelta.');

            return self::SUCCESS;
        }
        report($e);
        $this->error('No se pudo leer el buzón: '.$e->getMessage());

        return self::FAILURE;
    }

    public function handle(): int
    {
        $buzon = config('services.crm_envio.remitente');
        $password = config('services.crm_envio.imap_password');
        $org = (int) config('services.crm_envio.organizacion');

        if (! $buzon || ! $password || ! $org) {
            $this->warn('Falta CRM_MAIL_USERNAME, CRM_MAIL_PASSWORD o CRM_ENVIO_ORGANIZACION.');

            return self::SUCCESS;
        }

        try {
            $cliente = $this->conectar($buzon, $password);
        } catch (Throwable $e) {
            return $this->sinConexion($e);
        }
        Cache::put(self::ULTIMA_LECTURA, now()->timestamp, now()->addDays(7));

        $mensajes = $cliente->getFolderByPath('INBOX')->messages()
            ->since(now()->subDays((int) $this->option('dias')))
            ->leaveUnread()
            ->get();

        $registradas = $mensajes->filter(fn ($m) => RespuestasDeProspectos::registrar(
            $org,
            (string) $m->getFrom()->first()?->mail,
            (string) $m->getSubject(),
            $m->getTextBody() ?: strip_tags($m->getHTMLBody()),
            (string) ($m->getMessageId()->first() ?: Str::uuid()),
            $m->getDate()->toDate(),
            (string) $m->getHeader()?->raw,
        ))->count();

        $this->info("Respuestas registradas: {$registradas} de {$mensajes->count()} correos revisados.");

        return self::SUCCESS;
    }
}
