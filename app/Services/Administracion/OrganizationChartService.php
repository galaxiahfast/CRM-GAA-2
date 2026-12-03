<?php

namespace App\Services\Administracion;

use App\Models\User;
use App\Models\UserHierarchyRelation;
use App\Models\UserOrganizationalProfile;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrganizationChartService
{
    /**
     * @return array{tree: array<int, array>, unassigned: array<int, array>, stats: array<string, int>}
     */
    public function buildChartData(?int $physicalAreaId = null): array
    {
        // Obtener todas las relaciones (sin filtrar por área todavía). Cada equipo se dibuja en el orden guardado (posición) y
        // quien no tiene posición va al final, en el orden en que se asignó.
        $relations = UserHierarchyRelation::query()
            ->orderByRaw('CASE WHEN position IS NULL THEN 1 ELSE 0 END')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['subordinate_id', 'superior_id']);

        $superiorIdsByUser = [];
        $subordinateIdsByUser = [];

        foreach ($relations as $relation) {
            $superiorIdsByUser[$relation->subordinate_id][] = $relation->superior_id;
            $subordinateIdsByUser[$relation->superior_id][] = $relation->subordinate_id;
        }

        // Aprovechar la actividad que Laravel ya registra en las sesiones.
        // No se altera la autenticación ni se agrega un segundo mecanismo de presencia.
        $lastActivityByUser = DB::table('sessions')
            ->whereNotNull('user_id')
            ->select('user_id', DB::raw('MAX(last_activity) as last_activity'))
            ->groupBy('user_id')
            ->pluck('last_activity', 'user_id');
        $onlineThreshold = now()->subMinutes(3)->timestamp;

        // Obtener todos los usuarios con sus perfiles
        $users = User::query()
            ->with([
                'role:id,role',
                'activeOrganizationalProfile.jobPosition:id,name',
                'activeOrganizationalProfile.physicalArea:id,name',
            ])
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        // Identificar usuarios que tienen al menos una relación (son parte del árbol)
        $usersWithRelations = array_unique(array_merge(
            array_keys($superiorIdsByUser),
            array_keys($subordinateIdsByUser)
        ));

        // Construir mapa de nodos para todos los usuarios
        $userMap = [];
        $allUnassigned = [];

        foreach ($users as $user) {
            $profile = $user->activeOrganizationalProfile;
            $superiorIds = $superiorIdsByUser[$user->id] ?? [];
            $subordinateIds = $subordinateIdsByUser[$user->id] ?? [];
            $missing = $this->resolveMissingAssignments($user, $superiorIds, $profile);
            // Actividad registrada en las sesiones o por el seguimiento de presencia (users.last_seen_at).
            $lastActivityTimestamp = max((int) ($lastActivityByUser[$user->id] ?? 0), (int) ($user->last_seen_at?->timestamp ?? 0));
            $isOnline = $lastActivityTimestamp >= $onlineThreshold
                || in_array($user->email, (array) config('support.always_online_emails', []), true);
            $lastActivity = $lastActivityTimestamp > 0
                ? Carbon::createFromTimestamp($lastActivityTimestamp)->locale('es')
                : null;

            $node = [
                'id' => $user->id,
                'name' => trim("{$user->name} {$user->last_name}"),
                'first_name' => trim((string) $user->name),
                'last_name' => trim((string) $user->last_name),
                'email' => $user->email,
                'photo' => $user->avatarUrl(), // su foto o, si no tiene (o falta el archivo), la ilustración según su género
                'created_at' => $user->created_at?->toIso8601String(),
                'role' => $user->role?->role,
                'job_position' => $profile?->jobPosition?->name,
                'physical_area' => $profile?->physicalArea?->name,
                'physical_area_id' => $profile?->physical_area_id,
                'superior_count' => count($superiorIds),
                'subordinate_count' => count($subordinateIds),
                'is_online' => $isOnline,
                // Cuánto tiempo lleva sin conectarse: desde su última conexión o, si nunca ha entrado, desde que se creó su usuario.
                'presence_label' => $isOnline
                    ? 'En línea'
                    : ($lastActivity
                        ? 'Última conexión hace '.$lastActivity->diffForHumans(now(), true)
                        : 'Sin conectarse hace '.($user->created_at ? $user->created_at->copy()->locale('es')->diffForHumans(now(), true) : 'un tiempo')),
                'children' => [],
            ];

            $userMap[$user->id] = $node;

            // Si el usuario NO tiene relaciones y tiene campos faltantes, va a "usuarios sin asignar"
            if (!in_array($user->id, $usersWithRelations) && !empty($missing)) {
                $allUnassigned[] = array_merge($node, ['missing' => $missing]);
            }
        }

        // Los usuarios sin asignar se muestran del más nuevo al más antiguo.
        usort($allUnassigned, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        // Construir el árbol completo (sin filtro de área)
        $fullTree = $this->buildTreeFromUserMap($userMap, $superiorIdsByUser, $subordinateIdsByUser, $usersWithRelations);

        // Si no hay filtro de área, devolver el árbol completo y los usuarios sin asignar
        if (empty($physicalAreaId)) {
            return [
                'tree' => $fullTree,
                'unassigned' => $allUnassigned,
                'stats' => [
                    'total_users' => $users->count(),
                    'in_tree' => $this->countNodesInTree($fullTree),
                    'unassigned' => count($allUnassigned),
                    'relations' => $relations->count(),
                    'cycles_detected' => $this->countExistingCycles($superiorIdsByUser),
                ],
            ];
        }

        // Aplicar filtro por área: conservar nodos que coinciden + sus ancestros
        $filteredTree = $this->filterTreeByArea($fullTree, $physicalAreaId);

        return [
            'tree' => $filteredTree,
            'unassigned' => $allUnassigned, // Los usuarios sin asignar son los mismos (sin relaciones)
            'stats' => [
                'total_users' => $users->count(),
                'in_tree' => $this->countNodesInTree($filteredTree),
                'unassigned' => count($allUnassigned),
                'relations' => $relations->count(),
                'cycles_detected' => $this->countExistingCycles($superiorIdsByUser),
            ],
        ];
    }

    /**
     * Datos listos para mostrar el organigrama con miles de personas sin dibujarlas todas: el árbol completo más un índice
     * (cuántas personas hay debajo de cada una y la lista plana para buscar). Se guarda en caché unos
     * segundos con el sello del organigrama, así abrir otra pantalla o expandir una rama no vuelve a armar todo.
     *
     * @return array{tree: array<int, array>, unassigned: array<int, array>, stats: array<string, int>, descendants: array<int, int>, people: array<int, array>}
     */
    public function chartView(?int $physicalAreaId, string $signature): array
    {
        $key = 'org-chart-view:'.md5(($physicalAreaId ?? 'todas').'|'.$signature);

        return \Illuminate\Support\Facades\Cache::remember($key, 30, function () use ($physicalAreaId): array {
            $data = $this->buildChartData($physicalAreaId);
            $descendants = [];
            $people = [];
            $walk = function (array $nodes) use (&$walk, &$descendants, &$people): int {
                $total = 0;
                foreach ($nodes as $node) {
                    $id = (int) $node['id'];
                    $below = $walk($node['children'] ?? []);
                    $members = [$node, ...($node['partners'] ?? [])];
                    $total += $below + count($members);
                    foreach ($members as $node) {
                    $id = (int) $node['id'];
                    $descendants[$id] = max($descendants[$id] ?? 0, $below);
                    if (! isset($people[$id])) {
                        $people[$id] = [
                            'id' => $id,
                            'name' => $node['name'],
                            'email' => $node['email'],
                            'role' => $node['role'] ?? '',
                            'position' => $node['job_position'] ?? '',
                            'area' => $node['physical_area'] ?? '',
                            'photo' => $node['photo'] ?? '',
                            'initials' => $this->initialsOf((string) $node['name']),
                            'hay' => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($node['name'].' '.$node['email'].' '.($node['role'] ?? '').' '.($node['job_position'] ?? '').' '.($node['physical_area'] ?? ''))),
                        ];
                    }
                    }
                }

                return $total;
            };
            $walk($data['tree']);
            uasort($people, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

            return $data + ['descendants' => $descendants, 'people' => $people];
        });
    }

    /** Returns the exact instance path, including the sibling index at every level. */
    public function pathToUser(array $tree, int $userId): ?array
    {
        $find = function (array $nodes, array $path) use (&$find, $userId): ?array {
            foreach ($nodes as $index => $node) {
                $next = [...$path, ['instance' => $node['instance'], 'index' => $index]];
                if (in_array($userId, array_map('intval', array_column([$node, ...($node['partners'] ?? [])], 'id')), true)) {
                    return $next;
                }
                $found = $find($node['children'] ?? [], $next);
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $find($tree, []);
    }

    private function initialsOf(string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim($name))));

        return mb_strtoupper(count($parts) >= 2 ? mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1) : mb_substr($parts[0] ?? '?', 0, 2));
    }

    private function buildTreeFromUserMap(array $userMap, array $superiorIdsByUser, array $subordinateIdsByUser, array $usersWithRelations): array
    {
        $roots = [];
        $placed = [];
        $units = $this->leadershipUnits($superiorIdsByUser, $subordinateIdsByUser, $usersWithRelations);

        // Raíces: quienes (con toda su jefatura) no tienen a nadie arriba
        foreach ($usersWithRelations as $userId) {
            if (! isset($userMap[$userId]) || isset($placed[$userId])) {
                continue;
            }

            $members = $units[$userId] ?? [$userId];
            if ($this->unitSuperiorIds($members, $superiorIdsByUser) !== []) {
                continue; // Alguien de la jefatura tiene superior: se dibuja debajo de él
            }

            $roots[] = $this->buildTreeNode($userId, $userMap, $superiorIdsByUser, $subordinateIdsByUser, $units, $placed, 'raiz');
        }

        // Si algún nodo no fue colocado (por ejemplo, si hay un ciclo o un error), lo agregamos como raíz huérfana
        foreach ($usersWithRelations as $userId) {
            if (! isset($placed[$userId]) && isset($userMap[$userId])) {
                $roots[] = $this->buildTreeNode($userId, $userMap, $superiorIdsByUser, $subordinateIdsByUser, $units, $placed, 'huerfano');
            }
        }

        return $roots;
    }

    /**
     * Jefaturas compartidas: personas que tienen a alguien en común en su equipo se dibujan juntas, lado a lado, como un solo
     * nodo con un único equipo (nunca dos árboles repetidos). Solo se juntan si caben en el mismo lugar del árbol: las que
     * tienen exactamente los mismos jefes y las que no tienen jefe (siempre que no estén arriba de las otras). Quienes
     * dependen de ramas distintas se quedan cada una en la suya.
     *
     * @param  array<int, array<int>>  $superiorIdsByUser
     * @param  array<int, array<int>>  $subordinateIdsByUser
     * @param  array<int>  $userIds
     * @return array<int, array<int>> persona => integrantes de su jefatura (solo quienes comparten con alguien)
     */
    private function leadershipUnits(array $superiorIdsByUser, array $subordinateIdsByUser, array $userIds): array
    {
        $parent = [];
        $find = function (int $id) use (&$parent, &$find): int {
            return ! isset($parent[$id]) || $parent[$id] === $id ? $id : ($parent[$id] = $find($parent[$id]));
        };
        $shared = [];
        foreach ($superiorIdsByUser as $superiorIds) {
            $superiorIds = array_values(array_unique(array_map('intval', $superiorIds)));
            foreach (array_slice($superiorIds, 1) as $other) {
                $parent[$find($other)] = $find($superiorIds[0]);
            }
            if (count($superiorIds) > 1) {
                array_push($shared, ...$superiorIds);
            }
        }
        if ($shared === []) {
            return [];
        }

        $components = [];
        foreach ($userIds as $userId) {
            if (in_array((int) $userId, $shared, true)) {
                $components[$find((int) $userId)][] = (int) $userId;
            }
        }

        $units = [];
        foreach ($components as $members) {
            $clusters = [];
            $free = [];
            foreach ($members as $member) {
                $bosses = array_values(array_unique($superiorIdsByUser[$member] ?? []));
                sort($bosses);
                if ($bosses === []) {
                    $free[] = $member;
                } else {
                    $clusters[implode(',', $bosses)][] = $member;
                }
            }
            $clusters = array_values($clusters);
            foreach ($free as $member) {
                $target = null;
                foreach ($clusters as $index => $cluster) {
                    // Quien está arriba de alguien de ese grupo no puede ponerse a su lado
                    $isAbove = array_filter($cluster, fn (int $other): bool => $this->canReach($member, $other, $subordinateIdsByUser));
                    if ($isAbove === []) {
                        $target = $index;
                        break;
                    }
                }
                if ($target === null) {
                    $clusters[] = [$member];
                } else {
                    $clusters[$target][] = $member;
                }
            }
            foreach ($clusters as $cluster) {
                if (count($cluster) < 2) {
                    continue;
                }
                foreach ($cluster as $member) {
                    $units[$member] = $cluster;
                }
            }
        }

        return $units;
    }

    /**
     * @param  array<int>  $members
     * @param  array<int, array<int>>  $superiorIdsByUser
     * @return array<int>
     */
    private function unitSuperiorIds(array $members, array $superiorIdsByUser): array
    {
        $ids = [];
        foreach ($members as $member) {
            array_push($ids, ...($superiorIdsByUser[$member] ?? []));
        }

        return array_values(array_unique(array_diff($ids, $members)));
    }

    /**
     * Construye un nodo (una persona o una jefatura compartida) y sus descendientes. Los compañeros de jefatura van en
     * «partners» y el equipo de todos en «children», una sola vez.
     *
     * @param  array<int, array>  $userMap
     * @param  array<int, array<int>>  $superiorIdsByUser
     * @param  array<int, array<int>>  $subordinateIdsByUser
     * @param  array<int, array<int>>  $units
     * @param  array<int, bool>  $placed
     * @param  array<int>  $parentMembers
     * @param  array<int, bool>  $ancestors
     */
    private function buildTreeNode(
        int $userId,
        array $userMap,
        array $superiorIdsByUser,
        array $subordinateIdsByUser,
        array $units,
        array &$placed,
        string $parentKey = 'raiz',
        array $parentMembers = [],
        array $ancestors = []
    ): array {
        $members = array_values(array_filter($units[$userId] ?? [$userId], static fn (int $id): bool => isset($userMap[$id])));
        $head = $members[0];

        // «instance» es única por posición en el árbol: quien depende de jefes de ramas distintas aparece bajo cada uno
        $instance = $parentKey.'>'.$head;

        // El jefe que cada persona tiene en esta posición (lo usa el arrastre para saber de dónde se está moviendo)
        $describe = function (int $id) use ($userMap, $superiorIdsByUser, $parentMembers): array {
            $here = array_values(array_intersect($parentMembers, $superiorIdsByUser[$id] ?? []));

            return array_merge($userMap[$id], [
                'superior_id' => $here[0] ?? null,
                'superior_ids' => $here,
                'only_with' => $here !== [] && count($parentMembers) > 1 && count($here) < count($parentMembers)
                    ? implode(', ', array_map(static fn (int $boss): string => (string) ($userMap[$boss]['name'] ?? ''), $here))
                    : null,
            ]);
        };

        $node = $describe($head);
        $node['instance'] = $instance;
        $node['children'] = [];
        $node['partners'] = array_map($describe, array_slice($members, 1));

        // Una referencia circular se corta aquí: se muestra, pero sin volver a bajar por su rama
        if (isset($ancestors[$head])) {
            return $node;
        }

        foreach ($members as $member) {
            $placed[$member] = true;
            $ancestors[$member] = true;
        }

        $childIds = [];
        foreach ($members as $member) {
            array_push($childIds, ...($subordinateIdsByUser[$member] ?? []));
        }

        $drawn = [];
        foreach (array_values(array_unique($childIds)) as $childId) {
            if (! isset($userMap[$childId]) || isset($drawn[$childId]) || in_array($childId, $members, true)) {
                continue;
            }
            foreach ($units[$childId] ?? [$childId] as $sibling) {
                $drawn[$sibling] = true;
            }

            $node['children'][] = $this->buildTreeNode($childId, $userMap, $superiorIdsByUser, $subordinateIdsByUser, $units, $placed, $instance, $members, $ancestors);
        }

        return $node;
    }

    /**
     * Filtra el árbol para quedarse solo con los nodos que coinciden con el área
     * y sus ancestros.
     *
     * @param array<int, array> $fullTree
     * @param int $areaId
     * @return array<int, array>
     */
    private function filterTreeByArea(array $fullTree, int $areaId): array
    {
        // 1. Obtener todos los nodos en una lista plana
        $allNodes = [];
        $this->flattenTree($fullTree, $allNodes);

        // 2. IDs de nodos que tienen el área seleccionada o descendientes con esa área
        $matchingIds = [];
        foreach ($allNodes as $node) {
            if ($this->nodeOrDescendantHasArea($node, $areaId)) {
                $matchingIds[] = $node['id'];
            }
        }

        if (empty($matchingIds)) {
            return [];
        }

        // 3. Obtener todos los ancestros de esos nodos
        $ancestorIds = $this->getAncestors($allNodes, $matchingIds);

        // 4. Combinar ambos conjuntos
        $visibleIds = array_unique(array_merge($matchingIds, $ancestorIds));

        // 5. Filtrar el árbol completo manteniendo solo los nodos visibles
        // Quien está en el árbol únicamente por ser jefe de alguien del área elegida se marca como «de otra área»
        // para dibujarlo con otro color y que se vea de qué rama sale cada persona.
        return $this->markOutOfArea($this->filterTreeByIds($fullTree, $visibleIds), $areaId);
    }

    /**
     * Aplana el árbol recursivamente en un array plano.
     *
     * @param array<int, array> $nodes
     * @param array<int, array> $result
     */
    private function flattenTree(array $nodes, array &$result): void
    {
        foreach ($nodes as $node) {
            $result[] = $node;
            foreach ($node['partners'] ?? [] as $partner) {
                $result[] = array_merge($partner, ['children' => []]);
            }
            if (!empty($node['children'])) {
                $this->flattenTree($node['children'], $result);
            }
        }
    }

    /**
     * Determina si el nodo o alguno de sus descendientes tiene el área dada.
     *
     * @param array $node
     * @param int $areaId
     * @return bool
     */
    private function nodeOrDescendantHasArea(array $node, int $areaId): bool
    {
        foreach ([$node, ...($node['partners'] ?? [])] as $person) {
            if (isset($person['physical_area_id']) && (int) $person['physical_area_id'] === $areaId) {
                return true;
            }
        }

        foreach ($node['children'] ?? [] as $child) {
            if ($this->nodeOrDescendantHasArea($child, $areaId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Devuelve los IDs de todos los ancestros de los nodos dados.
     *
     * @param array<int, array> $allNodes
     * @param array<int> $nodeIds
     * @return array<int>
     */
    private function getAncestors(array $allNodes, array $nodeIds): array
    {
        // Construir mapa hijo -> padre
        $parentMap = [];
        foreach ($allNodes as $node) {
            foreach ($node['children'] ?? [] as $child) {
                $parentMap[$child['id']] = $node['id'];
            }
        }

        $ancestors = [];
        foreach ($nodeIds as $id) {
            $current = $id;
            while (isset($parentMap[$current])) {
                $ancestors[] = $parentMap[$current];
                $current = $parentMap[$current];
            }
        }

        return $ancestors;
    }

    /**
     * Filtra el árbol quedándose solo con los nodos cuyos IDs estén en $visibleIds.
     *
     * @param array<int, array> $nodes
     * @param array<int> $visibleIds
     * @return array<int, array>
     */
    /**
     * @param  array<int, array>  $nodes
     * @return array<int, array>
     */
    private function markOutOfArea(array $nodes, int $areaId): array
    {
        foreach ($nodes as $index => $node) {
            $nodes[$index]['out_of_area'] = (int) ($node['physical_area_id'] ?? 0) !== $areaId;
            foreach ($node['partners'] ?? [] as $partnerIndex => $partner) {
                $nodes[$index]['partners'][$partnerIndex]['out_of_area'] = (int) ($partner['physical_area_id'] ?? 0) !== $areaId;
            }
            $nodes[$index]['children'] = $this->markOutOfArea($node['children'] ?? [], $areaId);
        }

        return $nodes;
    }

    private function filterTreeByIds(array $nodes, array $visibleIds): array
    {
        $filtered = [];
        foreach ($nodes as $node) {
            if (in_array($node['id'], $visibleIds, true)) {
                $node['children'] = $this->filterTreeByIds($node['children'] ?? [], $visibleIds);
                $filtered[] = $node;
            }
        }
        return $filtered;
    }

    /**
     * Cuenta el número total de nodos en el árbol.
     *
     * @param array<int, array> $tree
     * @return int
     */
    private function countNodesInTree(array $tree): int
    {
        $flat = [];
        $this->flattenTree($tree, $flat);

        // Una persona con varios jefes aparece más de una vez en el árbol, pero cuenta una sola vez.
        return count(array_unique(array_column($flat, 'id')));
    }

    /**
     * @param  array<int, array<int>>  $superiorIdsByUser
     */
    public function countExistingCycles(array $superiorIdsByUser): int
    {
        $cycles = 0;
        $visited = [];
        $stack = [];

        foreach (array_keys($superiorIdsByUser) as $userId) {
            if (! isset($visited[$userId])) {
                $cycles += $this->detectCyclesFromNode($userId, $superiorIdsByUser, $visited, $stack);
            }
        }

        return $cycles;
    }

    /**
     * @param  array<int, array<int>>  $superiorIdsByUser
     * @param  array<int, bool>  $visited
     * @param  array<int, bool>  $stack
     */
    private function detectCyclesFromNode(int $userId, array $superiorIdsByUser, array &$visited, array &$stack): int
    {
        $visited[$userId] = true;
        $stack[$userId] = true;
        $cycles = 0;

        foreach ($superiorIdsByUser[$userId] ?? [] as $superiorId) {
            if (! isset($visited[$superiorId])) {
                $cycles += $this->detectCyclesFromNode($superiorId, $superiorIdsByUser, $visited, $stack);
            } elseif (isset($stack[$superiorId])) {
                $cycles++;
            }
        }

        unset($stack[$userId]);

        return $cycles;
    }

    /**
     * @param  array<int>  $superiorIds
     * @return array<int, string>
     * 
     */
    private function resolveMissingAssignments(User $user, array $superiorIds, ?UserOrganizationalProfile $profile): array
    {
        $missing = [];

        if (empty($superiorIds)) {
            $missing[] = 'superior';
        }

        if (! $profile?->job_position_id) {
            $missing[] = 'job_position';
        }

        if (! $profile?->physical_area_id) {
            $missing[] = 'physical_area';
        }

        return $missing;
    }

    public function wouldCreateCycle(int $subordinateId, int $superiorId): bool
    {
        if ($subordinateId === $superiorId) {
            return true;
        }

        $relations = UserHierarchyRelation::query()
            ->get(['subordinate_id', 'superior_id']);

        $superiorsMap = [];
        $subordinatesMap = [];

        foreach ($relations as $relation) {
            $superiorsMap[$relation->subordinate_id][] = $relation->superior_id;
            $subordinatesMap[$relation->superior_id][] = $relation->subordinate_id;
        }

        if ($this->canReach($superiorId, $subordinateId, $superiorsMap)) {
            return true;
        }

        if ($this->canReach($subordinateId, $superiorId, $subordinatesMap)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<int, array<int>>  $adjacency
     */
    private function canReach(int $start, int $target, array $adjacency): bool
    {
        $visited = [];
        $queue = [$start];

        while (! empty($queue)) {
            $current = array_shift($queue);

            if ($current === $target) {
                return true;
            }

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;

            foreach ($adjacency[$current] ?? [] as $next) {
                if (! isset($visited[$next])) {
                    $queue[] = $next;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createRelation(array $attributes): UserHierarchyRelation
    {
        $subordinateId = (int) $attributes['subordinate_id'];
        $superiorId = (int) $attributes['superior_id'];

        return DB::transaction(function () use ($attributes, $subordinateId, $superiorId): UserHierarchyRelation {
            $relations = UserHierarchyRelation::query()
                ->where('subordinate_id', $subordinateId)
                ->lockForUpdate()
                ->get();

            if ($existing = $relations->firstWhere('superior_id', $superiorId)) {
                return $existing;
            }

            if ($relations->pluck('superior_id')->unique()->count() >= 2) {
                throw ValidationException::withMessages([
                    'superior_id' => 'Cada persona puede tener como máximo dos jefes directos.',
                ]);
            }

            if ($this->wouldCreateCycle($subordinateId, $superiorId)) {
                throw ValidationException::withMessages([
                    'superior_id' => 'La relación jerárquica generaría un ciclo infinito.',
                ]);
            }

            return UserHierarchyRelation::create([
                'subordinate_id' => $subordinateId,
                'superior_id' => $superiorId,
                'job_position_id' => $attributes['job_position_id'] ?? null,
                'physical_area_id' => $attributes['physical_area_id'] ?? null,
                'position' => $attributes['position'] ?? null,
            ]);
        });
    }

    public function detachSubordinatesFromSuperior(int $superiorId): int
    {
        return UserHierarchyRelation::query()
            ->where('superior_id', $superiorId)
            ->delete();
    }

    public function detachAllRelationsForUser(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            UserHierarchyRelation::query()
                ->where('subordinate_id', $userId)
                ->orWhere('superior_id', $userId)
                ->delete();
        });
    }

    /**
     * Sello del organigrama: cambia en cuanto cambia una relación, una persona (nombre, correo, rol, foto) o su puesto o
     * área. Las pantallas abiertas lo comparan para actualizarse solas cuando alguien más modifica el organigrama.
     * No usa updated_at de los usuarios porque la presencia en línea lo toca en cada petición.
     */
    public function chartSignature(): string
    {
        $relations = UserHierarchyRelation::query()
            ->orderBy('subordinate_id')
            ->orderBy('superior_id')
            ->get(['subordinate_id', 'superior_id', 'position'])
            ->map(fn (UserHierarchyRelation $relation): string => $relation->subordinate_id.'>'.$relation->superior_id.'@'.$relation->position)
            ->implode(',');

        $users = User::query()
            ->orderBy('id')
            ->get(['id', 'name', 'last_name', 'email', 'role_id', 'profile_photo_path', 'gender'])
            ->map(fn (User $user): string => implode('|', [$user->id, $user->name, $user->last_name, $user->email, $user->role_id, $user->profile_photo_path, $user->gender]))
            ->implode(',');

        $profiles = UserOrganizationalProfile::query()
            ->where('is_active', true)
            ->orderBy('user_id')
            ->get(['user_id', 'job_position_id', 'physical_area_id'])
            ->map(fn (UserOrganizationalProfile $profile): string => $profile->user_id.':'.$profile->job_position_id.':'.$profile->physical_area_id)
            ->implode(',');

        return md5($relations.'#'.$users.'#'.$profiles);
    }

    /**
     * Pone a una persona bajo un nuevo jefe directo; su equipo (todo lo que cuelga de ella) se mueve con ella.
     *
     * $expectedSuperiorId es el jefe que tenía la persona en la pantalla de quien la movió. Si ya no coincide con el de la
     * base de datos, otra persona cambió el organigrama mientras tanto y se lanza OrganizationChartConflict sin tocar nada.
     * Todo ocurre en una transacción que bloquea las relaciones, así dos movimientos al mismo tiempo no se pisan.
     *
     * @return bool false si la persona ya estaba bajo ese jefe (no había nada que cambiar)
     */
    public function moveUser(int $userId, int $newSuperiorId, ?int $expectedSuperiorId, bool $checkExpected = true): bool
    {
        if ($userId === $newSuperiorId) {
            throw ValidationException::withMessages(['move' => 'Una persona no puede ser su propio jefe.']);
        }

        return DB::transaction(function () use ($userId, $newSuperiorId, $expectedSuperiorId, $checkExpected): bool {
            $relations = UserHierarchyRelation::query()->lockForUpdate()->get(['id', 'subordinate_id', 'superior_id']);
            $currentSuperiorIds = $this->superiorIds($relations, $userId);
            $currentSuperiorId = $this->currentSuperiorId($relations, $userId, $expectedSuperiorId);

            if ($checkExpected && ! $this->matchesExpectedSuperior($currentSuperiorIds, $expectedSuperiorId)) {
                throw new OrganizationChartConflict('El jefe de la persona cambió desde que se dibujó el organigrama.');
            }

            if (User::query()->whereKey([$userId, $newSuperiorId])->count() !== 2) {
                throw ValidationException::withMessages(['move' => 'Una de las personas ya no existe; el organigrama se actualizó.']);
            }

            if ($currentSuperiorId === $newSuperiorId) {
                return false;
            }

            // El nuevo jefe no puede estar dentro del equipo de la persona (se formaría un círculo)
            $subordinatesMap = [];
            foreach ($relations as $relation) {
                $subordinatesMap[(int) $relation->superior_id][] = (int) $relation->subordinate_id;
            }
            if ($this->canReach($userId, $newSuperiorId, $subordinatesMap)) {
                throw ValidationException::withMessages(['move' => 'No puedes poner a una persona debajo de alguien de su propio equipo.']);
            }

            if ($currentSuperiorId !== null) {
                UserHierarchyRelation::query()
                    ->where('subordinate_id', $userId)
                    ->where('superior_id', $currentSuperiorId)
                    ->delete();
            }
            UserHierarchyRelation::query()->firstOrCreate(
                ['subordinate_id' => $userId, 'superior_id' => $newSuperiorId],
                ['job_position_id' => null, 'physical_area_id' => null]
            );

            return true;
        });
    }

    /**
     * Coloca a una persona (con todo su equipo) respecto de otra del organigrama, como al arrastrarla y soltarla:
     *  - 'child': en el equipo de la otra persona, al final.
     *  - 'before' / 'after': junto a la otra persona, con su mismo jefe, a su izquierda o a su derecha.
     *  - 'above': en el lugar de la otra persona, a cargo de ella (la otra pasa a su equipo con toda su rama).
     *
     * Las dos personas deben seguir con el jefe que la pantalla mostraba ($expectedSuperiorId y
     * $expectedTargetSuperiorId); si alguien más cambió el organigrama se lanza OrganizationChartConflict sin tocar nada.
     *
     * @return array{changed: bool, superior_id: ?int, previous_superior_id: ?int, shared_leadership?: bool}
     */
    public function placeUser(int $userId, int $targetId, string $placement, ?int $expectedSuperiorId, ?int $expectedTargetSuperiorId): array
    {
        if (! in_array($placement, ['child', 'before', 'after', 'above'], true)) {
            throw ValidationException::withMessages(['move' => 'Ese movimiento no es válido.']);
        }

        if ($userId === $targetId) {
            throw ValidationException::withMessages(['move' => 'Suelta a la persona sobre otra del organigrama.']);
        }

        return DB::transaction(function () use ($userId, $targetId, $placement, $expectedSuperiorId, $expectedTargetSuperiorId): array {
            $relations = UserHierarchyRelation::query()->lockForUpdate()->get(['id', 'subordinate_id', 'superior_id', 'position']);
            $userSuperiorIds = $this->superiorIds($relations, $userId);
            $targetSuperiorIds = $this->superiorIds($relations, $targetId);
            $userSuperiorId = $this->currentSuperiorId($relations, $userId, $expectedSuperiorId);
            $targetSuperiorId = $this->currentSuperiorId($relations, $targetId, $expectedTargetSuperiorId);

            if (! $this->matchesExpectedSuperior($userSuperiorIds, $expectedSuperiorId)
                || ! $this->matchesExpectedSuperior($targetSuperiorIds, $expectedTargetSuperiorId)) {
                throw new OrganizationChartConflict('El organigrama cambió desde que se dibujó.');
            }

            if (User::query()->whereKey([$userId, $targetId])->count() !== 2) {
                throw ValidationException::withMessages(['move' => 'Una de las personas ya no existe; el organigrama se actualizó.']);
            }

            $subordinatesMap = [];
            foreach ($relations as $relation) {
                $subordinatesMap[(int) $relation->superior_id][] = (int) $relation->subordinate_id;
            }
            // Ni debajo, ni junto, ni a cargo de alguien de su propio equipo (se formaría un círculo)
            if ($this->canReach($userId, $targetId, $subordinatesMap)) {
                throw ValidationException::withMessages(['move' => 'No puedes moverla dentro de su propio equipo.']);
            }

            // Soltarla sobre su propio jefe la pasa al final de su equipo (si ya era la última, no cambia nada)
            $unchanged = ['changed' => false, 'superior_id' => $userSuperiorId, 'previous_superior_id' => $userSuperiorId];

            if (in_array($placement, ['before', 'after'], true) && $targetSuperiorId === null) {
                return $this->shareRootLeadership($relations, $userId, $targetId, $userSuperiorIds, $placement === 'before');
            }

            $units = $this->unitsOf($relations);
            $newSuperiorId = $placement === 'child' ? $targetId : $targetSuperiorId;
            // Los jefes que dejan de serlo (toda la jefatura compartida de donde sale) y los que pasan a serlo
            $oldSuperiorIds = $this->unitLinks($userSuperiorIds, $userSuperiorId, $units);
            $newSuperiorIds = $newSuperiorId === null ? [] : array_slice(array_values(array_unique([$newSuperiorId, ...($units[$newSuperiorId] ?? [])])), 0, 2);
            // Quien compartía jefatura y se va a otro lugar deja el equipo común a quien se queda
            $leftBehind = array_values(array_diff($units[$userId] ?? [], [$userId, ...$newSuperiorIds]));

            // Nuevo orden de cada equipo que cambia
            $order = [];
            if ($newSuperiorId !== null) {
                $team = array_values(array_diff($this->orderedChildren($relations, $newSuperiorId), [$userId]));
                $index = array_search($targetId, $team, true);
                if ($placement === 'child' || $index === false) {
                    // (también cuando ya era de su equipo: se va al final)
                    $team[] = $userId;
                } elseif ($placement === 'above') {
                    $team[$index] = $userId;
                } else {
                    array_splice($team, $placement === 'after' ? $index + 1 : $index, 0, [$userId]);
                }
                $order[$newSuperiorId] = $team;

                if ($placement !== 'above' && $userSuperiorId === $newSuperiorId && $team === $this->orderedChildren($relations, $newSuperiorId)) {
                    return $unchanged;
                }
                foreach (array_slice($newSuperiorIds, 1) as $coBoss) {
                    $order[$coBoss] = $team;
                }
            }
            if ($placement === 'above') {
                $order[$userId] = [...array_values(array_diff($this->orderedChildren($relations, $userId), [$targetId])), $targetId];
            }

            if ($userSuperiorId !== $newSuperiorId) {
                if ($oldSuperiorIds !== []) {
                    UserHierarchyRelation::query()
                        ->where('subordinate_id', $userId)
                        ->whereIn('superior_id', $oldSuperiorIds)
                        ->delete();
                }
                if ($leftBehind !== []) {
                    $keptByOthers = $relations->whereIn('superior_id', $leftBehind)->pluck('subordinate_id')->all();
                    UserHierarchyRelation::query()
                        ->where('superior_id', $userId)
                        ->whereIn('subordinate_id', $keptByOthers)
                        ->delete();
                }
                foreach ($newSuperiorIds as $superiorId) {
                    $this->linkIfRoom($userId, $superiorId);
                }
            }
            if ($placement === 'above') {
                // Sube sobre la persona (y sobre quienes comparten jefatura con ella)
                foreach (array_unique([$targetId, ...($units[$targetId] ?? [])]) as $memberId) {
                    if ((int) $memberId === $userId) {
                        continue;
                    }
                    $memberSuperiors = $this->unitLinks($this->superiorIds($relations, (int) $memberId), $targetSuperiorId, $units);
                    if ($memberSuperiors !== []) {
                        UserHierarchyRelation::query()
                            ->where('subordinate_id', $memberId)
                            ->whereIn('superior_id', $memberSuperiors)
                            ->delete();
                    }
                    $this->linkIfRoom((int) $memberId, $userId);
                }
            }
            foreach ($order as $superiorId => $childIds) {
                $this->writeOrder((int) $superiorId, $childIds);
            }

            return ['changed' => true, 'superior_id' => $newSuperiorId, 'previous_superior_id' => $userSuperiorId];
        });
    }

    /**
     * Saca a una persona del organigrama sin borrarla: su equipo directo pasa a reportar a su jefe, en el mismo lugar que
     * ocupaba ella (si no tenía jefe, cada subordinado queda como cabeza de su propia rama) y ella queda en «Sin asignar».
     *
     * @return array{superior_id: ?int, moved: int, still_assigned?: bool}
     */
    public function removeFromChart(int $userId, ?int $expectedSuperiorId = null, bool $checkExpected = false): array
    {
        return DB::transaction(function () use ($userId, $expectedSuperiorId, $checkExpected): array {
            $relations = UserHierarchyRelation::query()->lockForUpdate()->get(['id', 'subordinate_id', 'superior_id', 'position']);
            $superiorIds = $this->superiorIds($relations, $userId);
            $superiorId = $this->currentSuperiorId($relations, $userId, $expectedSuperiorId);

            if ($checkExpected && ! $this->matchesExpectedSuperior($superiorIds, $expectedSuperiorId)) {
                throw new OrganizationChartConflict('El jefe de la persona cambió desde que se dibujó el organigrama.');
            }

            // Al arrastrar una de las dos copias de una persona compartida se
            // quita únicamente ese vínculo; la otra jefatura y su equipo no se tocan.
            $units = $this->unitsOf($relations);
            $oneCopy = array_diff($superiorIds, $units[$superiorId] ?? [$superiorId]) === [];
            if ($checkExpected && $expectedSuperiorId !== null && count($superiorIds) > 1 && ! $oneCopy) {
                UserHierarchyRelation::query()
                    ->where('subordinate_id', $userId)
                    ->where('superior_id', $expectedSuperiorId)
                    ->delete();

                return ['superior_id' => $expectedSuperiorId, 'moved' => 0, 'still_assigned' => true];
            }

            $subordinateIds = $this->orderedChildren($relations, $userId);

            UserHierarchyRelation::query()
                ->where('subordinate_id', $userId)
                ->orWhere('superior_id', $userId)
                ->delete();

            // Quien comparte jefatura: el equipo común se queda con los otros jefes; solo sube lo que era suyo nada más
            $partners = array_values(array_diff($units[$userId] ?? [], [$userId]));
            $keptByPartners = $relations->whereIn('superior_id', $partners)->pluck('subordinate_id')->map(fn ($id): int => (int) $id)->all();
            $subordinateIds = array_values(array_diff($subordinateIds, $keptByPartners));

            if ($superiorId !== null) {
                foreach ($subordinateIds as $subordinateId) {
                    foreach ($this->unitLinks($superiorIds, $superiorId, $units) as $boss) {
                        $this->linkIfRoom($subordinateId, $boss);
                    }
                }

                // Su equipo ocupa su lugar entre los compañeros (no se va al final)
                $team = [];
                foreach ($this->orderedChildren($relations, $superiorId) as $childId) {
                    array_push($team, ...($childId === $userId ? $subordinateIds : [$childId]));
                }
                $this->writeOrder($superiorId, array_values(array_unique($team)));
            }

            return ['superior_id' => $superiorId, 'moved' => count($subordinateIds), 'still_assigned' => false];
        });
    }

    /**
     * Coloca dos cabezas al mismo nivel y hace que ambas compartan la unión de
     * sus equipos directos. Solo una persona que ya es raíz o está sin asignar
     * puede convertirse en cojefe; así no se rompe silenciosamente otra rama.
     *
     * @param  Collection<int, UserHierarchyRelation>  $relations
     * @param  array<int, int>  $userSuperiorIds
     * @return array{changed: bool, superior_id: null, previous_superior_id: null, shared_leadership: true}
     */
    private function shareRootLeadership(Collection $relations, int $userId, int $targetId, array $userSuperiorIds, bool $userFirst = false): array
    {
        // Si tenía jefe deja de reportarle: pasa a encabezar junto a la otra persona, con su equipo
        if ($userSuperiorIds !== []) {
            UserHierarchyRelation::query()->where('subordinate_id', $userId)->delete();
            $relations = $relations->reject(fn (UserHierarchyRelation $relation): bool => (int) $relation->subordinate_id === $userId)->values();
        }

        $targetChildren = array_values(array_diff($this->orderedChildren($relations, $targetId), [$userId, $targetId]));
        $userChildren = array_values(array_diff($this->orderedChildren($relations, $userId), [$userId, $targetId]));
        $sharedChildren = array_values(array_unique([...$targetChildren, ...$userChildren]));

        if ($sharedChildren === []) {
            throw ValidationException::withMessages([
                'move' => 'La jefatura debe tener al menos una persona en su equipo para poder compartirla.',
            ]);
        }

        $superiorsBySubordinate = [];
        foreach ($relations as $relation) {
            $superiorsBySubordinate[(int) $relation->subordinate_id][] = (int) $relation->superior_id;
        }

        $changed = $userSuperiorIds !== [];
        foreach ($sharedChildren as $position => $subordinateId) {
            foreach ([$targetId, $userId] as $superiorId) {
                $currentSuperiors = array_values(array_unique($superiorsBySubordinate[$subordinateId] ?? []));
                if (in_array($superiorId, $currentSuperiors, true)) {
                    continue;
                }

                if (count($currentSuperiors) >= 2) {
                    throw ValidationException::withMessages([
                        'move' => 'Esa jefatura ya tiene dos jefes: una persona no puede tener un tercero. Quita primero a uno de ellos.',
                    ]);
                }

                if ($this->wouldCreateCycle($subordinateId, $superiorId)) {
                    throw ValidationException::withMessages([
                        'move' => 'La jefatura compartida generaría un ciclo en el organigrama.',
                    ]);
                }

                UserHierarchyRelation::create([
                    'subordinate_id' => $subordinateId,
                    'superior_id' => $superiorId,
                    'job_position_id' => null,
                    'physical_area_id' => null,
                    'position' => $position,
                ]);
                $superiorsBySubordinate[$subordinateId][] = $superiorId;
                $changed = true;
            }
        }

        $this->writeOrder($targetId, $sharedChildren);
        $this->writeOrder($userId, $sharedChildren);

        // Se dibuja primero (a la izquierda) quien tiene el vínculo más antiguo con el primero del equipo: si se soltó a la
        // izquierda, el vínculo de la otra persona se vuelve a crear después del suyo
        if ($userFirst) {
            $links = UserHierarchyRelation::query()->where('subordinate_id', $sharedChildren[0])->get()->keyBy('superior_id');
            if (isset($links[$targetId], $links[$userId]) && $links[$targetId]->id < $links[$userId]->id) {
                $copy = $links[$targetId]->replicate();
                $links[$targetId]->delete();
                $copy->save();
            }
        }

        return [
            'changed' => $changed,
            'superior_id' => null,
            'previous_superior_id' => null,
            'shared_leadership' => true,
        ];
    }

    /**
     * @param  Collection<int, UserHierarchyRelation>  $relations
     * @return array<int, array<int>>
     */
    private function unitsOf(Collection $relations): array
    {
        $superiors = [];
        $subordinates = [];
        foreach ($relations as $relation) {
            $superiors[(int) $relation->subordinate_id][] = (int) $relation->superior_id;
            $subordinates[(int) $relation->superior_id][] = (int) $relation->subordinate_id;
        }

        return $this->leadershipUnits($superiors, $subordinates, array_values(array_unique([...array_keys($superiors), ...array_keys($subordinates)])));
    }

    /**
     * Vínculos que se mueven juntos: el jefe indicado y, si comparte jefatura, sus compañeros que también son jefes de la
     * persona. Un segundo jefe de otra rama no se toca.
     *
     * @param  array<int>  $superiorIds
     * @param  array<int, array<int>>  $units
     * @return array<int>
     */
    private function unitLinks(array $superiorIds, ?int $superiorId, array $units): array
    {
        if ($superiorId === null || ! in_array($superiorId, $superiorIds, true)) {
            return [];
        }

        return array_values(array_intersect($superiorIds, $units[$superiorId] ?? [$superiorId]));
    }

    /** Agrega el vínculo si no existe, sin pasar nunca de dos jefes directos. */
    private function linkIfRoom(int $subordinateId, int $superiorId): void
    {
        $current = UserHierarchyRelation::query()->where('subordinate_id', $subordinateId)->pluck('superior_id')->map(fn ($id): int => (int) $id);
        if ($subordinateId === $superiorId || $current->contains($superiorId) || $current->unique()->count() >= 2) {
            return;
        }

        UserHierarchyRelation::create([
            'subordinate_id' => $subordinateId,
            'superior_id' => $superiorId,
            'job_position_id' => null,
            'physical_area_id' => null,
        ]);
    }

    /**
     * Equipo directo de un jefe en el orden en que se dibuja (posición guardada; sin posición, al final por antigüedad).
     *
     * @param  Collection<int, UserHierarchyRelation>  $relations
     * @return array<int, int>
     */
    private function orderedChildren(Collection $relations, int $superiorId): array
    {
        $children = $relations->filter(fn (UserHierarchyRelation $relation): bool => (int) $relation->superior_id === $superiorId)->all();
        usort($children, static fn (UserHierarchyRelation $a, UserHierarchyRelation $b): int => [$a->position ?? PHP_INT_MAX, (int) $a->id] <=> [$b->position ?? PHP_INT_MAX, (int) $b->id]);

        return array_values(array_unique(array_map(static fn (UserHierarchyRelation $relation): int => (int) $relation->subordinate_id, $children)));
    }

    /** @param  array<int, int>  $childIds */
    private function writeOrder(int $superiorId, array $childIds): void
    {
        foreach (array_values($childIds) as $position => $childId) {
            UserHierarchyRelation::query()
                ->where('superior_id', $superiorId)
                ->where('subordinate_id', $childId)
                ->update(['position' => $position]);
        }
    }

    /**
     * @param  Collection<int, UserHierarchyRelation>  $relations
     * @return array<int, int>
     */
    private function superiorIds(Collection $relations, int $userId): array
    {
        return $relations
            ->where('subordinate_id', $userId)
            ->pluck('superior_id')
            ->map(fn ($superiorId): int => (int) $superiorId)
            ->unique()
            ->values()
            ->all();
    }

    /** @param  array<int, int>  $superiorIds */
    private function matchesExpectedSuperior(array $superiorIds, ?int $expectedSuperiorId): bool
    {
        return $expectedSuperiorId === null
            ? $superiorIds === []
            : in_array($expectedSuperiorId, $superiorIds, true);
    }

    /** @param  Collection<int, UserHierarchyRelation>  $relations */
    private function currentSuperiorId(Collection $relations, int $userId, ?int $preferredSuperiorId = null): ?int
    {
        if ($preferredSuperiorId !== null
            && $relations->contains(fn (UserHierarchyRelation $relation): bool => (int) $relation->subordinate_id === $userId
                && (int) $relation->superior_id === $preferredSuperiorId)) {
            return $preferredSuperiorId;
        }

        $superiorId = $relations->firstWhere('subordinate_id', $userId)?->superior_id;

        return $superiorId === null ? null : (int) $superiorId;
    }
}





/**/
