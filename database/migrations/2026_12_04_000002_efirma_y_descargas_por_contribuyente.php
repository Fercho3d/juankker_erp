<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** e.firma de cada contribuyente del despacho (en la bóveda) y sus descargas masivas del SAT. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribuyente_efirmas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->unique()->constrained('contribuyentes')->cascadeOnDelete();
            $t->string('rfc', 13);
            $t->string('nombre')->nullable();
            $t->text('cer');
            $t->text('llave');
            $t->text('clave');
            $t->date('vigencia')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // quién la subió
            $t->timestamp('consentimiento_at');
            $t->string('consentimiento_ip', 45)->nullable();
            $t->timestamps();
        });

        Schema::create('contribuyente_descargas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('id_solicitud', 64);
            $t->enum('tipo', ['emitida', 'recibida']);
            $t->date('desde');
            $t->date('hasta');
            $t->string('estado', 20)->default('en_proceso'); // en_proceso, descargada, rechazada, error
            $t->unsignedInteger('total_cfdis')->nullable();
            $t->json('paquetes')->nullable();
            $t->unsignedInteger('nuevos')->default(0);
            $t->unsignedInteger('repetidos')->default(0);
            $t->string('mensaje', 500)->nullable();
            $t->timestamps();
            $t->index(['contribuyente_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribuyente_descargas');
        Schema::dropIfExists('contribuyente_efirmas');
    }
};
