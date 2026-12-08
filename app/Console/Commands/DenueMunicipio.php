<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Trae todos los negocios de un municipio desde la API del DENUE (por área y
 * estrato de personal) y los pasa por `denue:csv`, que filtra, deduplica y da
 * de alta igual que con una descarga masiva.
 *
 * Claves (estado/municipio): León 11/020, Guanajuato 11/015, Zacatecas 32/056,
 * San Luis Potosí 24/028, Guadalajara 14/039, Zapopan 14/120, Puerto Vallarta 14/067.
 */
class DenueMunicipio extends Command
{
    protected $signature = 'denue:municipio
                            {entidad : Clave del estado, p. ej. 11}
                            {municipio : Clave del municipio, p. ej. 020 (0 = todo el estado)}
                            {--clase=* : Sólo estas clases SCIAN, p. ej. 541211 (despachos contables)}
                            {--min-estrato=2 : Estrato mínimo de personal (1 = 0 a 5, 2 = 6 a 10 personas)}
                            {--importar : Da de alta los resultados en el CRM}
                            {--usuario= : Correo del dueño de los leads}';

    protected $description = 'Carga al CRM los negocios de un municipio desde la API del DENUE';

    private const LOTE = 5000;

    public function handle(): int
    {
        $token = config('services.denue.token');
        if (! $token) {
            $this->error('Falta DENUE_TOKEN en .env.');

            return self::FAILURE;
        }

        $ruta = tempnam(sys_get_temp_dir(), 'denue').'.csv';
        $archivo = fopen($ruta, 'w');
        fputcsv($archivo, ['nom_estab', 'clase_actividad', 'estrato', 'telefono', 'correo_e', 'sitio_internet',
            'municipio', 'colonia', 'calle', 'num_exterior', 'cp', 'codigo_act']);

        $total = 0;
        foreach ($this->option('clase') ?: [null] as $clase) {
            foreach (range((int) $this->option('min-estrato'), 7) as $estrato) {
                $total += $this->volcar($archivo, $token, $estrato, $clase);
            }
        }
        fclose($archivo);
        $this->info("El DENUE trajo {$total} negocios.");

        $resultado = $this->call('denue:csv', array_filter([
            'archivo' => $ruta,
            '--solo-con-contacto' => true,
            '--min-personal' => (int) $this->option('min-estrato') <= 1 ? 0 : 6,
            '--limite' => 100000,
            '--importar' => $this->option('importar'),
            // Por omisión, al usuario del buzón que manda la prospección.
            '--usuario' => $this->option('usuario') ?: config('services.crm_envio.remitente'),
        ]));
        unlink($ruta);

        return $resultado;
    }

    /**
     * Una página de resultados. El DENUE contesta "No hay resultados." cuando
     * se acabaron, y a veces se cae o tarda: eso se reintenta. null = no respondió.
     */
    private function pagina(string $url): ?array
    {
        for ($intento = 1; $intento <= 6; $intento++) {
            try {
                $respuesta = Http::timeout(180)->get($url);
                if (is_array($filas = $respuesta->json())) {
                    return $filas;
                }
                if (str_contains($respuesta->body(), 'No hay resultados')) {
                    return [];
                }
            } catch (\Throwable) {
                // Se reintenta abajo.
            }
            sleep($intento * 5);
        }

        return null;
    }

    /** Escribe al CSV los negocios de un estrato, en lotes; devuelve cuántos fueron. */
    private function volcar($archivo, string $token, int $estrato, ?string $clase = null): int
    {
        [$e, $m] = [$this->argument('entidad'), $this->argument('municipio')];
        // Sector, subsector, rama y clase salen de la clave de la clase (54/541/5412/541211).
        $actividad = $clase ? implode('/', [substr($clase, 0, 2), substr($clase, 0, 3), substr($clase, 0, 4), $clase]) : '0/0/0/0';
        $n = 0;

        for ($inicio = 1; ; $inicio += self::LOTE) {
            $url = "https://www.inegi.org.mx/app/api/denue/v1/consulta/BuscarAreaActEstr/{$e}/{$m}/0/0/0/{$actividad}/0/{$inicio}/"
                .($inicio + self::LOTE - 1)."/0/{$estrato}/{$token}";
            $filas = $this->pagina($url);
            if ($filas === null) {
                $this->warn("Estrato {$estrato}: el DENUE no respondió desde el registro {$inicio}; vuelve a correrlo (los ya dados de alta se omiten).");
                break;
            }
            if (! $filas) {
                break;
            }

            foreach ($filas as $r) {
                fputcsv($archivo, [
                    $r['Nombre'] ?? '', $r['Clase_actividad'] ?? '', $r['Estrato'] ?? '', $r['Telefono'] ?? '',
                    $r['Correo_e'] ?? '', $r['Sitio_internet'] ?? '', explode(',', $r['Ubicacion'] ?? '')[1] ?? '',
                    $r['Colonia'] ?? '', trim(($r['Tipo_vialidad'] ?? '').' '.($r['Calle'] ?? '')), $r['Num_Exterior'] ?? '',
                    $r['CP'] ?? '', substr($r['CLEE'] ?? '', 5, 6),
                ]);
            }
            $n += count($filas);

            if (count($filas) < self::LOTE) {
                break;
            }
        }

        return $n;
    }
}
