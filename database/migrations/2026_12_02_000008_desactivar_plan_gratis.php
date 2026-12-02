<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sin plan gratis: al vencer la prueba o terminar la suscripción la cuenta
     * se suspende (su información se conserva) hasta que contrate. Se vuelve a
     * encender marcando el plan como activo en /superadmin/planes.
     */
    public function up(): void
    {
        DB::table('plans')->where('key', 'gratis')->update(['activo' => false, 'visible' => false]);
    }

    public function down(): void
    {
        DB::table('plans')->where('key', 'gratis')->update(['activo' => true, 'visible' => true]);
    }
};
