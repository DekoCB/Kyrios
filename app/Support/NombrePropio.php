<?php

namespace App\Support;

/** Nombres de personas y empresas con solo la inicial de cada palabra en mayúscula («JUAN PEREZ» → «Juan Perez»). */
class NombrePropio
{
    /** Siglas societarias que se conservan en mayúscula. */
    private const SIGLAS = ['S.A.C.', 'S.A.C', 'S.A.A.', 'S.A.', 'S.R.L.', 'S.R.L', 'E.I.R.L.', 'E.I.R.L', 'S.A.S.', 'SAC', 'SAA', 'SRL', 'EIRL', 'SCRL', 'S.C.R.L.', 'SA', 'SAS', 'EPS', 'ONG', 'AFP', 'UNI', 'PUCP', 'UPC'];

    /**
     * ¿Es una razón social? (RUC que empieza con 20, o el nombre trae sigla/forma societaria).
     * Las razones sociales se dejan tal cual; solo los nombres ordinarios llevan inicial en mayúscula.
     */
    public static function esRazonSocial(?string $nombre, ?string $documento = null): bool
    {
        if (preg_match('/^20\d{9}$/', preg_replace('/\D/', '', (string) $documento))) {
            return true;
        }

        return (bool) preg_match(
            '/(^|[\s(\-])(S\.?\s?A\.?\s?C\.?|S\.?\s?A\.?\s?A\.?|S\.?\s?A\.?\s?S\.?|S\.?\s?R\.?\s?L\.?|E\.?\s?I\.?\s?R\.?\s?L\.?|S\.?\s?C\.?\s?R\.?\s?L\.?|S\.?\s?A\.?|S\.?\s?L\.?|EIRL|SOCIEDAD|ASOCIACION|ASOCIACIÓN|CORPORACION|CORPORACIÓN|INVERSIONES|CONSTRUCTORA|INMOBILIARIA|CONSORCIO|FUNDACION|FUNDACIÓN|COOPERATIVA)(?=[\s)\-,.]|$)/iu',
            (string) $nombre
        );
    }

    /** Nombre de cliente: la razón social queda igual; el nombre ordinario va con iniciales en mayúscula. */
    public static function nombreCliente(?string $nombre, ?string $documento = null): ?string
    {
        return self::esRazonSocial($nombre, $documento) ? $nombre : self::formatear($nombre);
    }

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
