<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Catálogos y brochure: datos propios escritos para un producto y opción de ocultar su precio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogo_libro_items', function (Blueprint $table) {
            $table->json('extras')->nullable()->after('caracteristicas');
            $table->boolean('ocultar_precio')->default(false)->after('extras');
        });
    }

    public function down(): void
    {
        Schema::table('catalogo_libro_items', fn (Blueprint $table) => $table->dropColumn(['extras', 'ocultar_precio']));
    }
};
