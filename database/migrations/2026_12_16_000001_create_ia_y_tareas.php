<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->decimal('ia_saldo', 12, 4)->default(0);       // recargas, no vence
            $table->decimal('ia_cupo', 12, 4)->default(0);        // lo que queda del cupo del mes
            $table->char('ia_cupo_periodo', 7)->nullable();       // AAAA-MM del cupo
        });

        // Todo lo que entra y sale del saldo de IA, con lo que costó a AWS.
        Schema::create('ia_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tipo', 12); // cupo, recarga, consumo, ajuste
            $table->string('origen', 12)->nullable(); // chat, tarea
            $table->decimal('monto', 12, 4); // pesos; negativo en consumo
            $table->decimal('costo_usd', 12, 6)->nullable();
            $table->decimal('tipo_cambio', 10, 4)->nullable();
            $table->string('modelo', 60)->nullable();
            $table->unsignedInteger('tokens_entrada')->default(0);
            $table->unsignedInteger('tokens_salida')->default(0);
            $table->unsignedInteger('tokens_cache')->default(0);
            $table->string('referencia', 120)->nullable()->index();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('ia_conversaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('titulo', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('ia_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversacion_id')->constrained('ia_conversaciones')->cascadeOnDelete();
            $table->string('rol', 10); // user, assistant
            $table->text('texto');
            $table->json('herramientas')->nullable(); // las que usó para contestar
            $table->decimal('costo', 10, 4)->nullable(); // pesos cobrados
            $table->timestamps();
        });

        Schema::create('tareas_programadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 120);
            $table->string('tipo', 12); // reporte, ia, recordatorio
            $table->string('herramienta', 60)->nullable();
            $table->json('parametros')->nullable();
            $table->text('instrucciones')->nullable();
            $table->string('frecuencia', 12); // una_vez, cada_hora, diaria, semanal, mensual
            $table->string('hora', 5)->default('08:00');
            $table->unsignedTinyInteger('dia')->nullable(); // 1-7 (lunes=1) o 1-28
            $table->timestamp('proxima_at')->nullable()->index();
            $table->timestamp('ultima_at')->nullable();
            $table->boolean('activa')->default(true);
            $table->boolean('avisar_correo')->default(true);
            $table->timestamps();
        });

        Schema::create('tarea_ejecuciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarea_id')->constrained('tareas_programadas')->cascadeOnDelete();
            $table->string('estado', 12)->default('en_cola'); // en_cola, corriendo, ok, error
            $table->longText('resultado')->nullable();
            $table->decimal('costo', 10, 4)->nullable();
            $table->timestamp('empezo_at')->nullable();
            $table->timestamp('termino_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarea_ejecuciones');
        Schema::dropIfExists('tareas_programadas');
        Schema::dropIfExists('ia_mensajes');
        Schema::dropIfExists('ia_conversaciones');
        Schema::dropIfExists('ia_movimientos');
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn(['ia_saldo', 'ia_cupo', 'ia_cupo_periodo']));
    }
};
