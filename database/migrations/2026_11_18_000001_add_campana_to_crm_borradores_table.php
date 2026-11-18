<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Con qué campaña salió el primer correo, para que el seguimiento hable de lo mismo. */
    public function up(): void
    {
        Schema::table('crm_borradores', function (Blueprint $table) {
            $table->string('campana', 30)->nullable()->after('toque');
        });
    }

    public function down(): void
    {
        Schema::table('crm_borradores', function (Blueprint $table) {
            $table->dropColumn('campana');
        });
    }
};
