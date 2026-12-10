import assert from "node:assert/strict";
import {cashFormValidation} from "./support/cashFormValidation.mjs";
import test, {beforeEach, afterEach} from "node:test";
import {readFileSync, existsSync} from "node:fs";
import {parse, compileScript} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import {parse as parseJs} from "@babel/parser";
import * as Vue from "vue";
import VueSelect from "vue-select";
import {renderToString} from "vue/server-renderer";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {separatorNumber, compareNumbers} from "../../resources/js/Shared/Numbers.js";
import {formatValidationDetail} from "../../resources/js/Shared/ValidationFeedback.js";
import {positionSelectDropdown} from "../../resources/js/System/Helpers/SelectOverlay.js";
import {emptyCashHistoryFilters, cashHistoryFilters, cashHistoryFilterErrors, fetchCashHistoryOptions, fetchCashHistory, cashHistoryError} from "../../resources/js/System/Pages/Finance/cash_registers/cashRegisterHistory.js";
import {cashRegisterTabs} from "../../resources/js/System/Pages/Finance/cash_registers/cashRegisterWorkspace.js";
import {getStatusLabel} from "../../resources/js/System/Helpers/ModuleConstants.js";
import * as localizedDate from "../../resources/js/Shared/LocalizedDate.js";
import {getAppLocale} from "../../resources/js/Shared/Locale.js";

const folder = "resources/js/System/Pages/Finance/cash_registers/";
const root = "resources/js/System/Components/";
const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const record = {id: 10, cash_register_id: 7, opened_at: "2026-12-03T09:00:00-05:00", closed_at: "2026-12-03T18:00:00-05:00", opened_by: {name: "Ágata 李"}, closed_by: {name: "María"}, expected_amount: "125.50", counted_amount: "125.00", difference_amount: "-0.50", status: "closed"};
const page = rows => ({...emptyCursorPagination(), data: rows, per_page: 10, next_page_url: "/cash-registers/7/sessions?cursor=NEXT&per_page=10", prev_page_url: "/cash-registers/7/sessions?cursor=PREV&per_page=10"});
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};
const flush = async () => {for(let i = 0; i < 8; i++) {await Promise.resolve(); await Vue.nextTick();}};
let previousDocument;
beforeEach(() => {previousDocument = globalThis.document; globalThis.document = {activeElement: null, getElementById: () => null, querySelector: () => null};});
afterEach(() => {globalThis.document = previousDocument;});

function component(path, dependencies = {}) {
    const {descriptor, errors} = parse(read(path), {filename: path}); assert.deepEqual(errors, []);
    let script = descriptor.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}).content : descriptor.script.content;
    const scope = {...cashFormValidation, ...dependencies};
    const imports = parseJs(script, {sourceType: "module"}).program.body.filter(node => node.type === "ImportDeclaration");
    for(const declaration of imports) for(const binding of declaration.specifiers) {
        const name = binding.local.name;
        if(declaration.source.value === "vue") scope[name] = Vue[binding.imported.name];
        else assert.ok(name in scope, `Missing dependency ${name} in ${path}`);
    }
    for(const declaration of imports.reverse()) script = script.slice(0, declaration.start) + script.slice(declaration.end);
    const result = new Function(...Object.keys(scope), script.replace("export default", "return"))(...Object.values(scope));
    if(!descriptor.scriptSetup) result.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return result;
}

