<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('centros_costo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained()->cascadeOnDelete();
            $table->string('codigo', 20);
            $table->string('nombre', 120);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['contribuyente_id', 'codigo']);
        });
        Schema::table('poliza_movimientos', function (Blueprint $table) {
            $table->foreignId('centro_costo_id')->nullable()->after('cuenta_contable_id')->constrained('centros_costo')->nullOnDelete();
        });
        Schema::table('reglas_contables', function (Blueprint $table) {
            $table->foreignId('centro_costo_id')->nullable()->after('cuenta_contable_id')->constrained('centros_costo')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reglas_contables', fn (Blueprint $t) => $t->dropConstrainedForeignId('centro_costo_id'));
        Schema::table('poliza_movimientos', fn (Blueprint $t) => $t->dropConstrainedForeignId('centro_costo_id'));
        Schema::dropIfExists('centros_costo');
    }
};
