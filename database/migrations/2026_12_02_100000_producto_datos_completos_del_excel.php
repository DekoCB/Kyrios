<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Columnas del Excel «Base de Productos» que no tenían dónde guardarse
        Schema::table('producto_variantes', function (Blueprint $table) {
            $table->decimal('largo', 10, 2)->nullable()->after('ancho');
            $table->decimal('salida', 10, 2)->nullable()->after('alto_suspendido');
            $table->string('incluye_lampara', 40)->nullable()->after('num_lamparas');
            $table->string('lumenes_nominal', 60)->nullable()->after('lumenes');
            $table->string('estado_registro', 60)->nullable()->after('codigo_excel');
            $table->string('estado_imagen', 60)->nullable()->after('estado_registro');
            $table->decimal('caja_lado_cm', 8, 2)->nullable()->after('medida_embalaje');
            $table->decimal('caja_ancho_cm', 8, 2)->nullable()->after('caja_lado_cm');
            $table->decimal('caja_alto_cm', 8, 2)->nullable()->after('caja_ancho_cm');
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->string('ugr', 20)->nullable()->after('cri');
            $table->json('ambientes')->nullable()->after('tipos_proyecto'); // {"residencial": ["Fachada", "Sala", …], "oficina": […]}
        });
    }

    public function down(): void
    {
        Schema::table('producto_variantes', function (Blueprint $table) {
            $table->dropColumn(['largo', 'salida', 'incluye_lampara', 'lumenes_nominal', 'estado_registro', 'estado_imagen', 'caja_lado_cm', 'caja_ancho_cm', 'caja_alto_cm']);
        });
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn(['ugr', 'ambientes']);
        });
    }
};
