<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marcas 31 a 54 de la lista del Excel (las 30 primeras ya estaban en el catálogo). */
    private const MARCAS = [
        '31' => 'NARVA', '32' => 'PASSUN', '33' => 'COSLITE', '34' => 'ILUMITEC', '35' => 'NHB', '36' => 'OPALUX', '37' => 'LIGHTECH', '38' => 'ALPHA',
        '39' => 'BLV', '40' => 'CH', '41' => 'DIXON', '42' => 'EVOLIGHT', '43' => 'GE', '44' => 'LED360', '45' => 'VELMAX', '46' => 'Vodloh',
        '47' => 'LAND LITE', '48' => 'Daoiko', '49' => 'Abatron lights', '50' => 'KHOR', '51' => 'Novalamp', '52' => 'RS', '53' => 'FIREFLY', '54' => 'Mejaran',
    ];

    public function up(): void
    {
        // Opciones de las listas desplegables del producto; Administración las gestiona
        Schema::create('opciones_producto', function (Blueprint $t) {
            $t->id();
            $t->string('lista', 60);
            $t->string('valor', 80);
            $t->string('estado', 10)->default('activo');
            $t->unsignedInteger('orden')->default(0);
            $t->timestamps();
            $t->unique(['lista', 'valor']);
        });

        $listas = array_map(fn ($l) => $l['valores'], (array) config('kyrios.listas'));
        foreach ((array) config('kyrios.ambientes') as $sector => $lugares) {
            $listas['ambiente_' . $sector] = $lugares;
        }
        $ahora = now();
        foreach ($listas as $lista => $valores) {
            DB::table('opciones_producto')->insert(array_map(fn ($v, $i) => [
                'lista' => $lista, 'valor' => $v, 'estado' => 'activo', 'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora,
            ], $valores, array_keys($valores)));
        }

        Schema::table('producto_variantes', function (Blueprint $t) {
            $t->string('lamparas_incluidas', 10)->nullable()->after('incluye_lampara');
        });

        // Solo se agregan las marcas que faltan; el código se asigna si nadie lo usa
        $existentes = DB::table('marcas')->pluck('nombre')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        foreach (self::MARCAS as $codigo => $nombre) {
            if (in_array(mb_strtolower($nombre), $existentes, true)) {
                continue;
            }
            DB::table('marcas')->insert([
                'nombre' => $nombre, 'codigo' => DB::table('marcas')->where('codigo', (string) $codigo)->exists() ? null : (string) $codigo,
                'estado' => 'activo', 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('producto_variantes', fn (Blueprint $t) => $t->dropColumn('lamparas_incluidas'));
        Schema::dropIfExists('opciones_producto');
    }
};
