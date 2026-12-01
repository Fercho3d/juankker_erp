<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Plan Facturación: paquete anual de 3,001 timbres con el PAC (con esa
     * cantidad no se paga la conexión del RFC), alta, configuración y soporte.
     * Precios sin IVA; la página de precios y Stripe lo agregan.
     * Sólo se inserta si no existe, para no pisar cambios hechos desde /superadmin/planes.
     */
    public function up(): void
    {
        if (DB::table('plans')->where('key', 'facturacion')->exists()) {
            return;
        }

        DB::table('plans')->insert([
            'key' => 'facturacion',
            'name' => 'Facturación',
            'tagline' => 'Timbrado CFDI 4.0 listo y funcionando para tu RFC.',
            'price' => 449,
            'precio_anual' => 5090,
            'max_users' => 3,
            'max_branches' => 1,
            'max_products' => 500,
            'max_storage_gb' => 2,
            'modules' => json_encode(['clientes', 'productos', 'categorias', 'proveedores', 'cfdi']),
            'features' => json_encode([
                '3,001 timbres CFDI 4.0 por año',
                'Alta de tu RFC con el PAC sin costo de conexión',
                'Configuración e integración incluidas',
                'Soporte durante 12 meses',
                'Contrato anual',
            ]),
            'orden' => (int) DB::table('plans')->max('orden') + 1,
            'destacado' => false,
            'activo' => true,
            'visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('plans')->where('key', 'facturacion')->delete();
    }
};
