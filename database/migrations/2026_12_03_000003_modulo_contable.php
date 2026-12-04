<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo contable para despachos: cada organización lleva la contabilidad de
 * varios contribuyentes (RFC), con su catálogo, sus CFDI y sus pólizas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribuyentes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->string('rfc', 13);
            $t->string('razon_social');
            $t->string('regimen_fiscal', 3)->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->unique(['organization_id', 'rfc']);
        });

        Schema::create('cuentas_contables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('padre_id')->nullable()->constrained('cuentas_contables')->restrictOnDelete();
            $t->string('codigo', 30);
            $t->string('nombre');
            $t->string('codigo_agrupador', 10)->nullable();
            $t->char('naturaleza', 1);           // D deudora, A acreedora
            $t->unsignedTinyInteger('nivel')->default(1);
            $t->boolean('afectable')->default(true);
            $t->string('rol', 40)->nullable();    // para qué la usa la contabilización automática
            $t->string('rfc_tercero', 13)->nullable();
            $t->timestamps();
            $t->unique(['contribuyente_id', 'codigo']);
            $t->index(['contribuyente_id', 'rol']);
            $t->index(['contribuyente_id', 'padre_id', 'rfc_tercero']);
        });

        Schema::create('polizas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->char('tipo', 1);                  // I ingresos, E egresos, D diario
            $t->unsignedInteger('numero');
            $t->date('fecha');
            $t->unsignedSmallInteger('ejercicio');
            $t->unsignedTinyInteger('periodo');
            $t->string('concepto', 300);
            $t->string('origen', 10)->default('manual');
            $t->timestamps();
            $t->unique(['contribuyente_id', 'ejercicio', 'periodo', 'tipo', 'numero'], 'polizas_folio_unico');
        });

        Schema::create('poliza_movimientos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('poliza_id')->constrained('polizas')->cascadeOnDelete();
            $t->foreignId('cuenta_contable_id')->constrained('cuentas_contables')->restrictOnDelete();
            $t->unsignedSmallInteger('orden')->default(0);
            $t->string('concepto', 300)->nullable();
            $t->decimal('cargo', 16, 2)->default(0);
            $t->decimal('abono', 16, 2)->default(0);
            $t->string('uuid', 36)->nullable();
            $t->string('rfc', 13)->nullable();
            $t->timestamps();
        });

        Schema::create('cfdis_contables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->string('uuid', 36);
            $t->enum('direccion', ['emitida', 'recibida']);
            $t->char('tipo_comprobante', 1);
            $t->date('fecha');
            $t->string('rfc_emisor', 13);
            $t->string('nombre_emisor')->nullable();
            $t->string('rfc_receptor', 13);
            $t->string('nombre_receptor')->nullable();
            $t->string('uso_cfdi', 10)->nullable();
            $t->string('metodo_pago', 3)->nullable();
            $t->string('forma_pago', 2)->nullable();
            $t->string('moneda', 3)->default('MXN');
            $t->decimal('tipo_cambio', 12, 6)->default(1);
            $t->decimal('subtotal', 16, 2)->default(0);
            $t->decimal('descuento', 16, 2)->default(0);
            $t->decimal('iva_trasladado', 16, 2)->default(0);
            $t->decimal('iva_retenido', 16, 2)->default(0);
            $t->decimal('isr_retenido', 16, 2)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->json('pago')->nullable();         // totales del complemento de pago
            $t->enum('estado', ['pendiente', 'contabilizado', 'ignorado'])->default('pendiente');
            $t->string('motivo')->nullable();     // por qué sigue pendiente o se ignoró
            $t->foreignId('poliza_id')->nullable()->constrained('polizas')->nullOnDelete();
            $t->string('xml_path')->nullable();
            $t->timestamps();
            $t->unique(['contribuyente_id', 'uuid']);
            $t->index(['contribuyente_id', 'estado']);
            $t->index(['contribuyente_id', 'fecha']);
        });

        Schema::create('reglas_contables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->enum('direccion', ['emitida', 'recibida']);
            $t->string('rfc_tercero', 13)->nullable();
            $t->string('uso_cfdi', 10)->nullable();
            $t->foreignId('cuenta_contable_id')->constrained('cuentas_contables')->cascadeOnDelete();
            $t->timestamps();
            $t->index(['contribuyente_id', 'direccion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reglas_contables');
        Schema::dropIfExists('cfdis_contables');
        Schema::dropIfExists('poliza_movimientos');
        Schema::dropIfExists('polizas');
        Schema::dropIfExists('cuentas_contables');
        Schema::dropIfExists('contribuyentes');
    }
};
