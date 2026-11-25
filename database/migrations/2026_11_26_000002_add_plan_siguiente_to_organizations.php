<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cambio a un plan menor programado para la renovación (Stripe lo aplica con una programación).
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('plan_siguiente', 30)->nullable()->after('cancel_at_period_end');
            $table->string('ciclo_siguiente', 10)->nullable()->after('plan_siguiente');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['plan_siguiente', 'ciclo_siguiente']);
        });
    }
};
