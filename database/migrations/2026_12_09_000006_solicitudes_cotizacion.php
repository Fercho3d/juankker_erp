<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cotizaciones de desarrollo a la medida y servidor dedicado que piden desde el sitio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_cotizacion', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);
            $t->string('nombre', 120);
            $t->string('empresa', 160)->nullable();
            $t->string('correo', 190);
            $t->string('telefono', 30)->nullable();
            $t->text('mensaje');
            $t->string('ip', 45)->nullable();
            $t->timestamp('atendida_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_cotizacion');
    }
};
