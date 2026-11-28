<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marcación desde «otro lugar»: una visita puntual a un sitio que no está entre los lugares de trabajo frecuentes.
 * Solo lleva la foto del lugar, la ubicación y, si la persona quiere, una descripción corta.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('asistencia_marcaciones', function (Blueprint $table) {
            $table->boolean('lugar_ocasional')->default(false);
            $table->string('lugar_descripcion', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('asistencia_marcaciones', fn (Blueprint $t) => $t->dropColumn(['lugar_ocasional', 'lugar_descripcion']));
    }
};
