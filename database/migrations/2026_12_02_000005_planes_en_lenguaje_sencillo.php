<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Textos de los planes sin tecnicismos (MCP, API, CFDI, POS, CRM). Sólo cambia los que siguen tal cual. */
    private const CAMBIOS = [
        'Punto de venta (POS)' => 'Punto de venta',
        'Facturación CFDI 4.0 (timbres aparte)' => 'Facturación electrónica (timbres aparte)',
        'CRM y seguimiento de prospectos' => 'Seguimiento de clientes y prospectos',
        'Contabilidad: descarga de facturas del SAT' => 'Tus facturas del SAT descargadas solas',
        'Equipo y permisos por módulo' => 'Tu equipo, con permisos por área',
        'Conexión con Claude (MCP) y API' => 'Integración de IA',
        '3,001 timbres CFDI 4.0 por año' => '3,001 facturas electrónicas al año',
        'Configuración e integración incluidas' => 'Te lo dejamos configurado y funcionando',
    ];

    private const LEMAS = [
        'Timbrado CFDI 4.0 listo y funcionando para tu RFC.' => 'Factura electrónica lista y funcionando para tu empresa.',
    ];

    public function up(): void
    {
        $this->aplicar(self::CAMBIOS, self::LEMAS);
    }

    public function down(): void
    {
        $this->aplicar(array_flip(self::CAMBIOS), array_flip(self::LEMAS));
    }

    private function aplicar(array $cambios, array $lemas): void
    {
        foreach (DB::table('plans')->get(['id', 'features', 'tagline']) as $plan) {
            $features = json_decode((string) $plan->features, true);
            $nuevas = is_array($features) ? array_map(fn ($f) => $cambios[$f] ?? $f, $features) : $features;
            DB::table('plans')->where('id', $plan->id)->update([
                'features' => is_array($nuevas) ? json_encode($nuevas, JSON_UNESCAPED_UNICODE) : $plan->features,
                'tagline' => $lemas[$plan->tagline] ?? $plan->tagline,
            ]);
        }
    }
};
