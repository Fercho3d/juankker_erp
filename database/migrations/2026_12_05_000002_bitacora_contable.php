<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bitácora de lo que cada usuario hizo en la contabilidad de un contribuyente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bitacora_contable', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('accion', 60);
            $table->string('detalle', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['contribuyente_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora_contable');
    }
};
