<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Datos que faltan en un producto y que una persona revisó a mano y confirmó (por ejemplo «este producto no lleva código SUNAT»). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('productos', 'datos_confirmados')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->json('datos_confirmados')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('datos_confirmados');
        });
    }
};
