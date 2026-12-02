import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {compile, createSSRApp} from "vue";
import {renderToString} from "vue/server-renderer";
import {withNavigationGroup} from "../../resources/js/System/Components/breadcrumbItems.js";

test("el breadcrumb agrega el subgrupo activo del mundo", () => {

    const items = [{title: "Catálogo e inventario"}, {title: "Productos", active: true}];

    assert.deepEqual(
        withNavigationGroup(items, {world: "Catálogo e inventario", group: "Catálogo comercial"}),
        [{title: "Catálogo e inventario"}, {title: "Catálogo comercial"}, {title: "Productos", active: true}]
    );

});

test("el breadcrumb no duplica subgrupos ni altera otros mundos", () => {

    const items = [{title: "Catálogo e inventario"}, {title: "Clasificación"}, {title: "Marcas"}];

    assert.deepEqual(withNavigationGroup(items, {world: "Catálogo e inventario", group: "Clasificación"}), items);
    assert.deepEqual(withNavigationGroup(items, {world: "Ventas", group: "Punto de venta"}), items);
    assert.deepEqual(
        withNavigationGroup([{title: "Ventas"}, {title: "Nueva venta"}], {world: "Ventas", group: "Ventas"}),
        [{title: "Ventas"}, {title: "Nueva venta"}]
    );

});

test("el breadcrumb usa la navegación activa como fuente para todos los módulos", () => {

    assert.deepEqual(
        withNavigationGroup(
            [{title: "Servicios en curso", active: true}],
            {world: "Operaciones y clientes", group: "Servicios y asistencias", page: "Servicios en curso"}
        ),
        [
            {title: "Operaciones y clientes", active: false},
            {title: "Servicios y asistencias", active: false},
            {title: "Servicios en curso", active: true}
        ]
    );

    assert.deepEqual(
        withNavigationGroup(
            [{title: "Clientes", active: true}],
            {world: "Operaciones y clientes", group: "Gestión de clientes", page: "Clientes"}
        ),
        [
            {title: "Operaciones y clientes", active: false},
            {title: "Gestión de clientes", active: false},
            {title: "Clientes", active: true}
        ]
    );

    assert.deepEqual(
        withNavigationGroup(
            [{title: "Activos", active: true}],
            {world: "Equipo y activos", group: "Activos", page: "Activos"}
        ),
        [{title: "Equipo y activos", active: false}, {title: "Activos", active: true}]
    );

    assert.deepEqual(
        withNavigationGroup(
            [{title: "Administración"}],
            {world: "Administración", group: "Organización", page: "Mi empresa"}
        ),
        [
            {title: "Administración", active: false},
            {title: "Organización", active: false},
            {title: "Mi empresa", active: true}
        ]
    );

});

for(const area of ["System", "Guest"]) {
    test(`${area} no renderiza breadcrumbs ni envoltorios aunque un entry heredado entregue contexto`, async () => {
        const source = readFileSync(new URL(`../../resources/js/${area}/Components/Breadcrumb.vue`, import.meta.url), "utf8");
        const {descriptor, errors} = parse(source);
        assert.deepEqual(errors, []);
        const component = new Function(descriptor.script.content.replace("export default", "return"))();
        if(descriptor.template) component.render = compile(descriptor.template.content);
        const html = await renderToString(createSSRApp(component, {
            list: [{title: "Operaciones y clientes"}, {title: "Clientes", active: true}],
            class: "legacy-breadcrumb",
            "aria-label": "Ubicación actual"
        }));
        assert.equal(html.replace(/<!--[\s\S]*?-->/g, ""), "");
        assert.doesNotMatch(html, /<nav|<ol|<div|<h[1-6]|breadcrumb|Ubicación actual/);
    });
}

test("el contenido empieza en el encabezado sin reservar espacio para breadcrumbs", () => {
    const shared = readFileSync(new URL("../../resources/css/Shared/list-layouts.css", import.meta.url), "utf8");
    const account = readFileSync(new URL("../../resources/css/System/Pages/Essentials/account/main.css", import.meta.url), "utf8");
    const accountPage = readFileSync(new URL("../../resources/js/System/Pages/Essentials/account/main.vue", import.meta.url), "utf8");
    const homePage = readFileSync(new URL("../../resources/js/System/Pages/Essentials/home/main.vue", import.meta.url), "utf8");
    assert.doesNotMatch(shared, /\.fg-breadcrumb(?:\b|__)/);
    assert.doesNotMatch(account, /\.fg-account-page__breadcrumb\b/);
    assert.doesNotMatch(accountPage, /<Breadcrumb\b|fg-account-page__breadcrumb/);
    assert.doesNotMatch(homePage, /<Breadcrumb\b/);
    assert.match(accountPage, /<header class="fg-page-header fg-account-page__hero"/);
    assert.match(homePage, /<FgPageHeader title="Favoritos"/);
});
