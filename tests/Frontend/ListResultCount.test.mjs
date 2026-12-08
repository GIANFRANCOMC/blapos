import assert from "node:assert/strict";
import {readFileSync, readdirSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {compile, parse as parseTemplate} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {normalizeNumber, separatorNumber} from "../../resources/js/Shared/Numbers.js";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("el scroll horizontal de las tablas se mantiene local incluso con el menú de fila abierto", () => {
    const styles = read("resources/css/Shared/responsive-tables.css");
    const system = read("resources/css/System/fg/index.css");
    const platform = read("resources/css/Platform/app.css");
    const actions = read("resources/js/System/Components/Generics/ActionsButton.vue");
    const sales = read("resources/js/System/Pages/Sales/sales/main.vue");

    assert.match(styles, /:is\(\.table-responsive, \.fg-table-scroll\)\s*\{[^}]*position: relative;[^}]*inline-size: 100%;[^}]*container-type: inline-size;[^}]*overflow-x: auto;/);
    assert.match(styles, /\.fg-table__state > td\[colspan\] > :is\(\.fg-empty, \.fg-loader\)\s*\{[^}]*position: sticky;[^}]*max-inline-size: 100cqi;/);
    for(const entry of [system, platform]) {
        assert.match(entry, /@import "[^"]*Shared\/ui\.css";/);
    }
    assert.match(actions, /data-bs-config='\{"popperConfig":\{"strategy":"fixed"\}\}'/);
    assert.match(sales, /<TableActionsDropdown[\s\S]*?class="fg-sale-detail-actions"/);
    for(const file of ["Shared/inline-actions.css", "System/fg/modules/operational-layouts.css"]) {
        assert.doesNotMatch(read(`resources/css/${file}`), /\.table-responsive:has\([^{}]*\.show[^{}]*\)\s*\{[^}]*overflow: visible;/);
    }

    const cashStyles = read("resources/css/System/fg/modules/cash.css");
    const responsiveTable = read("resources/js/Shared/ResponsiveTable.vue");
    assert.match(responsiveTable, /:tabindex="canScroll \? 0 : undefined"/);
    assert.match(responsiveTable, /:role="canScroll \? 'region' : undefined"/);
    assert.match(cashStyles, /\.fg-cash-table\s*\{[^}]*table-layout: auto;[^}]*min-inline-size: [1-9][\d.]*rem;/);
    assert.match(cashStyles, /\.fg-cash-table__actions\s*\{[^}]*inline-size: 1%;[^}]*white-space: nowrap;/);
    assert.match(cashStyles, /\.fg-cash-table__actions \.fg-button\s*\{[^}]*flex: 0 0 auto;[^}]*inline-size: max-content;[^}]*max-inline-size: none;[^}]*white-space: nowrap;/);

    const cashPages = ["cash_registers/main.vue", "cash_registers/CashRegisterHistoryPanel.vue", "cash_registers/CashRegisterSummaryPanel.vue", "cash_registers/CashRegisterRecordsPanel.vue", "cash_shared/CashPageSkeleton.vue"];
    for(const page of cashPages) {
        const file = `resources/js/System/Pages/Finance/${page}`;
        const {descriptor} = parse(read(file));
        assert.doesNotMatch(descriptor.template.content, /\bfg-record-table(?:\s|"|__)/, `${file}: no debe activar tarjetas móviles`);
        let tables = 0;
        const nodes = [];
        function walkCash(node, parents = []) {
            nodes.push(node);
            if(node.tag === "table") {
                tables++;
                assert.ok(parents.some(parent => parent.tag === "ResponsiveTable"), `${file}: falta contenedor de scroll accesible`);
                assert.ok(node.props.some(prop => prop.name === "class" && /\bfg-cash-table\b/.test(prop.value?.content)), `${file}: falta variante tabular de Caja`);
                assert.ok(node.children.some(child => child.tag === "thead"), `${file}: falta cabecera de columnas`);
            }
            for(const child of node.children || []) walkCash(child, node.type === 1 ? [...parents, node] : parents);
        }
        walkCash(parseTemplate(descriptor.template.content));
        assert.ok(tables > 0, `${file}: falta tabla`);
        if(["cash_registers/main.vue", "cash_registers/CashRegisterRecordsPanel.vue"].includes(page)) {
            const actionCells = nodes.filter(node => node.tag === "td" && node.props.some(prop => prop.name === "class" && /\bfg-cash-table__actions\b/.test(prop.value?.content)));
            assert.ok(actionCells.length, `${file}: falta celda de acciones con ancho intrínseco`);
            assert.ok(nodes.some(node => node.tag === "th" && node.props.some(prop => prop.name === "class" && /\bfg-cash-table__actions\b/.test(prop.value?.content))), `${file}: la cabecera debe compartir el ancho de acciones`);
            const descendants = node => [node, ...(node.children || []).flatMap(descendants)];
            const rowButtons = actionCells.flatMap(descendants).filter(node => node.tag === "FgButton");
            assert.ok(rowButtons.length, `${file}: faltan acciones de fila`);
            for(const button of rowButtons) {
                assert.ok(button.props.some(prop => prop.name === "icon" && prop.value?.content), `${file}: acción sin icono`);
                assert.ok(descendants(button).some(node => (node.type === 2 && node.content.trim()) || node.type === 5), `${file}: acción sin texto visible`);
            }
        }
    }
});

