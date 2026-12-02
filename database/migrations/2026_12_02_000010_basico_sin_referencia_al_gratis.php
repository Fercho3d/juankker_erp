<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Ya no hay plan gratis: el Básico dice lo que incluye en vez de "Todo lo de Gratis". */
    private const ANTES = 'Todo lo de Gratis';

    private const AHORA = 'Clientes, proveedores y catálogo de productos';

    public function up(): void
    {
        $this->cambiar(self::ANTES, self::AHORA);
    }

    public function down(): void
    {
        $this->cambiar(self::AHORA, self::ANTES);
    }

    private function cambiar(string $de, string $a): void
    {
        $plan = DB::table('plans')->where('key', 'basico')->first();
        $features = json_decode((string) $plan?->features, true);
        if (is_array($features) && in_array($de, $features, true)) {
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(array_map(fn ($f) => $f === $de ? $a : $f, $features), JSON_UNESCAPED_UNICODE)]);
        }
    }
};
