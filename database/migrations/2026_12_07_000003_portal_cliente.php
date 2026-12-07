<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Portal del cliente del despacho: quién puede ver cada contribuyente y sus enlaces de entrada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_accesos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 120);
            $table->string('email', 190);
            $table->foreignId('invitado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ultimo_acceso_at')->nullable();
            $table->timestamps();
            $table->unique(['contribuyente_id', 'email']);
            $table->index('email');
        });
        Schema::create('portal_enlaces', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->index();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expira_at');
            $table->timestamp('usado_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_enlaces');
        Schema::dropIfExists('portal_accesos');
    }
};
