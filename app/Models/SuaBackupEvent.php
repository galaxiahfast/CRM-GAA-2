<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de Respaldos de SUA: lo que pasó en la carpeta compartida y lo que hizo el CRM con ella. */
class SuaBackupEvent extends Model
{
    // Inicio del historial (inventario de lo que ya había)
    public const STARTED = 'started';

    // Archivos y carpetas
    public const ADDED = 'added';
    public const CHANGED = 'changed';
    public const MOVED = 'moved';
    public const MISSING = 'missing';
    public const RESTORED = 'restored';
    public const FOLDER_ADDED = 'folder_added';
    public const FOLDER_MISSING = 'folder_missing';

    // Lo que hace el CRM
    public const RENAMED = 'renamed';
    public const RENAME_FAILED = 'rename_failed';
    public const DOWNLOADED = 'downloaded';
    public const DELETED = 'deleted';
    public const REPLACED = 'replaced';
    public const UPLOADED = 'uploaded';
    /** Nombre cambiado desde el CRM (Subir archivos › Editar); el renombrado automático con folio es RENAMED */
    public const NAME_CHANGED = 'name_changed';
    public const USB_COPY = 'usb_copy';

    // Acceso a la carpeta compartida
    public const DENIED = 'denied';
    public const READABLE = 'readable';
    public const OFFLINE = 'offline';
    public const ONLINE = 'online';

    /** Texto corto de cada tipo, para la página */
    public const LABELS = [
        self::STARTED => 'Inicio del historial',
        self::ADDED => 'Respaldo nuevo',
        self::CHANGED => 'Archivo sustituido',
        self::MOVED => 'Se movió',
        self::MISSING => 'Ya no está',
        self::RESTORED => 'Volvió a aparecer',
        self::FOLDER_ADDED => 'Carpeta nueva',
        self::FOLDER_MISSING => 'Carpeta ya no está',
        self::RENAMED => 'Renombrado con folio',
        self::RENAME_FAILED => 'No se pudo renombrar',
        self::DOWNLOADED => 'Descargado',
        self::DELETED => 'A la papelera',
        self::REPLACED => 'Reemplazado',
        self::UPLOADED => 'Subido',
        self::NAME_CHANGED => 'Nombre cambiado',
        self::USB_COPY => 'Copiado a USB',
        self::DENIED => 'Sin acceso',
        self::READABLE => 'Acceso recuperado',
        self::OFFLINE => 'Sin conexión',
        self::ONLINE => 'Conexión recuperada',
    ];

    /** Tipos que avisan de algo que hay que revisar (se muestran en rojo o ámbar) */
    public const ALERTS = [self::MISSING, self::FOLDER_MISSING, self::RENAME_FAILED, self::DENIED, self::OFFLINE, self::CHANGED];

    protected $fillable = ['type', 'machine', 'relative_path', 'previous_path', 'folio', 'bytes', 'previous_bytes', 'message', 'user_id', 'occurred_at'];

    protected function casts(): array
    {
        return [
            'folio' => 'integer',
            'bytes' => 'integer',
            'previous_bytes' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $type, array $attributes = []): self
    {
        return static::query()->create(['type' => $type, 'occurred_at' => now()] + $attributes);
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? $this->type;
    }
}
