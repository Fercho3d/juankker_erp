<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conciliación bancaria del despacho: renglones del estado de cuenta de cada
 * cuenta de bancos y, del lado contable, a qué renglón quedó ligado cada
 * movimiento de póliza (uno o varios por depósito o retiro).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_bancarios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('cuenta_contable_id')->constrained('cuentas_contables')->cascadeOnDelete();
            $t->date('fecha');
            $t->string('descripcion', 300);
            $t->string('referencia', 60)->nullable();
            $t->decimal('deposito', 16, 2)->default(0);
            $t->decimal('retiro', 16, 2)->default(0);
            $t->decimal('saldo', 16, 2)->nullable();
            $t->char('huella', 40);                       // para no duplicar al volver a subir el estado de cuenta
            $t->string('conciliacion', 10)->nullable();  // auto | manual | registrada
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['contribuyente_id', 'huella']);
            $t->index(['contribuyente_id', 'cuenta_contable_id', 'fecha'], 'movimientos_bancarios_cuenta_fecha');
        });

        Schema::table('poliza_movimientos', function (Blueprint $t) {
            $t->foreignId('movimiento_bancario_id')->nullable()->after('rfc')->constrained('movimientos_bancarios')->nullOnDelete();
        });

        // Saldo final según el estado de cuenta, por cuenta y mes (si el archivo no lo trae, se captura)
        Schema::create('saldos_bancarios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('cuenta_contable_id')->constrained('cuentas_contables')->cascadeOnDelete();
            $t->unsignedSmallInteger('ejercicio');
            $t->unsignedTinyInteger('periodo');
            $t->decimal('saldo', 16, 2);
            $t->timestamps();
            $t->unique(['cuenta_contable_id', 'ejercicio', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::table('poliza_movimientos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('movimiento_bancario_id');
        });
        Schema::dropIfExists('saldos_bancarios');
        Schema::dropIfExists('movimientos_bancarios');
    }
};
