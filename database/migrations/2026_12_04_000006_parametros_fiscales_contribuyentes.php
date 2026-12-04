<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos de cada ejercicio que no salen de los CFDI y pide el papel de trabajo
 * de ISR e IVA: coeficiente de utilidad y pérdidas (personas morales), saldo a
 * favor de IVA al empezar el año, deducción ciega (arrendamiento).
 * {"2026": {"coeficiente": 0.0823, "perdidas": 0, "saldo_iva": 0, "deduccion_ciega": true}}
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribuyentes', function (Blueprint $t) {
            $t->json('parametros_fiscales')->nullable()->after('regimen_fiscal');
        });
    }

    public function down(): void
    {
        Schema::table('contribuyentes', function (Blueprint $t) {
            $t->dropColumn('parametros_fiscales');
        });
    }
};
