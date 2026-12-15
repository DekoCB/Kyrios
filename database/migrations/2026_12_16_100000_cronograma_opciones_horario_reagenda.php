<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de programas: tipos de programa y orígenes (venta, auspicio…) administrables con su color,
 * hora de inicio y de fin, y reagendado con historial básico.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cronograma_opciones')) {
            Schema::create('cronograma_opciones', function (Blueprint $table) {
                $table->id();
                $table->string('grupo', 20);               // tipo | origen
                $table->string('clave', 40);
                $table->string('nombre', 80);
                $table->string('color', 7)->nullable();    // #RRGGBB (solo los tipos)
                $table->unsignedSmallInteger('orden')->default(0);
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->unique(['grupo', 'clave']);
            });
        }

        $ahora = now();
        $base = [
            ['tipo', 'instalacion', 'Instalación en clientes', '#9DC3E6', 1],
            ['tipo', 'entrega', 'Entregas', '#F4B183', 2],
            ['tipo', 'mantenimiento', 'Mantenimiento o servicios a clientes en almacén', '#A9D18E', 3],
            ['tipo', 'tarea', 'Tareas internas y externas', '#FFD966', 4],
            ['origen', 'venta', 'Venta relacionada', null, 1],
            ['origen', 'auspicio', 'Auspicio', null, 2],
            ['origen', 'consignacion', 'Consignación', null, 3],
            ['origen', 'donacion', 'Donación', null, 4],
        ];
        foreach ($base as [$grupo, $clave, $nombre, $color, $orden]) {
            if (!DB::table('cronograma_opciones')->where('grupo', $grupo)->where('clave', $clave)->exists()) {
                DB::table('cronograma_opciones')->insert(compact('grupo', 'clave', 'nombre', 'color', 'orden') + ['activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
            }
        }

        // El tipo deja de ser una lista fija para poder administrarse
        Schema::table('cronograma_eventos', function (Blueprint $table) {
            $table->string('tipo', 40)->change();
        });

        Schema::table('cronograma_eventos', function (Blueprint $table) {
            if (!Schema::hasColumn('cronograma_eventos', 'hora_fin')) {
                $table->time('hora_fin')->nullable()->after('hora');
            }
            if (!Schema::hasColumn('cronograma_eventos', 'origen')) {
                $table->string('origen', 40)->nullable()->after('tipo');
            }
            if (!Schema::hasColumn('cronograma_eventos', 'fecha_original')) {
                $table->date('fecha_original')->nullable()->after('fecha');
                $table->unsignedSmallInteger('reagendaciones')->default(0)->after('fecha_original');
                $table->string('motivo_reagenda', 255)->nullable()->after('reagendaciones');
            }
        });

        // Lo que ya tenía una venta se marca como «Venta relacionada»
        DB::table('cronograma_eventos')->whereNotNull('venta_id')->whereNull('origen')->update(['origen' => 'venta']);
    }

    public function down(): void
    {
        Schema::table('cronograma_eventos', function (Blueprint $table) {
            $table->dropColumn(['hora_fin', 'origen', 'fecha_original', 'reagendaciones', 'motivo_reagenda']);
        });
        Schema::dropIfExists('cronograma_opciones');
    }
};
