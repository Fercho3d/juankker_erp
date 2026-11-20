<?php

namespace App\Support;

use App\Models\Lead;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Página web de muestra para el prospecto que pidió "ver cómo se vería la
 * suya". Queda pública (sin indexar) en /muestras/<nombre>-<id>.html. Sólo se
 * arma a petición: nunca para quien no la pidió.
 */
class MuestraWeb
{
    /** Sólo la empresa del buzón: la muestra lleva su firma. */
    public static function permitidaPara(Lead $lead): bool
    {
        return (int) $lead->organization_id === (int) config('services.crm_envio.organizacion');
    }

    /** Genera (o regenera) la página y devuelve su dirección. */
    public static function generar(Lead $lead, ?string $dominio = null, ?string $horario = null): string
    {
        $datos = self::datos($lead, $dominio, $horario);
        $archivo = public_path("muestras/{$datos['slug']}.html");
        File::ensureDirectoryExists(dirname($archivo));
        File::put($archivo, view('muestras.pagina-web', $datos)->render());

        return url("muestras/{$datos['slug']}.html");
    }

    private static function datos(Lead $lead, ?string $dominio, ?string $horario): array
    {
        $nombre = $lead->nombreParaSaludo();
        $sector = config("crm.muestra_web.sectores.{$lead->sector}") ?? config('crm.muestra_web.otro');
        $telefono = preg_replace('/\D/', '', (string) $lead->telefono);
        $direccion = preg_match('/^Dirección:\s*(.+)$/mu', (string) $lead->notas, $m) ? trim($m[1]) : $lead->municipio;
        $dominio = $dominio ?: self::dominio($nombre);

        return $sector + [
            'nombre' => $nombre,
            'slug' => Str::slug($nombre).'-'.$lead->id,
            'giro' => self::giro((string) $lead->giro),
            'telefono' => strlen($telefono) === 10 ? $telefono : null,
            'direccion' => $direccion ? Str::title(mb_strtolower($direccion)) : null,
            'dominio' => $dominio,
            'correo' => 'contacto@'.$dominio,
            'horario' => $horario ?: 'Lunes a viernes de 9:00 a 18:00 · Sábado de 9:00 a 14:00',
        ];
    }

    /** "Comercio al por menor de refacciones…" → "Refacciones…". */
    private static function giro(string $giro): ?string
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
    private static function dominio(string $nombre): string
    {
        $palabras = collect(preg_split('/\s+/', Str::lower(Str::ascii($nombre))))
            ->map(fn ($p) => preg_replace('/[^a-z0-9]/', '', $p))
            ->reject(fn ($p) => $p === '' || in_array($p, ['el', 'la', 'los', 'las', 'de', 'del', 'y', 'e', 'grupo', 'sa', 'cv']));

        return ($palabras->take(2)->implode('') ?: 'sunegocio').'.com';
    }
}
