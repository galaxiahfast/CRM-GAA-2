<?php

namespace App\Livewire\Customer;

use App\Models\Customer;
use App\Services\Authorization\PermissionAccessService;
use App\Services\ReferenceDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

class CatalogManager extends Component
{
    public bool $cardActions = false;

    public bool $showModal = false;

    public string $activeTab = 'crear';

    public ?int $selectedCustomerId = null;

    /** Registro fijo cuando el formulario se abre desde un registro (editar/eliminar). */
    #[Locked]
    public ?int $lockedRecordId = null;

    public ?int $principalAccountantId = null;

    public string $name = '';

    public string $lastName = '';

    public string $maternalLastName = '';

    public string $rfc = '';

    public string $email = '';

    public string $codePhone = '52';

    public string $phone = '';

    public string $address = '';

    public string $observation = '';

    public ?string $notice = null;

    /** Seguro: hay que escribir el nombre del cliente para eliminarlo. */
    public string $deleteConfirmation = '';

    public function mount(bool $autoOpen = false, string $initialTab = 'crear', ?int $initialRecordId = null): void
    {
        $this->ensureCanManageCustomers();

        if ($autoOpen) {
            $this->openFromDirectory($initialTab, $initialRecordId);
        }
    }

    public function openModal(string $tab = 'crear'): void
    {
        $this->lockedRecordId = null;
        $this->ensureCanManageCustomers();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        $this->activeTab = $tab;
        $this->resetManagementState();
        $this->showModal = true;
    }

    #[On('open-customer-catalog-from-directory')]
    public function openFromDirectory(string $tab, ?int $recordId = null): void
    {
        $this->openModal($tab);
        if ($recordId !== null) {
            $this->lockedRecordId = in_array($tab, ['editar', 'eliminar'], true) ? (int) $recordId : null;
            $this->updatedSelectedCustomerId($recordId);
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
        $this->ensureCanManageCustomers();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);

        $this->activeTab = $tab;
        $this->resetManagementState();

        if ($this->lockedRecordId !== null && $tab !== 'crear') {
            $this->updatedSelectedCustomerId($this->lockedRecordId);
        }
    }

    public function updatedSelectedCustomerId($customerId): void
    {
        if ($this->lockedRecordId !== null && (int) $customerId !== $this->lockedRecordId) {
            $this->selectedCustomerId = $this->lockedRecordId;

            return;
        }

        $this->ensureCanManageCustomers();
        $this->selectedCustomerId = filled($customerId) ? (int) $customerId : null;
        $this->resetCustomerFields();
        $this->deleteConfirmation = '';
        $this->notice = null;
        $this->resetValidation();

        if (! $this->selectedCustomerId || $this->activeTab !== 'editar') {
            return;
        }

        $customer = Customer::query()
            ->whereNull('deleted_at')
            ->findOrFail($this->selectedCustomerId);

        $this->name = (string) $customer->name;
        $this->lastName = (string) ($customer->last_name ?? '');
        $this->maternalLastName = (string) ($customer->maternal_last_name ?? '');
        $this->rfc = (string) $customer->rfc;
        $this->email = (string) ($customer->email ?? '');
        $this->codePhone = ltrim((string) ($customer->codePhone ?? '52'), '+') ?: '52';
        $this->phone = (string) ($customer->phone ?? '');
        $this->address = (string) ($customer->address ?? '');
        $this->observation = (string) ($customer->observation ?? '');
    }

    public function save(): void
    {
        if ($this->lockedRecordId !== null && in_array($this->activeTab, ['editar', 'eliminar'], true)) {
            $this->selectedCustomerId = $this->lockedRecordId;
        }

        match ($this->activeTab) {
            'crear' => $this->createCustomer(),
            'editar' => $this->updateCustomer(),
            'eliminar' => $this->deleteCustomer(),
            default => abort(404),
        };
    }

