<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Edición individual de cada línea de la proforma: sus especificaciones y sus imágenes (null = las automáticas del producto)
        Schema::table('cotizacion_detalles', function (Blueprint $table) {
            $table->json('especificaciones')->nullable()->after('ambiente'); // [{"k": "Acabado", "v": "gris"}, …]
            $table->json('imagenes')->nullable()->after('especificaciones'); // [{"id": 12}, {"ruta": "cotizaciones/lineas/x.jpg"}, …]
        });
    }

    public function down(): void
    {
        Schema::table('cotizacion_detalles', function (Blueprint $table) {
            $table->dropColumn(['especificaciones', 'imagenes']);
        });
    }
};
