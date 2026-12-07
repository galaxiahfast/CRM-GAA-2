<?php

namespace App\Livewire\TimeControl\Admin;

use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;

class ActiveTimers extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $activeTimers = [];

    public bool $showingDemoTimers = false;

    public function mount(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $this->refreshActiveTimers();
    }

    #[On('active-timers-changed')]
    public function refreshActiveTimers(): void
    {
        $now = Carbon::now($this->timezone());

        $this->showingDemoTimers = false;

        $this->activeTimers = TimeEntry::query()
            ->where('status', TimeEntry::STATUS_IN_PROGRESS)
            ->whereHas('intervals', fn ($query) => $query->whereNull('ended_at'))
            ->with([
                'customer:id,name',
                'subService:id,sub_service',
                'jobPositionSnapshot:id,name',
                'intervals:id,time_entry_id,started_at,ended_at',
                'user:id,name,last_name,email,profile_photo_path,gender',
            ])
            ->get()
            ->sortBy(fn (TimeEntry $entry): string => $this->userName($entry->user))
            ->map(function (TimeEntry $entry) use ($now): array {
                $user = $entry->user;
                $intervals = $entry->intervals
                    ->sortBy(fn ($interval): string => (string) $interval->getRawOriginal('started_at'))
                    ->map(fn ($interval): array => [
                        substr((string) $interval->getRawOriginal('started_at'), 11, 5),
                        $interval->getRawOriginal('ended_at') ? substr((string) $interval->getRawOriginal('ended_at'), 11, 5) : null,
                    ])->values()->all();

                return [
                    'id' => (int) $entry->id,
                    'user_id' => (int) $entry->user_id,
                    'name' => $this->userName($user),
                    'photo_url' => $user ? $this->profilePhotoUrl($user) : null,
                    'activity' => $entry->subService?->sub_service ?? 'Actividad no disponible',
                    'customer' => $entry->customer?->name ?? 'Sin cliente asignado',
                    'position' => $entry->jobPositionSnapshot?->name ?? 'Sin puesto asignado',
                    'elapsed_seconds' => $this->elapsedSeconds($entry, $now),
                    ...self::intervalSummary($intervals),
                ];
            })
            ->values()
            ->all();

        if ($this->activeTimers === [] && app()->environment('local')) {
            $this->activeTimers = self::localDemoTimers($now);
            $this->showingDemoTimers = true;
        }

        $this->dispatch('active-timers-refreshed');
    }

    public function render(): View
    {
        return view('livewire.time-control.admin.active-timers')->layout('layouts.app');
    }

    /**
     * Marcas (cada hora de inicio y de fin, en orden) e intervalos completos para el globo, en formato de 12 horas.
     *
     * @param  list<array{0:string, 1:?string}>  $intervals  Horas «HH:MM».
     * @return array{start:?string, times:list<array{0:string, 1:?string}>, marks:list<string>, intervals:list<string>}
     */
    private static function intervalSummary(array $intervals): array
    {
        $hour = fn (string $time): string => Carbon::createFromFormat('H:i', $time)->format('h:i a');

        $marks = fn (array $list): array => array_map($hour, array_values(array_filter(array_merge([], ...$list))));

        return [
            'start' => $intervals[0][0] ?? null,
            'times' => $intervals,
            'marks' => $marks($intervals),
            // La columna «Inicio» de la tabla: desde cuándo corre el intervalo actual; todos salen en el globo
            'recent' => $marks(array_slice($intervals, -1)),
            'intervals' => array_map(fn (array $interval): string => $hour($interval[0]).' – '.($interval[1] === null ? 'en curso' : $hour($interval[1])), $intervals),
        ];
    }

    private function userName(?User $user): string
    {
        if (! $user) {
            return 'Usuario no disponible';
        }

        return trim($user->name.' '.($user->last_name ?? '')) ?: 'Usuario';
    }

    private function profilePhotoUrl(User $user): ?string
    {
        // Sin foto propia (o si el archivo falta) va la ilustración de siempre, como en las demás tablas
        if (! $user->hasProfilePhotoFile()) {
            return $user->defaultAvatarUrl();
        }

        if (config('filesystems.disks.public.driver') === 'local') {
            return url('/storage/'.ltrim($user->profile_photo_path, '/'));
        }

        return $user->profile_photo_url;
    }

    private function elapsedSeconds(TimeEntry $entry, Carbon $now): int
    {
        return (int) $entry->intervals->sum(function ($interval) use ($now): int {
            $startedAt = Carbon::parse((string) $interval->getRawOriginal('started_at'), $this->timezone());
            $endedAt = $interval->getRawOriginal('ended_at')
                ? Carbon::parse((string) $interval->getRawOriginal('ended_at'), $this->timezone())
                : $now;

            return (int) $startedAt->diffInSeconds($endedAt, true);
        });
    }

    /** Una persona de ejemplo (solo en local), para abrir su panel sin tocar datos reales. */
    public static function demoTimer(int $id): ?array
    {
        if (! app()->environment('local')) {
            return null;
        }

        $now = Carbon::now((string) config('time-control.timezone', 'America/Mexico_City'));

        return collect(self::localDemoTimers($now))->firstWhere('id', $id);
    }

    /** @return array<int, array<string, mixed>> */
    private static function localDemoTimers(Carbon $now): array
    {
        $people = [
            ['Alejandra Medina', 'Conciliación bancaria', 'Comercializadora del Caribe', 'Auxiliar de Auditoría', 8137, 'mujer'],
            ['Carlos Jesús Campos', 'Revisión de pólizas contables', 'Grupo Contable Mérida', 'Contador Senior', 5422, 'hombre'],
            ['Diego Cen', 'Captura de movimientos', 'Administradora Peninsular', 'Becario Contable', 2984, 'hombre'],
            ['Maydeli Lisseth Hernández', 'Cálculo y revisión de impuestos', 'Consultoría Fiscal del Mayab', 'Auxiliar de Nómina', 10451, 'mujer'],
            ['Fernanda Ruiz Canul', 'Declaraciones mensuales', 'Distribuidora del Golfo', 'Contador Junior', 19340, 'mujer'],
            ['Jorge Alberto Pech', 'Soporte a usuarios', 'González, Alonzo y Asociados', 'Auxiliar de Sistemas', 1265, 'hombre'],
            ['Mariana López Uc', 'Emisión de facturación electrónica', 'Centro de Acopio de Metales del Mayab', 'Auxiliar contable', 7421, 'mujer'],
            ['Ricardo Esteban Poot', 'Auditoría de cuentas por cobrar', 'Constructora Itzá', 'Auditor Senior', 12908, 'hombre'],
            ['Sofía Chan Baeza', 'Revisión de nómina', 'Hotelera Costa Maya', 'Auxiliar de Auditoría', 4310, 'mujer'],
            ['Luis Dzul Aké', 'Captura de pólizas', 'Comercializadora del Caribe', 'Becario Contable', 655, 'hombre'],
            ['Gabriela Torres May', 'Conciliación de impuestos', 'Grupo Contable Mérida', 'Contador Senior', 15875, 'mujer'],
            ['Andrés Cauich Tun', 'Respaldo de bases de datos', 'Administradora Peninsular', 'Auxiliar de Sistemas', 3492, 'hombre'],
        ];

        // Cada ejemplo trae entre 1 y 4 intervalos (con pausas de 15 minutos) para ver cómo se acomodan
        return array_map(function (array $person, int $index) use ($now): array {
            [$name, $activity, $customer, $position, $elapsed, $gender] = $person;
            $count = [3, 1, 2, 4][$index % 4];
            $length = intdiv($elapsed, $count);
            $cursor = $now->copy()->subSeconds($elapsed + ($count - 1) * 900);
            $intervals = [];

            for ($i = 0; $i < $count; $i++) {
                $start = $cursor->format('H:i');
                $cursor->addSeconds($length);
                $intervals[] = [$start, $i === $count - 1 ? null : $cursor->format('H:i')];
                $cursor->addSeconds($i < $count - 1 ? 900 : 0);
            }

            $intervals[$count - 1][0] = $now->copy()->subSeconds($elapsed - $length * ($count - 1))->format('H:i');

            return [
                'id' => -1 - $index,
                'user_id' => -1 - $index,
                'name' => $name,
                'photo_url' => asset('img/avatars/'.$gender.'-'.($index % 2 + 1).'.png'),
                'activity' => $activity,
                'customer' => $customer,
                'position' => $position,
                'elapsed_seconds' => $elapsed,
                ...self::intervalSummary($intervals),
            ];
        }, $people, array_keys($people));
    }

    private function timezone(): string
    {
        return (string) config('time-control.timezone', 'America/Mexico_City');
    }
}
