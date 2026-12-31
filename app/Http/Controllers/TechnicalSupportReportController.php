<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\TechnicalSupportReport;
use App\Models\TechnicalSupportReportMovement;
use App\Models\User;
use App\Services\Support\TechnicalSupportReportPdfService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PharData;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TechnicalSupportReportController extends Controller
{
    public function index(TechnicalSupportReportPdfService $pdf): View
    {
        $catalog = collect($pdf->catalog())
            ->map(fn (array $item, string $key): array => ['key' => $key, ...$item, 'group' => $this->catalogGroup($key)])
            ->values();

        return view('support.technical-reports', [
            'activeTab' => 'generate',
            'catalog' => $catalog,
            // Como las áreas de Reloj Checador: los servicios se muestran por tema, en este orden
            'catalogGroups' => $catalog->groupBy('group')->sortBy(fn ($items, string $group): int => array_search($group, self::CATALOG_GROUPS, true)),
            'peopleDirectory' => $this->peopleDirectory(),
            'trashedReports' => $this->trashedReports(),
            'lastReportAt' => TechnicalSupportReport::query()->max('issued_at'),
        ]);
    }

    public function history(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $recipient = trim((string) $request->query('recipient', ''));
        $target = trim((string) $request->query('target', ''));
        [$from, $to, $dateRange] = $this->requestedRange($request);

        $filterReports = TechnicalSupportReport::query()
            ->get(['service_recipient', 'supports', 'issued_at']);

        $reportsQuery = TechnicalSupportReport::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('folio', 'like', '%'.$search.'%')
                        ->orWhere('service_recipient', 'like', '%'.$search.'%')
                        ->orWhere('responsible', 'like', '%'.$search.'%')
                        ->orWhere('supports', 'like', '%'.$search.'%');
                });
            })
            ->when($recipient !== '', fn ($query) => $query->where('service_recipient', $recipient))
            ->when($target !== '', fn ($query) => $query->where('supports', 'like', '%'.$target.'%'))
            ->when($dateRange !== null, fn ($query) => $query->whereBetween('issued_at', $dateRange))
            ->latest('issued_at')
            ->latest('id');

        return view('support.technical-reports', [
            'activeTab' => 'history',
            'trashedReports' => $this->trashedReports(),
            'reports' => $reportsQuery->paginate(20)->withQueryString(),
            'filters' => compact('search', 'recipient', 'target', 'from', 'to'),
            'lastReportAt' => $filterReports->max('issued_at'),
            'folioOptions' => TechnicalSupportReport::query()
                ->when($dateRange !== null, fn ($query) => $query->whereBetween('issued_at', $dateRange))
                ->latest('issued_at')
                ->latest('id')
                ->pluck('folio')
                ->values(),
            'recipientOptions' => $filterReports
                ->pluck('service_recipient')
                ->filter()
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
            'targetOptions' => $filterReports
                ->flatMap(fn (TechnicalSupportReport $report) => collect($report->supports ?? [])
                    ->flatMap(fn (array $support) => $support['targets'] ?? []))
                ->map(fn (string $name): string => trim($name))
                ->filter()
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
        ]);
    }

    public function movementHistory(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $action = trim((string) $request->query('action', ''));
        $actor = trim((string) $request->query('user', ''));
        [$from, $to, $dateRange] = $this->requestedRange($request);

        if (! in_array($action, [
            TechnicalSupportReportMovement::ACTION_CREATED,
            TechnicalSupportReportMovement::ACTION_DELETED,
            TechnicalSupportReportMovement::ACTION_RESTORED,
            TechnicalSupportReportMovement::ACTION_PURGED,
        ], true)) {
            $action = '';
        }

        $allMovements = TechnicalSupportReportMovement::query()
            ->with('user:id,name')
            ->get(['id', 'folio', 'action', 'user_id', 'user_name', 'occurred_at']);

        $inSelectedDate = fn ($query) => $query->when($dateRange !== null, fn ($query) => $query->whereBetween('occurred_at', $dateRange));

        $movementsQuery = TechnicalSupportReportMovement::query()
            ->with('user:id,name,email')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('folio', 'like', '%'.$search.'%')
                        ->orWhere('user_name', 'like', '%'.$search.'%')
                        ->orWhere('user_email', 'like', '%'.$search.'%');
                });
            })
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($actor !== '', function ($query) use ($actor): void {
                $query->where(function ($query) use ($actor): void {
                    $query->where('user_name', $actor)
                        ->orWhereHas('user', fn ($user) => $user->where('name', $actor));
                });
            });

        $movementsQuery = $inSelectedDate($movementsQuery)
            ->latest('occurred_at')
            ->latest('id');

        return view('support.technical-reports', [
            'activeTab' => 'movements',
            'trashedReports' => $this->trashedReports(),
            'movements' => $movementsQuery->paginate(30)->withQueryString(),
            'filters' => compact('search', 'action', 'from', 'to') + ['user' => $actor],
            'lastMovementAt' => $allMovements->max('occurred_at'),
            'folioOptions' => $inSelectedDate(TechnicalSupportReportMovement::query())
                ->latest('occurred_at')
                ->latest('id')
                ->pluck('folio')
                ->unique()
                ->values(),
            'actionOptions' => [
                ['value' => TechnicalSupportReportMovement::ACTION_CREATED, 'label' => 'Reporte generado'],
                ['value' => TechnicalSupportReportMovement::ACTION_DELETED, 'label' => 'Reporte eliminado'],
                ['value' => TechnicalSupportReportMovement::ACTION_RESTORED, 'label' => 'Reporte restaurado'],
                ['value' => TechnicalSupportReportMovement::ACTION_PURGED, 'label' => 'Borrado definitivo'],
            ],
            'userOptions' => $allMovements
                ->map(fn (TechnicalSupportReportMovement $movement): string => trim((string) ($movement->user_name ?: $movement->user?->name)))
                ->filter()
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
        ]);
    }

    /** Temas en los que se agrupan los servicios al generar un reporte (en este orden). */
    private const CATALOG_GROUPS = ['CONTPAQi', 'Office, Excel y otros programas', 'SQL, bases de datos y sistemas', 'Correo electrónico', 'Red e internet', 'Windows y equipo'];

    private function catalogGroup(string $key): string
    {
        return match (true) {
            str_contains($key, 'contpaqi') || $key === 'company_database_access_error' => 'CONTPAQi',
            str_contains($key, 'office') || str_contains($key, 'excel') || str_contains($key, 'microsoft_365')
                || str_contains($key, 'claude') || str_contains($key, 'autocad') || str_contains($key, 'linked') => 'Office, Excel y otros programas',
            str_contains($key, 'sql') || str_contains($key, 'database') || str_contains($key, 'audictamen')
                || str_contains($key, 'powershell') || $key === 'ifacture_services_photo_record' => 'SQL, bases de datos y sistemas',
            str_contains($key, 'email') => 'Correo electrónico',
            str_contains($key, 'network') || $key === 'ifacture_server_name_resolution' || $key === 'antivirus_web_access' => 'Red e internet',
            default => 'Windows y equipo',
        };
    }

    /**
     * Periodo de los historiales («Desde» y «Hasta», como en Reloj Checador). Sin fechas se ven todos los registros.
     * `date` (un solo día) se sigue aceptando para los enlaces anteriores.
     *
     * @return array{0: string, 1: string, 2: array{0: CarbonImmutable, 1: CarbonImmutable}|null}
     */
    private function requestedRange(Request $request): array
    {
        $timezone = config('support.timezone', 'America/Mexico_City');
        $valid = fn ($value): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) === 1 ? (string) $value : '';
        $legacyDate = $valid($request->query('date'));
        $from = $valid($request->query('from')) ?: $legacyDate;
        $to = $valid($request->query('to')) ?: $legacyDate;

        // Al entrar sin elegir periodo se ven los últimos 30 días; con las fechas vacías se ven todos (periodo=todo lo conserva)
        if (! $request->hasAny(['from', 'to', 'date', 'periodo'])) {
            $today = CarbonImmutable::now($timezone);
            [$from, $to] = [$today->subDays(29)->format('Y-m-d'), $today->format('Y-m-d')];
        }

        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $start = $from !== '' ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $from.' 00:00:00', $timezone)->utc() : null;
        $end = $to !== '' ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $to.' 23:59:59', $timezone)->utc() : null;

        $range = $start || $end
            ? [$start ?? CarbonImmutable::create(2000, 1, 1, 0, 0, 0, 'UTC'), $end ?? CarbonImmutable::now('UTC')->addYear()]
            : null;

        return [$from, $to, $range];
    }

    public function store(Request $request, TechnicalSupportReportPdfService $pdf): RedirectResponse
    {
        $catalog = $pdf->catalog();
        $validated = $request->validate([
            'supports' => ['required', 'array', 'min:1', 'max:8'],
            'supports.*' => ['required', 'string', 'distinct', Rule::in(array_keys($catalog))],
            'support_quantities' => ['required', 'array'],
            'support_quantities.*' => ['required', 'integer', 'min:1', 'max:999'],
            'support_targets' => ['nullable', 'array'],
            'support_targets.*' => ['nullable', 'string', 'max:3000'],
            'versions_applied' => ['nullable', 'string', 'max:2000'],
        ], [
            'supports.required' => 'Selecciona al menos un servicio de soporte.',
            'supports.max' => 'Selecciona como máximo ocho servicios por reporte.',
        ]);

        $selectedSupports = collect($validated['supports'])
            ->map(function (string $key) use ($catalog, $validated): array {
                $targets = collect(preg_split('/\r\n|\r|\n/', (string) data_get($validated, 'support_targets.'.$key, '')))
                    ->map(fn (string $target): string => trim($target))
                    ->filter()
                    ->unique()
                    ->take(50)
                    ->values()
                    ->all();

                return [
                    'key' => $key,
                    ...$catalog[$key],
                    'quantity' => (int) data_get($validated, 'support_quantities.'.$key, 1),
                    'targets' => $targets,
                ];
            })
            ->values()
            ->all();

        $this->validateTargets($selectedSupports);
        $serviceRecipient = $this->resolveRecipient($selectedSupports);

        $hasServerUpdate = collect($validated['supports'])
            ->contains(fn (string $key): bool => str_ends_with($key, '_server_update'));

        $versions = collect(preg_split('/\r\n|\r|\n/', (string) ($validated['versions_applied'] ?? '')))
            ->map(fn (string $version): string => trim($version))
            ->filter()
            ->values()
            ->take(20)
            ->all();

        if ($hasServerUpdate && $versions === []) {
            throw ValidationException::withMessages([
                'versions_applied' => 'Escribe todas las versiones aplicadas en la actualización del servidor.',
            ]);
        }

        $details = [
            'versions_applied' => $hasServerUpdate ? $versions : [],
        ];

        $actor = $request->user();

        $report = DB::transaction(function () use ($selectedSupports, $details, $serviceRecipient, $actor): TechnicalSupportReport {
            $localIssuedAt = now(config('support.timezone', 'America/Mexico_City'));
            $report = TechnicalSupportReport::create([
                'folio' => 'PENDING-'.Str::uuid(),
                'issued_at' => $localIssuedAt->clone()->utc(),
                'responsible' => 'Julian Emiliano Ortiz Rivero',
                'service_recipient' => $serviceRecipient,
                'supports' => $selectedSupports,
                'details' => $details,
                'created_by' => auth()->id(),
            ]);

            $report->update([
                'folio' => 'ST-'.$localIssuedAt->format('Ymd').'-'.str_pad((string) $report->id, 4, '0', STR_PAD_LEFT),
            ]);

            $report->movements()->create([
                'folio' => $report->folio,
                'action' => TechnicalSupportReportMovement::ACTION_CREATED,
                'user_id' => $actor?->id,
                'user_name' => $actor?->name,
                'user_email' => $actor?->email,
                'report_snapshot' => $report->fresh()->toArray(),
                'occurred_at' => now(),
            ]);

            return $report->refresh();
        });

        return redirect()
            ->route('soporte.reportes-tecnicos.history', ['created' => $report->folio])
            ->with('status', 'Reporte '.$report->folio.' generado correctamente.');
    }

    public function pdf(
        Request $request,
        TechnicalSupportReport $report,
        TechnicalSupportReportPdfService $pdf,
    ): Response {
        $data = $pdf->data($report);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->generate($report), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$data['filename'].'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, TechnicalSupportReport $report): RedirectResponse
    {
        $user = $request->user();

        // Solo el administrador o quien generó el reporte puede eliminarlo.
        abort_unless($user !== null && ($user->isAdmin() || (int) $report->created_by === (int) $user->id), 403);

        $folio = $report->folio;

        DB::transaction(function () use ($report, $user): void {
            $report->movements()->create([
                'folio' => $report->folio,
                'action' => TechnicalSupportReportMovement::ACTION_DELETED,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'report_snapshot' => $report->toArray(),
                'occurred_at' => now(),
            ]);

            $report->forceFill(['deleted_by' => $user->id])->save();
            $report->delete();
        });

        return back()->with('status', 'Reporte '.$folio.' enviado a la papelera.');
    }

    public function restore(Request $request, TechnicalSupportReport $report): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTrashAction($user, $report);

        DB::transaction(function () use ($report, $user): void {
            $report->restore();
            $report->forceFill(['deleted_by' => null])->save();

            $report->movements()->create([
                'folio' => $report->folio,
                'action' => TechnicalSupportReportMovement::ACTION_RESTORED,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'report_snapshot' => $report->toArray(),
                'occurred_at' => now(),
            ]);
        });

        return back()->with('status', 'Reporte '.$report->folio.' restaurado correctamente.');
    }

    public function purge(Request $request, TechnicalSupportReport $report): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTrashAction($user, $report);

        $folio = $report->folio;

        DB::transaction(function () use ($report, $user): void {
            $report->movements()->create([
                'folio' => $report->folio,
                'action' => TechnicalSupportReportMovement::ACTION_PURGED,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'report_snapshot' => $report->toArray(),
                'occurred_at' => now(),
            ]);

            $report->forceDelete();
        });

        return back()->with('status', 'Reporte '.$folio.' eliminado de forma permanente.');
    }

    /**
     * Reportes en la papelera que el usuario puede gestionar: el administrador ve todos;
     * los demás, solo los que generaron.
     */
    private function trashedReports()
    {
        $user = auth()->user();

        return TechnicalSupportReport::onlyTrashed()
            ->when($user !== null && ! $user->isAdmin(), fn ($query) => $query->where('created_by', $user->id))
            ->latest('deleted_at')
            ->limit(200)
            ->get();
    }

    /**
     * Directorio para elegir a quién se atendió: colaboradores con su departamento actual y
     * clientes externos (los registrados más los nombres usados antes en otros reportes).
     *
     * @return \Illuminate\Support\Collection<int, array{name: string, group: string, type: string}>
     */
    private function peopleDirectory()
    {
        $users = User::query()
            ->with('activeOrganizationalProfile.physicalArea:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'last_name'])
            ->map(fn (User $user): array => [
                'name' => trim($user->name.' '.$user->last_name),
                'group' => (string) ($user->activeOrganizationalProfile?->physicalArea?->name ?? ''),
                'type' => 'user',
            ]);

        $customers = Customer::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['name', 'last_name', 'maternal_last_name'])
            ->map(fn (Customer $customer): array => [
                'name' => trim(implode(' ', array_filter([$customer->name, $customer->last_name, $customer->maternal_last_name]))),
                'group' => '',
                'type' => 'client',
            ]);

        $previous = TechnicalSupportReport::query()
            ->get(['supports'])
            ->flatMap(fn (TechnicalSupportReport $report) => collect($report->supports ?? [])
                ->flatMap(fn (array $support) => $support['targets'] ?? []))
            ->map(fn ($name): array => ['name' => trim((string) $name), 'group' => '', 'type' => 'client']);

        return $users
            ->merge($customers)
            ->merge($previous)
            ->filter(fn (array $person): bool => $person['name'] !== '')
            ->unique(fn (array $person): string => mb_strtolower($person['name']))
            ->sortBy(fn (array $person): string => mb_strtolower($person['name']), SORT_NATURAL)
            ->values();
    }

    /**
     * Cada servicio necesita, como máximo, tantas personas como la cantidad indicada, y el
     * reporte al menos una persona o cliente (de ahí sale el destinatario).
     *
     * @param  array<int, array<string, mixed>>  $selectedSupports
     */
    private function validateTargets(array $selectedSupports): void
    {
        $errors = [];

        foreach ($selectedSupports as $support) {
            $quantity = max(1, (int) $support['quantity']);

            if (count($support['targets']) > $quantity) {
                $errors['support_targets.'.$support['key']] = sprintf(
                    '«%s»: la cantidad es %d, así que puedes elegir como máximo %d %s.',
                    $support['title'] ?? $support['key'],
                    $quantity,
                    $quantity,
                    $quantity === 1 ? 'persona' : 'personas',
                );
            }
        }

        if ($errors === [] && collect($selectedSupports)->every(fn (array $support): bool => $support['targets'] === [])) {
            $errors['support_targets'] = 'Elige al menos una persona o cliente atendido.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * El destinatario del reporte sale de quienes se atendieron: el departamento de cada
     * colaborador (puede haber varios) y el nombre de los clientes externos.
     *
     * @param  array<int, array<string, mixed>>  $selectedSupports
     */
    private function resolveRecipient(array $selectedSupports): string
    {
        $directory = $this->peopleDirectory()
            ->keyBy(fn (array $person): string => mb_strtolower($person['name']));

        $groups = [];
        $clients = [];

        foreach (collect($selectedSupports)->flatMap(fn (array $support) => $support['targets'])->unique() as $name) {
            $person = $directory->get(mb_strtolower($name));

            if ($person !== null && $person['type'] === 'user' && $person['group'] !== '') {
                $groups[mb_strtolower($person['group'])] = $person['group'];
            } else {
                $clients[mb_strtolower($name)] = $name;
            }
        }

        $parts = collect($groups)->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->merge(collect($clients)->sort(SORT_NATURAL | SORT_FLAG_CASE))
            ->values();

        $text = $parts->count() > 1
            ? $parts->slice(0, -1)->implode(', ').' y '.$parts->last()
            : (string) $parts->first();

        return Str::limit($text, 180, '');
    }

    private function authorizeTrashAction($user, TechnicalSupportReport $report): void
    {
        abort_unless(
            $user !== null
            && $report->trashed()
            && ($user->isAdmin() || (int) $report->created_by === (int) $user->id),
            403,
        );
    }

    public function downloadSelection(
        Request $request,
        TechnicalSupportReportPdfService $pdf,
    ): BinaryFileResponse {
        $validated = $request->validate([
            'report_folios' => ['required', 'array', 'min:1', 'max:50'],
            'report_folios.*' => ['required', 'string', 'distinct', Rule::exists('technical_support_reports', 'folio')->whereNull('deleted_at')],
        ]);

        $reports = TechnicalSupportReport::query()
            ->whereIn('folio', $validated['report_folios'])
            ->get()
            ->keyBy('folio');

        $temporaryDirectory = storage_path('app/tmp/support-report-zips');
        File::ensureDirectoryExists($temporaryDirectory);
        $temporaryBase = tempnam($temporaryDirectory, 'support-reports-');

        if ($temporaryBase === false) {
            abort(500, 'No se pudo preparar la descarga de reportes.');
        }

        File::delete($temporaryBase);
        $archivePath = $temporaryBase.'.zip';

        try {
            $archive = new PharData($archivePath);

            foreach ($validated['report_folios'] as $folio) {
                $report = $reports->get($folio);
                $archive->addFromString($pdf->data($report)['filename'], $pdf->generate($report));
            }

            unset($archive);
        } catch (Throwable $exception) {
            File::delete($archivePath);
            throw $exception;
        }

        $downloadName = 'reportes-soporte-seleccion-'
            .now(config('support.timezone', 'America/Mexico_City'))->format('Ymd-His')
            .'.zip';

        return response()
            ->download($archivePath, $downloadName, [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ])
            ->deleteFileAfterSend(true);
    }
}
