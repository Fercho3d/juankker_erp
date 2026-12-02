<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Precio regular de cada plan: el que se cobra al terminar la oferta de lanzamiento (`config/planes.php`). */
    private const REGULARES = ['basico' => [899, 8990], 'profesional' => [1999, 19990], 'enterprise' => [4999, 49990]];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->decimal('precio_regular', 10, 2)->nullable()->after('precio_anual');
            $table->decimal('precio_anual_regular', 10, 2)->nullable()->after('precio_regular');
        });
        foreach (self::REGULARES as $key => [$mensual, $anual]) {
            DB::table('plans')->where('key', $key)->update(['precio_regular' => $mensual, 'precio_anual_regular' => $anual]);
        }
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['precio_regular', 'precio_anual_regular']));
    }
};
