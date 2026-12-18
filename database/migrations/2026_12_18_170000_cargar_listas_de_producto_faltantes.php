<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * En producción la migración anterior corrió con la configuración en caché (sin «listas») y solo cargó los ambientes.
     * Aquí se lee el archivo directamente y se completan las listas que estén vacías; las demás no se tocan.
     */
    public function up(): void
    {
        $config = require config_path('kyrios.php');
        $ahora = now();

        foreach ($config['listas'] as $lista => $datos) {
            if (DB::table('opciones_producto')->where('lista', $lista)->exists()) {
                continue;
            }
            DB::table('opciones_producto')->insert(array_map(fn ($v, $i) => [
                'lista' => $lista, 'valor' => $v, 'estado' => 'activo', 'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora,
            ], $datos['valores'], array_keys($datos['valores'])));
        }
    }

    public function down(): void
    {
        // Las opciones se gestionan desde el sistema: no se borran al revertir
    }
};
