<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Los estilos del Excel ya no son una lista fija: se ven, añaden, editan y eliminan desde el catálogo
        Schema::create('estilos_producto', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique(); // lo que se guarda en cada producto (productos.estilos)
            $table->string('nombre', 80);
            $table->string('estado', 10)->default('activo');
            $table->timestamps();
        });

        $ahora = now();
        $filas = [];
        foreach ((array) config('kyrios.estilos', []) as $slug => $nombre) {
            $filas[$slug] = ['slug' => $slug, 'nombre' => $nombre, 'estado' => 'activo', 'created_at' => $ahora, 'updated_at' => $ahora];
        }
        // Cualquier estilo que algún producto ya tenga y no esté en la lista se conserva con su nombre
        if (Schema::hasTable('productos') && Schema::hasColumn('productos', 'estilos')) {
            foreach (DB::table('productos')->whereNotNull('estilos')->pluck('estilos') as $json) {
                foreach ((array) json_decode((string) $json, true) as $slug) {
                    if (is_string($slug) && $slug !== '' && !isset($filas[$slug])) {
                        $filas[$slug] = ['slug' => $slug, 'nombre' => ucfirst(str_replace('-', ' ', $slug)), 'estado' => 'activo', 'created_at' => $ahora, 'updated_at' => $ahora];
                    }
                }
            }
        }
        if ($filas) {
            DB::table('estilos_producto')->insert(array_values($filas));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estilos_producto');
    }
};
