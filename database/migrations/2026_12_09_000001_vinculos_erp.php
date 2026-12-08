<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conexión de un contribuyente del despacho con la cuenta del ERP de su cliente
 * (otra organización): el despacho invita por correo y el cliente la acepta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vinculos_erp', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete(); // el despacho
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // quién invitó
            $t->string('correo');
            $t->string('token_hash', 64)->nullable()->unique();
            $t->timestamp('expira_at')->nullable();
            $t->foreignId('cliente_organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $t->foreignId('aceptado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aceptado_at')->nullable();
            $t->string('aceptado_ip', 45)->nullable();
            $t->string('estado', 12)->default('pendiente'); // pendiente, activo, rechazado, terminado
            $t->timestamp('terminado_at')->nullable();
            $t->timestamps();
            $t->index(['contribuyente_id', 'estado']);
            $t->index(['cliente_organization_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vinculos_erp');
    }
};
