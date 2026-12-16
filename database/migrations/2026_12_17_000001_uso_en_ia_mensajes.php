<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ia_mensajes', function (Blueprint $table) {
            $table->string('modelo', 80)->nullable()->after('costo');
            $table->unsignedInteger('tokens_entrada')->default(0)->after('modelo');
            $table->unsignedInteger('tokens_salida')->default(0)->after('tokens_entrada');
            $table->unsignedInteger('tokens_cache')->default(0)->after('tokens_salida');
        });
    }

    public function down(): void
    {
        Schema::table('ia_mensajes', function (Blueprint $table) {
            $table->dropColumn(['modelo', 'tokens_entrada', 'tokens_salida', 'tokens_cache']);
        });
    }
};
