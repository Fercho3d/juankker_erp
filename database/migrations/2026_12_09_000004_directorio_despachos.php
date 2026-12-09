<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Directorio nacional de despachos contables, del DENUE (sin correo ni teléfono). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directorio_despachos', function (Blueprint $t) {
            $t->id();
            $t->string('clee', 40)->unique();
            $t->string('nombre');
            $t->string('direccion')->nullable();
            $t->string('cp', 5)->nullable();
            $t->string('municipio', 120);
            $t->string('estado', 60);
            $t->string('entidad', 2)->index();
            $t->decimal('latitud', 10, 7)->nullable();
            $t->decimal('longitud', 10, 7)->nullable();
            $t->timestamp('oculto_at')->nullable();
            $t->timestamp('visto_at')->nullable();
            $t->timestamps();
            $t->index(['estado', 'municipio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directorio_despachos');
    }
};
