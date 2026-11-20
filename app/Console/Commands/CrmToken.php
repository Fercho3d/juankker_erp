<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\TokenDelCrm;
use Illuminate\Console\Command;

class CrmToken extends Command
{
    protected $signature = 'crm:token {email : Correo del usuario dueño del token}
                                      {--nombre=claude : Nombre con el que se identifica el token}
                                      {--revocar : Revoca los tokens anteriores con ese nombre}
                                      {--solo-lectura : Sólo consulta; no puede cambiar nada}';

    protected $description = 'Genera un token de API para operar el CRM desde fuera del navegador';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error("No existe un usuario con el correo {$this->argument('email')}.");

            return self::FAILURE;
        }

        $nombre = $this->option('nombre');

        if ($this->option('revocar')) {
            $borrados = $user->tokens()->where('name', $nombre)->delete();
            $this->warn("Tokens revocados: {$borrados}");
        }

        $soloLectura = (bool) $this->option('solo-lectura');
        $token = $user->createToken($nombre, $soloLectura ? [TokenDelCrm::SOLO_LECTURA] : ['*'])->plainTextToken;

        $this->newLine();
        $this->info("Token para {$user->name} (organización #{$user->organization_id})".($soloLectura ? ', solo lectura:' : ':'));
        $this->line($token);
        $this->newLine();
        $this->comment('Guárdalo ahora: no se vuelve a mostrar.');
        $this->line('MCP:     claude mcp add --transport http --scope user juancker-crm '.config('app.url').'/api/mcp --header "Authorization: Bearer '.$token.'"');
        $this->line('Prueba:  curl -H "Authorization: Bearer '.$token.'" -H "Accept: application/json" '.config('app.url').'/api/crm/resumen');
        $this->newLine();

        return self::SUCCESS;
    }
}
