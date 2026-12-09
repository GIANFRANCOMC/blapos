import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {compile} from "@vue/compiler-dom";
import {parse, compileScript} from "@vue/compiler-sfc";
import {formatValidationDetail} from "../../resources/js/Shared/ValidationFeedback.js";
import {PRODUCT_TEXTS} from "../../resources/js/System/Components/Catalogs/Products/productFormConfig.js";
import {hasCatalogCursor} from "../../resources/js/System/Components/Catalogs/catalogDirectory.js";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";

const root = "resources/js/System/";
const allActions = () => ({view: true, create: true, update: true, import: true, export: true});
const record = () => ({id: 11, internal_code: "PRO-001", barcode: "1234567890128", name: "Producto tenant B", status: "active", warehouse_items: []});
const Pass = {render() {return Vue.h("div", {}, this.$slots.default?.());}};

function component(path, dependencies = {}) {
    const {descriptor, errors} = parse(readFileSync(new URL(`../../${path}`, import.meta.url), "utf8"), {filename: path});
    assert.deepEqual(errors, []);
    const script = descriptor.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}) : descriptor.script;
    const scope = {...dependencies};
    const code = script.content.replace(/import\s+([\s\S]*?)\s+from\s+["']([^"']+)["'];?/g, (_all, specifier, module) => {
        const named = specifier.trim().startsWith("{");
        const names = named ? specifier.replace(/[{}]/g, "").split(",") : [specifier.replace(/^\* as\s+/, "")];
        for(const name of names) {
            const [original, alias = original] = name.trim().split(/\s+as\s+/);
            scope[alias] ??= module === "vue" ? Vue[original] : Pass;
        }
        return "";
    }).replace(/^import\s+["'][^"']+["'];?\s*$/gm, "").replace("export default", "return");
    const result = new Function(...Object.keys(scope), code)(...Object.values(scope));
    if(!descriptor.scriptSetup) result.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return result;
}

function page(overrides = {}) {
    const calls = [];
    const marker = name => ({render() {return Vue.h("div", {[`data-${name}`]: "mounted"});}});
    const FgButton = component(root + "Components/Figma/FgButton.vue");
    const FgField = component(root + "Components/Figma/FgField.vue", {formatValidationDetail});
    const ActionsButton = component(root + "Components/Generics/ActionsButton.vue", {createTooltip() {}});
    const ActionsDropdown = component(root + "Components/Generics/ActionsDropdown.vue", {ActionsButton});
    const TableActionsDropdown = component(root + "Components/Generics/TableActionsDropdown.vue", {ActionsDropdown});
    const FgEmptyIllustration = component(root + "Components/Figma/FgEmptyIllustration.vue");
    const FgEmptyState = component(root + "Components/Figma/FgEmptyState.vue", {FgEmptyIllustration});
    const BarcodeDownloadButton = component(root + "Components/BarcodeDownloadButton.vue");
    const Requests = {valid: ({result}) => result?.bool === true, ...overrides.Requests};
    const Main = component(root + "Pages/Catalogs/products/main.vue", {
        FgButton, FgField, ActionsDropdown, TableActionsDropdown, FgEmptyState, BarcodeDownloadButton,
        PRODUCT_TEXTS, Requests, emptyCursorPagination, hasCatalogCursor,
        ProductImportModal: marker("product-import"), ProductDetailModal: marker("product-detail"), AddProduct: marker("product-editor"),
        Alerts: {tooltips: options => calls.push(["tooltip", options])},
        downloadCatalogList: options => {calls.push(["export", options]); return overrides.exportResult?.();},
        initCrudModule: () => ({
            options: {},
            lists: {products: {filters: {}, appliedFilters: null, extras: {loading: false, route: "/products/list"}, records: emptyCursorPagination()}},
            config: {entity: {routes: {initParams: "/products/init-params", import: "/products/import", export: "/products/export"}, page: {menu: {id: "products"}}}}
        })
    });
    const context = actions => {
        const vm = Vue.reactive(Main.data());
        vm.options.actions = actions;
        vm.initialLoading = false;
        vm.$nextTick = async callback => callback?.();
        vm.$refs = {
            productEditor: {open: value => calls.push(["editor", value])},
            productImportModal: {open: () => calls.push(["import"])},
            productDetailModal: {open: (value, trigger) => calls.push(["detail", value, trigger])}
        };
        for(const [name, getter] of Object.entries(Main.computed)) {
            if(typeof getter === "function") Object.defineProperty(vm, name, {get: () => getter.call(vm), configurable: true});
        }
        for(const [name, method] of Object.entries(Main.methods)) vm[name] = method.bind(vm);
        return vm;
    };
    const render = async (actions, records = [record()], initialLoading = false) => {
        const ActualMain = {...Main, data() {
            const data = Main.data.call(this);
            data.options.actions = actions;
            data.initialLoading = initialLoading;
            data.lists.products.records = {...emptyCursorPagination(), data: records, count: records.length};
            return data;
        }};
        const app = Vue.createSSRApp(ActualMain);
        const warnings = [];
        app.config.warnHandler = warning => warnings.push(warning);
        const html = await renderToString(app);
        assert.deepEqual(warnings, []);
        return html;
    };
    return {Main, calls, context, render};
}

test("Productos permanece cerrado a acciones y editores sin capacidades válidas del servidor", async () => {
    const env = page();
    for(const actions of [undefined, null, {}, {view: 1, create: "true", update: "1", import: [], export: {}}]) {
        const html = await env.render(actions);
        assert.match(html, /Producto tenant B/);
        assert.doesNotMatch(html, /Agregar producto|Editar producto|Importar productos|Exportar productos|Descargar código de barras|Ver ficha/);
        assert.doesNotMatch(html, /data-bs-toggle="dropdown"|data-product-editor|data-product-import|data-product-detail|fg-page-header__actions/);
    }
    assert.doesNotMatch(await env.render(undefined, [], true), /Agregar producto|data-product-editor|data-product-import/);
});