function presentation() {
    const FgButton = component(root + "Figma/FgButton.vue");
    const SearchButton = component("resources/js/Shared/SearchButton.vue", {tooltipOptionsFor: () => ({}), window: {}});
    const FgField = component(root + "Figma/FgField.vue", {formatValidationDetail});
    const FgSelect = component(root + "Figma/FgSelect.vue", {VueSelect, positionSelectDropdown});
    const FgEmptyIllustration = component(root + "Figma/FgEmptyIllustration.vue");
    const FgEmptyState = component(root + "Figma/FgEmptyState.vue", {FgEmptyIllustration});
    const FgListLoading = component(root + "Figma/FgListLoading.vue", {loadingIcon: "/loading.svg"});
    const RecordListStateRow = component(root + "Generics/RecordListStateRow.vue", {FgListLoading, FgEmptyState, FgButton});
    const RecordListSection = component(root + "Generics/RecordListSection.vue", {separatorNumber});
    const ResponsiveTable = component("resources/js/Shared/ResponsiveTable.vue");
    const CursorPaginator = component(root + "CursorPaginator.vue", {FgButton, separatorNumber});
    // SearchInput's interaction is covered by SearchInput.test; retain its real field semantics here.
    const SearchInput = {props: ["modelValue", "title"], render() {return Vue.h(FgField, {label: this.title}, {default: () => Vue.h("input", {value: this.modelValue, type: "text"})});}};
    const ListOrderSelect = component(root + "Generics/ListOrderSelect.vue", {FgField, FgSelect});
    const LocalizedDateField = component("resources/js/Shared/LocalizedDateField.vue", {...localizedDate, getAppLocale});
    return {ListOrderSelect, FgField, FgSelect, FgButton, SearchButton, FgListLoading, FgEmptyState, SearchInput, RecordListStateRow, RecordListSection, ResponsiveTable, CursorPaginator, LocalizedDateField};
}

function panel(dependencies = {}) {
    return component(folder + "CashRegisterHistoryPanel.vue", {...presentation(), emptyCursorPagination, createLatestRequest, separatorNumber, compareNumbers,
        emptyCashHistoryFilters, cashHistoryFilters, cashHistoryFilterErrors, fetchCashHistoryOptions: async () => ({paymentMethods: [{id: 1, name: "Efectivo"}], statuses: [{id: "closed", label: "Cerrada"}]}), fetchCashHistory, cashHistoryError, getStatusLabel, ...dependencies});
}

function mountedPanel(fetch = async () => page([record]), fetchOptions = async () => ({paymentMethods: [{id: 1, name: "Efectivo"}], statuses: [{id: "closed", label: "Cerrada"}]})) {
    const calls = [], props = Vue.reactive({registerId: 7, baseRoute: "/cash-registers", active: false});
    const optionCalls = [];
    const Component = {...panel({fetchCashHistoryOptions: (options, signal) => {optionCalls.push({options, signal}); return fetchOptions(options, signal);}, fetchCashHistory: (options, signal) => {calls.push({options: JSON.parse(JSON.stringify(options)), signal}); return fetch(options, signal);}}), render: () => null};
    const renderer = Vue.createRenderer({createComment: text => ({text}), createText: text => ({text}), createElement: tag => ({tag, children: []}), insert(node, parent) {parent.children.push(node); node.parent = parent;}, remove(node) {node.parent.children.splice(node.parent.children.indexOf(node), 1);}, setText() {}, setElementText() {}, parentNode: node => node.parent, nextSibling: () => null, patchProp() {}});
    let vm; const app = renderer.createApp({render: () => Vue.h(Component, {...props, ref: value => {vm = value;}})}); app.mount({children: []});
    return {get vm() {return vm;}, props, calls, optionCalls, close() {app.unmount();}};
}

test("historial: los filtros cargan bajo demanda desde la caja con cancelación y respuesta mínima", async () => {
    let request; const signal = new AbortController().signal;
    const options = {paymentMethods: [{id: 1, name: "Efectivo"}], statuses: [{id: "open", label: "Abierta"}]};
    assert.deepEqual(await fetchCashHistoryOptions({id: 7}, signal, {get: async (route, config) => {request = {route, config}; return {data: {bool: true, data: options}};}}), options);
    assert.equal(request.route, "/cash-registers/7/sessions/init-params"); assert.equal(request.config.signal, signal);
    await assert.rejects(fetchCashHistoryOptions({id: 7}, signal, {get: async () => ({data: {data: {}}})}));
});