test("el tooltip Acciones se oculta cuando se abre el menú de la fila", () => {
    const {descriptor} = parse(read("resources/js/System/Components/Generics/ActionsButton.vue"));
    assert.match(descriptor.template.content, /<div[^>]+title="Acciones"[^>]+data-bs-toggle="tooltip">\s*<button[^>]+:data-bs-toggle="dropdown \? 'dropdown' : null"/);

    const listeners = new Map();
    const trigger = {
        addEventListener: (name, listener) => listeners.set(name, listener),
        removeEventListener: name => listeners.delete(name)
    };
    let opened = false;
    let hidden = 0;
    let disposed = false;
    const button = {getAttribute: () => String(opened)};
    const tooltip = {hide: () => hidden++, dispose: () => { disposed = true; }};
    const window = {bootstrap: {Tooltip: {getInstance: element => element === trigger ? tooltip : null}}};
    const script = descriptor.script.content.replace(/^import .*;\s*$/m, "").replace("export default", "return");
    const component = new Function("createTooltip", "window", script)(
        element => assert.equal(element, trigger), window
    );
    const instance = {$refs: {tooltip: trigger, button}, disabled: false};
    for(const [name, method] of Object.entries(component.methods)) instance[name] = method.bind(instance);
    component.mounted.call(instance);

    let prevented = false;
    const showTooltip = () => listeners.get("show.bs.tooltip")({
        target: trigger,
        preventDefault: () => { prevented = true; }
    });
    showTooltip();
    assert.equal(prevented, false);
    listeners.get("show.bs.dropdown")({target: button});
    assert.equal(hidden, 1);
    opened = true;
    showTooltip();
    assert.equal(prevented, true);
    component.beforeUnmount.call(instance);
    assert.equal(disposed, true);
    assert.equal(listeners.size, 0);
});

test("control de stock usa el pie por cursor y el paginador numerado conserva su conteo", () => {

 const page=read("resources/js/System/Pages/Warehouses/inventory/InventoryListing.vue"),paginator=read("resources/js/System/Components/Paginator.vue"),count=read("resources/js/System/Components/Generics/ListResultCount.vue");
 assert.match(page,/<Paginator\b[^>]*\bcursor\b[^>]*:pagination="records"[^>]*:loading="loading"/);
 assert.match(paginator,/<CursorPaginator v-if="cursorMode"[^>]*:pagination="pagination"/);
 assert.match(paginator,/<ListResultCount[^>]*:pagination="pagination"[^>]*:loading="loading"[^>]*:singular="singular"[^>]*:plural="plural"/);
 assert.match(paginator,/<div v-else-if="!loading && pagination.data\?.length" class="fg-pagination"/);
 assert.match(count,/Mostrando/);
 assert.match(count,/formatNumber\(total\)/);
 assert.match(count,/aria-live="polite"/);
 assert.match(count,/total === 1 \? singular : plural/);

});

