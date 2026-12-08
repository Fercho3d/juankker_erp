<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Giro del contribuyente: con qué plantilla de cuentas arrancó (`Catalogo::GIROS`). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribuyentes', fn (Blueprint $t) => $t->string('giro', 30)->nullable()->after('regimen_fiscal'));
    }

    public function down(): void
    {
        Schema::table('contribuyentes', fn (Blueprint $t) => $t->dropColumn('giro'));
    }
};
