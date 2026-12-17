<?php

namespace App\Support;

/** Nombres de personas y empresas con solo la inicial de cada palabra en mayúscula («JUAN PEREZ» → «Juan Perez»). */
class NombrePropio
{
    /** Siglas societarias que se conservan en mayúscula. */
    private const SIGLAS = ['S.A.C.', 'S.A.C', 'S.A.A.', 'S.A.', 'S.R.L.', 'S.R.L', 'E.I.R.L.', 'E.I.R.L', 'S.A.S.', 'SAC', 'SAA', 'SRL', 'EIRL', 'SCRL', 'S.C.R.L.', 'SA', 'SAS', 'EPS', 'ONG', 'AFP', 'UNI', 'PUCP', 'UPC'];

    public static function formatear(?string $texto): ?string
    {
        if ($texto === null) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($t === '') {
            return $texto === '' ? '' : null;
        }
        // Sin mayúsculas ni minúsculas que cuidar (RUC, teléfonos…): no se toca
        if (!preg_match('/\p{L}/u', $t)) {
            return $t;
        }

        $palabras = preg_split('/( |-|\/|\(|\)|")/u', mb_strtolower($t), -1, PREG_SPLIT_DELIM_CAPTURE);
        $siglas = array_flip(array_map('mb_strtolower', self::SIGLAS));
        $out = '';
        foreach ($palabras as $p) {
            if ($p === '' || mb_strlen($p) === 0) {
                continue;
            }
            if (isset($siglas[$p])) {
                $out .= mb_strtoupper($p);
                continue;
            }
            // Apóstrofo: «o'brien» → «O'Brien»
            $out .= preg_replace_callback('/(^|\')(\p{L})/u', fn ($m) => $m[1] . mb_strtoupper($m[2]), $p);
        }

        return $out;
    }
}
