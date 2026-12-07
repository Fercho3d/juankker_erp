<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Listado del artículo 69-B del CFF (operaciones inexistentes), copia local de la lista pública del SAT. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sat_lista_69b', function (Blueprint $table) {
            $table->id();
            $table->string('rfc', 13)->unique();
            $table->string('nombre', 300);
            $table->string('situacion', 30);
            $table->date('presunto_at')->nullable();
            $table->date('desvirtuado_at')->nullable();
            $table->date('definitivo_at')->nullable();
            $table->date('sentencia_at')->nullable();
        });
        Schema::create('sat_listas', function (Blueprint $table) {
            $table->string('lista', 20)->primary();
            $table->string('actualizada_al', 120)->nullable();
            $table->unsignedInteger('registros')->default(0);
            $table->timestamp('descargada_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sat_listas');
        Schema::dropIfExists('sat_lista_69b');
    }
};
