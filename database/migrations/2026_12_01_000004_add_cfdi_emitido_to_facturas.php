<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `facturas` guardaba sólo los XML del SAT de cada usuario (contabilidad).
     * Ahora también los CFDI que la empresa timbra desde el ERP: van con su
     * organización, la venta y el cliente de origen, y los datos del timbre.
     */
    public function up(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('origen', 10)->default('sat')->after('organization_id'); // sat | erp
            $table->foreignId('client_id')->nullable()->after('origen')->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
            $table->string('estatus_cfdi', 30)->nullable()->after('uuid'); // timbrada | cancelada | cancelacion_pendiente
            $table->string('serie', 25)->nullable()->after('estatus_cfdi');
            $table->string('folio', 40)->nullable()->after('serie');
            $table->string('regimen_fiscal_receptor', 3)->nullable()->after('nombre_receptor');
            $table->string('cp_receptor', 5)->nullable()->after('regimen_fiscal_receptor');
            $table->json('conceptos')->nullable()->after('total');
            $table->text('sello_sat')->nullable();
            $table->string('no_certificado_sat', 20)->nullable();
            $table->timestamp('fecha_timbrado')->nullable();
            $table->string('motivo_cancelacion', 2)->nullable();
            $table->string('folio_sustitucion', 36)->nullable();
            $table->timestamp('cancelada_at')->nullable();
            $table->index(['organization_id', 'origen']);
        });

        // Las que ya existían son del SAT: su empresa es la de su usuario.
        DB::table('facturas')->whereNull('organization_id')->update([
            'organization_id' => DB::raw('(select organization_id from users where users.id = facturas.user_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            // Primero las llaves foráneas: el índice compuesto las respalda.
            $table->dropForeign(['organization_id']);
            $table->dropForeign(['client_id']);
            $table->dropForeign(['sale_id']);
            $table->dropIndex(['organization_id', 'origen']);
            $table->dropColumn(['organization_id', 'client_id', 'sale_id', 'origen', 'estatus_cfdi', 'serie', 'folio', 'regimen_fiscal_receptor', 'cp_receptor', 'conceptos',
                'sello_sat', 'no_certificado_sat', 'fecha_timbrado', 'motivo_cancelacion', 'folio_sustitucion', 'cancelada_at']);
        });
    }
};