test("historial: el cursor nunca puede sustituir caja, ruta, filtros ni tamaño de diez", async () => {
    let request;
    const signal = new AbortController().signal;
    const result = await fetchCashHistory({id: 7, filters: {search: " 李 Ñ ", status: "closed", date_from: "2026-01-01", date_to: "2026-12-03", payment_method_id: 2}, link: "https://other.invalid/cash-registers/99/sessions?cursor=opaque&per_page=100&filter[status]=open"}, signal, {get: async (route, config) => {request = {route, config}; return {data: {bool: true, data: page([record])}};}});
    assert.equal(request.route, "/cash-registers/7/sessions"); assert.equal(request.config.params.per_page, 10); assert.equal(request.config.params.cursor, "opaque");
    assert.deepEqual(request.config.params.filter, {search: "李 Ñ", status: "closed", date_from: "2026-01-01", date_to: "2026-12-03", payment_method_id: 2});
    assert.equal(request.config.signal, signal); assert.equal(request.config.timeout, 20000); assert.equal(result.data[0].id, 10);
});

test("historial: rechaza respuestas ajenas, HTML y cajas no válidas", async () => {
    for(const data of [null, {data: []}, {data: page([{...record, cash_register_id: 99}])}, {bool: false, data: page([record])}]) await assert.rejects(fetchCashHistory({id: 7}, null, {get: async () => ({data})}));
    await assert.rejects(fetchCashHistory({id: 7}, null, {get: async () => ({data: "<!doctype html><html>Login</html>"})}), {code: "SESSION_EXPIRED"});
    for(const id of [null, 0, "../2", "7/sessions"]) await assert.rejects(fetchCashHistory({id}, null, {get: () => {throw new Error("must not request");}}), TypeError);
});

test("historial: inicio inactivo no consulta y activar sólo carga la caja seleccionada", async () => {
    const env = mountedPanel(); assert.equal(env.calls.length, 0); assert.equal(env.optionCalls.length, 0);
    env.props.active = true; await flush(); assert.equal(env.optionCalls.length, 1); assert.equal(env.calls.length, 1); assert.equal(env.calls[0].options.id, 7); assert.equal(env.vm.page.data[0].id, 10); env.close();
});

test("historial: opciones antiguas de otra caja se abortan y nunca disparan su listado", async () => {
    const first = deferred(), second = deferred(), queue = [first, second];
    const env = mountedPanel(async ({id}) => page([{...record, cash_register_id: id}]), () => queue.shift().promise);
    env.props.active = true; await flush(); assert.equal(env.vm.optionsLoading, true); assert.equal(env.calls.length, 0);
    env.props.registerId = 8; await flush(); assert.equal(env.optionCalls[0].signal.aborted, true);
    first.resolve({paymentMethods: [{id: 99, name: "Ajeno"}], statuses: []}); await flush(); assert.equal(env.calls.length, 0); assert.deepEqual(env.vm.paymentMethods, []);
    second.resolve({paymentMethods: [{id: 2, name: "Propio"}], statuses: []}); await flush(); assert.equal(env.calls.length, 1); assert.equal(env.calls[0].options.id, 8); assert.equal(env.vm.paymentMethods[0].name, "Propio"); env.close();
});

test("historial: fallo de opciones no consulta turnos y reintento conserva el scope", async () => {
    let fail = true; const env = mountedPanel(undefined, async () => {if(fail) throw {response: {status: 403}}; return {paymentMethods: [], statuses: []};});
    env.props.active = true; await flush(); assert.equal(env.calls.length, 0); assert.equal(env.vm.optionsReady, false); assert.match(env.vm.error, /No tienes permiso/);
    fail = false; await env.vm.initialize(); assert.equal(env.calls.length, 1); assert.equal(env.calls[0].options.id, 7); env.close();
});

test("historial: búsqueda aplica borrador y cursor anterior/siguiente conserva los filtros aplicados", async () => {
    const env = mountedPanel(); env.props.active = true; await flush();
    env.vm.draft.search = "María"; env.vm.draft.status = "closed"; assert.equal(env.calls.length, 1);
    await env.vm.applyFilters(); env.vm.draft.search = "borrador sin aplicar";
    await env.vm.loadPage("/cash-registers/7/sessions?cursor=NEXT"); await env.vm.loadPage("/cash-registers/7/sessions?cursor=PREV");
    assert.deepEqual(env.calls.slice(1).map(call => [call.options.filters.search, call.options.filters.status]), [["María", "closed"], ["María", "closed"], ["María", "closed"]]);
    await env.vm.clearFilters(); assert.deepEqual(env.calls.at(-1).options.filters, emptyCashHistoryFilters()); assert.equal(env.calls.at(-1).options.link, null); env.close();
});

