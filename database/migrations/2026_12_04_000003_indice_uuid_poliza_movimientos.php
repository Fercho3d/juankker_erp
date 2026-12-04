<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cada CFDI importado busca si ya está en una póliza (importada de otro sistema). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poliza_movimientos', fn (Blueprint $t) => $t->index('uuid'));
    }

    public function down(): void
    {
        Schema::table('poliza_movimientos', fn (Blueprint $t) => $t->dropIndex(['uuid']));
    }
};
