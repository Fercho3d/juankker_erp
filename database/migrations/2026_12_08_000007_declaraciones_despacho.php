<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Declaraciones mensuales (ISR e IVA) que el despacho ya presentó por cada
 * contribuyente, para el tablero de pendientes; y quién quiere el resumen por correo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('declaraciones_despacho', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $table->unsignedSmallInteger('ejercicio');
            $table->unsignedTinyInteger('periodo');
            $table->date('presentada_el');
            $table->string('operacion', 40)->nullable();
            $table->decimal('isr', 14, 2)->nullable();
            $table->decimal('iva', 14, 2)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['contribuyente_id', 'ejercicio', 'periodo']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('resumen_despacho')->default(false)->after('locale');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('declaraciones_despacho');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('resumen_despacho'));
    }
};
