<!DOCTYPE html>

@php

    $ownerApp = config("app.owner_app");
    $user     = Auth::user();
    $company  = app(\App\Services\System\Tenancy\TenantCompanyContext::class)->get();
    $navbarLogomarkUrl = asset($ownerApp->assets->img->logomark);
    $navbarCompanyName = $company->legal_name ?: $company->commercial_name ?: "Empresa";
    $navbarUserInitial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($user->name), 0, 1)) ?: "?";
    $role     = $user->role;
    $systemAssetsPath = rtrim(asset('System/assets'), '/').'/';
    $sections = \App\Services\System\Organizations\Companies\CompanySectionService::getNavigationSections($role?->id);
    $user->load("preferences");
    $preferences = $user->formatted_preferences;

    $allowedNavigationPages = $sections->pluck("subSections")->flatten();
    $subSectionIds = $allowedNavigationPages->pluck("id")->toArray();
    $valuePreferences = $preferences["config_companies_sub_sections"]->sub_sections ?? [];
    $configuredSubSectionIds = collect($valuePreferences)->pluck("sub_section_id")->map(fn($id) => (int) $id)->toArray();
    $visibleSubSectionIds = collect($valuePreferences)
        ->filter(fn($preference) => data_get($preference, "visible_in_menu", true))
        ->pluck("sub_section_id")
        ->map(fn($id) => (int) $id)
        ->unique()
        ->values()
        ->toArray();
    $unconfiguredSubSectionIds = collect($subSectionIds)
        ->reject(fn($id) => in_array($id, $configuredSubSectionIds, true))
        ->toArray();
    $sectionFiltered = count($valuePreferences) > 0
        ? array_merge($unconfiguredSubSectionIds, $visibleSubSectionIds)
        : $subSectionIds;

    $navigationSections = $sections
        ->map(function($section) use ($sectionFiltered) {

            $section = clone $section;
            $section->setRelation(
                "subSections",
                $section->subSections->filter(fn($page) => $page->dom_route === "home.index"
                    || in_array($page->id, $sectionFiltered, true))->values()
            );

            return $section;

        })
        ->filter(fn($section) => $section->subSections->isNotEmpty())
        ->values();

    $workspaceSection = $navigationSections->firstWhere("slug", "sc_workspace");
    $workspaceHome = $workspaceSection?->subSections->firstWhere("dom_route", "home.index");
    $worldNavigationSections = $navigationSections->filter(fn($section) => $section->slug !== "sc_workspace"
        || $section->subSections->contains(fn($page) => $page->dom_route !== "home.index"));
    $navigationIconPaths = \App\Support\System\NavigationIcons::pathsFor($navigationSections->concat($allowedNavigationPages));
    $navigationWorldLabel = fn($section) => $section->slug === "sc_workspace" ? "Espacio de trabajo" : $section->dom_label;
    $isWorkspaceHome = request()->routeIs("home.index");
    $initialHomeWorld = $isWorkspaceHome ? $worldNavigationSections->first() : null;

    $activeNavigationSubSection = $allowedNavigationPages->firstWhere("dom_route", request()->route()?->getName());
    if(!$activeNavigationSubSection) {
        $routes = Illuminate\Support\Facades\Route::getRoutes();
        $navigationPath = request()->decodedPath();
        $matchedPageId = $allowedNavigationPages
            ->mapWithKeys(fn($page) => [$page->id => $routes->getByName($page->dom_route)?->uri()])
            ->filter(fn($uri) => $uri && \Illuminate\Support\Str::is(ltrim($uri, "/")."/*", $navigationPath))
            ->sortByDesc(fn($uri) => strlen($uri))
            ->keys()
            ->first();
        $activeNavigationSubSection = $allowedNavigationPages->firstWhere("id", $matchedPageId);
    }

    $activeNavigationSection = $isWorkspaceHome
        ? $initialHomeWorld
        : ($activeNavigationSubSection
            ? $sections->firstWhere("id", $activeNavigationSubSection->section_id)
            : $navigationSections->first());
    $hasNavigationContext = fn($section) => $section && (
        $section->id === $initialHomeWorld?->id
        || (($section->has_sub_menu || $section->slug === "sc_workspace") && $section->subSections->count() > 1)
    );
    $hasActiveNavigationContext = $hasNavigationContext($navigationSections->firstWhere("id", $activeNavigationSection?->id));
    $showNavigationContext = $hasActiveNavigationContext && !request()->routeIs("sales.pos", "restaurant_pos.index");
    $favoritesEnabled = \App\Services\System\General\AutomaticMasterDataService::enabled(
        \App\Services\System\General\AutomaticMasterDataService::MENU_FAVORITES
    ) && \App\Services\System\Organizations\Roles\RolePermissionService::canAccessRoute($user, "favorites.index");

    $favoritePreferences = collect($valuePreferences)
        ->filter(fn($preference) => data_get($preference, "is_favorite", false))
        ->pluck("sub_section_id")
        ->map(fn($id) => (int) $id)
        ->unique()
        ->values()
        ->toArray();
    $favoriteMenuGroups = collect();

    foreach($favoritesEnabled ? $navigationSections : [] as $section) {

        $favoriteSubSections = $section->subSections->whereIn("id", $favoritePreferences)
            ->whereNotIn("dom_route", ["home.index", "favorites.index"]);

        if($favoriteSubSections->isEmpty()) {

            continue;

        }

        $favoriteMenuGroups->push([
            "section" => $section->dom_label,
            "items" => $favoriteSubSections->values(),
        ]);

    }

    $favoriteCount = $favoriteMenuGroups->sum(fn($group) => $group['items']->count());
    $navbarAnnouncementCount = ($tenantAnnouncements ?? collect())->count();
