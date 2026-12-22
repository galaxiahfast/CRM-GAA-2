<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Folio de un respaldo de SUA que el CRM renombró con su fecha («2026-12-22_F00015_RESPSUA.TBK»). */
class SuaBackupFolio extends Model
{
    protected $fillable = ['folio', 'machine', 'original_path', 'file_name', 'relative_path', 'bytes', 'backup_at', 'renamed_at'];

    protected function casts(): array
    {
        return [
            'folio' => 'integer',
            'bytes' => 'integer',
            'backup_at' => 'datetime',
            'renamed_at' => 'datetime',
        ];
    }

    public static function code(int $folio): string
    {
        return 'F'.str_pad((string) $folio, 5, '0', STR_PAD_LEFT);
    }
}
