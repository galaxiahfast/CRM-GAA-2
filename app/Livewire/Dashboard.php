<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Component;

class Dashboard extends Component
{
    public $search = '';

    public $months = null;

    public $years = [2023, 2024, 2025, 2026, 2027, 2028];

    public $selectedMonth = null;

    public $selectedYear = null;

    public $totalFilesMonth = 0;

    public $totalFilesYear = 0;

    public $totalFiles = 0;

    public $customers = [];

    public $customerIds = null;

    public $services = null;

    public $serviceRelation = null;

    public $percentage = 0;

    public $percentages = [];

    public $customerId = null;

    public $filterType = 'incomplete';

    public $totalFilesAvaible = 0;

    public bool $dashboardReady = false;

    public int $customerPage = 1;

    public int $customerColumns = 3;

    public function customersPerPage(): int
    {
        // Tres filas de tarjetas por página (con tres columnas, 9 clientes)
        return max(1, min(12, $this->customerColumns)) * 3;
    }

    public function setCustomerColumns(int $columns): void
    {
        $firstCustomerIndex = ($this->customerPage - 1) * $this->customersPerPage();
        $this->customerColumns = max(1, min(12, $columns));
        $this->customerPage = intdiv($firstCustomerIndex, $this->customersPerPage()) + 1;
    }

    public function mount($customer = null)
    {
        $this->months = collect(json_decode(File::get(resource_path('/data/months.json')), true));
        $this->selectedMonth = now()->month - 1;
        $this->selectedYear = now()->year;
        $this->loadDashboard();
    }

    public function loadDashboard(): void
    {
        if ($this->dashboardReady) {
            return;
        }

        $this->services = Service::with('subServices')->get()->keyBy('id');
        $this->customerIds = Customer::whereNull('deleted_at')
            ->where('created_by', auth()->id())
            ->pluck('id');

        $this->getCustomers();
        $this->refreshFileTotals();
        $this->calculatePercentage();
        $this->dashboardReady = true;
    }

    public function getCustomers()
    {
        $user = auth()->user();
        $role = $user->role?->role;

        // Un rol nuevo puede no tener todavía una regla de clientes asociada.
        // En ese caso el dashboard debe mostrarse vacío, no fallar al iniciar sesión.
        $this->customers = collect();

        if ($user->isAdmin() || $role === 'Coordinador') {
            $this->customers = Customer::query()
                ->whereNull('deleted_at')
                ->get();
        } elseif ($role === 'Contador') {
            $this->customers = Customer::whereHas('accountants', function ($q) use ($user) {
                $q->where('accountant_id', $user->id);
            })
                ->whereNull('deleted_at')
                ->with([
                    'accountants' => function ($q) {
                        $q->wherePivot('status', 1);
                    },
                ])
                ->get();
        } elseif ($user->role?->usesPermissionProfile(\App\Models\Role::PROFILE_AUXILIARY) || $role === 'Auxiliar') {
            $this->customers = Customer::whereHas('interns', function ($q) use ($user) {
                $q->where('intern_id', $user->id);
            })
                ->whereNull('deleted_at')
                ->with(['interns'])
                ->get();
        }

        $this->attachLightRelations($this->customers);
    }

    /**
     * Servicios, estados y declaraciones de cada cliente como filas ligeras (id y service_id; id) en lugar de modelos con tabla
     * pivote: con miles de clientes, crear esos modelos era más de la mitad del tiempo de carga. La vista solo lee esos campos.
     */
    private function attachLightRelations($customers): void
    {
        if ($customers->isEmpty()) {
            return;
        }

        $ids = $customers->modelKeys();
        $services = DB::table('customer_services as cs')
            ->join('sub_services as ss', 'ss.id', '=', 'cs.sub_service_id')
            ->whereIn('cs.customer_id', $ids)
            ->get(['cs.customer_id', 'ss.id', 'ss.service_id'])
            ->groupBy('customer_id');
        $states = DB::table('customer_states')->whereIn('customer_id', $ids)->get(['customer_id', 'state_id as id'])->groupBy('customer_id');
        $statements = DB::table('customer_statements')->whereIn('customer_id', $ids)->get(['customer_id', 'statement_id as id'])->groupBy('customer_id');

        foreach ($customers as $customer) {
            $customer->setRelation('services', $services->get($customer->id, collect()));
            $customer->setRelation('states', $states->get($customer->id, collect()));
            $customer->setRelation('statements', $statements->get($customer->id, collect()));
        }
    }

