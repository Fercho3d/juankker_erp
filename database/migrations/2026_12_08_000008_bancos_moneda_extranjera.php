<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bancos en moneda extranjera: la moneda de la cuenta y, en cada movimiento
 * de póliza de esa cuenta, el importe en divisas y su tipo de cambio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas_contables', function (Blueprint $t) {
            $t->string('moneda', 3)->nullable()->after('naturaleza');
        });
        Schema::table('poliza_movimientos', function (Blueprint $t) {
            $t->string('moneda', 3)->nullable()->after('abono');
            $t->decimal('importe_me', 18, 2)->nullable()->after('moneda');
            $t->decimal('tipo_cambio', 14, 6)->nullable()->after('importe_me');
        });
    }

    public function down(): void
    {
        Schema::table('poliza_movimientos', fn (Blueprint $t) => $t->dropColumn(['moneda', 'importe_me', 'tipo_cambio']));
        Schema::table('cuentas_contables', fn (Blueprint $t) => $t->dropColumn('moneda'));
    }
};
