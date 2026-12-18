<?php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Una opción de una lista desplegable del producto (línea, material, voltaje, ambiente…). El producto guarda el texto. */
class OpcionProducto extends Model
{
    protected $table = 'opciones_producto';

    protected $fillable = ['lista', 'valor', 'estado', 'orden'];

    /** clave => título de todas las listas que se pueden gestionar. */
    public static function titulos(): array
    {
        $titulos = array_map(fn ($l) => $l['titulo'], (array) config('kyrios.listas'));
        foreach (array_keys((array) config('kyrios.ambientes')) as $sector) {
            $titulos['ambiente_' . $sector] = 'Ambientes: ' . config("kyrios.tipos_proyecto.{$sector}", $sector);
        }

        return $titulos;
    }

    /** lista => [valores activos], en su orden. */
    public static function activas(): array
    {
        return static::query()->where('estado', 'activo')->orderBy('orden')->orderBy('id')->get(['lista', 'valor'])
            ->groupBy('lista')->map(fn ($g) => $g->pluck('valor')->all())->all();
    }

    /** sector => [ambientes]. Con $soloActivos = false incluye los desactivados (para validar lo ya marcado). */
    public static function ambientes(bool $soloActivos = true): array
    {
        $filas = static::query()->where('lista', 'like', 'ambiente%')->when($soloActivos, fn ($q) => $q->where('estado', 'activo'))
            ->orderBy('orden')->orderBy('id')->get(['lista', 'valor'])->groupBy('lista');

        $r = [];
        foreach (array_keys((array) config('kyrios.tipos_proyecto')) as $sector) {
            $r[$sector] = $filas->get('ambiente_' . $sector)?->pluck('valor')->all() ?? [];
        }

        return $r;
    }

    /** «Si», «SÍ» y «si» son lo mismo; «3000.00» y «3000» también. */
    public static function normalizar($valor): string
    {
        $t = Str::lower(Str::ascii(trim(preg_replace('/\s+/', ' ', (string) $valor))));

        return preg_match('/^-?\d+\.\d+$/', $t) ? rtrim(rtrim($t, '0'), '.') : $t;
    }

    /**
     * Pares [valor, etiqueta] para un <select>. Los datos ya registrados ($actuales) siempre quedan como opción,
     * con su texto exacto, para que al guardar no se pierdan aunque no estén en la lista.
     */
    public static function paraSelect(array $lista, iterable $actuales = []): array
    {
        $pares = array_map(fn ($v) => [(string) $v, (string) $v], array_values($lista));
        $usadas = [];
        foreach ($actuales as $actual) {
            $actual = (string) $actual;
            if ($actual === '' || in_array($actual, array_column($pares, 0), true)) {
                continue;
            }
            foreach ($pares as $i => [$valor]) {
                if (!isset($usadas[$i]) && self::normalizar($valor) === self::normalizar($actual)) {
                    $pares[$i][0] = $actual;
                    $usadas[$i] = true;
                    continue 2;
                }
            }
            $pares[] = [$actual, $actual . ' (no está en la lista)'];
        }

        return $pares;
    }
}
