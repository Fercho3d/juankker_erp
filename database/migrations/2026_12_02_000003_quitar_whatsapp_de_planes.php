<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** El WhatsApp con IA se apaga por ahora (falta la llave de Anthropic): sale del plan Profesional. */
    private const CON = ['Todo lo de Básico', 'Facturación CFDI 4.0 (timbres aparte)', 'CRM y seguimiento de prospectos', 'WhatsApp con IA', 'Contabilidad: descarga de facturas del SAT', 'Equipo y permisos por módulo'];

    private const SIN = ['Todo lo de Básico', 'Facturación CFDI 4.0 (timbres aparte)', 'CRM y seguimiento de prospectos', 'Contabilidad: descarga de facturas del SAT', 'Equipo y permisos por módulo'];

    public function up(): void
    {
        $this->cambiar(self::CON, self::SIN);
    }

    public function down(): void
    {
        $this->cambiar(self::SIN, self::CON);
    }

    private function cambiar(array $de, array $a): void
    {
        $plan = DB::table('plans')->where('key', 'profesional')->first();
        if ($plan && json_decode((string) $plan->features, true) === $de) {
            DB::table('plans')->where('key', 'profesional')->update(['features' => json_encode($a, JSON_UNESCAPED_UNICODE)]);
        }
    }
};
