<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una consulta hecha en Gráficos Generales (quién, de quién, qué periodo y cuánto tiempo mostraba cada fuente). */
class GeneralChartQuery extends Model
{
    protected $fillable = ['user_id', 'subject_user_id', 'date_from', 'date_to', 'cron_seconds', 'clock_seconds', 'mc_seconds'];

    protected $casts = ['date_from' => 'date', 'date_to' => 'date'];

    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
