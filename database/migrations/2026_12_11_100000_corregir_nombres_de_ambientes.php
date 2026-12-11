<?php

use App\Support\Ambientes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Corrige los nombres de los ambientes que vinieron del Excel con la cabecera abreviada o sin tilde («Recep», «Count», «Kitchene», «Jardin»…).
 * Antes de cambiar guarda en storage/app/respaldos el valor anterior de cada producto; el «down» lo restaura desde ese respaldo.
 */
return new class extends Migration
{
    private const RESPALDO = 'respaldos/ambientes_antes_de_corregir_nombres.json';

    public function up(): void
    {
        $antes = [];
        $cambios = 0;

        DB::table('productos')->whereNotNull('ambientes')->orderBy('id')->each(function ($fila) use (&$antes, &$cambios) {
            $actual = json_decode((string) $fila->ambientes, true);
            if (!is_array($actual)) {
                return;
            }
            $nuevo = Ambientes::corregir($actual);
            if ($nuevo !== $actual) {
                $antes[$fila->id] = $fila->ambientes;
                DB::table('productos')->where('id', $fila->id)->update(['ambientes' => json_encode($nuevo, JSON_UNESCAPED_UNICODE)]);
                $cambios++;
            }
        });

        if ($antes) {
            Storage::disk('local')->put(self::RESPALDO, json_encode($antes, JSON_UNESCAPED_UNICODE));
        }
    }

    public function down(): void
    {
        if (!Storage::disk('local')->exists(self::RESPALDO)) {
            return;
        }
        foreach ((array) json_decode(Storage::disk('local')->get(self::RESPALDO), true) as $id => $valor) {
            DB::table('productos')->where('id', $id)->update(['ambientes' => $valor]);
        }
    }
};
