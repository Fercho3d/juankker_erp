<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Destino del IVA de los gastos (art. 5 fr. V LIVA): sólo actos gravados,
 * sólo exentos o indistinto. Por CFDI y, de base, por proveedor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cfdis_contables', function (Blueprint $table) {
            $table->string('destino_iva', 10)->nullable()->after('motivo');
        });
        Schema::table('contribuyentes', function (Blueprint $table) {
            $table->json('destinos_iva')->nullable()->after('parametros_fiscales');
        });
    }

    public function down(): void
    {
        Schema::table('cfdis_contables', fn (Blueprint $table) => $table->dropColumn('destino_iva'));
        Schema::table('contribuyentes', fn (Blueprint $table) => $table->dropColumn('destinos_iva'));
    }
};
