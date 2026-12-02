<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Solicitudes de activación del timbrado: los datos que pide el PAC para
     * dar de alta al cliente. Las atiende el superadmin al habilitar la cuenta.
     */
    public function up(): void
    {
        Schema::create('pac_solicitudes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rfc', 13);
            $table->string('razon_social', 254);
            $table->string('correo', 160);
            $table->string('telefono', 20);
            $table->string('encargado', 120);
            $table->string('estado', 12)->default('pendiente'); // pendiente | atendida
            $table->timestamp('atendida_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pac_solicitudes');
    }
};
