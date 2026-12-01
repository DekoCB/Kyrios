<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Etiquetas: el tipo de tarea (proyectos, visita a obra, reuniones…); se pueden añadir más desde el sistema
        Schema::create('tarea_etiquetas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->string('color', 12)->default('gris');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('etiqueta_tarea', function (Blueprint $table) {
            $table->foreignId('tarea_id')->constrained('tareas')->cascadeOnDelete();
            $table->foreignId('etiqueta_id')->constrained('tarea_etiquetas')->cascadeOnDelete();
            $table->primary(['tarea_id', 'etiqueta_id']);
        });

        // Las del protocolo de registro de tareas diarias
        $ahora = now();
        foreach ([['Proyectos', 'naranja'], ['Clientes', 'verde'], ['Visita a obra', 'amarillo'], ['Reunión con cliente', 'rojo'], ['Reunión interna', 'azul'], ['Apoyo externo', 'rosa'], ['Sistema de gestión', 'morado']] as $i => [$nombre, $color]) {
            DB::table('tarea_etiquetas')->insert(['nombre' => $nombre, 'color' => $color, 'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        Schema::table('tareas', function (Blueprint $table) {
            $table->date('fecha_inicio')->nullable()->after('fecha');
            $table->dateTime('vence_en')->nullable()->after('fecha_inicio');
            $table->string('repetir', 10)->default('nunca')->after('vence_en'); // nunca | diaria | semanal | mensual
            $table->unsignedInteger('recordar_min')->nullable()->after('repetir'); // avisar tantos minutos antes de vencer
            $table->timestamp('repeticion_creada_en')->nullable()->after('recordar_min');
            $table->decimal('horas_estimadas_total', 6, 2)->nullable()->after('repeticion_creada_en');
            $table->decimal('horas_estimadas_dia', 5, 2)->nullable()->after('horas_estimadas_total');
            $table->decimal('horas_empleadas', 6, 2)->default(0)->after('horas_estimadas_dia');
            $table->foreignId('cronograma_evento_id')->nullable()->after('horas_empleadas')->constrained('cronograma_eventos')->nullOnDelete();
            $table->index('vence_en');
        });

        // Checklist por grupos (con su fecha si la tarea dura varios días)
        Schema::create('tarea_grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarea_id')->constrained('tareas')->cascadeOnDelete();
            $table->string('titulo', 120);
            $table->date('fecha')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::table('tarea_items', function (Blueprint $table) {
            $table->foreignId('grupo_id')->nullable()->after('tarea_id')->constrained('tarea_grupos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tarea_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grupo_id');
        });
        Schema::dropIfExists('tarea_grupos');
        Schema::table('tareas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cronograma_evento_id');
            $table->dropIndex(['vence_en']);
            $table->dropColumn(['fecha_inicio', 'vence_en', 'repetir', 'recordar_min', 'repeticion_creada_en', 'horas_estimadas_total', 'horas_estimadas_dia', 'horas_empleadas']);
        });
        Schema::dropIfExists('etiqueta_tarea');
        Schema::dropIfExists('tarea_etiquetas');
    }
};
