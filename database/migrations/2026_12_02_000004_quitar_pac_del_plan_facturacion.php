<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** El cliente no necesita saber con qué PAC se timbra: la línea sale del plan Facturación. */
    private const LINEA = 'Alta de tu RFC con el PAC sin costo de conexión';

    public function up(): void
    {
        $plan = DB::table('plans')->where('key', 'facturacion')->first();
        $features = json_decode((string) $plan?->features, true);
        if (is_array($features) && in_array(self::LINEA, $features, true)) {
            $features = array_values(array_diff($features, [self::LINEA]));
            DB::table('plans')->where('key', 'facturacion')->update(['features' => json_encode($features, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        $plan = DB::table('plans')->where('key', 'facturacion')->first();
        $features = json_decode((string) $plan?->features, true);
        if (is_array($features) && ! in_array(self::LINEA, $features, true)) {
            array_splice($features, 1, 0, [self::LINEA]);
            DB::table('plans')->where('key', 'facturacion')->update(['features' => json_encode($features, JSON_UNESCAPED_UNICODE)]);
        }
    }
};
