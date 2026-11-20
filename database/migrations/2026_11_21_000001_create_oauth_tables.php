<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OAuth para conectar el MCP del CRM desde Claude (web, escritorio y
 * celular). El token de acceso es un token de Sanctum; aquí sólo viven los
 * clientes registrados, los códigos de un solo uso y los tokens de refresco.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_clientes', function (Blueprint $table) {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('nombre', 100);
            $table->json('redirect_uris');
            $table->string('secreto_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('oauth_codigos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_hash', 64)->unique();
            $table->string('client_id', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('redirect_uri');
            $table->string('code_challenge', 128);
            $table->string('alcance', 30);
            $table->timestamp('expira_at');
            $table->timestamps();
        });

        Schema::create('oauth_refrescos', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->string('client_id', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('alcance', 30);
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
            $table->timestamp('expira_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_refrescos');
        Schema::dropIfExists('oauth_codigos');
        Schema::dropIfExists('oauth_clientes');
    }
};
