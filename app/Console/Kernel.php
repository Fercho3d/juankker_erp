<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Tareas programadas: cada minuto se encolan las que tocan y dos
        // trabajadores las corren a la vez (sin supervisor: viven ~1 minuto).
        $schedule->command('tareas:despachar')->everyMinute()->withoutOverlapping(5);
        foreach ([1, 2] as $n) {
            $schedule->command('queue:work '.config('queue.tareas')." --queue=tareas --stop-when-empty --max-time=55 --timeout=600 --name=tareas-{$n}")
                ->everyMinute()->withoutOverlapping(15)->runInBackground();
        }
        $schedule->command('crm:leer-respuestas')->everyTenMinutes()->withoutOverlapping(15); // un candado colgado no frena más de 15 min
        $schedule->command('cfdi:revisar-cancelaciones')->hourly()->withoutOverlapping();
        // Lista 69-B del SAT (EFOS): el SAT la publica cada pocas semanas
        $schedule->command('contpaqi:limpiar')->dailyAt('04:30')->timezone('America/Mexico_City');
        $schedule->command('cfdi:estatus-despacho')->dailyAt('03:00')->timezone('America/Mexico_City')->withoutOverlapping(120);
        $schedule->command('sat:lista-69b')->dailyAt('05:30')->timezone('America/Mexico_City')->withoutOverlapping();
        // De lunes a sábado: en Aguascalientes la mayoría de las empresas abre los sábados.
        $schedule->command('crm:enviar-diario --campana=software --campana=whatsapp --campana=transporte_carga --campana=agentes_carga --campana=despachos')
            ->days([Schedule::MONDAY, Schedule::TUESDAY, Schedule::WEDNESDAY, Schedule::THURSDAY, Schedule::FRIDAY, Schedule::SATURDAY])
            ->at('09:30')->timezone('America/Mexico_City')->withoutOverlapping();
        // Páginas web a negocios sin página propia, después del seguimiento.
        $schedule->command('crm:enviar-diario --campana=pagina_web')
            ->days([Schedule::MONDAY, Schedule::TUESDAY, Schedule::WEDNESDAY, Schedule::THURSDAY, Schedule::FRIDAY, Schedule::SATURDAY])
            ->at('10:15')->timezone('America/Mexico_City')->withoutOverlapping();
        // Después del envío del día: segundo y tercer correo a quien no contestó.
        $schedule->command('crm:seguimiento')
            ->days([Schedule::MONDAY, Schedule::TUESDAY, Schedule::WEDNESDAY, Schedule::THURSDAY, Schedule::FRIDAY, Schedule::SATURDAY])
            ->at('09:45')->timezone('America/Mexico_City')->withoutOverlapping();
        // Aviso de líneas de captura por vencer de declaraciones presentadas sin pagar
        $schedule->command('declaraciones:avisar-vencimientos')->dailyAt('08:00')->timezone('America/Mexico_City');
        // INPC del mes anterior: el INEGI lo publica en el DOF por el día 10 (sin publicación pendiente no consulta nada)
        // Resumen de pendientes del despacho a quien lo pidió, antes de que venzan las declaraciones (día 17)
        $schedule->command('despacho:resumen-pendientes')->monthlyOn(10, '08:00')->timezone('America/Mexico_City');
        $schedule->command('despacho:resumen-pendientes')->monthlyOn(15, '08:00')->timezone('America/Mexico_City');
        $schedule->command('tipo-cambio:traer')->twiceDailyAt(9, 13, 15)->timezone('America/Mexico_City')->withoutOverlapping();
        // Directorio de contadores: el DENUE cambia poco; una vez al mes, de madrugada
        $schedule->command('directorio:solicitudes')->hourly()->withoutOverlapping();
        $schedule->command('directorio:traer')->monthlyOn(5, '03:30')->timezone('America/Mexico_City')->withoutOverlapping(720)->runInBackground();
        $schedule->command('recordatorios:fiscales')->monthlyOn(1, '08:00')->timezone('America/Mexico_City')->withoutOverlapping();
        $schedule->command('inpc:traer')->dailyAt('11:00')->timezone('America/Mexico_City')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
