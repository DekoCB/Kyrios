<?php

namespace App\Models\Marketing;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Archivo de la identidad corporativa (manual de marca, logotipos). Se guarda en el disco privado y solo lo descarga Marketing y Administración. */
class RecursoMarca extends Model
{
    protected $table = 'mkt_recursos_marca';

    public const DISCO = 'local';

    /** categoría => [título, descripción, icono] */
    public const CATEGORIAS = [
        'manual'    => ['Manual de marca', 'Normas de identidad visual', 'fa-book-open'],
        'logotipos' => ['Logotipos', 'Versiones oficiales y formatos disponibles', 'fa-images'],
    ];

    protected $fillable = ['categoria', 'titulo', 'version', 'formato', 'ruta', 'nombre_original', 'mime', 'tamano', 'notas', 'vigente', 'user_id'];

    protected $casts = ['vigente' => 'boolean'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getEsImagenAttribute(): bool
    {
        return in_array($this->formato, ['png', 'jpg', 'jpeg', 'webp'], true);
    }

    public function getTamanoLegibleAttribute(): string
    {
        $b = (int) $this->tamano;

        return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}
