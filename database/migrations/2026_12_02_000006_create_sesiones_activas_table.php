<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Dispositivos con la sesión abierta de cada usuario (tope en `auth.max_dispositivos`). */
    public function up(): void
    {
        Schema::create('sesiones_activas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('ip', 45)->nullable();
            $table->string('navegador', 255)->nullable();
            $table->timestamp('ultimo_uso')->useCurrent();
            $table->timestamps();
            $table->index(['user_id', 'ultimo_uso']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sesiones_activas');
    }
};