    public function calculatePercentage()
    {
        $customers = collect($this->customers);
        $this->percentages = [];

        if ($customers->isEmpty()) {
            return;
        }

        $customerIds = $customers->pluck('id')->all();
        // Filas ligeras (sin modelos Eloquent): con miles de archivos, crear un modelo por fila era lo más caro
        $periodFilesByCustomer = $this->applyPeriod(CustomerFile::query()
            ->select([
                'customer_id',
                'sub_service_id',
                'file_type',
                'declaration_type',
                'statement_id',
                'state_id',
            ])
            ->whereIn('customer_id', $customerIds))
            ->toBase()
            ->get()
            ->groupBy('customer_id');

        // Las comprobaciones de comprobantes normales históricamente no están
        // limitadas al periodo seleccionado. Se cargan una sola vez y se
        // conservan las mismas reglas sin hacer una consulta por cada archivo.
        // Los comprobantes normales solo se consultan para los clientes que tienen alguna complementaria en el periodo (son los
        // únicos para los que el cálculo los necesita); solo importa qué combinaciones existen, así que va con DISTINCT.
        $customersWithComplementary = [];
        foreach ($periodFilesByCustomer as $customerId => $files) {
            foreach ($files as $file) {
                if ((int) $file->declaration_type === 0 && (int) $file->file_type === 1) {
                    $customersWithComplementary[] = $customerId;
                    break;
                }
            }
        }

        $normalFilesByCustomer = $customersWithComplementary === [] ? collect() : CustomerFile::query()
            ->select(['customer_id', 'sub_service_id', 'statement_id', 'state_id'])
            ->distinct()
            ->whereIn('customer_id', $customersWithComplementary)
            ->where('declaration_type', 1)
            ->where('file_type', 0)
            ->toBase()
            ->get()
            ->groupBy('customer_id');

        foreach ($customers as $customer) {
            $normalStateIds = [];
            $normalStatementIds = [];
            $normalSubServiceIds = [];
            foreach ($normalFilesByCustomer->get($customer->id, []) as $file) {
                if ($file->state_id !== null) {
                    $normalStateIds[(int) $file->state_id] = true;
                }
                if ($file->statement_id !== null) {
                    $normalStatementIds[(int) $file->statement_id] = true;
                }
                if ($file->sub_service_id !== null) {
                    $normalSubServiceIds[(int) $file->sub_service_id] = true;
                }
            }

            // Una sola pasada por los archivos del periodo: cuántos hay por apartado y cuáles son complementarias
            $filesBySub = [];
            $complementaryBySub = [];
            $complementaryStates = [];
            $complementaryStatements = [];
            foreach ($periodFilesByCustomer->get($customer->id, []) as $file) {
                $sub = $file->sub_service_id === null ? null : (int) $file->sub_service_id;
                if ($sub !== null) {
                    $filesBySub[$sub] = ($filesBySub[$sub] ?? 0) + 1;
                }
                if ((int) $file->declaration_type === 0 && (int) $file->file_type === 1) {
                    if ($sub !== null) {
                        $complementaryBySub[$sub] = ($complementaryBySub[$sub] ?? 0) + 1;
                    }
                    if ($file->state_id !== null) {
                        $complementaryStates[] = (int) $file->state_id;
                    }
                    if ($file->statement_id !== null) {
                        $complementaryStatements[] = (int) $file->statement_id;
                    }
                }
            }

            // Apartados contratados por servicio (en el orden en que aparecen los servicios)
            $subsByService = [];
            foreach ($customer->services as $service) {
                $subsByService[(int) $service->service_id][] = (int) $service->id;
            }
            $statesCount = count($customer->states);
            $statementsCount = count($customer->statements);

            foreach ($subsByService as $serviceId => $subServicesIds) {
                $key = "{$customer->id}-{$serviceId}";
                $filesCount = 0;
                $complementaryAcuse = 0;
                foreach ($subServicesIds as $sub) {
                    $filesCount += $filesBySub[$sub] ?? 0;
                    $complementaryAcuse += $complementaryBySub[$sub] ?? 0;
                }

                $totalFilesAvaible = count($subServicesIds) * 2;

                if (in_array(1, $subServicesIds, true)) {
                    $totalFilesAvaible -= 2;
                    $totalFilesAvaible += $statesCount * 2;

                    foreach ($complementaryStates as $stateId) {
                        $totalFilesAvaible--;
                        if (isset($normalStateIds[$stateId])) {
                            $filesCount--;
                        }
                    }
                }

                if (in_array(6, $subServicesIds, true)) {
                    $totalFilesAvaible -= 2;
                    $totalFilesAvaible += $statementsCount * 2;

                    foreach ($complementaryStatements as $statementId) {
                        $totalFilesAvaible--;
                        if (isset($normalStatementIds[$statementId])) {
                            $filesCount--;
                        }
                    }
                }

                // Complementarias de los demás apartados (no 1 ni 6) de este servicio
                foreach ($subServicesIds as $sub) {
                    if ($sub === 1 || $sub === 6) {
                        continue;
                    }
                    $count = $complementaryBySub[$sub] ?? 0;
                    $totalFilesAvaible -= $count;
                    if (isset($normalSubServiceIds[$sub])) {
                        $filesCount -= $count;
                    }
                }

                if ($complementaryAcuse > 0) {
                    $totalFilesAvaible += $complementaryAcuse * 2;
                }

                $this->percentages[$key] = $filesCount > 0 ? round(($filesCount / $totalFilesAvaible) * 100) : 0;
            }
        }

    }

