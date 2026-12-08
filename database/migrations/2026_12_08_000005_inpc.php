<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** INPC que `inpc:traer` baja del DOF (los anteriores siguen en config/inpc.php). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inpc', function (Blueprint $table) {
            $table->id();
            $table->char('periodo', 7)->unique(); // 2026-11
            $table->decimal('valor', 9, 3);
            $table->unsignedBigInteger('nota_dof')->nullable();
            $table->date('publicado_el')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inpc');
    }
};
