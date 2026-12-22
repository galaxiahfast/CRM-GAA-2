<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un archivo o carpeta de la carpeta compartida de SUA tal como estaba en la última revisión. */
class SuaBackupEntry extends Model
{
    protected $fillable = ['path_hash', 'relative_path', 'machine', 'is_dir', 'bytes', 'modified_ts', 'denied', 'first_seen_at', 'last_seen_at', 'missing_at'];

    protected function casts(): array
    {
        return [
            'is_dir' => 'boolean',
            'bytes' => 'integer',
            'modified_ts' => 'integer',
            'denied' => 'boolean',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'missing_at' => 'datetime',
        ];
    }

    /** Clave única de una ruta (en Windows no distingue mayúsculas, igual que la carpeta compartida). */
    public static function hashFor(string $relativePath): string
    {
        $path = trim(str_replace('\\', '/', $relativePath), '/');

        return hash('sha256', PHP_OS_FAMILY === 'Windows' ? mb_strtolower($path) : $path);
    }
}
