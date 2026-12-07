<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Las respuestas de prospectos se guardaban con la hora del remitente (México,
 * UTC−6) en lugar de UTC. Se corrigen las que entraron con ese desfase: las
 * leídas entre 5¾ y 6¼ horas "después" de su hora (el buzón se lee cada 10 min).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('crm_activities')->whereNotNull('mensaje_id')->whereNotNull('completada_at')->orderBy('id')
            ->get(['id', 'lead_id', 'completada_at', 'created_at'])
            ->each(function ($a) {
                $hora = Carbon::parse($a->completada_at);
                $minutos = $hora->diffInMinutes(Carbon::parse($a->created_at), false);
                if ($minutos < 345 || $minutos > 375) {
                    return;
                }
                $utc = $hora->copy()->addHours(6)->toDateTimeString();
                DB::table('crm_activities')->where('id', $a->id)->update(['completada_at' => $utc]);
                DB::table('leads')->where('id', $a->lead_id)->where('ultimo_contacto_at', $a->completada_at)->update(['ultimo_contacto_at' => $utc]);
            });
    }

    public function down(): void {}
};
