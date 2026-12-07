<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activos_fijos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cfdi_contable_id')->nullable()->constrained('cfdis_contables')->nullOnDelete();
            $table->string('descripcion', 300);
            $table->string('tipo', 30);
            $table->decimal('tasa', 5, 2);
            $table->decimal('moi', 14, 2);
            $table->date('fecha_adquisicion');
            $table->date('inicio_uso');
            $table->date('baja_at')->nullable();
            $table->timestamps();
            $table->index(['contribuyente_id', 'inicio_uso']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activos_fijos');
    }
};
