<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Feriados añadidos a voluntad en el calendario: de una sola fecha o que se repiten cada año. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendario_registros', fn (Blueprint $table) => $table->boolean('anual')->default(false)->after('hora'));
    }

    public function down(): void
    {
        Schema::table('calendario_registros', fn (Blueprint $table) => $table->dropColumn('anual'));
    }
};
