<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cumpleaños escrito libremente (equipo o cliente) o evento importante de la empresa, mostrado en el calendario del dashboard. */
class CalendarioRegistro extends Model
{
    public const CUMPLE_EQUIPO = 'cumple_equipo';
    public const CUMPLE_CLIENTE = 'cumple_cliente';
    public const EVENTO = 'evento';
    public const FERIADO = 'feriado';

    protected $table = 'calendario_registros';

    protected $fillable = ['tipo', 'nombre', 'fecha', 'hora', 'anual', 'creado_por'];

    protected $casts = ['fecha' => 'date', 'anual' => 'boolean'];

    public function esCumple(): bool
    {
        return in_array($this->tipo, [self::CUMPLE_EQUIPO, self::CUMPLE_CLIENTE], true);
    }

    public function getHoraCortaAttribute(): ?string
    {
        return $this->hora ? substr($this->hora, 0, 5) : null;
    }
}
