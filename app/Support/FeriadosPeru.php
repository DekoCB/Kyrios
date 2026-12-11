<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Feriados nacionales del Perú (no laborables) de cualquier año: los de fecha fija y los de Semana Santa, que se calculan con la Pascua.
 * No incluye los «días no laborables» que el Gobierno declara año a año (feriados puente).
 */
class FeriadosPeru
{
    /** «mes-día» => nombre */
    private const FIJOS = [
        '01-01' => 'Año Nuevo',
        '05-01' => 'Día del Trabajo',
        '06-07' => 'Batalla de Arica y Día de la Bandera',
        '06-29' => 'San Pedro y San Pablo',
        '07-23' => 'Día de la Fuerza Aérea del Perú',
        '07-28' => 'Fiestas Patrias',
        '07-29' => 'Fiestas Patrias',
        '08-06' => 'Batalla de Junín',
        '08-30' => 'Santa Rosa de Lima',
        '10-08' => 'Combate de Angamos',
        '11-01' => 'Día de Todos los Santos',
        '12-08' => 'Inmaculada Concepción',
        '12-09' => 'Batalla de Ayacucho',
        '12-25' => 'Navidad',
    ];

    /** Domingo de Pascua (calendario gregoriano, algoritmo de Meeus/Jones/Butcher). */
    public static function pascua(int $anio): Carbon
    {
        $a = $anio % 19;
        $b = intdiv($anio, 100);
        $c = $anio % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($anio, $mes, $dia)->startOfDay();
    }

    /** @return array<string,string> fecha «Y-m-d» => nombre, ordenado por fecha */
    public static function delAnio(int $anio): array
    {
        $lista = [];
        foreach (self::FIJOS as $md => $nombre) {
            $lista["{$anio}-{$md}"] = $nombre;
        }
        $pascua = self::pascua($anio);
        $lista[$pascua->copy()->subDays(3)->toDateString()] = 'Jueves Santo';
        $lista[$pascua->copy()->subDays(2)->toDateString()] = 'Viernes Santo';
        ksort($lista);

        return $lista;
    }

    /** @return array<int,string> día => nombre de los feriados del mes */
    public static function delMes(int $anio, int $mes): array
    {
        $r = [];
        foreach (self::delAnio($anio) as $fecha => $nombre) {
            if ((int) substr($fecha, 5, 2) === $mes) {
                $r[(int) substr($fecha, 8, 2)] = $nombre;
            }
        }

        return $r;
    }
}