test("sólo consulta conserva la ficha y la descarga del código de barras", async () => {
    const env = page();
    const html = await env.render({view: true}, [{...record(), warehouse_items: [{quantity: "1.00", minimum_stock: "2.00"}]}]);
    assert.match(html, /Producto tenant B/);
    assert.match(html, /Ver ficha de Producto tenant B/);
    assert.doesNotMatch(html, /Ver inventario/);
    assert.doesNotMatch(html, /almacén con alerta|almacenes con alerta/);
    assert.match(html, /Descargar código de barras/);
    assert.match(html, /data-product-detail="mounted"/);
    assert.doesNotMatch(html, /Agregar producto|Editar producto|Importar productos|Exportar productos|data-product-editor|data-product-import|fg-page-header__actions/);
    const noBarcode = await env.render({view: true}, [{...record(), barcode: null}]);
    assert.match(noBarcode, /Ver ficha/);
    assert.doesNotMatch(noBarcode, /data-bs-toggle="dropdown"/);
    const empty = await env.render({view: true}, []);
    assert.doesNotMatch(empty, /fg-empty__actions|Agregar producto|Importar productos|Agrega un producto/);
});

test("cada permiso habilita sólo su acción y administración conserva todos los accesos", async () => {
    const env = page();
    for(const [action, expected, absent] of [
        ["create", "Agregar producto", ["Editar producto", "Importar productos", "Exportar productos"]],
        ["update", "Editar producto", ["Agregar producto", "Importar productos", "Exportar productos"]],
        ["import", "Importar productos", ["Agregar producto", "Editar producto", "Exportar productos"]],
        ["export", "Exportar productos", ["Agregar producto", "Editar producto", "Importar productos"]]
    ]) {
        const html = await env.render({view: true, [action]: true});
        assert.ok(html.includes(expected));
        for(const label of absent) assert.ok(!html.includes(label), `${action}: ${label}`);
    }
    const admin = await env.render(allActions());
    for(const label of ["Agregar producto", "Editar producto", "Importar productos", "Exportar productos", "Descargar código de barras"]) assert.ok(admin.includes(label));
    assert.match(admin, /data-product-editor="mounted"/);
    assert.match(admin, /data-product-import="mounted"/);
});

test("initParams invalida permisos previos durante la consulta y ante error o respuesta no válida", async () => {
    let resolve;
    const env = page({Requests: {get: () => new Promise(done => {resolve = done;})}});
    const vm = env.context(allActions());
    const pending = vm.initParams();
    assert.ok(Object.values(vm.productActions).every(value => value === false));
    resolve({bool: true, data: {config: {actions: allActions(), internal_code_prefixes: {product: "PRO"}}}});
    assert.equal(await pending, true);
    assert.deepEqual(vm.productActions, allActions());
    const rejected = vm.initParams();
    resolve({bool: false, code: 403, data: {config: {actions: allActions()}}});
    assert.equal(await rejected, false);
    assert.ok(Object.values(vm.productActions).every(value => value === false));

    const failed = page({Requests: {get: async () => {throw new Error("red");}}}).context(allActions());
    await assert.rejects(failed.initParams(), /red/);
    assert.ok(Object.values(failed.productActions).every(value => value === false));
});

test("invocar métodos directamente no abre editor ni inicia transferencias sin permiso o durante carga", async () => {
    const env = page();
    for(const vm of [env.context({view: true}), env.context({}), env.context(allActions())]) {
        if(vm.productActions.create) vm.initialLoading = true;
        vm.openModal();
        vm.openModal(record());
        vm.openImportModal();
        await vm.downloadRecords();
        assert.deepEqual(env.calls, []);
    }
    const readOnly = env.context({view: true});
    const selected = record();
    const button = {};
    readOnly.openProductDetail(selected, button);
    assert.deepEqual(env.calls, [["detail", selected, button]]);
    env.context({}).openProductDetail(selected, button);
    assert.equal(env.calls.length, 1);
});

test("acciones autorizadas conservan el registro, filtros aplicados, orden y exclusión de exportación duplicada", async () => {
    let finish;
    const env = page({exportResult: () => new Promise(resolve => {finish = resolve;})});
    const vm = env.context(allActions());
    const selected = record();
    vm.openModal(); vm.openModal(selected); vm.openImportModal();
    assert.deepEqual(env.calls.slice(0, 2), [["editor", null], ["editor", selected]]);
    assert.deepEqual(env.calls.at(-1), ["import"]);
    vm.entityList.filters.word = "todavía sin aplicar";
    vm.entityList.appliedFilters = {filter_by: {code: "name"}, word: "café"};
    vm.entityList.records = {...emptyCursorPagination(), data: [selected], count: 1};
    vm.listRequestLink = "/products/list?pagination=cursor&cursor=opaque";
    vm.sortDirection = "desc";
    const pending = vm.downloadRecords();
    assert.equal(vm.isExporting, true);
    await vm.downloadRecords();
    const exports = env.calls.filter(([kind]) => kind === "export");
    assert.equal(exports.length, 1);
    assert.deepEqual(exports[0][1], {resource: "productos", route: "/products/export", filters: {filter_by: "name", word: "café", sort_direction: "desc"}, fileName: "productos.xlsx"});
    assert.equal(vm.entityList.filters.word, "todavía sin aplicar");
    assert.equal(vm.entityList.records.data[0].id, selected.id);
    finish(); await pending;
    assert.equal(vm.isExporting, false);
});
