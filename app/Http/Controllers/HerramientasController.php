<?php

namespace App\Http\Controllers;

use App\Support\Contable\Inpc;
use App\Support\Contable\Lista69B;
use App\Support\Herramientas\CalculosFiscales;
use App\Support\Herramientas\CalendarioFiscal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Herramientas fiscales gratuitas y sin cuenta (/herramientas): atraen visitas
 * de contadores y empresarios. Los cálculos van por POST para que los montos no
 * queden en la URL (ni en Analytics).
 */
class HerramientasController extends Controller
{
    /** Herramientas públicas: [ruta, ícono, título, descripción]. Las usan el índice y el pie de cada una. */
    public static function lista(): array
    {
        return [
            ['herramientas.lista69b', '🚩', __('Consulta de la lista 69-B'), __('¿Tu proveedor factura operaciones simuladas? Búscalo por RFC o nombre en la lista del SAT.')],
            ['herramientas.aguinaldo', '🎁', __('Calculadora de aguinaldo'), __('Cuánto te toca, cuánto está exento y cuánto ISR te retienen.')],
            ['herramientas.anual', '🧾', __('Declaración anual'), __('Estima si te sale saldo a favor o a pagar, y revisa si estás obligado a presentarla.')],
            ['herramientas.calendario', '📅', __('Calendario fiscal'), __('Fechas límite del SAT, el IMSS y el INFONAVIT, mes por mes, con recordatorio por correo.')],
            ['herramientas.tipo-cambio', '💵', __('Tipo de cambio del DOF'), __('El dólar oficial de cada día para tus obligaciones fiscales.')],
            ['herramientas.inpc', '📈', __('INPC y factor de actualización'), __('Tabla del índice de precios y el factor entre dos meses.')],
            ['directorio.index', '🏢', __('Directorio de contadores'), __('Despachos contables por estado y municipio.')],
        ];
    }

    public function index()
    {
        return view('herramientas.index');
    }

    public function lista69b(Request $request)
    {
        $resultados = null;
        $buscado = null;
        if ($request->isMethod('post')) {
            $buscado = trim((string) $request->validate(['q' => 'required|string|min:4|max:120'])['q']);
            $rfc = strtoupper(preg_replace('/[\s-]/', '', $buscado));
            $resultados = preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', $rfc)
                ? DB::table('sat_lista_69b')->where('rfc', $rfc)->get()
                : DB::table('sat_lista_69b')->where('nombre', 'like', '%'.addcslashes(mb_strtoupper($buscado), '%_\\').'%')->orderBy('nombre')->limit(25)->get();
        }

        return view('herramientas.lista-69b', ['estado' => Lista69B::estado(), 'resultados' => $resultados, 'buscado' => $buscado,
            'totales' => DB::table('sat_lista_69b')->selectRaw('situacion, COUNT(*) n')->groupBy('situacion')->pluck('n', 'situacion')]);
    }

    public function tipoCambio()
    {
        $filas = DB::table('tipos_cambio')->where('moneda', 'USD')->orderByDesc('fecha')->limit(30)->get();

        return view('herramientas.tipo-cambio', ['hoy' => $filas->first(), 'filas' => $filas,
            'promedio' => DB::table('tipos_cambio')->where('moneda', 'USD')->where('fecha', '>=', now()->startOfMonth()->toDateString())->avg('valor')]);
    }

    public function inpc(Request $request)
    {
        $todos = Inpc::todos();
        $factor = null;
        $datos = $request->validate(['desde' => 'nullable|date_format:Y-m', 'hasta' => 'nullable|date_format:Y-m']);
        if (($d = $datos['desde'] ?? null) && ($h = $datos['hasta'] ?? null) && isset($todos[$d], $todos[$h])) {
            [$antiguo, $reciente] = $d <= $h ? [$d, $h] : [$h, $d];
            $factor = ['desde' => $antiguo, 'hasta' => $reciente, 'valor' => floor($todos[$reciente] / $todos[$antiguo] * 10000) / 10000];
        }
        $ultimoAño = (int) substr((string) Inpc::ultimo(), 0, 4);

        return view('herramientas.inpc', ['todos' => $todos, 'años' => range($ultimoAño, max($ultimoAño - 5, 2018)), 'factor' => $factor]);
    }

    public function calendario(Request $request)
    {
        $año = (int) ($request->validate(['año' => 'nullable|integer|min:2025|max:2030'])['año'] ?? 0) ?: (int) now('America/Mexico_City')->year;
        $meses = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => CalendarioFiscal::delMes($año, $m)]);

        return view('herramientas.calendario', ['año' => $año, 'meses' => $meses, 'hoy' => now('America/Mexico_City')->startOfDay()]);
    }

    public function aguinaldo(Request $request)
    {
        $año = (int) now('America/Mexico_City')->year;
        $resultado = null;
        if ($request->isMethod('post')) {
            $d = $request->validate(['sueldo' => 'required|numeric|min:1|max:10000000', 'dias' => 'required|integer|min:15|max:365',
                'trabajados' => 'required|integer|min:1|max:365']);
            $resultado = CalculosFiscales::aguinaldo((float) $d['sueldo'], (int) $d['dias'], (int) $d['trabajados'], $año);
        }

        return view('herramientas.aguinaldo', ['año' => $año, 'resultado' => $resultado, 'uma' => CalculosFiscales::uma($año)]);
    }

    public function anual(Request $request)
    {
        $hoy = now('America/Mexico_City');
        $ejercicios = [$hoy->year - 1, $hoy->year];
        $resultado = null;
        if ($request->isMethod('post')) {
            $d = $request->validate(['ejercicio' => 'required|in:'.implode(',', $ejercicios), 'gravados' => 'required|numeric|min:0|max:100000000',
                'exentos' => 'nullable|numeric|min:0|max:100000000', 'retenido' => 'required|numeric|min:0|max:100000000',
                'deducciones' => 'nullable|numeric|min:0|max:100000000']);
            $resultado = CalculosFiscales::anual((float) $d['gravados'], (float) ($d['exentos'] ?? 0), (float) $d['retenido'],
                (float) ($d['deducciones'] ?? 0), (int) $d['ejercicio']);
        }

        return view('herramientas.anual', ['ejercicios' => $ejercicios, 'resultado' => $resultado,
            'vence' => CalendarioFiscal::habil(Carbon::create($hoy->month > 4 ? $hoy->year + 1 : $hoy->year, 4, 30)),
            'uma' => CalculosFiscales::uma($hoy->year)]);
    }
}