    /**
     * Rango de fechas del periodo elegido [inicio, fin). Se usa en lugar de whereYear/whereMonth porque así la consulta puede
     * usar el índice de upload_period. null = mes no válido (no hay archivos que coincidan).
     */
    private function periodRange(): ?array
    {
        $year = (int) $this->selectedYear;
        $month = (int) $this->selectedMonth;

        if ($year < 1 || $month < 1 || $month > 12) {
            return null;
        }

        $start = Carbon::create($year, $month, 1)->startOfDay();

        return [$start->toDateString(), $start->copy()->addMonth()->toDateString()];
    }

    /** Aplica el periodo elegido (mes y año) a una consulta de archivos; con los dos vacíos no filtra, como antes. */
    private function applyPeriod($query)
    {
        if (! ($this->selectedMonth || $this->selectedYear)) {
            return $query;
        }

        $range = $this->periodRange();

        return $range
            ? $query->where('upload_period', '>=', $range[0])->where('upload_period', '<', $range[1])
            : $query->whereRaw('1 = 0');
    }

    /** Total de archivos, del año y del mes elegido en una sola consulta. */
    public function refreshFileTotals(): void
    {
        $ids = $this->customerIds;

        if ($ids === null || count($ids) === 0) {
            $this->totalFiles = $this->totalFilesYear = $this->totalFilesMonth = 0;

            return;
        }

        $query = CustomerFile::query()->whereIn('customer_id', $ids);
        $yearStart = $this->selectedYear ? Carbon::create((int) $this->selectedYear, 1, 1)->toDateString() : null;
        $yearEnd = $this->selectedYear ? Carbon::create((int) $this->selectedYear + 1, 1, 1)->toDateString() : null;
        $range = ($this->selectedMonth && $this->selectedYear) ? $this->periodRange() : null;

        $row = $query->toBase()->selectRaw(
            'count(*) as total, '
            .($yearStart ? 'coalesce(sum(upload_period >= ? and upload_period < ?), 0)' : '0').' as year_total, '
            .($range ? 'coalesce(sum(upload_period >= ? and upload_period < ?), 0)' : 'count(*)').' as month_total',
            array_merge($yearStart ? [$yearStart, $yearEnd] : [], $range ? $range : [])
        )->first();

        $this->totalFiles = (int) $row->total;
        $this->totalFilesYear = $yearStart ? (int) $row->year_total : (int) $row->total;
        $this->totalFilesMonth = (int) $row->month_total;
        // Con mes sin rango válido (mes y año elegidos pero el mes no existe) no hay archivos del mes
        if ($this->selectedMonth && $this->selectedYear && ! $range) {
            $this->totalFilesMonth = 0;
        }
    }

    public function customersPorcentageIncomplete()
    {
        $this->filterType = 'incomplete';
        $this->customerPage = 1;
    }

    public function customersPorcentageComplete()
    {
        $this->filterType = 'complete';
        $this->customerPage = 1;
    }

