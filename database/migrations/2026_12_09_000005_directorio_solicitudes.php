<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Solicitudes de baja o corrección del directorio (derechos ARCO); se guardan como acuse. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directorio_solicitudes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('directorio_despacho_id')->nullable()->constrained('directorio_despachos')->nullOnDelete();
            $t->string('despacho', 255);
            $t->string('tipo', 12);
            $t->string('motivo', 20);
            $t->string('motivo_detalle', 500)->nullable();
            $t->string('solicitante_nombre', 120);
            $t->string('solicitante_correo', 190);
            $t->string('estado', 12)->default('pendiente')->index();
            $t->string('resolucion', 500)->nullable();
            $t->timestamp('resuelta_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });
        Schema::table('directorio_despachos', function (Blueprint $t) {
            $t->timestamp('eliminado_at')->nullable()->after('oculto_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directorio_solicitudes');
        Schema::table('directorio_despachos', fn (Blueprint $t) => $t->dropColumn('eliminado_at'));
    }
};
