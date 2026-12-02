<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La facturación deja de ser un plan: es un adicional de cualquier plan (el
     * paquete anual de timbres, `services.pac.paquete`) que se paga al pedir la
     * activación. Todos los planes muestran el módulo para poder pedirla.
     */
    private const PLANES = ['basico', 'profesional', 'enterprise'];

    private const LINEA = 'Facturación electrónica (timbres aparte)';

    public function up(): void
    {
        Schema::table('pac_solicitudes', function (Blueprint $table) {
            $table->decimal('monto', 10, 2)->nullable()->after('estado');
            $table->string('stripe_session', 100)->nullable()->after('monto');
            $table->timestamp('pagada_at')->nullable()->after('stripe_session');
        });

        DB::table('plans')->where('key', 'facturacion')->update(['activo' => false, 'visible' => false]);
        foreach (DB::table('plans')->whereIn('key', self::PLANES)->get(['id', 'modules', 'features']) as $plan) {
            $modulos = json_decode((string) $plan->modules, true) ?: [];
            $features = json_decode((string) $plan->features, true) ?: [];
            DB::table('plans')->where('id', $plan->id)->update([
                'modules' => json_encode(array_values(array_unique([...$modulos, 'cfdi']))),
                'features' => json_encode(array_values(array_diff($features, [self::LINEA])), JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('pac_solicitudes', fn (Blueprint $table) => $table->dropColumn(['monto', 'stripe_session', 'pagada_at']));
        DB::table('plans')->where('key', 'facturacion')->update(['activo' => true, 'visible' => true]);
        $basico = DB::table('plans')->where('key', 'basico')->first();
        if ($basico) {
            $modulos = array_values(array_diff(json_decode((string) $basico->modules, true) ?: [], ['cfdi']));
            DB::table('plans')->where('id', $basico->id)->update(['modules' => json_encode($modulos)]);
        }
    }
};
