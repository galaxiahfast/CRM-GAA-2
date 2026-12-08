<?php

namespace App\Livewire\TimeControl;

use App\Livewire\Concerns\ConfirmsImpact;
use App\Models\SubService;
use App\Services\Authorization\PermissionAccessService;
use App\Services\ReferenceDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class ActivityCatalogManager extends Component
{
    use ConfirmsImpact;

    public bool $cardActions = false;

    public bool $showModal = false;

    public string $activeTab = 'crear';

    public ?int $selectedActivityId = null;

    /** Registro fijo cuando el formulario se abre desde un registro (editar/eliminar). */
    #[Locked]
    public ?int $lockedRecordId = null;

    public ?int $serviceId = null;

    public string $name = '';

    public string $description = '';

    public ?string $notice = null;

    /** Seguro: hay que escribir el nombre de la actividad para eliminarla. */
    public string $deleteConfirmation = '';

    public function mount(bool $autoOpen = false, string $initialTab = 'crear', ?int $initialRecordId = null): void
    {
        $this->ensureCanManageActivities();

        if ($autoOpen) {
            $this->openFromDirectory($initialTab, $initialRecordId);
        }
    }

    public function openModal(string $tab = 'crear'): void
    {
        $this->lockedRecordId = null;
        $this->ensureCanManageActivities();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        $this->activeTab = $tab;
        $this->resetManagementState();
        $this->showModal = true;
    }

    #[On('open-activity-catalog-from-directory')]
    public function openFromDirectory(string $tab, ?int $recordId = null): void
    {
        $this->openModal($tab);
        if ($recordId !== null) {
            $this->lockedRecordId = in_array($tab, ['editar', 'eliminar'], true) ? (int) $recordId : null;
            $this->updatedSelectedActivityId($recordId);
        }
    }

    public function closeModal(): void
    {
        $this->lockedRecordId = null;
        $this->showModal = false;
        $this->activeTab = 'crear';
        $this->resetManagementState();
    }

    public function setActiveTab(string $tab): void
    {
        $this->ensureCanManageActivities();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);

        $this->activeTab = $tab;
        $this->resetManagementState();

        if ($this->lockedRecordId !== null && $tab !== 'crear') {
            $this->updatedSelectedActivityId($this->lockedRecordId);
        }
    }

    public function updatedSelectedActivityId($activityId): void
    {
        if ($this->lockedRecordId !== null && (int) $activityId !== $this->lockedRecordId) {
            $this->selectedActivityId = $this->lockedRecordId;

            return;
        }

        $this->ensureCanManageActivities();
        $this->selectedActivityId = filled($activityId) ? (int) $activityId : null;
        $this->resetActivityFields();
        $this->deleteConfirmation = '';
        $this->notice = null;
        $this->resetValidation();

        if (! $this->selectedActivityId || $this->activeTab !== 'editar') {
            return;
        }

        $activity = SubService::query()->findOrFail($this->selectedActivityId);
        $this->name = (string) $activity->sub_service;
        $this->serviceId = (int) $activity->service_id;
        $this->description = (string) ($activity->description ?? '');
    }

    public function save(): void
    {
        if ($this->lockedRecordId !== null && in_array($this->activeTab, ['editar', 'eliminar'], true)) {
            $this->selectedActivityId = $this->lockedRecordId;
        }

        match ($this->activeTab) {
            'crear' => $this->createActivity(),
            'editar' => $this->updateActivity(),
            'eliminar' => $this->deleteActivity(),
            default => abort(404),
        };
    }

    public function createActivity(): void
    {
        $this->ensureCanManageActivities();
        $this->normalizeFields();
        $data = $this->validate($this->activityRules(), $this->validationMessages());

        try {
            $activity = DB::transaction(fn (): SubService => SubService::create([
                'sub_service' => $data['name'],
                'service_id' => (int) $data['serviceId'],
                'description' => $this->nullIfEmpty($data['description'] ?? null),
                'unique_key' => 'activity_'.Str::lower((string) Str::uuid()),
            ]));
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('catalog', 'No fue posible crear la actividad. Inténtalo nuevamente.');

            return;
        }

        app(ReferenceDataCache::class)->forgetActivityCatalog();
        $this->resetManagementState();
        $this->notice = 'Actividad creada correctamente.';
        $this->dispatch('activity-catalog-updated', activityId: $activity->id, action: 'created');
    }

    public function updateActivity(): void
    {
        $this->ensureCanManageActivities();
        $this->normalizeFields();
        $data = $this->validate(
            ['selectedActivityId' => ['required', 'integer', 'exists:sub_services,id']] + $this->activityRules(true),
            $this->validationMessages(),
        );

        try {
            $blockedMessage = DB::transaction(function () use ($data): ?string {
                $activity = SubService::query()
                    ->lockForUpdate()
                    ->findOrFail((int) $data['selectedActivityId']);

                if ($activity->isProtectedCatalogEntry()
                    && (int) $activity->service_id !== (int) $data['serviceId']) {
                    return 'La categoría de esta actividad base no puede modificarse porque otros procesos dependen de ella.';
                }

                $activity->update([
                    'sub_service' => $data['name'],
                    'service_id' => (int) $data['serviceId'],
                    'description' => $this->nullIfEmpty($data['description'] ?? null),
                ]);

                return null;
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('catalog', 'No fue posible actualizar la actividad. Inténtalo nuevamente.');

            return;
        }

        if ($blockedMessage) {
            $this->addError('serviceId', $blockedMessage);

            return;
        }

        app(ReferenceDataCache::class)->forgetActivityCatalog();
        $this->notice = 'Actividad actualizada correctamente.';
        $this->dispatch('activity-catalog-updated', activityId: (int) $data['selectedActivityId'], action: 'updated');
    }

    public function deleteActivity(): void
    {
        $this->ensureCanManageActivities();
        $data = $this->validate([
            'selectedActivityId' => ['required', 'integer', 'exists:sub_services,id'],
        ]);

        $activity = SubService::query()->findOrFail((int) $data['selectedActivityId']);
        if (! $this->typedNameMatches($this->deleteConfirmation, (string) $activity->sub_service)) {
            $this->rejectDeleteConfirmation(trim($this->deleteConfirmation) === ''
                ? 'Escribe el nombre de la actividad para confirmar que quieres eliminarla.'
                : 'El nombre escrito no coincide con la actividad elegida.');

            return;
        }

        // Seguro: si hay clientes con esta actividad asignada, se muestra a quiénes se les quitará antes de borrarla.
        $blockedEarly = $activity->isProtectedCatalogEntry()
            || DB::table('time_entries')->where('sub_service_id', $activity->id)->exists()
            || DB::table('customer_files')->where('sub_service_id', $activity->id)->exists();
        if (! $blockedEarly) {
            $customers = DB::table('customer_services')->join('customers', 'customers.id', '=', 'customer_services.customer_id')
                ->where('customer_services.sub_service_id', $activity->id)
                ->select('customers.id', 'customers.name', 'customers.last_name', 'customers.maternal_last_name')->distinct()
                ->orderBy('customers.name')->get()
                ->map(fn ($customer): string => trim((string) preg_replace('/\s+/u', ' ', $customer->name.' '.$customer->last_name.' '.$customer->maternal_last_name)))
                ->all();
            $count = count($customers);
            if ($count > 0 && $this->askImpact(
                'deleteActivity',
                'Se quitará de '.($count === 1 ? '1 cliente' : $count.' clientes'),
                'Al eliminar «'.$activity->sub_service.'», '.($count === 1 ? 'este cliente deja' : 'estos clientes dejan').' de tenerla asignada. No se puede deshacer.',
                $customers,
                'Sí, eliminar',
                true,
            )) {
                return;
            }
        }

        try {
            $blockedMessage = DB::transaction(function () use ($data): ?string {
                $activityId = (int) $data['selectedActivityId'];
                $activity = SubService::query()->lockForUpdate()->findOrFail($activityId);

                if ($activity->isProtectedCatalogEntry()) {
                    return 'No se puede eliminar esta actividad base porque otros procesos del sistema dependen de ella.';
                }

                if (DB::table('time_entries')->where('sub_service_id', $activityId)->exists()) {
                    return 'No se puede eliminar esta actividad porque forma parte del historial de horas.';
                }

                if (DB::table('customer_files')->where('sub_service_id', $activityId)->exists()) {
                    return 'No se puede eliminar esta actividad porque tiene archivos de clientes asociados.';
                }

                DB::table('customer_services')->where('sub_service_id', $activityId)->delete();
                $activity->delete();

                return null;
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('catalog', 'No fue posible eliminar la actividad. Inténtalo nuevamente.');

            return;
        }

        if ($blockedMessage) {
            $this->addError('selectedActivityId', $blockedMessage);

            return;
        }

        $deletedActivityId = (int) $data['selectedActivityId'];
        app(ReferenceDataCache::class)->forgetActivityCatalog();
        $this->resetManagementState();
        if ($this->lockedRecordId !== null) {
            $this->lockedRecordId = null;
            $this->showModal = false;
        }
        $this->notice = 'Actividad eliminada correctamente.';
        $this->dispatch('activity-catalog-updated', activityId: $deletedActivityId, action: 'deleted');
    }

    public function render()
    {
        $this->ensureCanManageActivities();
        $catalog = app(ReferenceDataCache::class)->activityCatalog();
        $activities = $catalog['activities'];

        return view('livewire.time-control.activity-catalog-manager', [
            'activities' => $activities,
            'services' => $catalog['services'],
            'selectedActivity' => $this->selectedActivityId
                ? $activities->firstWhere('id', $this->selectedActivityId)
                : null,
        ]);
    }

    private function activityRules(bool $ignoreSelectedActivity = false): array
    {
        $uniqueName = Rule::unique('sub_services', 'sub_service');

        if ($ignoreSelectedActivity && $this->selectedActivityId) {
            $uniqueName->ignore($this->selectedActivityId);
        }

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                $uniqueName,
            ],
            'serviceId' => ['required', 'integer', 'exists:services,id'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function validationMessages(): array
    {
        return [
            'name.required' => 'El nombre de la actividad es obligatorio.',
            'name.unique' => 'Ya existe una actividad con este nombre.',
            'serviceId.required' => 'Selecciona la categoría de servicio.',
            'serviceId.exists' => 'La categoría seleccionada ya no está disponible.',
        ];
    }

    private function normalizeFields(): void
    {
        $this->name = Str::squish($this->name);
        $this->description = trim($this->description);
    }

    private function resetManagementState(): void
    {
        $this->selectedActivityId = null;
        $this->notice = null;
        $this->deleteConfirmation = '';
        $this->resetActivityFields();
        $this->resetValidation();
    }

    /** Compara el nombre escrito sin importar mayúsculas, acentos ni espacios de más. */
    private function typedNameMatches(string $typed, string $expected): bool
    {
        $normalize = fn (string $value): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', Str::ascii($value))));

        return $normalize($typed) !== '' && $normalize($typed) === $normalize($expected);
    }

    private function rejectDeleteConfirmation(string $message): void
    {
        $this->addError('deleteConfirmation', $message);
        $this->dispatch('notify', message: $message, type: 'error');
    }

    private function resetActivityFields(): void
    {
        $this->serviceId = null;
        $this->name = '';
        $this->description = '';
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function ensureCanManageActivities(): void
    {
        $user = auth()->user();

        abort_unless(
            $user?->isAdmin()
                && app(PermissionAccessService::class)->allows($user, 'administration.organization.manage'),
            403,
        );
    }
}
