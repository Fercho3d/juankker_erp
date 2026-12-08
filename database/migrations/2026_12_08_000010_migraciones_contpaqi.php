<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Respaldos (.bak) de CONTPAQi que un despacho manda para que soporte haga la migración. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migraciones_contpaqi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nombre_archivo');
            $t->unsignedBigInteger('tamano');
            $t->unsignedBigInteger('recibido')->default(0);
            $t->string('ruta');
            $t->string('tipo', 20)->nullable(); // sqlserver, zip, 7z, rar, desconocido
            $t->string('estado', 20)->default('subiendo'); // subiendo, recibida, en_proceso, terminada, rechazada
            $t->text('comentario')->nullable(); // del despacho: versión, empresa en CONTPAQi…
            $t->text('nota')->nullable(); // de soporte para el despacho
            $t->timestamp('consentimiento_at')->nullable();
            $t->string('consentimiento_ip', 45)->nullable();
            $t->timestamp('terminada_at')->nullable();
            $t->timestamp('archivo_borrado_at')->nullable();
            $t->timestamps();
            $t->index(['estado', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migraciones_contpaqi');
    }
};
