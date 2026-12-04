<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pólizas desde la operación del ERP: el contribuyente que es la propia
 * empresa, cuándo se cobró cada venta y en qué póliza quedó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribuyentes', function (Blueprint $t) {
            $t->boolean('operacion_erp')->default(false)->after('activo');
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->timestamp('completada_at')->nullable()->after('notas');
            $t->foreignId('poliza_id')->nullable()->after('completada_at')->constrained('polizas')->nullOnDelete();
        });
        // Ventas de antes: la última modificación es lo más cercano al cobro
        DB::table('sales')->where('estatus', 'completada')->whereNull('completada_at')->update(['completada_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $t) {
            $t->dropConstrainedForeignId('poliza_id');
            $t->dropColumn('completada_at');
        });
        Schema::table('contribuyentes', fn (Blueprint $t) => $t->dropColumn('operacion_erp'));
    }
};
