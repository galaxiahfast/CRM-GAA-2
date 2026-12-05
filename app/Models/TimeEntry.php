<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;

class TimeEntry extends Model
{
    /** Solo se ocultan las que elimina un administrador (con su historial); lo que borra cada quien se borra del todo. */
    use SoftDeletes;

    public const STATUS_IN_PROGRESS = 0;
    public const STATUS_PAUSED = 1;
    public const STATUS_FINISHED = 2;
    public const STATUS_AUTO_CLOSED = 3;

    public const STATUS_LABELS = [
        self::STATUS_IN_PROGRESS => 'En progreso',
        self::STATUS_PAUSED => 'Pausada',
        self::STATUS_FINISHED => 'Pausada',
        self::STATUS_AUTO_CLOSED => 'Cerrada automáticamente',
    ];

    protected static function booted(): void
    {
        // Cualquier cambio en el Cronómetro se manda enseguida a ManagerControl (ver TimerSync::requestFor)
        static::saved(fn (TimeEntry $entry) => \App\Services\ManagerControl\TimerSync::requestFor($entry->user_id));
        static::deleted(fn (TimeEntry $entry) => \App\Services\ManagerControl\TimerSync::requestFor($entry->user_id));
    }

    protected $fillable = [
        'user_id',
        'customer_id',
        'sub_service_id',
        'role_id_snapshot',
        'job_position_id_snapshot',
        'physical_area_id_snapshot',
        'entry_date',
        'status',
        'sort_order',
        'total_duration_seconds',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'status' => 'integer',
        'sort_order' => 'integer',
        'total_duration_seconds' => 'integer',
    ];

    // Relaciones vivas actuales
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function subService()
    {
        return $this->belongsTo(SubService::class);
    }

    // Los "clics" del cronómetro
    public function intervals()
    {
        return $this->hasMany(TimeInterval::class);
    }

    // Historial de cambios manuales
    public function audits()
    {
        return $this->hasMany(TimeEntryAudit::class);
    }

    // Relaciones hacia los Snapshots (Fotografía estática del pasado)
    public function roleSnapshot()
    {
        return $this->belongsTo(Role::class, 'role_id_snapshot');
    }

    public function jobPositionSnapshot()
    {
        return $this->belongsTo(JobPosition::class, 'job_position_id_snapshot');
    }

    public function physicalAreaSnapshot()
    {
        return $this->belongsTo(PhysicalArea::class, 'physical_area_id_snapshot');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? 'Desconocido';
    }

    /** El momento actual escrito igual que se guardan los intervalos: hora local del módulo, leída en la zona de la app. */
    public static function moduleNowAsStored(): \Illuminate\Support\Carbon
    {
        $local = \Illuminate\Support\Carbon::now((string) config('time-control.timezone', 'America/Mexico_City'));

        return \Illuminate\Support\Carbon::parse($local->format('Y-m-d H:i:s'), (string) config('app.timezone', 'UTC'));
    }

    /**
     * Tiempo efectivo en segundos: suma de todos los intervalos cerrados más
     * el intervalo abierto contra el momento actual (ignora tiempos muertos).
     */
    public function calculateEffectiveSeconds(): int
    {
        return (int) $this->intervals->reduce(function (int $carry, TimeInterval $interval) {
            // Si no tiene ended_at, usar el momento actual. Los intervalos se guardan con la hora local del módulo
            // (America/Mexico_City) y se leen en la zona de la aplicación; «ahora» se expresa igual para que no se le
            // sumen las horas de diferencia (con la app en UTC se sumaban 6 horas mientras corría y al pausar el tiempo
            // «regresaba»).
            $end = $interval->ended_at ?? self::moduleNowAsStored();
            $start = $interval->started_at;
            
            // ✅ Si ended_at es menor que started_at, usar abs() para obtener valor positivo
            // Esto soluciona el problema de intervalos invertidos
            $diff = abs($end->diffInSeconds($start));
            
            // ✅ Log solo si hay diferencia negativa (para depuración)
            if ($end->lt($start)) {
                Log::warning('Intervalo invertido detectado:', [
                    'entry_id' => $this->id,
                    'started_at' => $start,
                    'ended_at' => $end,
                    'diff_seconds' => $diff,
                    'formatted' => gmdate('H:i:s', $diff)
                ]);
            }
            
            return $carry + $diff;
        }, 0);
    }
}
