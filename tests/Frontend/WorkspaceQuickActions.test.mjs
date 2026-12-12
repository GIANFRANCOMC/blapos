import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {getFavoriteGroups} from "../../resources/js/System/Layout/Menu.js";

test("Inicio conserva las descripciones y usa los iconos del catálogo autorizado", () => {
    const view = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/main.vue", import.meta.url), "utf8");
    const service = readFileSync(new URL("../../app/Services/System/Essentials/UserNavigationService.php", import.meta.url), "utf8");
    const controller = readFileSync(new URL("../../app/Http/Controllers/System/Essentials/WorkspaceController.php", import.meta.url), "utf8");
    const styles = readFileSync(new URL("../../resources/css/System/fg/modules/workspace.css", import.meta.url), "utf8");

    assert.match(view, /<header class="fg-workspace__welcome">[\s\S]*?Hola, /);
    assert.match(view, /<h2 id="workspace-popular-title">Accesos frecuentes<\/h2>/);
    assert.match(controller, /\$firstName = Str::before\(trim\(\$user->name\), " "\);/);
    assert.match(view, /<FgNavigationIcon class="fg-workspace__link-icon" :navigation-id="item\.id" :icon="item\.icon"/);
    assert.doesNotMatch(view, /Elige un módulo para empezar/);
    assert.match(view, /item\.description/);
    assert.match(view, /item\.url && item\.url !== "#"/);
    assert.match(view, /getElementById\("brNavbarSearchInput"\)\?\.focus\(\)/);
    assert.match(service, /"icon" => \$subSection->dom_icon/);
    assert.match(styles, /\.fg-workspace__links\s*\{[^}]*repeat\(2, minmax\(0, 1fr\)\)/);
    assert.match(styles, /\.fg-workspace__link-copy small\s*\{[^}]*text-overflow: ellipsis/);
});

test("Inicio y el directorio de favoritos resuelven el mismo símbolo con el ID del acceso", () => {
    const root = new URL("../../resources/js/System/", import.meta.url);
    const workspace = readFileSync(new URL("Pages/Essentials/workspace/main.vue", root), "utf8");
    const directory = readFileSync(new URL("Pages/Essentials/home/main.vue", root), "utf8");
    const icon = readFileSync(new URL("Components/Layout/FgNavigationIcon.vue", root), "utf8");

    assert.match(workspace, /<FgNavigationIcon class="fg-workspace__favorite-icon" :navigation-id="item\.id" :icon="item\.icon"/);
    assert.match(directory, /<FgNavigationIcon class="fg-home-section__icon" kind="world" :navigation-id="section\.id" :icon="section\.dom_icon"/);
    assert.match(directory, /<FgNavigationIcon class="fg-home-access__icon" :navigation-id="subSection\.id" :icon="subSection\.dom_icon"/);
    assert.match(icon, /getNavigationIconHref\(props\.navigationId, props\.kind\)/);
    assert.match(icon, /<span aria-hidden="true">\s*<svg v-if="href"[^>]*focusable="false">\s*<use :href="href"\/>/);
    assert.match(icon, /<i v-else :class="getNavigationFallbackIcon\(icon, kind\)"/);
});

test("Inicio y navbar comparten la selección de favoritos del catálogo autorizado", () => {
    const view = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/main.vue", import.meta.url), "utf8");
    const navbar = readFileSync(new URL("../../resources/views/system/layouts/partials/navbar.blade.php", import.meta.url), "utf8");
    const sections = [{
        dom_label: "Ventas",
        sub_sections: [
            {id: 10, dom_route: "favorites.index", dom_label: "Mis favoritos", dom_route_url: "/favorites"},
            {id: 11, dom_route: "home.index", dom_label: "Inicio", dom_route_url: "/home"},
            {id: 12, dom_route: "sales.create", dom_label: "Nueva venta", dom_route_url: "/sales/create"},
            {id: 13, dom_route: "sales.index", dom_label: "Ventas registradas", dom_route_url: "/sales"}
        ]
    }];
    const preferences = {config_companies_sub_sections: {sub_sections: [
        ...[10, 11, 12, 99].map(id => ({sub_section_id: String(id), is_favorite: true})),
        {sub_section_id: 13, is_favorite: false}
    ]}};

    assert.deepEqual(getFavoriteGroups(sections, preferences), [
        {section: "Ventas", items: [{id: 12, label: "Nueva venta", url: "/sales/create", icon: "fa-regular fa-file"}]}
    ]);
    assert.deepEqual(getFavoriteGroups(sections, {}), []);
    assert.match(navbar, /@if\(\$favoritesEnabled\)[\s\S]*?data-fg-favorites-settings/);
    assert.match(view, /querySelector\("\[data-fg-favorites-settings\]"\)/);
    assert.match(view, /v-if="favoritesSettingsUrl" class="fg-workspace__favorites"[\s\S]*?workspace-favorites-title[^>]*>Mis favoritos<\/h2>[\s\S]*?fg-workspace__favorites-list[\s\S]*?aria-label="Configurar mis favoritos"/);
    assert.match(view, /getFavoriteGroups\(window\.sections, window\.preferences\)[\s\S]*?\.slice\(0, 3\)/);
});

test("los favoritos de caja conservan sus IDs dentro de Operaciones sin recuperar accesos no autorizados", () => {
    const cash = {id: 100, dom_route: "cash_registers.index", dom_label: "Cajas", dom_route_url: "/cash-registers", dom_icon: "fa-solid fa-cash-register"};
    const movements = {id: 102, dom_route: "cash_movements.index", dom_label: "Movimientos", dom_route_url: "/cash-registers/movements", dom_icon: "fa-solid fa-right-left"};
    const preferences = {config_companies_sub_sections: {sub_sections: [
        {sub_section_id: "100", is_favorite: true},
        {sub_section_id: "102", is_favorite: true},
        {sub_section_id: "109", is_favorite: false}
    ]}};
    const operations = pages => [{id: 2, dom_label: "Operaciones y clientes", sub_sections: pages}];

    assert.deepEqual(getFavoriteGroups(operations([cash]), preferences), [
        {section: "Operaciones y clientes", items: [{id: 100, label: "Cajas", url: "/cash-registers", icon: cash.dom_icon}]}
    ], "un favorito de Movimientos no concede el módulo si el servidor lo excluyó");
    assert.deepEqual(getFavoriteGroups(operations([cash, movements]), preferences), [
        {section: "Operaciones y clientes", items: [
            {id: 100, label: "Cajas", url: "/cash-registers", icon: cash.dom_icon},
            {id: 102, label: "Movimientos", url: "/cash-registers/movements", icon: movements.dom_icon}
        ]}
    ], "el cambio de mundo conserva preferencias por ID y las URL originales");
});