function component(file, dependencies = {}) {
 const {descriptor}=parse(read(file));
 const script=descriptor.script.content.replace(/^import .*;\s*$/gm,"").replace("export default","return");
 const result=new Function(...Object.keys(dependencies),script)(...Object.values(dependencies));
 result.render=new Function("Vue",compile(descriptor.template.content,{mode:"function",prefixIdentifiers:true}).code)(Vue);
 return result;
}

test("los pies se ocultan al cargar o quedar vacíos y conservan recuperación del cursor", async () => {
    const ListResultCount = component("resources/js/System/Components/Generics/ListResultCount.vue", {normalizeNumber, separatorNumber});
    const Paginator = component("resources/js/System/Components/Paginator.vue", {ListResultCount, CursorPaginator: {}});
    const links = [{url: null, label: "Anterior"}, {url: "/items?page=1", label: "1", active: true}, {url: null, label: "Siguiente"}];
    for(const [total, loading, pageLinks] of [[0, false, []], [1, false, links], [75, false, links], [75, true, links]]) {
        const html = await renderToString(Vue.createSSRApp(Paginator, {
            pagination: {total, data: total ? [{id: 1}] : []}, loading, links: pageLinks
        }));
        if(loading || total === 0) {
            assert.doesNotMatch(html, /fg-pagination|Mostrando|<button/);
            continue;
        }
        assert.ok(html.includes("de "+total+" "));
        assert.match(html, total === 1 ? /registro/ : /registros/);
        assert.doesNotMatch(html, /aria-hidden="true"|visibility:\s*hidden/);
    }
    const countWhileLoading = await renderToString(Vue.createSSRApp(ListResultCount, {pagination: {total: 75}, loading: true}));
    assert.doesNotMatch(countWhileLoading, /Mostrando|75/);

    const FgButton = {
        props: ["disabled", "tone"],
        setup(props, {attrs, slots}) {
            return () => Vue.h("button", {...attrs, disabled: props.disabled}, slots.default?.());
        }
    };
    const CursorPaginator = component("resources/js/System/Components/CursorPaginator.vue", {FgButton, separatorNumber});
    for(const state of [
        {data: [{id: 1}, {id: 2}], next: "/next", prev: null, hasCursor: false},
        {data: [{id: 3}], next: null, prev: "/prev", hasCursor: true},
        {data: [], next: null, prev: null, hasCursor: true},
        {data: [], next: "/next", prev: "/prev", hasCursor: true, failed: true},
        {data: [{id: 1}], next: "/next", prev: null, hasCursor: true, loading: true}
    ]) {
        const html = await renderToString(Vue.createSSRApp(CursorPaginator, {
            pagination: {data: state.data, next_page_url: state.next, prev_page_url: state.prev, total: 999},
            hasCursor: state.hasCursor, failed: state.failed, loading: state.loading
        }));
        if(state.loading) {
            assert.doesNotMatch(html, /fg-pagination|Mostrando|<button/);
            continue;
        }
        assert.doesNotMatch(html, /999|Primera|Última|aria-current="page"/);
        assert.equal(/Volver al inicio/.test(html), state.hasCursor && (Boolean(state.failed) || state.data.length === 0));
        if(state.data.length === 0 || state.failed) {
            assert.doesNotMatch(html, /Mostrando 0|Anterior|Siguiente/);
            continue;
        }
        const previous = html.match(/<button\b([^>]*)>\s*Anterior\s*<\/button>/)?.[1];
        const next = html.match(/<button\b([^>]*)>\s*Siguiente\s*<\/button>/)?.[1];
        assert.ok(previous !== undefined && next !== undefined, "ofrece navegación anterior y siguiente");
        assert.equal(/disabled/.test(previous), Boolean(state.failed || !state.prev));
        assert.equal(/disabled/.test(next), Boolean(state.failed || !state.next));
        if(state.failed) assert.match(html, /No se pudo consultar esta página/);
        else assert.match(html, new RegExp(`Mostrando ${state.data.length} registros? en esta página`));
    }
});

