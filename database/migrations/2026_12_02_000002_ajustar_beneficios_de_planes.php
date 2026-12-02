<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Los beneficios de los planes prometían módulos que el ERP no tiene
     * (nómina, producción, compras, reportes BI, sucursales). Se cambian por
     * lo que sí hace. Sólo si siguen con el texto original: lo que ya se haya
     * editado en /superadmin/planes no se toca.
     */
    private const CAMBIOS = [
        'basico' => [
            ['Todo lo de Gratis', 'Punto de Venta (POS)', 'Inventario y almacén', 'Compras y proveedores'],
            ['Todo lo de Gratis', 'Punto de venta (POS)', 'Inventario y existencias', 'Historial de ventas y tickets'],
        ],
        'profesional' => [
            ['Todo lo de Básico', 'Facturación CFDI 4.0', 'Finanzas y contabilidad', 'CRM y reportes BI', 'Hasta 3 sucursales'],
            ['Todo lo de Básico', 'Facturación CFDI 4.0 (timbres aparte)', 'CRM y seguimiento de prospectos', 'WhatsApp con IA', 'Contabilidad: descarga de facturas del SAT', 'Equipo y permisos por módulo'],
        ],
        'enterprise' => [
            ['Todo lo de Profesional', 'Nómina y RH (CFDI)', 'Producción y manufactura', 'API y multisucursal ilimitada', 'Soporte prioritario'],
            ['Todo lo de Profesional', 'Conexión con Claude (MCP) y API', 'Más usuarios y productos', 'Soporte prioritario'],
        ],
    ];

    public function up(): void
    {
        $this->aplicar(0, 1);
    }

    public function down(): void
    {
        $this->aplicar(1, 0);
    }

    private function aplicar(int $de, int $a): void
    {
        foreach (self::CAMBIOS as $clave => $versiones) {
            $plan = DB::table('plans')->where('key', $clave)->first();
            if ($plan && json_decode((string) $plan->features, true) === $versiones[$de]) {
                DB::table('plans')->where('key', $clave)->update(['features' => json_encode($versiones[$a], JSON_UNESCAPED_UNICODE)]);
            }
        }
    }
};
