<?php

namespace App\Services;

use App\Models\Catalogo\Marca;
use App\Models\Catalogo\TipoLuminaria;
use App\Models\Catalogo\TipoProducto;
use Illuminate\Support\Facades\DB;

/**
 * Codificación KYRIOS:  KY-{tipo producto}{tipo luminaria}{marca}-{correlativo}
 *   Caso 1 (luminaria, emergencia, solares, recargables): KY-SO1404-0015
 *   Caso 2 (lámpara, cinta LED, accesorio, fuente, ...):  KY-LA0029-0004  (luminaria = "00")
 * El correlativo se reinicia por cada combinación tipo + luminaria + marca.
 */
class CodigoKyriosService
{
    public const PREFIJO = 'KY';
    public const SIN_VALOR = '00';

    public function prefijoPara(TipoProducto $tipo, ?TipoLuminaria $luminaria, ?Marca $marca): string
    {
        $lum = $tipo->usaTipoLuminaria() ? ($luminaria?->codigo ?: self::SIN_VALOR) : self::SIN_VALOR;

        return $tipo->codigo . $lum . ($marca?->codigo ?: self::SIN_VALOR);
    }

    /** Reserva el siguiente correlativo y devuelve [código completo, correlativo]. */
    public function generar(TipoProducto $tipo, ?TipoLuminaria $luminaria, ?Marca $marca): array
    {
        $prefijo = $this->prefijoPara($tipo, $luminaria, $marca);

        $correlativo = DB::transaction(function () use ($prefijo) {
            $fila = DB::table('correlativos_codigo')->where('prefijo', $prefijo)->lockForUpdate()->first();
            $siguiente = ($fila->ultimo ?? 0) + 1;

            // Los códigos se pueden editar a mano: se saltan los que ya estén puestos
            while ($this->estaEnUso($this->formatear($prefijo, $siguiente))) {
                $siguiente++;
            }

            if (!$fila) {
                DB::table('correlativos_codigo')->insert([
                    'prefijo' => $prefijo, 'ultimo' => $siguiente, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('correlativos_codigo')->where('id', $fila->id)
                    ->update(['ultimo' => $siguiente, 'updated_at' => now()]);
            }

            return $siguiente;
        });

        return [$this->formatear($prefijo, $correlativo), $correlativo];
    }

    private function estaEnUso(string $codigo): bool
    {
        return DB::table('productos')->where('codigo', $codigo)->exists()
            || DB::table('producto_variantes')->where('codigo_kyrios', $codigo)->orWhere('sku', $codigo)->exists();
    }

    /** Número final de un código Kyrios escrito a mano (null si no sigue el formato). */
    public function correlativoDe(string $codigo): ?int
    {
        return preg_match('/^' . self::PREFIJO . '-.+-(\d+)$/', $codigo, $m) ? (int) $m[1] : null;
    }

    /**
     * Cambia el código de un producto y de la variante que comparte ese mismo código.
     */
    public function cambiarCodigo(\App\Models\Producto $producto, string $nuevo): void
    {
        $anterior = $producto->codigo;
        if ($nuevo === $anterior) {
            return;
        }

        foreach ($producto->variantes()->where(fn ($q) => $q->where('codigo_kyrios', $anterior)->orWhere('sku', $anterior))->get() as $variante) {
            $this->cambiarCodigoVariante($variante, $nuevo);
        }
        $producto->forceFill(['codigo' => $nuevo])->save();
    }

    public function cambiarCodigoVariante(\App\Models\ProductoVariante $variante, string $nuevo): void
    {
        $anterior = $variante->codigo_kyrios;
        $datos = ['codigo_kyrios' => $nuevo, 'correlativo' => $this->correlativoDe($nuevo) ?? $variante->correlativo];
        if ($variante->sku === $anterior) {
            $datos['sku'] = $nuevo;
        }
        $variante->forceFill($datos)->save();
    }

    public function formatear(string $prefijo, int $correlativo): string
    {
        return self::PREFIJO . '-' . $prefijo . '-' . str_pad((string) $correlativo, 4, '0', STR_PAD_LEFT);
    }
}
