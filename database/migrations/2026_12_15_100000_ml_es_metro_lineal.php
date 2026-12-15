<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** «ML» es metro lineal (cintas LED, perfiles), no mililitro. */
return new class extends Migration {
    public function up(): void
    {
        DB::table('unidades_medida')->where('abreviatura', 'ML')->where('nombre', 'Mililitro')
            ->update(['nombre' => 'Metro lineal', 'categoria' => 'longitud']);
    }

    public function down(): void
    {
        DB::table('unidades_medida')->where('abreviatura', 'ML')->where('nombre', 'Metro lineal')
            ->update(['nombre' => 'Mililitro', 'categoria' => 'volumen']);
    }
};
