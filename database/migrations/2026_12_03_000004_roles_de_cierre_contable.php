<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Las cuentas de resultado (304/305) de la plantilla ya creada reciben su rol para el cierre. */
return new class extends Migration
{
    private const ROLES = ['304-01' => 'utilidad_anteriores', '304-02' => 'perdida_anteriores', '305-01' => 'utilidad_ejercicio', '305-02' => 'perdida_ejercicio'];

    public function up(): void
    {
        foreach (self::ROLES as $codigo => $rol) {
            $yaTienen = DB::table('cuentas_contables')->where('rol', $rol)->pluck('contribuyente_id')->all();
            DB::table('cuentas_contables')->where('codigo', $codigo)->whereNull('rol')
                ->whereNotIn('contribuyente_id', $yaTienen)->update(['rol' => $rol]);
        }
    }

    public function down(): void
    {
        DB::table('cuentas_contables')->whereIn('rol', array_values(self::ROLES))->update(['rol' => null]);
    }
};
