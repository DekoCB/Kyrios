<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ficha técnica editada a mano: {"aplicaciones": "...", "filas": [{"k": "Acabado", "v": "gris"}], "imagenes": [12, 15]}; null = la automática
        Schema::table('producto_variantes', function (Blueprint $table) {
            $table->json('ficha_personalizada')->nullable();
        });
        Schema::table('productos', function (Blueprint $table) {
            $table->json('ficha_personalizada')->nullable(); // para productos sin variantes
        });
    }

    public function down(): void
    {
        Schema::table('producto_variantes', fn (Blueprint $t) => $t->dropColumn('ficha_personalizada'));
        Schema::table('productos', fn (Blueprint $t) => $t->dropColumn('ficha_personalizada'));
    }
};
