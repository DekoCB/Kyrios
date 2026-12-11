<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cumpleaños escritos libremente en el calendario del dashboard (equipo o cliente) y eventos importantes de la empresa (cenas, fiestas…). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendario_registros', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20); // cumple_equipo | cumple_cliente | evento
            $table->string('nombre', 150);
            $table->date('fecha'); // en los cumpleaños solo importan el día y el mes
            $table->time('hora')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tipo', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendario_registros');
    }
};
