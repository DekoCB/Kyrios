<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CronogramaEvento extends Model
{
    protected $table = 'cronograma_eventos';

    protected $fillable = ['tipo', 'titulo', 'cliente_id', 'pedido_id', 'venta_id', 'direccion', 'fecha', 'hora', 'responsable_id', 'estado', 'notas', 'creado_por'];

    protected $casts = ['fecha' => 'date'];

    public const TIPOS = ['instalacion' => 'Instalación', 'entrega' => 'Entrega'];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /** Tareas del tablero vinculadas a esta actividad. */
    public function tareas()
    {
        return $this->hasMany(Tarea::class, 'cronograma_evento_id');
    }

    public function scopeProgramados($q)
    {
        return $q->where('estado', 'programado');
    }

    public function getDiasRestantesAttribute(): ?int
    {
        return $this->estado === 'programado' ? (int) today()->diffInDays($this->fecha, false) : null;
    }

    public function getHoraCortaAttribute(): ?string
    {
        return $this->hora ? substr($this->hora, 0, 5) : null;
    }
}
