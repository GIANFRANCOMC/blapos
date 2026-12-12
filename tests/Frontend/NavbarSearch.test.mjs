import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {rankNavigationItems} from "../../resources/js/System/Layout/Menu.js";

test("buscar historial descubre Clientes desde la descripción real del catálogo", () => {
    const seed = readFileSync(new URL("../../database/seeders/SystemNavigationSeeder.php", import.meta.url), "utf8");
    const customerLine = seed.split("\n").find(line => /\["id" => 40,/.test(line));
    const description = customerLine.match(/"description" => "([^"]+)"/)[1];
    const customers = {id: 40, label: "Clientes", world: "Operaciones y clientes", description};
    const items = [customers, {id: 42, label: "Membresías de clientes", world: "Operaciones y clientes", description: "Controla vigencias"}];
    assert.deepEqual(rankNavigationItems(items, "historial").map(item => item.id), [40]);
    assert.deepEqual(rankNavigationItems(items, "historial ventas").map(item => item.id), [40]);
    assert.equal(seed.split("\n").some(line => /\["id" => 41,/.test(line)), false);
});

test("el buscador prioriza nombres y reconoce acentos, mundos, grupos y descripciones", () => {
    const items = [
        {label: "Control de stock", world: "Inventario", description: "Consultar existencias"},
        {label: "Clientes", world: "Gestión", description: "Datos y estado"},
        {label: "Gestión de servicios", world: "Servicios", description: "Atención al cliente"},
        {label: "Resumen del negocio", world: "Gestión empresarial", group: "Analítica"},
        {label: "Colaboradores", world: "Gestión empresarial", group: "Empresa y equipo"},
        {label: "Dispositivos biométricos", world: "Gestión empresarial", group: "Acceso y configuración"},
    ];

    assert.deepEqual(rankNavigationItems(items, "gestion"), [items[2], items[1], items[3], items[4], items[5]]);
    assert.deepEqual(rankNavigationItems(items, "atencion cliente"), [items[2]]);
    assert.deepEqual(rankNavigationItems(items, "EXISTENCIAS"), [items[0]]);
    assert.deepEqual(rankNavigationItems(items, "analitica gestion empresarial"), [items[3]]);
    assert.deepEqual(rankNavigationItems(items, "empresa y equipo"), [items[4]]);
    assert.deepEqual(rankNavigationItems(items, "acceso y configuracion"), [items[5]]);
    assert.deepEqual(rankNavigationItems(items, "sin coincidencias"), []);
    assert.deepEqual(rankNavigationItems(items, "", 2), items.slice(0, 2));
});

test("el buscador conserva todos los resultados para recorrerlos con el desplazamiento", () => {
    const items = Array.from({length: 12}, (_, index) => ({
        label: `Módulo ${index + 1}`,
        world: "Gestión",
    }));

    assert.deepEqual(rankNavigationItems(items, ""), items);
    assert.deepEqual(rankNavigationItems(items, "gestion"), items);
    assert.deepEqual(rankNavigationItems(items, "gestion", 6), items.slice(0, 6));
});

test("el módulo actual aparece primero solo cuando el buscador está vacío", () => {
    const services = {label: "Servicios", world: "Catálogo comercial"};
    const current = {label: "Productos", world: "Catálogo comercial", description: "Productos y servicios", isCurrent: true};
    const items = [services, current];

    assert.deepEqual(rankNavigationItems(items, " "), [current, services]);
    assert.deepEqual(rankNavigationItems(items, "", 1), [current]);
    assert.deepEqual(rankNavigationItems(items, "servicios"), [services, current]);
});

test("el navbar usa la navegación autorizada y conserva avisos y empresa", () => {

 const layout=readFileSync(new URL("../../resources/views/system/layouts/partials/navbar.blade.php",import.meta.url),"utf8");
 const styles=readFileSync(new URL("../../resources/css/System/fg/navigation.css",import.meta.url),"utf8");
 const behavior=readFileSync(new URL("../../resources/js/System/Layout/Menu.js",import.meta.url),"utf8");
 assert.match(layout,/id="brNavbarSearchInput"[\s\S]*?aria-controls="brNavbarSearchPanel"/);
 assert.match(layout,/@foreach\(\$navigationSections as \$section\)[\s\S]*?@foreach\(\$section->subSections as \$subSection\)[\s\S]*?data-fg-search-item/);
 assert.match(layout,/data-fg-search-item[^\n]*?@if\(\$isCurrentResult\) aria-current="page"/);
 assert.match(styles,/\.fg-global-search__panel\[hidden\]/);
 assert.match(layout,/fg-topbar__user-summary[\s\S]*?\$navbarCompanyName/);
 assert.match(behavior,/event.ctrlKey \|\| event.metaKey/);
 assert.match(behavior,/event.key === "ArrowDown"/);
 assert.match(behavior,/visible.forEach\(item => results.appendChild\(item.element\)\)/);

});

test("el buscador reutiliza el campo FG y sus resultados conservan foco y ancho móvil", () => {
 const layout = readFileSync(new URL("../../resources/views/system/layouts/partials/navbar.blade.php", import.meta.url), "utf8");
 const styles = readFileSync(new URL("../../resources/css/System/fg/navigation.css", import.meta.url), "utf8");
 const behavior = readFileSync(new URL("../../resources/js/System/Layout/Menu.js", import.meta.url), "utf8");
 assert.match(layout, /role="search"/);
 assert.match(layout, /class="fg-global-search__control fg-field__control"/);
 assert.match(layout, /class="fg-input"[^>]*placeholder="Buscar módulos…"/);
 assert.match(layout, /id="brNavbarSearchStatus" role="status"/);
 assert.match(behavior, /if\(event.key !== "Escape" \|\| panel.hidden\) return;\s*event.preventDefault\(\);\s*input.focus\(\{preventScroll: true\}\);\s*close\(\)/);
 assert.match(styles, /\.fg-global-search__results \{[^}]*overflow-y: auto/);
 assert.match(behavior, /panel\.hidden = false;\s*results\.scrollTop = 0;/);
 assert.match(layout, /data-compact-placeholder="Buscar…"/);
 assert.match(styles, /@media \(max-width: 767px\) \{[\s\S]*?\.fg-global-search__panel \{ inset-block-start: 100%; inset-inline:/);
});
