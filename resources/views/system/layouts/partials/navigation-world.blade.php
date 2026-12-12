@php
    $isActiveSection = $activeNavigationSection?->id === $section->id;
    $singlePage = $hasNavigationContext($section) ? null : $section->subSections->first();
    $worldLabel = $navigationWorldLabel($section);
    $worldShortLabel = match ($section->slug) {
        "sc_workspace" => "Trabajo",
        "sc_operations" => "Operación",
        "sc_sales" => "Ventas",
        "sc_purchases" => "Compras",
        "sc_inventory" => "Inventario",
        "sc_configuration" => "Negocio",
        default => $worldLabel,
    };
@endphp
@if($singlePage)
    <a href="{{ $singlePage->dom_route_url }}" id="{{ $section->dom_id }}"
       class="fg-world {{ $isActiveSection ? 'is-active' : '' }} {{ $section->dom_id }}"
       data-navigation-section="{{ $section->id }}"
       aria-current="{{ $isActiveSection ? 'page' : 'false' }}" aria-label="{{ $worldLabel }}">
        @include("system.components.world-icon")
        <span class="fg-world__label" aria-hidden="true">{{ $worldShortLabel }}</span>
    </a>
@else
    <button type="button" id="{{ $section->dom_id }}"
            class="fg-world {{ $isActiveSection ? 'is-active' : '' }} {{ $section->dom_id }}"
            data-navigation-section="{{ $section->id }}"
            aria-controls="{{ $isActiveSection ? 'brNavigationContext' : 'brNavigationContext-'.$section->id }}"
            aria-expanded="{{ $isActiveSection && $showNavigationContext ? 'true' : 'false' }}" aria-label="{{ $worldLabel }}">
        @include("system.components.world-icon")
        <span class="fg-world__label" aria-hidden="true">{{ $worldShortLabel }}</span>
    </button>
@endif
