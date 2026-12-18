<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CronogramaEvento extends Model
{
    protected $table = 'cronograma_eventos';

    protected $fillable = ['tipo', 'origen', 'titulo', 'cliente_id', 'pedido_id', 'venta_id', 'direccion', 'distrito', 'provincia', 'equipo_otros', 'fecha', 'hora', 'hora_fin', 'responsable_id', 'responsable_comercial_id', 'estado', 'notas', 'creado_por',
        'fecha_original', 'reagendaciones', 'motivo_reagenda'];

    protected $casts = ['fecha' => 'date', 'fecha_original' => 'date', 'equipo_otros' => 'array'];

    /** Roles que pueden ser responsable de cada área. */
    public const ROLES_OPERATIVA = [Role::ADMINISTRACION, Role::LOGISTICA, Role::OPERACIONES];

    public const ROLES_COMERCIAL = [Role::ADMINISTRACION, Role::PROYECTOS];

    /** Tipos que existen de fábrica; los demás se administran en «Tipos y relaciones». */
    public const TIPOS = ['instalacion' => 'Instalación en clientes', 'entrega' => 'Entregas'];

    /** clave => nombre de todos los tipos (también los desactivados). */
    public static function tipos(): array
    {
        return CronogramaOpcion::nombres('tipo') ?: self::TIPOS;
    }

    public function getTipoNombreAttribute(): string
    {
        return self::tipos()[$this->tipo] ?? ucfirst(str_replace('_', ' ', (string) $this->tipo));
    }

    public function getOrigenNombreAttribute(): ?string
    {
        return $this->origen ? (CronogramaOpcion::nombres('origen')[$this->origen] ?? ucfirst($this->origen)) : null;
    }

    public function getColorAttribute(): string
    {
        return CronogramaOpcion::colores()[$this->tipo] ?? CronogramaOpcion::COLOR_NEUTRO;
    }

    public function getIconoAttribute(): string
    {
        return match ($this->tipo) {
            'instalacion'   => 'fa-screwdriver-wrench',
            'entrega'       => 'fa-truck',
            'mantenimiento' => 'fa-toolbox',
            'tarea'         => 'fa-list-check',
            default         => 'fa-calendar-check',
        };
    }

    /** «09:00 – 11:30», solo la de inicio o nada. */
    public function getHorarioAttribute(): ?string
    {
        if (!$this->hora) {
            return null;
        }

        return substr($this->hora, 0, 5) . ($this->hora_fin ? ' – ' . substr($this->hora_fin, 0, 5) : '');
    }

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

    public function responsableComercial()
    {
        return $this->belongsTo(User::class, 'responsable_comercial_id');
    }

    /** Los dos responsables (Área Operativa y Proyectos Comerciales), sin repetir. */
    public function responsables()
    {
        return collect([$this->responsable, $this->responsableComercial])->filter()->unique('id')->values();
    }

    /** Trabajadores a cargo de los responsables en esta actividad. */
    public function equipo()
    {
        return $this->belongsToMany(User::class, 'cronograma_evento_equipo', 'cronograma_evento_id', 'user_id')->withTimestamps();
    }

    /** «Av. Perú 123, Surco, Lima» */
    public function getUbicacionAttribute(): ?string
    {
        $t = collect([$this->direccion, $this->distrito, $this->provincia])->filter(fn ($x) => filled($x))->implode(', ');

        return $t !== '' ? $t : null;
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

    public function getHoraFinCortaAttribute(): ?string
    {
        return $this->hora_fin ? substr($this->hora_fin, 0, 5) : null;
    }
}
