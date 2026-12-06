<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuotas patronales (IMSS, SAR, INFONAVIT) e impuesto sobre nóminas de cada mes, con su provisión y su pago. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuotas_patronales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ejercicio');
            $table->unsignedTinyInteger('periodo');
            $table->decimal('imss', 14, 2)->default(0);
            $table->decimal('rcv', 14, 2)->default(0);
            $table->decimal('infonavit', 14, 2)->default(0);
            $table->decimal('isn_base', 14, 2)->default(0);
            $table->decimal('isn_tasa', 6, 3)->default(0);
            $table->decimal('isn', 14, 2)->default(0);
            $table->decimal('cuota_obrera', 14, 2)->default(0);
            $table->decimal('credito_infonavit', 14, 2)->default(0);
            $table->date('fecha_pago')->nullable();
            $table->foreignId('poliza_id')->nullable()->constrained('polizas')->nullOnDelete();
            $table->foreignId('poliza_pago_id')->nullable()->constrained('polizas')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contribuyente_id', 'ejercicio', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuotas_patronales');
    }
};
