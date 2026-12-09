<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quien pidió el calendario fiscal por correo (doble confirmación y baja con un clic).
        Schema::create('recordatorios_fiscales', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('token_confirmar', 64)->nullable()->unique();
            $t->string('token_baja', 64)->unique();
            $t->timestamp('confirmado_at')->nullable();
            $t->timestamp('baja_at')->nullable();
            $t->string('ultimo_envio', 7)->nullable(); // AAAA-MM
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });

        // Despachos que pidieron salir del directorio público.
        Schema::table('leads', function (Blueprint $t) {
            $t->timestamp('fuera_del_directorio_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recordatorios_fiscales');
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('fuera_del_directorio_at'));
    }
};
