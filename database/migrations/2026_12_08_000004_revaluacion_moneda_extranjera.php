<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tipo de cambio del pago, para la diferencia cambiaria realizada (se releen los pagos)
        Schema::table('cfdi_documentos_relacionados', function (Blueprint $table) {
            $table->decimal('equivalencia', 20, 10)->nullable()->after('importe');
            $table->decimal('tipo_cambio_pago', 20, 6)->nullable()->after('equivalencia');
        });
        DB::table('cfdis_contables')->where('tipo_comprobante', 'P')->update(['relacionados_leidos' => false]);

        // Tipos de cambio publicados en el DOF (públicos, no son de ninguna empresa)
        Schema::create('tipos_cambio', function (Blueprint $table) {
            $table->id();
            $table->string('moneda', 3);
            $table->date('fecha');
            $table->decimal('valor', 12, 6);
            $table->timestamps();
            $table->unique(['moneda', 'fecha']);
        });

        Schema::create('revaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribuyente_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ejercicio');
            $table->unsignedTinyInteger('periodo');
            $table->json('tipos');
            $table->decimal('utilidad', 14, 2)->default(0);
            $table->decimal('perdida', 14, 2)->default(0);
            $table->foreignId('poliza_id')->nullable()->constrained('polizas')->nullOnDelete();
            $table->foreignId('reversa_id')->nullable()->constrained('polizas')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contribuyente_id', 'ejercicio', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revaluaciones');
        Schema::dropIfExists('tipos_cambio');
        Schema::table('cfdi_documentos_relacionados', fn (Blueprint $t) => $t->dropColumn(['equivalencia', 'tipo_cambio_pago']));
    }
};