test("historial: al cambiar caja se aborta la petición y una respuesta anterior no publica datos", async () => {
    const first = deferred(), second = deferred(), queue = [first, second]; const env = mountedPanel(() => queue.shift().promise);
    env.props.active = true; await flush(); env.vm.draft.status = "closed"; env.props.registerId = 8; await flush();
    assert.equal(env.calls[0].signal.aborted, true); assert.deepEqual(env.vm.page.data, []); assert.deepEqual(env.vm.applied, emptyCashHistoryFilters());
    second.resolve(page([{...record, id: 20, cash_register_id: 8}])); await flush(); first.resolve(page([record])); await flush();
    assert.deepEqual(env.vm.page.data.map(row => row.id), [20]); env.close();
});

test("historial: cerrar, revocar o desmontar aborta y descarta respuestas y errores tardíos", async () => {
    for(const unmount of [false, true]) {
        const request = deferred(), env = mountedPanel(() => request.promise); env.props.active = true; await flush(); const vm = env.vm;
        if(unmount) env.close(); else {env.props.active = false; await flush();}
        assert.equal(env.calls[0].signal.aborted, true); assert.deepEqual(vm.page.data, []); assert.equal(vm.loading, false);
        request.reject({response: {status: 403}}); await flush(); assert.equal(vm.error, ""); if(!unmount) env.close();
    }
});

test("historial: una búsqueda limpia filas y mantiene vacío si falla, sin reutilizar cursor", async () => {
    let fail = false; const env = mountedPanel(async () => {if(fail) throw {response: {status: 403}}; return page([record]);}); env.props.active = true; await flush();
    fail = true; const pending = env.vm.loadPage("?cursor=NEXT"); assert.deepEqual(env.vm.page.data, []); assert.equal(env.vm.loading, true); await pending;
    assert.match(env.vm.error, /No tienes permiso/); assert.deepEqual(env.vm.page.data, []); assert.equal(env.vm.loading, false); env.close();
});

test("historial: navegar conserva el paginador mientras carga para restituir su foco y lo oculta al confirmar cero filas", async () => {
    const next = deferred(); let requests = 0;
    const env = mountedPanel(() => ++requests === 1 ? Promise.resolve(page([record])) : next.promise);
    env.props.active = true; await flush();
    assert.equal(env.vm.showPagination, true);
    const pending = env.vm.loadPage("?cursor=NEXT");
    assert.equal(env.vm.loading, true);
    assert.deepEqual(env.vm.page.data, []);
    assert.equal(env.vm.showPagination, true);
    next.resolve(page([])); await pending;
    assert.equal(env.vm.loading, false);
    assert.equal(env.vm.showPagination, false);
    env.close();
});

test("historial: fechas invertidas muestran corrección junto a Hasta sin consultar", async () => {
    const env = mountedPanel(); env.props.active = true; await flush(); env.vm.draft.date_from = "2026-12-03"; env.vm.draft.date_to = "2026-12-01";
    await env.vm.applyFilters(); assert.equal(env.calls.length, 1); assert.ok(env.vm.filterErrors.date_to); env.close();
});

test("historial: mensajes de permiso, tenant, sesión y cursor son comprensibles", () => {
    for(const [status, text] of [[401, /sesión terminó/], [419, /sesión terminó/], [403, /No tienes permiso/], [404, /tus sucursales/], [422, /búsqueda nuevamente/]]) assert.match(cashHistoryError({response: {status}}), text);
    assert.match(cashHistoryError({code: "ECONNABORTED"}), /tardó demasiado/);
});

