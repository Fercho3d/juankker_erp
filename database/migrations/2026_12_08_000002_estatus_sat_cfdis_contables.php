<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cfdis_contables', function (Blueprint $table) {
            $table->string('estatus_sat', 20)->nullable()->after('estado');
            $table->timestamp('estatus_sat_at')->nullable()->after('estatus_sat');
            $table->index(['contribuyente_id', 'estatus_sat']);
            $table->index('estatus_sat_at');
        });
    }

    public function down(): void
    {
        Schema::table('cfdis_contables', function (Blueprint $table) {
            $table->dropIndex(['contribuyente_id', 'estatus_sat']);
            $table->dropIndex(['estatus_sat_at']);
            $table->dropColumn(['estatus_sat', 'estatus_sat_at']);
        });
    }
};