@endphp

<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    class="fg-app"
    dir="ltr"
    data-assets-path="{{ $systemAssetsPath }}"
    data-navigation-section-id="{{ $activeNavigationSection?->id }}"
    data-navigation-world="{{ $activeNavigationSection?->dom_label }}"
    data-navigation-group="{{ $activeNavigationSubSection?->menuGroup?->name }}"
    data-navigation-page="{{ $activeNavigationSubSection?->dom_label }}">
    <head>
        @include("system.layouts.partials.head")
        <script>
            window.ownerApp = @json($ownerApp ?? null);
            window.user     = @json($user ?? null);
            window.company  = @json($company ?? null);
            window.numericInputConfig = @json(\App\Helpers\System\Numbers::inputConfig());
            window.systemFormLimits = {{ \Illuminate\Support\Js::from(\App\Http\Requests\System\Validation\SystemFormLimits::forClient()) }};
            window.systemStockStatusLabels = {{ \Illuminate\Support\Js::from(\App\Helpers\System\StockStatus::labels()) }};
            window.sections = @json($navigationSections);
            window.preferences = @json($preferences ?? []);
        </script>
        @vite(["resources/css/System/fg/index.css", "resources/js/System/Layout/main.js"])
    </head>
    <body class="fg-theme">
        @include("system.components.navigation-icon-sprite", ["spriteId" => "fg-world-icon", "entries" => $navigationSections, "strokeWidth" => "1.7"])
        @include("system.components.navigation-icon-sprite", ["spriteId" => "fg-submodule-icon", "entries" => $allowedNavigationPages, "strokeWidth" => "1.8"])
        <div class="fg-layout">
            <div class="fg-layout__container">
                @include("system.layouts.partials.navbar")
                @include("system.layouts.partials.navigation")
                <div class="fg-layout-page">
                    <div class="fg-layout-content">
                        <div id="brNavigationContent" class="fg-layout-content__inner">
                            @yield('content')
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @include("system.layouts.partials.scripts")
    </body>
</html>
