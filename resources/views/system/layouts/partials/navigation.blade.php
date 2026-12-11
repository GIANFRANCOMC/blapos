<aside id="fg-layout-menu" class="fg-navigation {{ $showNavigationContext ? 'has-context' : 'without-context' }}" aria-label="Navegación principal">
    <div class="fg-rail">
        <nav id="brNavigationWorlds" class="fg-worlds" aria-label="Módulos disponibles">
            @php
                $panelToggleLabel = $showNavigationContext ? 'Ocultar submódulos' : 'Mostrar submódulos';
            @endphp
            <button type="button" class="fg-world fg-rail__toggle" data-fg-menu-toggle="desktop" aria-controls="fg-navigation-context"
                    aria-expanded="{{ $showNavigationContext ? 'true' : 'false' }}" aria-label="{{ $panelToggleLabel }}"
                    title="{{ $panelToggleLabel }}" @disabled(!$hasActiveNavigationContext)>
                @include("system.components.menu-toggle-icon")
            </button>
            <div class="fg-worlds__list">
                @foreach($worldNavigationSections as $section)
                    @include("system.layouts.partials.navigation-world")
                @endforeach
            </div>
        </nav>
    </div>
    <div class="fg-context" id="fg-navigation-context" @if(!$showNavigationContext) inert aria-hidden="true" @endif>
        @foreach($worldNavigationSections->filter($hasNavigationContext) as $section)
            @php
                $isActiveSection = $activeNavigationSection?->id === $section->id;
                $worldLabel = $navigationWorldLabel($section);
            @endphp
            <div class="fg-context__panel" id="{{ $isActiveSection ? 'brNavigationContext' : 'brNavigationContext-'.$section->id }}"
                 data-navigation-panel="{{ $section->id }}" @if(!$isActiveSection || !$showNavigationContext) hidden @endif>
                <header class="fg-context__header"><h2>{{ $worldLabel }}</h2></header>
                <nav class="fg-context__body" aria-label="Opciones de {{ $worldLabel }}">
                    @foreach(\App\Support\System\NavigationMenuGroups::ordered($section->subSections->where("dom_route", "!=", "home.index")) as $menuGroupItems)
                        @php $menuGroup = $menuGroupItems->first()->menuGroup; @endphp
                        <section class="fg-context__group" aria-label="{{ $menuGroup?->name ?? $worldLabel }}">
                            @if($menuGroup)<h3 class="fg-context__group-title">{{ $menuGroup->name }}</h3>@endif
                            <ul class="fg-context__pages">
                                @foreach($menuGroupItems as $subSection)
                                    @php $isActivePage = $isActiveSection && $activeNavigationSubSection?->id === $subSection->id; @endphp
                                    <li>
                                        <a href="{{ $subSection->dom_route_url }}" id="{{ $subSection->dom_id }}"
                                           class="fg-context__page {{ $subSection->dom_id }} {{ $isActivePage ? 'active' : '' }}"
                                           data-navigation-section="{{ $section->id }}" aria-current="{{ $isActivePage ? 'page' : 'false' }}">
                                            @include("system.components.submodule-icon")
                                            <span class="fg-context__page-label">{{ $subSection->dom_label }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </nav>
            </div>
        @endforeach
    </div>
</aside>
<div class="fg-nav-backdrop" data-fg-menu-close aria-hidden="true"></div>
