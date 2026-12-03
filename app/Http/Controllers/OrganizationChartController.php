<?php

namespace App\Http\Controllers;

use App\Models\PhysicalArea;
use App\Models\User;
use App\Models\UserOrganizationalProfile;
use App\Services\Administracion\OrganizationChartPdfService;
use App\Services\Administracion\OrganizationChartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OrganizationChartController extends Controller
{
    public function __construct(
        private readonly OrganizationChartService $chartService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $physicalAreaId = $request->integer('physical_area_id') ?: null;

        return response()->json(
            $this->chartService->buildChartData($physicalAreaId)
        );
    }

    /** Descarga el organigrama (completo o el del área filtrada) en una sola hoja, solo con los nombres. */
    public function pdf(Request $request, OrganizationChartPdfService $pdf): Response
    {
        $physicalAreaId = $request->integer('physical_area_id') ?: null;
        $areaName = $physicalAreaId ? PhysicalArea::query()->whereKey($physicalAreaId)->value('name') : null;
        $tree = $this->chartService->buildChartData($physicalAreaId)['tree'];

        return $pdf->make($tree, $areaName, $this->photoPaths($tree))->download('organigrama-'.now()->format('Y-m-d').'.pdf');
    }

    /** @return array<int, string> ruta en disco de la foto (o ilustración) de cada persona del árbol */
    private function photoPaths(array $tree): array
    {
        $ids = [];
        $collect = function (array $nodes) use (&$collect, &$ids): void {
            foreach ($nodes as $node) {
                foreach ([$node, ...($node['partners'] ?? [])] as $person) {
                    $ids[(int) $person['id']] = true;
                }
                $collect($node['children'] ?? []);
            }
        };
        $collect($tree);

        return User::query()->whereKey(array_keys($ids))->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->avatarFilePath()])
            ->all();
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subordinate_id' => ['required', 'integer', 'exists:users,id'],
            'superior_id' => ['required', 'integer', 'exists:users,id', 'different:subordinate_id'],
            'job_position_id' => ['nullable', 'integer', 'exists:job_positions,id'],
            'physical_area_id' => ['nullable', 'integer', 'exists:physical_areas,id'],
        ]);

        $relation = $this->chartService->createRelation($validated);

        return response()->json($relation->load(['subordinate', 'superior', 'jobPosition', 'physicalArea']), 201);
    }

    public function destroy(int $relationId): JsonResponse
    {
        $relation = \App\Models\UserHierarchyRelation::findOrFail($relationId);
        $relation->delete();

        return response()->json(['message' => 'Relación jerárquica eliminada.']);
    }
}
