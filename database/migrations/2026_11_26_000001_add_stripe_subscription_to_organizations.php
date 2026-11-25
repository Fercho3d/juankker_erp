<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('stripe_subscription_id', 64)->nullable()->after('stripe_id')->index();
            $table->string('subscription_ciclo', 10)->nullable()->after('subscription_ends_at'); // mensual | anual
            $table->boolean('cancel_at_period_end')->default(false)->after('subscription_ciclo');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['stripe_subscription_id', 'subscription_ciclo', 'cancel_at_period_end']);
        });
    }
};
