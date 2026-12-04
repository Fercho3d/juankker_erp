<?php

use App\Support\Contable\ImportadorCfdi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** IVA por tasa de cada CFDI del despacho (para la DIOT), sacado otra vez del XML guardado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cfdis_contables', function (Blueprint $t) {
            $t->json('impuestos')->nullable()->after('total');
        });

        DB::table('cfdis_contables')->whereNotNull('xml_path')->orderBy('id')->chunkById(500, function ($cfdis) {
            foreach ($cfdis as $c) {
                if (! Storage::disk('local')->exists($c->xml_path)) {
                    continue;
                }
                $xml = Storage::disk('local')->get($c->xml_path);
                DB::table('cfdis_contables')->where('id', $c->id)->update(array_filter([
                    'impuestos' => json_encode(ImportadorCfdi::desglose($xml)),
                    'pago' => $c->tipo_comprobante === 'P' ? json_encode(ImportadorCfdi::pago($xml)) : null,
                ]));
            }
        });
    }

    public function down(): void
    {
        Schema::table('cfdis_contables', fn (Blueprint $t) => $t->dropColumn('impuestos'));
    }
};
