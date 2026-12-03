@props(['node', 'depth' => 0, 'order' => 0])

@php
    $partners = $node['partners'] ?? [];
@endphp

<div class="flex flex-col items-center visual-node-wrapper" data-org-instance="{{ $node['instance'] ?? $node['id'] }}" style="--depth: {{ min((int) $depth, 6) }}" wire:key="org-node-box-{{ $node['instance'] ?? $node['id'] }}">
@if ($partners === [])
<x-administracion.organigrama-card :node="$node" />
@else
{{-- Jefatura compartida: las personas lado a lado, unidas por una línea, con un solo equipo debajo --}}
<div class="relative z-10 org-unit" role="group" aria-label="Jefatura compartida">
@foreach ([$node, ...$partners] as $member)
<div class="org-unit-member" wire:key="org-unit-{{ $node['instance'] }}-{{ $member['id'] }}">
<x-administracion.organigrama-card :node="$member" />
</div>
@endforeach
</div>
@endif

@if (!empty($node['children']) && count($node['children']) > 0)
{{-- Las líneas las dibuja el script en una capa aparte (siguen a las tarjetas cuando se deslizan); estos contenedores
dan el espacio entre niveles y, si el script no corre, dibujan las líneas con CSS. --}}
<div class="org-stem" aria-hidden="true"></div>
<div class="org-children">
@foreach ($node['children'] as $child)
<div class="org-child">
<x-administracion.organigrama-node :node="$child" :depth="$depth + 1" :order="$loop->index" />
</div>
@endforeach
</div>
@endif
</div>