    public function createCustomer(): void
    {
        $this->ensureCanManageCustomers();
        $this->normalizeFields();

        $data = $this->validate($this->customerRules(), $this->validationMessages());

        if (! $this->availableAccountants()->contains('id', (int) $data['principalAccountantId'])) {
            $this->addError('principalAccountantId', 'Selecciona un contador o coordinador disponible.');

            return;
        }

        try {
            $customer = DB::transaction(function () use ($data): Customer {
                $customer = Customer::create($this->customerPayload($data) + [
                    'created_by' => auth()->id(),
                ]);

                $customer->accountants()->attach((int) $data['principalAccountantId'], [
                    'status' => true,
                ]);

                return $customer;
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('catalog', 'No fue posible crear el cliente. Inténtalo nuevamente.');

            return;
        }

        app(ReferenceDataCache::class)->forgetCustomerCatalog();
        $this->resetManagementState();
        $this->notice = 'Cliente creado correctamente.';
        $this->dispatch('customer-catalog-updated', customerId: $customer->id, action: 'created');
    }

    public function updateCustomer(): void
    {
        $this->ensureCanManageCustomers();
        $this->normalizeFields();

        $data = $this->validate(
            ['selectedCustomerId' => $this->activeCustomerRule()] + $this->customerRules(false, true),
            $this->validationMessages(),
        );

        try {
            DB::transaction(function () use ($data): void {
                Customer::query()
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->findOrFail((int) $data['selectedCustomerId'])
                    ->update($this->customerPayload($data));
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('catalog', 'No fue posible actualizar el cliente. Inténtalo nuevamente.');

            return;
        }

        app(ReferenceDataCache::class)->forgetCustomerCatalog();
        $this->notice = 'Cliente actualizado correctamente.';
        $this->dispatch('customer-catalog-updated', customerId: (int) $data['selectedCustomerId'], action: 'updated');
    }

    public function deleteCustomer(): void
    {
        $this->ensureCanManageCustomers();

        $data = $this->validate([
            'selectedCustomerId' => $this->activeCustomerRule(),
        ]);

        $customer = Customer::query()->whereNull('deleted_at')->findOrFail((int) $data['selectedCustomerId']);
        $expected = trim($customer->name.' '.$customer->last_name.' '.$customer->maternal_last_name);
        if (! $this->typedNameMatches($this->deleteConfirmation, $expected)) {
            $this->rejectDeleteConfirmation(trim($this->deleteConfirmation) === ''
                ? 'Escribe el nombre del cliente para confirmar que quieres eliminarlo.'
                : 'El nombre escrito no coincide con el cliente elegido.');

            return;
        }

        try {
            DB::transaction(function () use ($data): void {
                Customer::query()
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->findOrFail((int) $data['selectedCustomerId'])
                    ->update(['deleted_at' => now()]);
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('catalog', 'No fue posible eliminar el cliente. Inténtalo nuevamente.');

            return;
        }

        $deletedCustomerId = (int) $data['selectedCustomerId'];
        app(ReferenceDataCache::class)->forgetCustomerCatalog();
        $this->resetManagementState();
        if ($this->lockedRecordId !== null) {
            $this->lockedRecordId = null;
            $this->showModal = false;
        }
        $this->notice = 'Cliente eliminado. Su historial y relaciones se conservaron.';
        $this->dispatch('customer-catalog-updated', customerId: $deletedCustomerId, action: 'deleted');
    }

    public function render()
    {
        $this->ensureCanManageCustomers();
        $catalog = app(ReferenceDataCache::class)->customerCatalog();
        $customers = $catalog['customers'];

        return view('livewire.customer.catalog-manager', [
            'customers' => $customers,
            'availableAccountants' => $catalog['accountants'],
            'selectedCustomer' => $this->selectedCustomerId
                ? $customers->firstWhere('id', $this->selectedCustomerId)
                : null,
        ]);
    }

    private function customerRules(
        bool $requiresAccountant = true,
        bool $ignoreSelectedCustomer = false,
    ): array {
        $uniqueRfc = Rule::unique('customers', 'rfc');

        if ($ignoreSelectedCustomer && $this->selectedCustomerId) {
            $uniqueRfc->ignore($this->selectedCustomerId);
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'lastName' => ['nullable', 'string', 'max:255'],
            'maternalLastName' => ['nullable', 'string', 'max:255'],
            'rfc' => [
                'required',
                'string',
                'max:15',
                $uniqueRfc,
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'codePhone' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9\s\-\+\(\)]*$/', 'max:15'],
            'address' => ['nullable', 'string', 'max:255'],
            'observation' => ['nullable', 'string', 'max:225'],
        ];

        if ($requiresAccountant) {
            $rules['principalAccountantId'] = ['required', 'integer', 'exists:users,id'];
        }

        return $rules;
    }

    private function activeCustomerRule(): array
    {
        return [
            'required',
            'integer',
            Rule::exists('customers', 'id')->whereNull('deleted_at'),
        ];
    }

    private function validationMessages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'rfc.required' => 'El RFC es obligatorio.',
            'rfc.unique' => 'Este RFC ya está registrado, incluso si el cliente fue eliminado anteriormente.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'phone.regex' => 'Ingresa un teléfono válido.',
            'principalAccountantId.required' => 'Selecciona el contador principal.',
        ];
    }

    private function customerPayload(array $data): array
    {
        return [
            'name' => $data['name'],
            'last_name' => $this->nullIfEmpty($data['lastName'] ?? null),
            'maternal_last_name' => $this->nullIfEmpty($data['maternalLastName'] ?? null),
            'rfc' => $data['rfc'],
            'email' => $this->nullIfEmpty($data['email'] ?? null),
            'codePhone' => filled($data['codePhone'] ?? null) ? (int) $data['codePhone'] : null,
            'phone' => $this->nullIfEmpty($data['phone'] ?? null),
            'address' => $this->nullIfEmpty($data['address'] ?? null),
            'observation' => $this->nullIfEmpty($data['observation'] ?? null),
        ];
    }

    private function availableAccountants()
    {
        return app(ReferenceDataCache::class)->customerCatalog()['accountants'];
    }

    private function normalizeFields(): void
    {
        $this->name = Str::squish($this->name);
        $this->lastName = Str::squish($this->lastName);
        $this->maternalLastName = Str::squish($this->maternalLastName);
        $this->rfc = Str::upper(preg_replace('/\s+/', '', $this->rfc) ?? '');
        $this->email = Str::lower(trim($this->email));
        $this->codePhone = ltrim(trim($this->codePhone), '+');
        $this->phone = trim($this->phone);
        $this->address = Str::squish($this->address);
        $this->observation = trim($this->observation);
    }

    private function resetManagementState(): void
    {
        $this->selectedCustomerId = null;
        $this->principalAccountantId = null;
        $this->notice = null;
        $this->deleteConfirmation = '';
        $this->resetCustomerFields();
        $this->resetValidation();
    }

    private function resetCustomerFields(): void
    {
        $this->name = '';
        $this->lastName = '';
        $this->maternalLastName = '';
        $this->rfc = '';
        $this->email = '';
        $this->codePhone = '52';
        $this->phone = '';
        $this->address = '';
        $this->observation = '';
    }

    /** Compara el nombre escrito sin importar mayúsculas, acentos ni espacios de más. */
    private function typedNameMatches(string $typed, string $expected): bool
    {
        $normalize = fn (string $value): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', \Illuminate\Support\Str::ascii($value))));

        return $normalize($typed) !== '' && $normalize($typed) === $normalize($expected);
    }

    private function rejectDeleteConfirmation(string $message): void
    {
        $this->addError('deleteConfirmation', $message);
        $this->dispatch('notify', message: $message, type: 'error');
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function ensureCanManageCustomers(): void
    {
        $user = auth()->user();

        abort_unless(
            $user?->isAdmin()
                && app(PermissionAccessService::class)->allows($user, 'administration.organization.manage'),
            403,
        );
    }
}
