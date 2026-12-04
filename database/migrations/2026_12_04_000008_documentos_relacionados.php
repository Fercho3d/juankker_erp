<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saldo por factura: lo que cada complemento de pago (DoctoRelacionado) y cada
 * nota de crédito (CfdiRelacionados 01) le aplica a una factura PPD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cfdi_documentos_relacionados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contribuyente_id')->constrained('contribuyentes')->cascadeOnDelete();
            $t->foreignId('cfdi_contable_id')->constrained('cfdis_contables')->cascadeOnDelete(); // el pago o la nota
            $t->string('tipo', 10); // pago | nota
            $t->string('uuid_documento', 36);
            $t->date('fecha');
            $t->unsignedSmallInteger('parcialidad')->nullable();
            $t->string('moneda', 3)->nullable();
            $t->decimal('saldo_anterior', 16, 2)->nullable();
            $t->decimal('importe', 16, 2)->nullable(); // en la moneda de la factura; null = nota con varias facturas
            $t->decimal('saldo_insoluto', 16, 2)->nullable();
            $t->timestamps();
            $t->index(['contribuyente_id', 'uuid_documento'], 'cfdi_docs_rel_contribuyente_uuid');
        });
        Schema::table('cfdis_contables', function (Blueprint $t) {
            $t->boolean('relacionados_leidos')->default(false)->after('pago');
        });
    }

    public function down(): void
    {
        Schema::table('cfdis_contables', fn (Blueprint $t) => $t->dropColumn('relacionados_leidos'));
        Schema::dropIfExists('cfdi_documentos_relacionados');
    }
};