test("historial: render real conserva tabla responsive, importes, responsables y cursor fuera", async () => {
    const rows = [record, {...record, id: 11, status: "future_state"}];
    const Component = panel(), Preview = {...Component, watch: {}, data() {return {...Component.data.call(this), page: page(rows)};}};
    const warnings = [], app = Vue.createSSRApp(Preview, {registerId: 7, active: false}); app.config.warnHandler = warning => warnings.push(warning);
    const html = await renderToString(app); assert.deepEqual(warnings, []);
    assert.match(html, /fg-table-scroll/); assert.match(html, /<thead/); assert.match(html, /Ágata 李/); assert.match(html, /125\.50/); assert.match(html, /text-danger/); assert.match(html, /Anterior/); assert.match(html, /Siguiente/);
    assert.match(html, />Cerrada<\/span>/); assert.match(html, />Estado desconocido<\/span>/); assert.doesNotMatch(html, /future_state/);
    assert.ok(html.indexOf('fg-record-list__footer') > html.indexOf('</table>')); assert.ok(!html.includes('Caja de trabajo'));
});

test("historial: vacío y error no muestran cursor ni una segunda acción limpiar en la tabla", async () => {
    for(const state of [{error: "", loading: false}, {error: "No tienes permiso para consultar.", loading: false}, {error: "", loading: true}]) {
        const Component = panel(), Preview = {...Component, watch: {}, data() {return {...Component.data.call(this), optionsReady: true, ...state};}};
        const html = await renderToString(Vue.createSSRApp(Preview, {registerId: 7, active: false}));
        assert.equal((html.match(/Limpiar filtros/g) || []).length, 1); assert.doesNotMatch(html, /<thead|Mostrando 0|Anterior|Siguiente/); assert.match(html, state.loading ? /fg-loader/ : /fg-empty/);
    }
});

test("modal: sólo acepta history, proyecta identidad y cancela al cerrar o cambiar contexto", async () => {
    const calls = [], Component = component(folder + "CashRegisterDetailModal.vue", {FormModal: {}, LazySection: {}, SectionNavigation: {}, separatorNumber, cashRegisterTabs, Alerts: {modals: value => calls.push(value)}});
    const vm = {capabilities: {}, canReadBalances: false, modalId: "history", ...Component.data(), $refs: {sections: [{cancelRequests: () => calls.push("cancel")}]}, $nextTick: callback => callback(), $emit: name => calls.push(name)};
    for(const [name, method] of Object.entries(Component.methods)) vm[name] = method.bind(vm);
    Object.defineProperty(vm, 'tabs', {get: () => cashRegisterTabs(vm.capabilities)});
    vm.open({id: 7}); assert.deepEqual(calls, []); vm.capabilities = {history: true};
    vm.open({id: 7, name: "Caja Ágata", branch: {id: 1, name: "Lima"}, current_amount: "9999", open_session: {id: 99}});
    assert.equal(vm.visible, true); assert.equal(vm.selected.current_amount, undefined); assert.equal(vm.selected.open_session, undefined); assert.equal(calls.at(-1).type, "show");
    vm.capabilities = {}; Component.watch.capabilities.handler.call(vm); assert.equal(vm.selected, null); assert.equal(vm.isClosing, true); assert.equal(calls.at(-1).type, "hide");
    vm.closed(); assert.equal(vm.visible, false); assert.equal(vm.selected, null); assert.equal(vm.isClosing, false);
});

test("página independiente eliminada y lazy sin importar Customers ni precargar historial", () => {
    for(const path of ["resources/js/System/Pages/Finance/cash_sessions/main.vue", "resources/js/System/Pages/Finance/cash_sessions/main.js", "resources/views/system/general/Finance/cash_sessions/main.blade.php"]) assert.equal(existsSync(new URL("../../" + path, import.meta.url)), false);
    assert.doesNotMatch(read("vite.config.js"), /cash_sessions\/main.js/);
    assert.match(read(folder + "CashRegisterDetailModal.vue"), /\(\) => import\("\.\/CashRegisterHistoryPanel.vue"\)/);
    for(const file of ["CashRegisterDetailModal.vue", "CashRegisterHistoryPanel.vue", "cashRegisterHistory.js"]) assert.doesNotMatch(read(folder + file), /Customers\//);
});