    /**
     * Actividad reciente del costado: los últimos archivos que subieron los contadores a los clientes del informe,
     * con quién lo subió, a qué cliente y cuándo.
     */
    public function getRecentUploadsProperty()
    {
        $customers = collect($this->customers ?? [])->keyBy('id');
        if ($customers->isEmpty()) {
            return collect();
        }

        $files = CustomerFile::query()
            ->whereIn('customer_id', $customers->keys())
            ->latest('created_at')
            ->latest('id')
            ->limit(30)
            ->get(['id', 'customer_id', 'user_id', 'file_type', 'declaration_type', 'created_at']);

        $users = User::whereIn('id', $files->pluck('user_id')->filter()->unique())->get()->keyBy('id');

        return $files->map(fn ($file) => [
            'id' => $file->id,
            'user' => $users->get($file->user_id),
            'customer' => $customers->get($file->customer_id),
            // file_type: 1 acuse, 0 comprobante · declaration_type: 1 normal, 0 complementaria
            'file' => ((int) $file->file_type === 1 ? 'Acuse' : 'Comprobante').' '.((int) $file->declaration_type === 1 ? 'normal' : 'complementaria'),
            'at' => $file->created_at,
        ]);
    }

    /** Archivos subidos hoy a los clientes del informe (etiqueta del costado). */
    public function getUploadsTodayProperty(): int
    {
        $ids = collect($this->customers ?? [])->pluck('id');

        // Rango de hoy (en vez de whereDate) para poder usar el índice de created_at
        return $ids->isEmpty() ? 0 : CustomerFile::whereIn('customer_id', $ids)
            ->where('created_at', '>=', today())
            ->where('created_at', '<', today()->addDay())
            ->count();
    }

    public function getFilteredCustomersProperty()
    {
        $search = mb_strtolower(trim((string) $this->search));
        $customers = collect($this->customers)
            ->when($search !== '', function ($customers) use ($search) {
                return $customers->filter(function ($customer) use ($search): bool {
                    $searchable = mb_strtolower(implode(' ', array_filter([
                        $customer->name,
                        $customer->last_name,
                        $customer->maternal_last_name,
                        $customer->rfc,
                    ])));

                    return str_contains($searchable, $search);
                });
            });

        if (empty($this->percentages)) {
            return $customers;
        }

        // Promedio de los servicios de cada cliente, calculado una sola vez (las llaves son «cliente-servicio»)
        $totals = [];
        foreach ($this->percentages as $key => $percentage) {
            $customerId = (int) $key;
            $totals[$customerId][0] = ($totals[$customerId][0] ?? 0) + $percentage;
            $totals[$customerId][1] = ($totals[$customerId][1] ?? 0) + 1;
        }

        $wantComplete = $this->filterType === 'complete';

        return $customers->filter(function ($customer) use ($totals, $wantComplete) {
            if (! isset($totals[$customer->id])) {
                return false;
            }

            $average = $totals[$customer->id][0] / $totals[$customer->id][1];

            return $wantComplete ? $average == 100 : $average < 100;
        });
    }

    public function countTotalFilesMonth()
    {
        $this->totalFilesMonth = $this->selectedMonth && $this->selectedYear
            ? $this->applyPeriod(CustomerFile::whereIn('customer_id', $this->customerIds))->count()
            : CustomerFile::whereIn('customer_id', $this->customerIds)->count();
    }

    public function countTotalFilesYear()
    {
        $this->totalFilesYear = CustomerFile::whereIn('customer_id', $this->customerIds)->when($this->selectedYear, function ($query) {
            $query->where('upload_period', '>=', Carbon::create((int) $this->selectedYear, 1, 1)->toDateString())
                ->where('upload_period', '<', Carbon::create((int) $this->selectedYear + 1, 1, 1)->toDateString());
        })->count();
    }

    public function countTotalFiles()
    {
        $this->totalFiles = CustomerFile::whereIn('customer_id', $this->customerIds)->count();
    }

    public function updatedSelectedMonth()
    {
        $this->customerPage = 1;
        $this->calculatePercentage();
        $this->refreshFileTotals();
    }

    public function updatedSelectedYear()
    {
        $this->customerPage = 1;
        $this->calculatePercentage();
        $this->refreshFileTotals();
    }

    public function updatedSearch()
    {
        $this->customerPage = 1;
    }

    public function setCustomerPage(int $page): void
    {
        $lastPage = max(1, (int) ceil($this->filteredCustomers->count() / $this->customersPerPage()));
        $this->customerPage = max(1, min($page, $lastPage));
        $this->dispatch('dashboard-page-changed');
    }

    public function redirectToCreateCustomer()
    {
        redirect()->to('/customers/create');
    }

    public function render()
    {
        return view('livewire.dashboard', [
            // Conserva el contrato usado por vistas y pruebas existentes sin
            // volver a ejecutar la antigua consulta duplicada del dashboard.
            'customersPaginate' => collect($this->customers),
        ]);
    }
}
