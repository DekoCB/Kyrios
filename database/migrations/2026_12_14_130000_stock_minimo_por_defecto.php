<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stock bajo = quedan entre 1 y el mínimo del producto. El mínimo de partida es 2 (editable en cada producto).
 * Solo se tocan los productos: el mínimo de cada variante (avisos) se sigue poniendo a mano.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('productos')->where('stock_minimo', 0)->update(['stock_minimo' => 2]);
    }

    public function down(): void
    {
        // No se deshace: no hay forma de distinguir los 2 puestos a mano.
    }
};
