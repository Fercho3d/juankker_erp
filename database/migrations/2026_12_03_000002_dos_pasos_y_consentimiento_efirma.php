<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Verificación en dos pasos (TOTP) y constancia del permiso para guardar la e.firma. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('dos_pasos_secreto')->nullable();          // cifrado con la bóveda
            $table->timestamp('dos_pasos_at')->nullable();          // desde cuándo está activa
            $table->unsignedBigInteger('dos_pasos_paso')->nullable(); // último código usado (no se repite)
        });

        Schema::table('sat_credenciales', function (Blueprint $table) {
            $table->timestamp('consentimiento_at')->nullable();
            $table->string('consentimiento_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['dos_pasos_secreto', 'dos_pasos_at', 'dos_pasos_paso']));
        Schema::table('sat_credenciales', fn (Blueprint $table) => $table->dropColumn(['consentimiento_at', 'consentimiento_ip']));
    }
};
