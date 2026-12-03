<?php

namespace App\Livewire\Customer;

use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\Service;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class DetalleCliente extends GestionClientes
{
    use WithFileUploads;
    public $services;
    public $serviceRelation;
    public $customer;
    public $serviceCounts;
    public $selectedServiceId;
    public $subServicesCustomer = null;
    public $selectedSubServices;
    public $selectedSubService = null;
    public $selectedSubServiceId = null;
    public $isComplementaria = false;
    public $pdfAcuseNormalDB = null;
    public $pdfComprobanteNormalDB = null;
    public $pdfAcuseComplementariaDB = null;
    public $pdfComprobanteComplementariaDB = null;
    public $successMessage = null;
    public $typeMessage = 'success';
    public $iconSVG = null;
    public $states = null;
    public $statements = null;
    public $selectedStateId = null;
    public $selectedStatementId = null;
    public $openStates = [];
    public $openStatements = [];
    public $countPDFs = 0;
    public $totalPdfAvailable = 0;
    public $filter_date = null;
    public $months = null;
    public $selectedMonth = null;
    public $selectedYear = null;
    public $years = [
        2023,
        2024,
        2025,
        2026,
        2027,
        2028
    ];
    public $pdfs = [
        'normal' => [
            'acuse' => null,
            'comprobante' => null
        ],
        'complementaria' => [
            'acuse' => null,
            'comprobante' => null
        ]
    ];
    public $pdfsDB = [
        'normal' => [],
        'complementaria' => []
    ];
    public $notFound = false;
    public $percentage = 0;
    public function mount($customer = null)
    {
        $this->customer = Customer::with([
            'accountants' => function ($q) {
                $q->withPivot('status');
            }, 'services', 'files' => function ($q) {
                $q->withPivot('file_path');
            }, 'states', 'statements'])->find(id: $customer);

        $this->months = collect(json_decode(File::get(resource_path('/data/months.json')), true));

        $this->selectedMonth = now()->month -1;
        $this->selectedYear = now()->year;

        if(!$this->customer){
            $this->notFound = true;
            return;
        }
        // Obtiene los id de los servicios de la tabla subservicios

        $this->services = $this->customer->services->pluck('service_id');

        $this->serviceRelation = Service::with('subServices')->whereIn('id', $this->services)->get();

        $this->serviceCounts = collect(value: $this->services)->countBy();

        $this->selectedServiceId = $this->serviceRelation->first()->id ?? null;

        $this->getSubServices($this->selectedServiceId, $this->customer->id);

        $this->states = $this->customer->states;

        $this->statements = $this->customer->statements;

        $this->countPDFs();
    }

    public function countPDFs()
    {
        $this->countPDFs = $this->customer
            ->files()
            ->when($this->selectedMonth && $this->selectedYear, function ($query){
                $query->whereYear('upload_period', $this->selectedYear)
                      ->whereMonth('upload_period', $this->selectedMonth);
        })->count();

        $this->totalPdfAvailable = $this->calculateTotalPdfRequired();

        // Sin documentos requeridos (cliente sin servicios) el avance es 0: antes dividía entre cero
        $this->percentage = $this->countPDFs > 0 && $this->totalPdfAvailable > 0 ? round(($this->countPDFs / $this->totalPdfAvailable) * 100) : 0;
    }

    protected function calculateTotalPdfRequired()
    {
        $totalRequired = 0;
        $servicesIds = $this->customer->services->pluck('id');

            // Validar sub_servicio id 1 (states)
            if($servicesIds->contains(1)) {
                $totalRequired += $this->customer->states->count() * 2;

                $complementariaAcuseStates = CustomerFile::where('customer_id', $this->customer->id)
                    ->where('declaration_type', 0)
                    ->where('file_type', 1)
                    ->whereNotNull('state_id')
                    ->when($this->selectedMonth && $this->selectedYear, function ($query){
                        $query->whereYear('upload_period', $this->selectedYear)
                        ->whereMonth('upload_period', $this->selectedMonth);})
                    ->get();
                
                foreach ($complementariaAcuseStates as $file) {
                    $hasNormalComprobanteState = CustomerFile::where('customer_id', $this->customer->id)
                    ->where('declaration_type', 1)
                    ->where('file_type', 0)
                    ->where('state_id', $file->state_id)
                    ->exists();

                    if($hasNormalComprobanteState) {
                        $totalRequired--;
                        $this->countPDFs--;
                    } else {
                        $totalRequired--;
                    }
                }
            }
            
            // Validar sub_servicio id 6 (statements)
            if ($servicesIds->contains(6)) {
                $totalRequired += $this->customer->statements->count() * 2;
                $complementariaAcuseStatements = CustomerFile::where('customer_id', $this->customer->id)
                    ->where('declaration_type', 0)
                    ->where('file_type', 1)
                    ->whereNotNull('statement_id')
                    ->when($this->selectedMonth && $this->selectedYear, function ($query){
                        $query->whereYear('upload_period', $this->selectedYear)
                        ->whereMonth('upload_period', $this->selectedMonth);})
                    ->get();

                foreach ($complementariaAcuseStatements as $file) {
                    $hasNormalComprobanteStatement = CustomerFile::where('customer_id', $this->customer->id)
                    ->where('declaration_type', 1)
                    ->where('file_type', 0)
                    ->where('statement_id', $file->statement_id)
                    ->exists();

                    if($hasNormalComprobanteStatement) {
                        $totalRequired --;
                        $this->countPDFs--;
                    } else {
                        $totalRequired--;
                    }
                }
            }

        $otherServices = $this->customer->services->whereNotIn('id', [1, 6]);
        if ($otherServices->isNotEmpty()) {
            $subServiceCount = $otherServices->count();
            $totalRequired += $subServiceCount * 2;
            
            $complementariaAcuseSub = CustomerFile::where('customer_id', $this->customer->id)
                ->where('declaration_type', 0)
                ->where('file_type', 1)
                ->whereIn('sub_service_id', $otherServices->pluck('id'))
                ->whereNotNull('sub_service_id')
                ->when($this->selectedMonth && $this->selectedYear, function ($query){
                    $query->whereYear('upload_period', $this->selectedYear)
                      ->whereMonth('upload_period', $this->selectedMonth);})
                ->get();
            
            foreach ($complementariaAcuseSub as $file) {
                $hasNormalComprobanteSub = CustomerFile::where('customer_id', $this->customer->id)
                ->where('declaration_type', 1)
                ->where('file_type', 0)
                ->where('sub_service_id', $file->sub_service_id)
                ->exists();

                if ($hasNormalComprobanteSub) {
                    $totalRequired--;
                    $this->countPDFs--;
                } else {
                    $totalRequired--;
                }
            }
        }

        $complementaryAcuse = CustomerFile::where('customer_id',  $this->customer->id)
                ->where('declaration_type', 0)
                ->where('file_type', 1)
                ->when($this->selectedMonth && $this->selectedYear, function ($query){
                    $query->whereYear('upload_period', $this->selectedYear)
                      ->whereMonth('upload_period', $this->selectedMonth);})
                ->count();
        if ($complementaryAcuse > 0) {
            $totalRequired += $complementaryAcuse * 2;
        }
        return $totalRequired;
    }


    // Selecciona un servicio y obtiene sus subservicios
    public function selectButton($serviceId, $customerId)
    {
        $this->selectedServiceId = $serviceId;
        // consulta a la DB para obtener los subservicios asociado
        $this->getSubServices($serviceId, $customerId);
    }

    // Obtiene los subservicios de un servicio específico y consigue los archivos asociados al subservicio
    public function getSubServices($serviceId, $customerId)
    {

        $customer = Customer::with(['services' => function ($q) use ($serviceId) {
            $q->where('service_id', $serviceId); // filtramos sub_services por service_id
        }])->find($customerId);

        $this->subServicesCustomer = $customer->services;

        $this->selectedSubServices = $this->subServicesCustomer->first()->id ?? null;

        $this->selectedSubService = $this->subServicesCustomer->first();

        if($this->selectedSubService) {
            $this->selectedSubServiceId = $this->selectedSubService->id;
        }
        //Obtener los archivos al seleccionar el subservicio
        $this->getFiles($this->selectedSubServiceId);
    }

    public function selectSubServiceButton($subServiceId)
    {
        // cambiar el botón seleccionado
        $this->selectedSubServiceId = $subServiceId;
        // actualizar el id del subservicio seleccionado
        $this->selectedSubServices = $subServiceId;
        // filtrar el subservice por los subservicios de cliente
        $this->selectedSubService = $this->subServicesCustomer->find($subServiceId);

        $this->getFiles($subServiceId);

    }

    //Obtiene los archivos de un subservicio específico en una colección o objeto
    public function getFiles($selectedSubServiceId)
    {
        $this->pdfsDB = [
            'normal' => [
                'acuse' => collect(),
                'comprobante' => collect(),
            ],
            'complementaria' => [
                'acuse' => collect(),
                'comprobante' => collect(),
            ],
        ];


        $pdfsFilterBySubService = $this->customer->files()
            ->withPivot('id')
            ->withPivot('file_path')
            ->withPivot('file_type')
            ->withPivot('original_name')
            ->withPivot('declaration_type')
            ->withPivot('state_id')
            ->withPivot('statement_id')
            ->withPivot('updated_at')
            ->withPivot('upload_period')
            ->where('sub_service_id', $selectedSubServiceId)
            ->whereMonth('upload_period', $this->selectedMonth)
            ->whereYear('upload_period', $this->selectedYear)
            ->get();

        if ($selectedSubServiceId === 1) {
            foreach ($pdfsFilterBySubService->groupBy(groupBy: 'pivot.state_id') as $stateId => $files) {
                $this->assignFilesByKey($stateId, $files);
            }
        } elseif ($selectedSubServiceId === 6) {
            foreach ($pdfsFilterBySubService->groupBy(groupBy: 'pivot.statement_id') as $statementId => $files) {
                $this->assignFilesByKey($statementId, $files);
            }
        } else {
            foreach ($pdfsFilterBySubService->groupBy(groupBy: 'pivot.sub_service_id') as $subServiceId => $files) {
                $this->assignFilesByKey($subServiceId, $files);
            }
        }
    }

    private function assignFilesByKey($key, $files)
    {
        $this->pdfsDB['normal'][$key] = [
            'acuse' => $files->filter(
                fn ($item) => $item->pivot->declaration_type ==  1 && $item->pivot->file_type == 1
            ),
            'comprobante' => $files->filter(
                fn ($item) => $item->pivot->declaration_type == 1 && $item->pivot->file_type == 0
            )
        ];
        $this->pdfsDB['complementaria'][$key] = [
            'acuse' => $files->filter(
                fn ($item) => $item->pivot->declaration_type == 0 && $item->pivot->file_type == 1
            ),
            'comprobante' => $files->filter(
                fn ($item) => $item->pivot->declaration_type == 0 && $item->pivot->file_type == 0
            )
            ];
    }

    public function updatedSelectedYear()
    {
        $this->getFiles($this->selectedSubServiceId);
        $this->countPDFs();

    }

    public function updatedSelectedMonth()
    {
        $this->getFiles($this->selectedSubServiceId);
        $this->countPDFs();
    }

    public function toggle()
    {
        $this->getFiles($this->selectedSubServiceId);

        $acuseComplementaria = $this->pdfsDB['complementaria'][$this->selectedSubServiceId]['acuse'] ?? collect();
        $comprobanteComplementaria = $this->pdfsDB['complementaria'][$this->selectedSubServiceId]['comprobante'] ?? collect();

        if ($acuseComplementaria->isEmpty() && $comprobanteComplementaria->isEmpty()) {
            $this->isComplementaria = !$this->isComplementaria;
        } else {
            $this->isComplementaria = false;
        }
    }

    public function toggleState($stateId)
    {
        $this->getFiles($this->selectedSubServiceId);

        $acuseComplementaria = $this->pdfsDB['complementaria'][$stateId]['acuse'] ?? collect();
        $comprobanteComplementaria = $this->pdfsDB['complementaria'][$stateId]['comprobante'] ?? collect();

        if ($acuseComplementaria->isNotEmpty() || $comprobanteComplementaria->isNotEmpty()) {
            return;        
        }

        if (in_array($stateId, $this->openStates)) {
                // Remover el estado si ya está abierto
                $this->openStates = array_diff($this->openStates, [$stateId]);
        } else {
                // Agregar el estado si está cerrado
                $this->openStates[] = $stateId;
        }
    }

    public function toggleStatement($statementId)
    {
        $this->getFiles($this->selectedSubServiceId);

        $acuseComplementaria = $this->pdfsDB['complementaria'][$statementId]['acuse'] ?? collect();
        $comprobanteComplementaria = $this->pdfsDB['complementaria'][$statementId]['comprobante'] ?? collect();

        if ($acuseComplementaria->isNotEmpty() || $comprobanteComplementaria->isNotEmpty()) {
            return;
        }

        if (in_array($statementId, $this->openStatements)) {
            // Remover el estado si ya está abierto
            $this->openStatements = array_diff($this->openStatements, [$statementId]);
        } else {
            // Agregar el estado si está cerrado
            $this->openStatements[] = $statementId;
        }
    }

    //Función para verificar si un estado de state está abierto
    public function isStateOpen($stateId)
    {
        return in_array($stateId, $this->openStates);
    }

    //Función para verificar si un estado de statement está abierto
    public function isStatementOpen($statementId)
    {
        return in_array($statementId, $this->openStatements);
    }

    //Actualiza los archivos cuando cambia el estado de complementaria
    public function updatedIsComplementariaNoEmpty()
    {
        $this->getFiles($this->selectedSubServiceId);
    }

    //Función para actualizar las variables y poder realizar la subida de archivos
    public function handleUpload($stateId = null, $statementId = null)
    {
        $this->selectedStateId = $stateId;
        $this->selectedStatementId = $statementId;
    }

    //Subir pdf
    public function updatedPdfs($value, $key)
    {
        $keys = explode('.', $key);
        if (count($keys) === 2) {
            [$declarationType, $fileType] = $keys;
            $this->handlePdfUpload($declarationType, $fileType);
        }
    }

    //Función helper 
    private function handlePdfUpload($declarationType, $fileType)
    {
        $validator = Validator::make(
        ["pdfsValidate" => $this->pdfs[$declarationType][$fileType] ?? null],
        ["pdfsValidate" => 'required|file|mimes:pdf|max:8000'],
        ["pdfsValidate.required" => "Debes seleccionar un archivo PDF",
            "pdfsValidate.mimes" => "El archivo debe ser un PDF",
            "pdfsValidate.max" => "El archivo no debe superar los 8MB"]
        );

        if ($validator->fails()) {
            $this->addError(
            "pdfsValidate",
            $validator->errors()->first("pdfsValidate")
            );
            $this->getFiles($this->selectedSubServiceId);
            return;
        }
        // $this->validate([
        //     "pdfsValidate" => 'required|file|mimes:pdf|max:2048',
        // ]);

        $pdfFile = $this->pdfs[$declarationType][$fileType];

        if(!$pdfFile) {
            $this->addError("pdfs.$declarationType.$fileType", 'No se encontró el archivo a subir');
            return;
        }
        $isNormal = $declarationType === 'normal';

        $uploadPeriod = now()->startOfMonth();
        $uploadPeriod = Carbon::create($this->selectedYear, $this->selectedMonth, now()->day);
        
        try {
            $service = Service::find($this->selectedServiceId);
            $taxFolder = $service->service;
            $taxFolderReplace = str_replace(' ', '', $taxFolder);

            $yearFolder = 'pdfs/' . $this->selectedYear;
            $rfcFolder = $yearFolder . '/' . $this->customer->rfc;
            $serviceFolder = $rfcFolder . '/'. $taxFolderReplace;

            if (!Storage::disk('public')->exists($yearFolder)) {
                Storage::disk('public')->makeDirectory($yearFolder);
            }

            if(!Storage::disk('public')->exists($rfcFolder)) {
                Storage::disk('public')->makeDirectory($rfcFolder);
            }

            if(!Storage::disk('public')->exists($serviceFolder)) {
                Storage::disk('public')->makeDirectory($serviceFolder);
            }


            $path = $pdfFile->store($serviceFolder, 'public');
            $originalName = $pdfFile->getClientOriginalName();

            if($declarationType === 'complementaria' && $fileType === 'comprobante'){
                if($this->selectedSubServiceId == 1) {
                    foreach ($this->states as $state) {

                        if ($state->id !== $this->selectedStateId) continue;

                        $isComplementariaAcuse = $this->pdfsDB['complementaria'][$state->id]['acuse'];
                        if($isComplementariaAcuse->isEmpty()) {
                            $this->iconSVG = 'feathericon-alert-circle';
                            $this->typeMessage = 'alert';
                            $this->successMessage = 'Suba un archivo de Acuse Complementario antes';
                            return;
                        }
                    }
                } elseif ($this->selectedSubServiceId == 6) {
                    foreach ($this->statements as $statement) {

                        if ($statement->id !== $this->selectedStatementId) continue;

                        $isComplementariaAcuse = $this->pdfsDB['complementaria'][$statement->id]['acuse'];
                        if($isComplementariaAcuse->isEmpty()) {
                            $this->iconSVG = 'feathericon-alert-circle';
                            $this->typeMessage = 'alert';
                            $this->successMessage = 'Suba un archivo de Acuse Complementario antes';
                            return;
                        }
                    }
                } else {
                    $isComplementariaAcuse = $this->pdfsDB['complementaria'][$this->selectedSubServiceId]['acuse'];
                    if($isComplementariaAcuse->isEmpty()) {
                        $this->iconSVG = 'feathericon-alert-circle';
                        $this->typeMessage = 'alert';
                        $this->successMessage = 'Suba un archivo de Acuse Complementario antes';
                        return;
                    }
                }
            }
            
            $existingFile = CustomerFile::where([
                'customer_id' => $this->customer->id,
                'sub_service_id' => $this->selectedSubServiceId,
                'file_type' => $fileType === 'acuse' ? 1 : 0,
                'declaration_type' => $isNormal ? 1 : 0,
                'statement_id' => $this->selectedStatementId ?? null,
                'state_id' => $this->selectedStateId ?? null,
                'upload_period' => $uploadPeriod
            ])->first();

            if ($existingFile) {
                if ($existingFile->file_path && Storage::disk('public')->exists($existingFile->file_path)) {
                    Storage::disk('public')->delete($existingFile->file_path);
                }
                
                $existingFile->update([
                    'file_path' => $path,
                    'original_name' => $originalName,
                    'user_id' => auth()->id(),
                    'updated_at' => now()
                ]);
                $this->successMessage = 'PDF actualizado exitosamente';
            } else {
                CustomerFile::create([
                    'customer_id' => $this->customer->id,
                    'user_id' => auth()->id(),
                    'sub_service_id' => $this->selectedSubServiceId,
                    'file_path' => $path,
                    'original_name' => $originalName,
                    'file_type' => $fileType === 'acuse' ? 1 : 0,
                    'declaration_type' => $isNormal ? 1 : 0,
                    'statement_id' => $this->selectedStatementId ?? null,
                    'state_id' => $this->selectedStateId ?? null,
                    'upload_period' => $uploadPeriod
                ]);

                if($uploadPeriod->month === $this->selectedMonth && $uploadPeriod->year === $this->selectedYear) {
                    $this->countPDFs();
                    $this->customer->update([
                        'percentage_period'=>$this->percentage
                    ]);
                }
                $this->iconSVG = 'feathericon-arrow-up-circle';
                $this->typeMessage = 'success';
                $this->successMessage = 'PDF cargado exitosamente';
            }
        } catch (\Exception $e) {
            report($e);
            $this->addError("pdfs.$declarationType.$fileType", 'Error al cargar el PDF');
        } finally {
            $pdfFile->delete();
            $this->getFiles($this->selectedSubServiceId);
            $this->selectedStateId = null;
            $this->selectedStatementId = null;
            $this->countPDFs();
        }
    }

    public function updatedSuccessMessage()
    {
        $this->getFiles($this->selectedSubServiceId);
    }

    public function deletePdf($id)
    {
        try {
            $pdf = CustomerFile::find($id);
            if (!$pdf) {
                $this->addError('error', 'PDF no encontrado');
                return;
            }

            if($pdf->declaration_type == 0 && $pdf->file_type == 1){
                if($this->selectedSubServiceId == 1) {
                    foreach ($this->states as $state) {
                        if ($state->id != $pdf->state_id) continue;
                        $isComplementariaComprobante = $this->pdfsDB['complementaria'][$state->id]['comprobante'];
                        if($isComplementariaComprobante->isNotEmpty()) {
                            $this->iconSVG = 'feathericon-alert-circle';
                            $this->typeMessage = 'alert';
                            $this->successMessage = 'Elimina primero el acuse complementario';
                            return;
                        }
                    }
                } elseif ($this->selectedSubServiceId == 6) {

                    foreach ($this->statements as $statement) {
                        if ($statement->id != $pdf->statement_id) continue;
                        $isComplementariaComprobante = $this->pdfsDB['complementaria'][$statement->id]['comprobante'];
                        if($isComplementariaComprobante->isNotEmpty()) {
                            $this->iconSVG = 'feathericon-alert-circle';
                            $this->typeMessage = 'alert';
                            $this->successMessage = 'Elimina primero el acuse complementario';
                            return;
                        }
                    }
                } else {
                    $isComplementariaComprobante = $this->pdfsDB['complementaria'][$this->selectedSubServiceId]['comprobante'];
                    if($isComplementariaComprobante->isNotEmpty()) {
                        $this->iconSVG = 'feathericon-alert-circle';
                        $this->typeMessage = 'alert';
                        $this->successMessage = 'Elimina primero el Comprobante Complementario';
                        return;
                    }
                }
            }

            $rfcFolder = 'pdfs/' . $this->customer->rfc;
            if ($pdf->file_path && Storage::disk('public')->exists($pdf->file_path)) {
                Storage::disk('public')->delete($pdf->file_path);
            }
            $pdf->delete();

            $uploadPeriod = now()->startOfMonth();
            $uploadPeriod = Carbon::create($this->selectedYear, $this->selectedMonth, now()->day);
            
            if($uploadPeriod->month === $this->selectedMonth && $uploadPeriod->year === $this->selectedYear) {
                    $this->countPDFs();
                    $this->customer->update([
                        'percentage_period'=>$this->percentage
                    ]);
                }
            
            $filesLeft = Storage::disk('public')->files($rfcFolder);
            if (empty($filesLeft)) {
                Storage::disk('public')->deleteDirectory($rfcFolder);
            }

            $this->typeMessage = 'error';
            $this->successMessage = 'PDF eliminado con éxito';
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Error al eliminar el PDF');
        } finally {
            $this->iconSVG = 'feathericon-trash';
            $this->getFiles($this->selectedSubServiceId);
            $this->countPDFs();
        }
    }

    /**
     * «Declaraciones cargadas»: todo lo que se ha subido del cliente en el año elegido, mes por mes, con la ruta en el
     * servidor. Desde ahí se ve, se reemplaza o se elimina cada PDF, y «Agregar» lleva a la subida de ese mes.
     */
    public $replacementPdf = null;

    /** Lista del año elegido agrupada por mes (del más reciente al más antiguo). */
    public function uploadedDeclarations(): array
    {
        if (! $this->customer || ! $this->selectedYear) {
            return [];
        }

        $files = CustomerFile::query()
            ->where('customer_id', $this->customer->id)
            ->whereYear('upload_period', $this->selectedYear)
            ->get();

        if ($files->isEmpty()) {
            return [];
        }

        $subServices = \App\Models\SubService::with('service')->whereIn('id', $files->pluck('sub_service_id')->filter()->unique())->get()->keyBy('id');
        $states = \App\Models\State::whereIn('id', $files->pluck('state_id')->filter()->unique())->get()->keyBy('id');
        $statements = \App\Models\Statement::whereIn('id', $files->pluck('statement_id')->filter()->unique())->get()->keyBy('id');
        $users = \App\Models\User::whereIn('id', $files->pluck('user_id')->filter()->unique())->get(['id', 'name', 'last_name'])->keyBy('id');
        $disk = Storage::disk('public');
        $monthNames = collect($this->months)->pluck('name', 'number');

        $items = $files->map(function (CustomerFile $file) use ($subServices, $states, $statements, $users, $disk) {
            $subService = $subServices->get($file->sub_service_id);
            $section = $file->state_id
                ? optional($states->get($file->state_id))->name
                : ($file->statement_id ? optional($statements->get($file->statement_id))->statement : null);
            $path = (string) $file->file_path;
            $exists = $path !== '' && $disk->exists($path);
            $user = $users->get($file->user_id);
            $period = Carbon::parse($file->upload_period);

            return [
                'id' => $file->id,
                'month' => (int) $period->month,
                'service' => optional(optional($subService)->service)->service,
                'sub_service' => optional($subService)->sub_service,
                'section' => $section,
                'kind' => ((int) $file->file_type === 1 ? 'Acuse' : 'Comprobante').' '.((int) $file->declaration_type === 1 ? 'normal' : 'complementaria'),
                'original_name' => $file->original_name ?: basename($path),
                'path' => $path,
                'server_path' => 'storage/app/public/'.$path,
                'exists' => $exists,
                'size' => $exists ? $disk->size($path) : null,
                'url' => $exists ? asset('storage/'.$path) : null,
                'uploaded_at' => optional($file->updated_at)->format('d/m/Y H:i'),
                'user' => $user ? trim($user->name.' '.$user->last_name) : null,
                'sort' => [(string) optional($subService)->sub_service, (string) $section, -(int) $file->declaration_type, -(int) $file->file_type],
            ];
        });

        return $items
            ->groupBy('month')
            ->sortKeysDesc()
            ->map(fn ($monthItems, $month) => [
                'month' => (int) $month,
                'name' => $monthNames->get((int) $month, (string) $month),
                'missing' => $monthItems->where('exists', false)->count(),
                'files' => $monthItems->sortBy('sort')->values()->all(),
            ])
            ->values()
            ->all();
    }

    /** Mes cuyo panel lateral de PDF cargados está abierto (null = cerrado). */
    public ?int $declarationsMonth = null;

    public function openDeclarations(int $month): void
    {
        if ($month >= 1 && $month <= 12) {
            $this->declarationsMonth = $month;
        }
    }

    public function closeDeclarations(): void
    {
        $this->declarationsMonth = null;
    }

    /** «Agregar»: pasa al mes elegido y baja a «Documentos del cliente», donde se suben los PDF de ese mes. */
    public function addDeclarationInMonth(int $month): void
    {
        if ($month < 1 || $month > 12) {
            return;
        }

        $this->declarationsMonth = null;
        $this->selectedMonth = $month;
        $this->updatedSelectedMonth();
        $this->dispatch('cd-scroll-to-docs');
    }

    /** Si el navegador no pudo subir el PDF de reemplazo se avisa (nunca falla en silencio). */
    public function replacementUploadFailed(): void
    {
        $this->replacementPdf = null;
        $this->notify('error', 'No se pudo subir el PDF. Revisa tu conexión y que pese menos de 8 MB.');
    }

    /** Reemplaza el PDF de una declaración ya cargada: el nuevo queda en la misma carpeta y el anterior se borra. */
    public function replaceDeclaration(int $id): void
    {
        $file = $this->customer ? CustomerFile::where('customer_id', $this->customer->id)->find($id) : null;

        if (! $file) {
            $this->discardReplacement();
            $this->notify('error', 'Ese archivo ya no existe. Se actualizó la lista.');
            $this->refreshDeclarations();

            return;
        }

        $validator = Validator::make(
            ['pdf' => $this->replacementPdf],
            ['pdf' => 'required|file|mimes:pdf|max:8000'],
            ['pdf.required' => 'Elige un archivo PDF', 'pdf.file' => 'Elige un archivo PDF', 'pdf.mimes' => 'El archivo debe ser un PDF', 'pdf.max' => 'El archivo no debe superar los 8 MB'],
        );

        if ($validator->fails()) {
            $this->discardReplacement();
            $this->notify('alert', $validator->errors()->first('pdf'));

            return;
        }

        $disk = Storage::disk('public');
        $newPath = null;

        try {
            $folder = $file->file_path ? dirname($file->file_path) : '';
            if ($folder === '' || $folder === '.') {
                $subService = \App\Models\SubService::with('service')->find($file->sub_service_id);
                $folder = 'pdfs/'.Carbon::parse($file->upload_period)->year.'/'.$this->customer->rfc.'/'.str_replace(' ', '', (string) optional(optional($subService)->service)->service);
            }

            $newPath = $this->replacementPdf->store($folder, 'public');
            if (! $newPath) {
                throw new \RuntimeException('No se pudo guardar el PDF en el servidor.');
            }

            $oldPath = $file->file_path;
            $file->update([
                'file_path' => $newPath,
                'original_name' => $this->replacementPdf->getClientOriginalName(),
                'user_id' => auth()->id(),
            ]);

            if ($oldPath && $oldPath !== $newPath && $disk->exists($oldPath)) {
                $disk->delete($oldPath);
            }

            $this->notify('success', 'PDF reemplazado');
        } catch (\Throwable $e) {
            report($e);
            if ($newPath && $file->fresh()?->file_path !== $newPath) {
                $disk->delete($newPath);
            }
            $this->notify('error', 'No se pudo reemplazar el PDF. El archivo anterior sigue igual.');
        } finally {
            $this->discardReplacement();
            $this->refreshDeclarations((int) Carbon::parse($file->upload_period)->month);
        }
    }

    /** Elimina una declaración de cualquier mes (mismas reglas que en la tarjeta: la complementaria va en orden). */
    public function deleteDeclaration(int $id): void
    {
        $file = $this->customer ? CustomerFile::where('customer_id', $this->customer->id)->find($id) : null;

        if (! $file) {
            $this->notify('error', 'Ese archivo ya no existe. Se actualizó la lista.');
            $this->refreshDeclarations();

            return;
        }

        $period = Carbon::parse($file->upload_period);

        // El acuse complementario no se borra mientras exista su comprobante complementario del mismo mes
        if ((int) $file->declaration_type === 0 && (int) $file->file_type === 1) {
            $hasComprobante = CustomerFile::query()
                ->where('customer_id', $file->customer_id)
                ->where('sub_service_id', $file->sub_service_id)
                ->where('state_id', $file->state_id)
                ->where('statement_id', $file->statement_id)
                ->where('declaration_type', 0)
                ->where('file_type', 0)
                ->whereYear('upload_period', $period->year)
                ->whereMonth('upload_period', $period->month)
                ->exists();

            if ($hasComprobante) {
                $this->notify('alert', 'Elimina primero el comprobante complementario de ese mes');

                return;
            }
        }

        try {
            $disk = Storage::disk('public');
            if ($file->file_path && $disk->exists($file->file_path) && ! $disk->delete($file->file_path)) {
                throw new \RuntimeException('No se pudo borrar el PDF del servidor.');
            }

            $file->delete();
            $this->notify('success', 'PDF eliminado');
        } catch (\Throwable $e) {
            report($e);
            $this->notify('error', 'No se pudo eliminar el PDF. Intenta de nuevo.');
        } finally {
            $this->refreshDeclarations((int) $period->month);
        }
    }

    private function discardReplacement(): void
    {
        try {
            if ($this->replacementPdf && method_exists($this->replacementPdf, 'delete')) {
                $this->replacementPdf->delete();
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $this->replacementPdf = null;
    }

    private function notify(string $type, string $message): void
    {
        $this->typeMessage = $type;
        $this->iconSVG = $type === 'success' ? 'feathericon-check-circle' : 'feathericon-alert-circle';
        $this->successMessage = $message;
    }

    /** Vuelve a leer las tarjetas del mes, el avance y la columna «Avance del año» tras un cambio. */
    private function refreshDeclarations(?int $changedMonth = null): void
    {
        $this->getFiles($this->selectedSubServiceId);
        $this->countPDFs();

        if ($changedMonth !== null && $changedMonth === (int) $this->selectedMonth) {
            $this->customer->update(['percentage_period' => $this->percentage]);
        }

        $this->dispatch('customer-files-changed');
    }

    /** Formulario de contadores del cliente (solo administradores con permiso de organización). */
    public bool $assignOpen = false;

    public string $assignSearch = '';

    /** Ids marcados en el formulario (lo marcado es lo que atiende al cliente). */
    public array $assignSelected = [];

    public function canAssignAccountants(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isAdmin()
            && app(\App\Services\Authorization\PermissionAccessService::class)->allows($user, 'administration.organization.manage'));
    }

    public function openAssign(): void
    {
        abort_unless($this->canAssignAccountants(), 403);
        $this->assignSearch = '';
        $this->assignSelected = $this->customer->accountants()->wherePivot('status', true)->pluck('users.id')->map(fn ($id) => (string) $id)->all();
        $this->assignOpen = true;
    }

    public function closeAssign(): void
    {
        $this->assignOpen = false;
    }

    /** Contadores y coordinadores que se pueden elegir (con el filtro del buscador). */
    public function assignCandidates()
    {
        $term = mb_strtolower(trim($this->assignSearch));

        return \App\Models\User::query()
            ->whereHas('role', fn ($query) => $query->whereIn('role', ['Coordinador', 'Contador']))
            ->orderBy('name')
            ->get(['id', 'name', 'last_name', 'email'])
            ->when($term !== '', fn ($users) => $users->filter(fn ($user) => str_contains(mb_strtolower($user->name.' '.$user->last_name.' '.$user->email), $term)))
            ->values();
    }

    /** Guarda lo marcado: quien se marcó queda asignado y quien se desmarcó queda inactivo (el historial se conserva). */
    public function saveAssign(): void
    {
        abort_unless($this->canAssignAccountants(), 403);

        $selected = collect($this->assignSelected)->map(fn ($id) => (int) $id)->unique()->values();

        if ($selected->isEmpty()) {
            $this->iconSVG = 'feathericon-alert-circle';
            $this->typeMessage = 'error';
            $this->successMessage = 'Debe quedar al menos un contador asignado.';

            return;
        }

        $validIds = \App\Models\User::query()
            ->whereKey($selected)
            ->whereHas('role', fn ($query) => $query->whereIn('role', ['Coordinador', 'Contador']))
            ->pluck('id');

        if ($validIds->count() !== $selected->count()) {
            $this->iconSVG = 'feathericon-alert-circle';
            $this->typeMessage = 'error';
            $this->successMessage = 'Alguien de la lista ya no se puede asignar como contador.';

            return;
        }

        $current = $this->customer->accountants()->wherePivot('status', true)->pluck('users.id');

        \Illuminate\Support\Facades\DB::transaction(function () use ($selected, $current): void {
            $this->customer->accountants()->syncWithoutDetaching($selected->mapWithKeys(fn ($id) => [$id => ['status' => true]])->all());
            $removed = $current->diff($selected);
            if ($removed->isNotEmpty()) {
                $this->customer->accountants()->updateExistingPivot($removed->all(), ['status' => false]);
            }
        });
        app(\App\Services\ReferenceDataCache::class)->forgetCustomerCatalog();

        $this->assignOpen = false;
        $this->iconSVG = 'feathericon-check-circle';
        $this->typeMessage = 'success';
        $this->successMessage = 'Contadores del cliente actualizados.';
    }

    /** Clic en un mes de la columna «Avance del año»: el detalle pasa a ese mes (como al elegirlo arriba). */
    #[On('annual-month-picked')]
    public function pickAnnualMonth(int $month): void
    {
        if ($month < 1 || $month > 12) {
            return;
        }

        $this->selectedMonth = $month;
        $this->updatedSelectedMonth();
    }

    public function render(): mixed
    {
        return view('livewire.customer.detalle-cliente')->layout('layouts.app');
    }

}
