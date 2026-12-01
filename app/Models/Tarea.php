<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tarea diaria de una persona del equipo (tablero de tareas). */
class Tarea extends Model
{
    protected $table = 'tareas';

    /** Lo que trae cada tarea en el tablero. */
    public const RELACIONES = ['items', 'etiquetas', 'grupos', 'evento'];

    /** prioridad => [nombre, clases del distintivo, orden de importancia] */
    public const PRIORIDADES = [
        'urgente' => ['Urgente', 'bg-red-100 text-red-700', 0],
        'alta'    => ['Alta', 'bg-orange-100 text-orange-700', 1],
        'media'   => ['Media', 'bg-amber-100 text-amber-700', 2],
        'baja'    => ['Baja', 'bg-sky-100 text-sky-700', 3],
    ];

    public const ESTADOS = ['pendiente' => 'Pendiente', 'en_progreso' => 'En progreso', 'hecha' => 'Hecha'];

    public const REPETICIONES = ['nunca' => 'Nunca', 'diaria' => 'Cada día', 'semanal' => 'Cada semana', 'mensual' => 'Cada mes'];

    /** minutos de aviso antes de vencer => texto */
    public const RECORDATORIOS = [60 => '1 hora antes', 180 => '3 horas antes', 1440 => '1 día antes', 2880 => '2 días antes', 10080 => '1 semana antes'];

    protected $fillable = [
        'titulo', 'descripcion', 'asignado_a', 'creado_por', 'fecha', 'prioridad', 'estado', 'completada_en', 'orden',
        'fecha_inicio', 'vence_en', 'repetir', 'recordar_min', 'repeticion_creada_en',
        'horas_estimadas_total', 'horas_estimadas_dia', 'horas_empleadas', 'cronograma_evento_id',
    ];

    protected $casts = [
        'fecha' => 'date', 'fecha_inicio' => 'date', 'vence_en' => 'datetime', 'completada_en' => 'datetime', 'repeticion_creada_en' => 'datetime',
        'horas_estimadas_total' => 'float', 'horas_estimadas_dia' => 'float', 'horas_empleadas' => 'float',
    ];

    public function asignado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_a');
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TareaItem::class)->orderBy('orden')->orderBy('id');
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(TareaGrupo::class)->orderBy('orden')->orderBy('id');
    }

    public function etiquetas(): BelongsToMany
    {
        return $this->belongsToMany(TareaEtiqueta::class, 'etiqueta_tarea', 'tarea_id', 'etiqueta_id')->orderBy('tarea_etiquetas.orden');
    }

    /** Actividad del cronograma (instalación o entrega) a la que está vinculada. */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(CronogramaEvento::class, 'cronograma_evento_id');
    }

    /** Quién puede cambiar la tarea: Administración, la persona asignada o quien la creó. */
    public function editablePor(User $u): bool
    {
        return $u->role?->nombre === Role::ADMINISTRACION || $this->asignado_a === $u->id || $this->creado_por === $u->id;
    }

    /**
     * Estado del vencimiento: vencida, vence hoy o recordatorio (ya entró en el aviso previo). Null si no hay fecha de
     * vencimiento, ya está hecha o aún falta.
     */
    public function getVenceEstadoAttribute(): ?string
    {
        if (!$this->vence_en || $this->estado === 'hecha') {
            return null;
        }
        if ($this->vence_en->isPast()) {
            return 'vencida';
        }
        if ($this->vence_en->isToday()) {
            return 'hoy';
        }

        return $this->recordar_min && now()->gte($this->vence_en->copy()->subMinutes($this->recordar_min)) ? 'recordatorio' : null;
    }

    /** Días de trabajo hasta el vencimiento, contando el de inicio (la fecha de inicio o el día de la tarea) y el de vencimiento. Null sin vencimiento. */
    public function getDiasHastaVenceAttribute(): ?int
    {
        if (!$this->vence_en) {
            return null;
        }
        $inicio = ($this->fecha_inicio ?? $this->fecha)->copy()->startOfDay();

        return max(1, (int) $inicio->diffInDays($this->vence_en->copy()->startOfDay(), false) + 1);
    }

    /** Horas por día calculadas: el tiempo estimado total entre los días hasta el vencimiento. Null si falta el total o el vencimiento. */
    public function getHorasDiaAutomaticasAttribute(): ?float
    {
        $dias = $this->dias_hasta_vence;
        if (!$dias || !$this->horas_estimadas_total) {
            return null;
        }

        return min(24, round($this->horas_estimadas_total / $dias, 2));
    }

    /** Las horas por día que cuentan: las que se escribieron a mano o, si no hay, las calculadas. */
    public function getHorasDiaEfectivasAttribute(): ?float
    {
        return $this->horas_estimadas_dia > 0 ? (float) $this->horas_estimadas_dia : $this->horas_dia_automaticas;
    }

    /** Formato que usa el tablero (JSON). */
    public function paraTablero(): array
    {
        $this->loadMissing(self::RELACIONES);

        return [
            'id'         => $this->id,
            'titulo'     => $this->titulo,
            'descripcion' => $this->descripcion,
            'asignado_a' => $this->asignado_a,
            'fecha'      => $this->fecha->toDateString(),
            'prioridad'  => $this->prioridad,
            'estado'     => $this->estado,
            'etiquetas'  => $this->etiquetas->map->paraTablero()->values()->all(),
            'fecha_inicio' => $this->fecha_inicio?->toDateString(),
            'vence_en'   => $this->vence_en?->format('Y-m-d\TH:i'),
            'vence_estado' => $this->vence_estado,
            'repetir'    => $this->repetir ?: 'nunca',
            'recordar_min' => $this->recordar_min,
            'horas_total' => $this->horas_estimadas_total,
            'horas_dia'  => $this->horas_dia_efectivas,
            'horas_dia_manual' => $this->horas_estimadas_dia > 0 ? (float) $this->horas_estimadas_dia : null,
            'horas_dia_auto' => $this->horas_dia_automaticas,
            'dias_hasta_vence' => $this->dias_hasta_vence,
            'horas_empleadas' => (float) $this->horas_empleadas,
            'evento'     => $this->evento ? ['id' => $this->evento->id, 'titulo' => $this->evento->titulo, 'tipo' => CronogramaEvento::TIPOS[$this->evento->tipo] ?? $this->evento->tipo, 'fecha' => $this->evento->fecha->toDateString()] : null,
            'grupos'     => $this->grupos->map(fn ($g) => ['id' => $g->id, 'titulo' => $g->titulo, 'fecha' => $g->fecha?->toDateString()])->values()->all(),
            'items'      => $this->items->map(fn ($i) => ['id' => $i->id, 'texto' => $i->texto, 'hecho' => (bool) $i->hecho, 'grupo_id' => $i->grupo_id])->values()->all(),
        ];
    }
}
