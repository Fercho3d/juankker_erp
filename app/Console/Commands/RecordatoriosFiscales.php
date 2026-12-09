<?php

namespace App\Console\Commands;

use App\Mail\RecordatorioFiscalMail;
use App\Models\RecordatorioFiscal;
use App\Support\Herramientas\CalendarioFiscal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Manda a quien confirmó el calendario fiscal lo que vence este mes (una vez al mes). */
class RecordatoriosFiscales extends Command
{
    protected $signature = 'recordatorios:fiscales {--simular : Sólo dice a cuántos les tocaría}';

    protected $description = 'Correo mensual del calendario fiscal a los suscritos';

    public function handle(): int
    {
        $hoy = now('America/Mexico_City');
        $clave = $hoy->format('Y-m');
        $obligaciones = CalendarioFiscal::delMes($hoy->year, $hoy->month);
        $mes = CalendarioFiscal::mes($hoy->month).' '.$hoy->year;
        $pendientes = RecordatorioFiscal::activos()->where(fn ($q) => $q->whereNull('ultimo_envio')->orWhere('ultimo_envio', '<>', $clave));

        if ($this->option('simular')) {
            $this->info('Les tocaría a '.$pendientes->count().' ('.count($obligaciones).' obligaciones de '.$mes.').');

            return self::SUCCESS;
        }
        $enviados = 0;
        foreach ($pendientes->cursor() as $r) {
            try {
                Mail::to($r->email)->send(new RecordatorioFiscalMail($r, $obligaciones, null, $mes));
                $r->update(['ultimo_envio' => $clave]);
                $enviados++;
            } catch (Throwable $e) {
                $this->warn("{$r->email}: {$e->getMessage()}");
            }
        }
        $this->info("Enviados: {$enviados}");

        return self::SUCCESS;
    }
}
