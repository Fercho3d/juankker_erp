<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Planes que sólo se contratan por año (Facturación: el paquete de timbres es anual).
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('solo_anual')->default(false)->after('precio_anual');
        });
        DB::table('plans')->where('key', 'facturacion')->update(['solo_anual' => true]);
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('solo_anual');
        });
    }
};
