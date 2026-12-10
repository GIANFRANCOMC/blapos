import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import {join} from "node:path";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {parse as parseTemplate} from "@vue/compiler-dom";
import postcss from "postcss";

const root = process.cwd();
const read = path => readFileSync(join(root, path), "utf8");
const readInventory = () => read("resources/js/System/Pages/Warehouses/inventory/stock.vue")
    + read("resources/js/System/Pages/Warehouses/inventory/inventoryState.js");

test("el buscador compartido limpia el texto y conserva la búsqueda explícita", () => {

    const component = read("resources/js/System/Components/Generics/SearchInput.vue");
    const filters = read("resources/js/System/Components/Generics/FiltersSection.vue");
    const inventory = readInventory();

    assert.match(component, /<InputText[\s\S]*?@enterKeyPressed="\$emit\('search'\)"/);
    assert.match(component, /v-if="String\(modelValue \?\? ''\)\.length > 0"/);
    assert.match(component, /clear\(\) \{[\s\S]*?\$emit\("update:modelValue", ""\);[\s\S]*?\$emit\("clear"\);[\s\S]*?this\.focus\(\);/);
    assert.match(filters, /<SearchInput[^>]*@search="\$emit\('search'\)"/);
    assert.doesNotMatch(inventory, /<SearchInput[^>]*@(?:search|clear)=/);
    assert.doesNotMatch(component, /this\.\$emit\("search"\)/);

});

test("los filtros compartidos mantienen campos y acciones en contenedores de maquetación", () => {
    const {descriptor} = parse(read("resources/js/System/Components/Generics/FiltersSection.vue"));
    const tree = parseTemplate(descriptor.template.content);
    const section = tree.children.find(node => node.tag === "section");
    const columns = section.children.find(node => node.tag === "div").children;
    const actionColumn = columns.filter(node => node.tag === "div").at(-1);
    const bar = actionColumn.children.find(node => node.tag === "div");
    const actions = bar.children.filter(node => node.tag).map(node => node.tag);

    assert.equal(bar.props.find(prop => prop.name === "class").value.content, "fg-filter-bar__actions");
    assert.deepEqual(actions.slice(0, 2), ["SearchButton", "ClearFiltersButton"]);
    assert.ok(actions.includes("ActionsDropdown"));
    assert.ok(columns.some(node => node.tag === "slot" && node.props.some(prop => prop.value?.content === "extraFilters")));
    assert.doesNotMatch(descriptor.template.content, /<InputSlot|divInputClass/);
});

test("los buscadores propios reutilizan SearchInput y el panel central conserva limpiar", () => {

    for(const path of [
        "resources/js/System/Pages/Finance/accounts_payable/main.vue",
        "resources/js/System/Pages/Finance/accounts_receivable/main.vue",
        "resources/js/System/Pages/Finance/cash_shared/CashFilters.vue",
        "resources/js/System/Pages/Finance/cash_registers/CashRegisterRecordsPanel.vue",
        "resources/js/System/Pages/General/master_data/main.vue",
        "resources/js/System/Pages/Organizations/roles/main.vue",
        "resources/js/System/Pages/Purchases/purchases/main.vue",
        "resources/js/System/Pages/Purchases/suppliers/main.vue",
        "resources/js/System/Pages/Sales/pos/main.vue",
        "resources/js/System/Pages/Sales/quotations/main.vue",
        "resources/js/System/Pages/Sales/sales/deliveries.vue",
        "resources/js/System/Pages/Sales/sales/list.vue"
    ]) {

        assert.match(read(path), /<SearchInput/);

    }

    const platform = read("resources/js/Platform/pages/TenantIndex.vue");
    assert.match(platform, /<SearchInput[^>]*v-model="filters\.search"/);
    assert.match(platform, /<form[^>]*@submit\.prevent="searchTenants"/);
    assert.match(platform, /<FgFilterActions submit[^>]*@clear="clearTenantFilters"/);
    assert.doesNotMatch(platform, /scheduleSearch|@change="loadTenants/);

});

test("los atributos del buscador llegan al input nativo en el único diseño global", () => {

    const search = read("resources/js/System/Components/Generics/SearchInput.vue");
    const text = read("resources/js/System/Components/InputText.vue");
    const base = read("resources/js/System/Components/InputBase.vue");
    const modal = read("resources/js/System/Pages/Warehouses/inventory/StockAlertsModal.vue");

    assert.match(search, /<InputText[\s\S]*?v-bind="\$attrs"/);
    assert.match(text, /<InputBase[\s\S]*?v-bind="\$attrs"/);
    assert.match(base, /name: "InputBase",\s*inheritAttrs: false/);
    assert.equal((base.match(/<input\s+v-else\s+ref="inputElement"\s+v-bind="\$attrs"/g) || []).length, 1);
    assert.match(modal, /<SearchInput id="inventoryAlertProduct" title="Producto"/);

});

test("Inventario comparte la indicación de búsqueda de productos entre listados y modales", () => {
    const inventory = "resources/js/System/Pages/Warehouses/inventory/";
    assert.match(read(inventory + "inventoryPresentation.js"), /inventoryProductPlaceholder = "Buscar producto o escanear código"/);
    assert.match(read(inventory + "inventoryState.js"), /productSearchPlaceholder: \(\) => inventoryProductPlaceholder/);
    assert.match(read(inventory + "InventoryListing.vue"), /<SearchInput[\s\S]*?:placeholder="field\.placeholder"/);
    for(const name of ["stock", "transfers"]) assert.match(read(inventory + name + ".vue"), /<ProductSelect[^>]*:placeholder="productSearchPlaceholder"/);
});

test("limpiar Producto en alertas solo actualiza el texto y devuelve el foco", () => {
    const {descriptor} = parse(read("resources/js/System/Components/Generics/SearchInput.vue"));
    const component = new Function("InputText", descriptor.script.content
        .replace(/^import .*;\s*$/gm, "")
        .replace("export default", "return"))({});
    const events = [];
    const context = {
        $emit: (...args) => events.push(args),
        $refs: {input: {focus() { events.push(["focus"]); }}}
    };
    context.focus = component.methods.focus.bind(context);
    component.methods.clear.call(context);
    assert.deepEqual(events, [["update:modelValue", ""], ["clear"], ["focus"]]);

    const modal = parse(read("resources/js/System/Pages/Warehouses/inventory/StockAlertsModal.vue")).descriptor;
    let productSearch;
    function walk(node) {
        if(node.tag === "SearchInput" && node.props.some(prop => prop.name === "id" && prop.value?.content === "inventoryAlertProduct")) productSearch = node;
        for(const child of node.children || []) walk(child);
    }
    walk(parseTemplate(modal.template.content));
    assert.ok(productSearch);
    const handlers = productSearch.props.filter(prop => prop.name === "on");
    assert.ok(!handlers.some(prop => ["clear", "input", "change"].includes(prop.arg?.content)));
    assert.equal(handlers.find(prop => prop.arg?.content === "update:model-value")?.exp.content, "$emit('update:productSearch', $event)");
    assert.ok(!handlers.some(prop => prop.arg?.content === "search"));
});

test("el foco del buscador permanece en el grupo también antes de aparecer la X", () => {
    const css = postcss.parse(read("resources/css/Shared/control-groups.css"));
    let focusRule;
    let childRule;
    css.walkRules(rule => {
        if(rule.selectors?.includes(".fg-theme .fg-form-control-group:focus-within")) focusRule = rule;
        if(rule.selectors?.includes(".fg-theme .fg-form-control-group > :is(.form-control, .form-select, .fg-input-action)")) childRule = rule;
    });
    assert.equal(focusRule?.nodes.find(node => node.prop === "box-shadow")?.value, "var(--fg-focus)");
    const childShadow = childRule?.nodes.find(node => node.prop === "box-shadow");
    assert.equal(childShadow?.value, "none");
    assert.equal(childShadow?.important, true);
});

test("los controles agrupados resaltan los complementos informativos sin cambiar el halo ni las acciones", () => {
    const css = postcss.parse(read("resources/css/Shared/controls.css"));
    const tint = css.nodes.find(node => node.selector?.includes("> :is(span, .input-group-text)"));

    assert.match(tint?.selector ?? "", /> :is\(input, textarea, select\):focus/);
    assert.match(tint?.selector ?? "", /\.vs__search:focus/);
    assert.match(tint?.selector ?? "", /\.select2-container--open/);
    assert.match(tint?.selector ?? "", /> :is\(span, \.input-group-text\):not\(\s*button,/);
    assert.deepEqual(tint?.nodes.map(node => [node.prop, node.value]), [["color", "var(--fg-primary)"]]);
});
