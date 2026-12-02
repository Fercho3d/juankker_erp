<?php

use App\Support\Boveda;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * La e.firma pasa de archivos sueltos en storage/app/sat_efirma (el .key sin
 * cifrar) a la base, cifrada con la bóveda; los CSD y credenciales del PAC
 * pasan de APP_KEY a la bóveda. Después se borran los archivos.
 */
return new class extends Migration
{
    private const PAC = ['usuario', 'secreto', 'csd_cer', 'csd_key', 'csd_password'];

    public function up(): void
    {
        if (! Schema::hasColumn('sat_credenciales', 'cer')) { // MySQL no deshace DDL si algo falla después
            Schema::table('sat_credenciales', function (Blueprint $table) {
                $table->longText('cer')->nullable()->after('nombre');
                $table->longText('llave')->nullable()->after('cer');
            });
        }

        $disco = Storage::disk('local');
        foreach (DB::table('sat_credenciales')->get() as $c) {
            $cer = $c->cer_path && $disco->exists($c->cer_path) ? $disco->get($c->cer_path) : null;
            $key = $c->key_path && $disco->exists($c->key_path) ? $disco->get($c->key_path) : null;
            if (! $cer || ! $key) {
                DB::table('sat_credenciales')->where('id', $c->id)->delete(); // sin archivos no sirve

                continue;
            }

            DB::table('sat_credenciales')->where('id', $c->id)->update([
                'cer' => Boveda::cifrar($cer, 'sat_credenciales.cer'),
                'llave' => Boveda::cifrar($key, 'sat_credenciales.llave'),
                'key_password_encrypted' => $this->aBoveda($c->key_password_encrypted, 'sat_credenciales.key_password_encrypted'),
            ]);
        }

        Schema::table('sat_credenciales', fn (Blueprint $table) => $table->dropColumn(['cer_path', 'key_path']));
        $disco->deleteDirectory('sat_efirma');

        foreach (DB::table('pac_cuentas')->get() as $cuenta) {
            $cambios = [];
            foreach (self::PAC as $campo) {
                if ($cuenta->{$campo} !== null) {
                    $cambios[$campo] = $this->aBoveda($cuenta->{$campo}, "pac_cuentas.{$campo}");
                }
            }
            $cambios && DB::table('pac_cuentas')->where('id', $cuenta->id)->update($cambios);
        }
    }

    public function down(): void
    {
        Schema::table('sat_credenciales', function (Blueprint $table) {
            $table->string('cer_path')->nullable();
            $table->string('key_path')->nullable();
        });

        $disco = Storage::disk('local');
        foreach (DB::table('sat_credenciales')->get() as $c) {
            $cer = "sat_efirma/{$c->user_id}/efirma.cer";
            $key = "sat_efirma/{$c->user_id}/efirma.key";
            $disco->put($cer, Boveda::descifrar($c->cer, 'sat_credenciales.cer'));
            $disco->put($key, Boveda::descifrar($c->llave, 'sat_credenciales.llave'));
            DB::table('sat_credenciales')->where('id', $c->id)->update([
                'cer_path' => $cer, 'key_path' => $key,
                'key_password_encrypted' => Crypt::encryptString(Boveda::descifrar($c->key_password_encrypted, 'sat_credenciales.key_password_encrypted')),
            ]);
        }
        Schema::table('sat_credenciales', fn (Blueprint $table) => $table->dropColumn(['cer', 'llave']));

        foreach (DB::table('pac_cuentas')->get() as $cuenta) {
            $cambios = [];
            foreach (self::PAC as $campo) {
                if (Boveda::esSobre($cuenta->{$campo})) {
                    $cambios[$campo] = Crypt::encryptString(Boveda::descifrar($cuenta->{$campo}, "pac_cuentas.{$campo}"));
                }
            }
            $cambios && DB::table('pac_cuentas')->where('id', $cuenta->id)->update($cambios);
        }
    }

    private function aBoveda(string $valor, string $contexto): string
    {
        return Boveda::esSobre($valor) ? $valor : Boveda::cifrar(Crypt::decryptString($valor), $contexto);
    }
};
