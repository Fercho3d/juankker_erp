<?php

namespace App\Console\Commands;

use App\Models\Lead;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Arma una página de muestra con los datos del prospecto para contestarle a
 * quien pidió "una muestra de cómo se vería la suya". Queda pública (sin
 * indexar) en /muestras/<nombre>.html.
 */
class CrmMuestraWeb extends Command
{
    protected $signature = 'crm:muestra-web
        {lead : ID del prospecto}
        {--dominio= : Dominio sugerido (por omisión, se arma con su nombre)}
        {--horario= : Horario a mostrar}';

    protected $description = 'Genera la página web de muestra para un prospecto';

    public function handle(): int
    {
        $lead = Lead::where('organization_id', (int) config('services.crm_envio.organizacion'))->find($this->argument('lead'));
        if (! $lead) {
            $this->error('No existe ese prospecto en la empresa del buzón.');

            return self::FAILURE;
        }

        $datos = $this->datos($lead);
        $archivo = public_path("muestras/{$datos['slug']}.html");
        File::ensureDirectoryExists(dirname($archivo));
        File::put($archivo, view('muestras.pagina-web', $datos)->render());

        $this->info("Muestra lista: {$lead->nombreParaSaludo()}");
        $this->line(url("muestras/{$datos['slug']}.html"));

        return self::SUCCESS;
    }

    private function datos(Lead $lead): array
    {
        $nombre = $lead->nombreParaSaludo();
        $sector = config("crm.muestra_web.sectores.{$lead->sector}") ?? config('crm.muestra_web.otro');
        $telefono = preg_replace('/\D/', '', (string) $lead->telefono);
        $direccion = preg_match('/^Dirección:\s*(.+)$/mu', (string) $lead->notas, $m) ? trim($m[1]) : $lead->municipio;
        $dominio = $this->option('dominio') ?: $this->dominio($nombre);

        return $sector + [
            'nombre' => $nombre,
            'slug' => Str::slug($nombre).'-'.$lead->id,
            'giro' => $this->giro((string) $lead->giro),
            'telefono' => strlen($telefono) === 10 ? $telefono : null,
            'direccion' => $direccion ? Str::title(mb_strtolower($direccion)) : null,
            'dominio' => $dominio,
            'correo' => 'contacto@'.$dominio,
            'horario' => $this->option('horario') ?: 'Lunes a viernes de 9:00 a 18:00 · Sábado de 9:00 a 14:00',
        ];
    }

    /** "Comercio al por menor de refacciones…" → "Refacciones…". */
    private function giro(string $giro): ?string
    {
        foreach (config('crm.muestra_web.prefijos_giro') as $prefijo) {
            if (Str::startsWith($giro, $prefijo)) {
                $giro = Str::after($giro, $prefijo);
                break;
            }
        }

        return $giro !== '' ? Str::ucfirst($giro) : null;
    }

    /** Dos primeras palabras con sentido del nombre: "El Súper Baratero" → superbaratero.com */
    private function dominio(string $nombre): string
    {
        $palabras = collect(preg_split('/\s+/', Str::lower(Str::ascii($nombre))))
            ->map(fn ($p) => preg_replace('/[^a-z0-9]/', '', $p))
            ->reject(fn ($p) => $p === '' || in_array($p, ['el', 'la', 'los', 'las', 'de', 'del', 'y', 'e', 'grupo', 'sa', 'cv']));

        return ($palabras->take(2)->implode('') ?: 'sunegocio').'.com';
    }
}