test("los listados conservan su contrato de paginación fuera de la superficie de tabla", () => {
    function files(directory) {
        return readdirSync(new URL(`../../${directory}/`, import.meta.url), {withFileTypes: true}).flatMap(entry => {
            const file = `${directory}/${entry.name}`;
            return entry.isDirectory() ? files(file) : [file];
        });
    }
    let usages = 0;
    for(const file of files("resources/js/System").filter(file => file.endsWith(".vue"))) {
        const {descriptor} = parse(read(file));
        if(!descriptor.template) continue;
        function walk(node, parents = []) {
            if(["Paginator", "CursorPaginator"].includes(node.tag)) {
                usages++;
                for(const name of ["pagination", "loading"]) {
                    assert.ok(node.props.some(p => p.name === "bind" && p.arg?.content === name), `${file}: falta ${name}`);
                }
                for(const parent of [...parents, node]) {
                    assert.ok(!parent.props?.some(p => p.name === "class" && /table-responsive|fg-record-list__surface|\bmt-[1-5]\b|d-none/.test(p.value?.content)), `${file}: pie dentro de superficie de tabla, scroll o espaciado adicional`);
                }
            }
            const isListHeading = node.props?.some(p => p.name === "class" && /\bfg-list-heading\b/.test(p.value?.content));
            const isFooterSlot = node.tag === "slot" && node.props?.some(p => p.name === "name" && p.value?.content === "footer");
            if(isListHeading || isFooterSlot) {
                for(const parent of parents) {
                    assert.ok(!parent.props?.some(p => p.name === "class" && /fg-record-list__surface|table-responsive|fg-table-scroll/.test(p.value?.content)), `${file}: cabecera o pie dentro de la superficie o scroll de tabla`);
                }
            }
            for(const child of node.children || []) walk(child, node.type === 1 ? [...parents, node] : parents);
        }
        walk(parseTemplate(descriptor.template.content));
    }
    assert.ok(usages > 0);
});

test("el contador usa registro en singular y registros en plural", async () => {
    const count = component("resources/js/System/Components/Generics/ListResultCount.vue", {normalizeNumber, separatorNumber});

    assert.equal(count.props.singular.default, "registro");
    assert.equal(count.props.plural.default, "registros");
    assert.equal(count.computed.total.call({pagination: {total: 1}}), 1);
    assert.equal(count.computed.total.call({pagination: {total: 50}}), 50);
    assert.equal(count.computed.total.call({pagination: {total: 0}}), 0);
});

test("Guest y el listado central de Platform ocultan su navegación mientras consultan", async () => {
    const GuestPaginator = component("resources/js/Guest/Components/Paginator.vue");
    const hidden = await renderToString(Vue.createSSRApp(GuestPaginator, {loading: true, links: [{url: "/next", label: "2"}]}));
    assert.doesNotMatch(hidden, /<nav|pagination|2<\/a>/);
    const visible = await renderToString(Vue.createSSRApp(GuestPaginator, {loading: false, links: [{url: "/next", label: "2"}]}));
    assert.match(visible, /<nav/);

    const platform = parse(read("resources/js/Platform/pages/TenantIndex.vue")).descriptor;
    let footerCondition;
    function walk(node, ancestorCondition) {
        const condition = node.props?.find(prop => prop.name === "if")?.exp.content ?? ancestorCondition;
        if(node.props?.some(prop => prop.name === "class" && prop.value?.content === "platform-pagination")) footerCondition = condition;
        for(const child of node.children || []) walk(child, condition);
    }
    walk(parseTemplate(platform.template.content));
    assert.match(footerCondition, /!loading/);
});
