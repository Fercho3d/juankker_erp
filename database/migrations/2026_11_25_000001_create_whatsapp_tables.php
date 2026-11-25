<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un número de WhatsApp Business por empresa, con lo que el asistente
        // sabe del negocio. El token y el secreto de la app de Meta van cifrados.
        Schema::create('whatsapp_cuentas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('nombre_negocio', 120);
            $table->text('info_negocio')->nullable();
            $table->string('phone_number_id', 40)->nullable()->unique();
            $table->text('token')->nullable();
            $table->text('app_secret')->nullable();
            $table->string('verify_token', 64)->unique();
            $table->string('aviso_email', 160)->nullable();
            $table->unsignedInteger('pausa_minutos')->default(720);
            $table->boolean('activo')->default(false);
            $table->timestamps();
        });

        Schema::create('whatsapp_conversaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('whatsapp_cuenta_id')->constrained('whatsapp_cuentas')->cascadeOnDelete();
            $table->string('telefono', 40);
            $table->string('nombre', 120)->nullable();
            $table->timestamp('humano_hasta')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['whatsapp_cuenta_id', 'telefono']);
        });

        Schema::create('whatsapp_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_conversacion_id')->constrained('whatsapp_conversaciones')->cascadeOnDelete();
            $table->string('rol', 12); // cliente | asistente
            $table->text('texto');
            $table->string('wa_id', 128)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_mensajes');
        Schema::dropIfExists('whatsapp_conversaciones');
        Schema::dropIfExists('whatsapp_cuentas');
    }
};
