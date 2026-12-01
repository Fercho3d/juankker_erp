<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuenta con el PAC por empresa. Cada RFC se contrata aparte con el PAC
     * (paquete de timbres), así que el timbrado lo habilita el superadmin, no el
     * plan. Credenciales y CSD van cifrados (cast `encrypted`).
     */
    public function up(): void
    {
        Schema::create('pac_cuentas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('proveedor', 20)->default('dinvbox');
            $table->string('ambiente', 12)->default('pruebas'); // pruebas | produccion
            $table->string('modo', 4)->default('txt');          // txt | xml
            // Emisor tal como está dado de alta en el SAT y en el PAC
            $table->string('rfc', 13);
            $table->string('razon_social', 254);
            $table->string('regimen_fiscal', 3);
            $table->string('codigo_postal', 5);                  // lugar de expedición
            $table->string('serie', 25)->default('A');
            $table->unsignedInteger('folio_siguiente')->default(1);
            // Credenciales del PAC
            $table->text('usuario')->nullable();
            $table->text('secreto')->nullable();                 // contraseña o token
            // CSD (sólo si el modo lo requiere): contenido en base64, cifrado
            $table->longText('csd_cer')->nullable();
            $table->longText('csd_key')->nullable();
            $table->text('csd_password')->nullable();
            $table->string('csd_no_certificado', 20)->nullable();
            $table->date('csd_vigencia')->nullable();
            // Paquete de timbres
            $table->unsignedInteger('timbres_contratados')->default(0);
            $table->unsignedInteger('timbres_usados')->default(0);
            $table->date('vigencia_hasta')->nullable();
            $table->timestamp('alerta_80_at')->nullable();
            $table->timestamp('alerta_95_at')->nullable();
            $table->boolean('activo')->default(false);
            $table->timestamp('alta_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pac_cuentas');
    }
};
