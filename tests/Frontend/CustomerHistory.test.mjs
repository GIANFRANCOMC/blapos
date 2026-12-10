import assert from "node:assert/strict";
import {readFileSync, existsSync} from "node:fs";
import test from "node:test";
import {parse as parseJs} from "@babel/parser";
import {parse, compileScript, compileTemplate} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {legibleFormatDate} from "../../resources/js/System/Helpers/DateUtils.js";
import {separatorNumber, formatCurrencyAmount} from "../../resources/js/Shared/Numbers.js";
import {getStatusLabel, getStatusLabelClasses, STATUS_BADGE_CUSTOM_SUBSCRIPTION, STATUS_BADGE_CUSTOM_ATTENDANCE_TIMELINE} from "../../resources/js/System/Helpers/ModuleConstants.js";
import {CUSTOMER_HISTORY_PERIODS, defaultCustomerHistoryFilters, customerHistoryIdentity, customerHistoryFilters, customerHistoryFilterErrors, customerHistoryError, fetchCustomerHistory, fetchCustomerHistorySummary} from "../../resources/js/System/Pages/Customers/customers/customerHistory.js";
import {canOpenCustomerWorkspace} from "../../resources/js/System/Pages/Customers/customers/customerWorkspace.js";

const root = "resources/js/System/Pages/Customers/customers/";
const read = file => readFileSync(new URL("../../" + file, import.meta.url), "utf8");

test("la insignia presenta las etiquetas en español incluso si solo recibe el código", async () => {
    const Badge = renderedComponent("resources/js/System/Components/Generics/StatusBadge.vue");
    const examples = [
        [{status: "active"}, "Activo"],
        [{status: "pending", formattedStatus: "pending"}, "Pendiente"],
        [{status: "inactive", formattedStatus: "Vencida"}, "Vencida"],
        [{status: "unknown_state", formattedStatus: "UNKNOWN_STATE"}, "Estado desconocido"],
        [{status: "constructor"}, "Estado desconocido"],
        [{}, "Sin estado"]
    ];
    for(const [props, expected] of examples) {
        const html = await renderToString(Vue.createSSRApp(Badge, props));
        assert.match(html, new RegExp(`>${expected}</span>`));
    }
});
const panelSource = read(root + "CustomerHistoryPanel.vue");

function renderedComponent(file, dependencies = {}) {
    const {descriptor, errors} = parse(read(file), {filename: file}); assert.deepEqual(errors, []);
    let script = descriptor.scriptSetup ? compileScript(descriptor, {id: file, inlineTemplate: true}).content : descriptor.script.content;
    const imports = parseJs(script, {sourceType: "module"}).program.body.filter(node => node.type === "ImportDeclaration");
    const scope = {legibleFormatDate, separatorNumber, formatCurrencyAmount, getStatusLabel, getStatusLabelClasses, STATUS_BADGE_CUSTOM_SUBSCRIPTION, STATUS_BADGE_CUSTOM_ATTENDANCE_TIMELINE, ...dependencies};
    for(const declaration of imports) for(const binding of declaration.specifiers) {
        if(binding.local.name in scope) continue;
        if(declaration.source.value === "vue") scope[binding.local.name] = Vue[binding.imported.name];
        else throw new Error(`Missing real dependency ${binding.local.name} from ${file}`);
    }
    for(const declaration of imports.reverse()) script = script.slice(0, declaration.start) + script.slice(declaration.end);
    const component = new Function(...Object.keys(scope), script.replace("export default", "return"))(...Object.values(scope));
    if(!descriptor.scriptSetup) component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return component;
}

function historyTableRenderer() {
    const generic = "resources/js/System/Components/Generics/";
    const figma = "resources/js/System/Components/Figma/";
    const FgButton = renderedComponent(figma + "FgButton.vue");
    const FgListLoading = renderedComponent(figma + "FgListLoading.vue", {loadingIcon: "/loading.svg"});
    const FgEmptyIllustration = renderedComponent(figma + "FgEmptyIllustration.vue");
    const FgEmptyState = renderedComponent(figma + "FgEmptyState.vue", {FgEmptyIllustration});
    const RecordListStateRow = renderedComponent(generic + "RecordListStateRow.vue", {FgButton, FgListLoading, FgEmptyState});
    const StatusBadge = renderedComponent(generic + "StatusBadge.vue");
    const ExpandableText = renderedComponent(generic + "ExpandableText.vue");
    const ResponsiveTable = renderedComponent("resources/js/Shared/ResponsiveTable.vue");
    const CustomerHistoryRow = renderedComponent(root + "CustomerHistoryRow.vue", {StatusBadge, ExpandableText});
    const Table = renderedComponent(root + "CustomerHistoryTable.vue", {ResponsiveTable, RecordListStateRow, FgButton, StatusBadge, ExpandableText, CustomerHistoryRow});
    return props => renderToString(Vue.createSSRApp({render: () => Vue.h(Table, props)}));
}

function option(section, name, dependencies = {}, source = panelSource) {
    const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
    const options = parseJs(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const property = options.properties.find(node => node.key?.name === section).value.properties.find(node => node.key?.name === name);
    const node = property?.value || property;
    assert.ok(node, `${section}.${name}`);
    const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
    return new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${params}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}
function deferred() {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};}
const historyData = (id = 7, records = []) => ({customer: {id, name: "Ágata 李", document_number: "00000111"}, type: "all", range: {period_type: "last_3_months", from: "2026-09-02 00:00:00", to: "2026-12-02 23:59:59"}, page: {...emptyCursorPagination(), data: records, per_page: 10}});

function panelHarness({page = async () => historyData(), summary = async () => ({attendances: 1})} = {}) {
    const vm = {active: true, customerId: 7, customer: {id: 7, name: "Ágata 李"}, baseRoute: "/customers", idPrefix: "history-test", pageRequest: createLatestRequest(), summaryRequest: createLatestRequest(), draft: defaultCustomerHistoryFilters(), applied: defaultCustomerHistoryFilters(), page: emptyCursorPagination(), summary: null, summaryVisible: false, summaryLoading: false, filterErrors: {}, $nextTick: callback => callback()};
    const dependencies = {fetchCustomerHistory: page, fetchCustomerHistorySummary: summary, emptyCursorPagination, customerHistoryError, customerHistoryIdentity, customerHistoryFilters, customerHistoryFilterErrors, defaultCustomerHistoryFilters, document: {getElementById: () => null}};
    for(const name of ["initialize", "cancelRequests", "applyFilters", "clearFilters", "refreshHistory", "loadPage", "resetSummary", "toggleSummary", "loadSummary", "handleAccessError"]) vm[name] = option("methods", name, dependencies).bind(vm);
    return vm;
}

test("el historial comparte modal FG, filtros, tabla responsive y estados accesibles", () => {
    for(const file of ["main.vue", "CustomerHistoryModal.vue", "CustomerHistoryPanel.vue", "CustomerHistoryTable.vue", "CustomerDirectoryTable.vue"]) {
        const source = read(root + file);
        const parsed = parse(source, {filename: file});
        assert.deepEqual(parsed.errors, [], file);
        const script = compileScript(parsed.descriptor, {id: file});
        assert.deepEqual(compileTemplate({source: parsed.descriptor.template.content, filename: file, id: file, compilerOptions: {bindingMetadata: script.bindings}}).errors, [], file);
    }
    assert.match(read(root + "CustomerHistoryModal.vue"), /<FormModal/);
    assert.match(panelSource, /Ver resumen del periodo/);
    assert.match(panelSource, /v-if="showPagination" #footer/);
    assert.match(read(root + "CustomerHistoryTable.vue"), /<ResponsiveTable/);
    assert.doesNotMatch(panelSource, /<Breadcrumb|\.reduce\(|parseFloat\(|Mostrando 0|Hay cambios en los filtros/);
    assert.match(panelSource, /aria-live="polite"/);
    const css = read("resources/css/System/fg/modules/customer-history.css");
    assert.match(css, /\.fg-customer-history \.fg-button[^}]*flex: 0 0 auto/);
    assert.match(css, /max-width: 419\.98px/);
});

test("Ver ficha conserva el permiso propio de historial sin abrir datos privados", () => {
    const main = read(root + "main.vue");
    const table = read(root + "CustomerDirectoryTable.vue");
    assert.match(main, /<CustomerDetailModal v-if="customerActions\.view \|\| customerActions\.history \|\| customerActions\.notifications"/);
    assert.match(table, /<td v-if="actions\.view" role="cell">[\s\S]*?Contacto/);
    assert.match(table, /v-if="canViewWorkspace"/);
    assert.match(table, /computed\(\(\) => canOpenCustomerWorkspace\(props\.actions\)\)/);
    let opens = 0;
    const open = option("methods", "openCustomerProfile", {canOpenCustomerWorkspace}, main);
    open.call({customerActions: {history: false}, $refs: {customerDetailModal: {open: () => opens++}}}, {id: 7});
    open.call({customerActions: {view: false, history: true}, $refs: {customerDetailModal: {open: (record, tab) => {assert.equal(record.id, 7); assert.equal(tab, "profile"); opens++;}}}}, {id: 7});
    open.call({customerActions: {subscriptions: true, complaints: true}, $refs: {customerDetailModal: {open: () => opens++}}}, {id: 7});
    assert.equal(opens, 1);
    const options = option("computed", "filterByOptions", {}, main).call({customerActions: {view: false}, MODULE: {filterOptions: [{code: "all", label: "Todos"}, {code: "name"}, {code: "document_number"}, {code: "email"}, {code: "phone_number"}]}});
    assert.deepEqual(options.map(item => item.code), ["all", "name", "document_number"]);
    assert.equal(options[0].label, "Documento o nombre");
    assert.deepEqual(customerHistoryIdentity({id: 7, name: "Ana", medical_notes: "private", email: "private"}), {id: 7, name: "Ana", document_number: "", identity_document_type: null});
});

test("el panel conserva todos los periodos y valida calendario/rango antes de consultar", () => {
    assert.deepEqual(CUSTOMER_HISTORY_PERIODS.map(period => period.code), ["last_1_days", "last_7_days", "last_14_days", "last_21_days", "last_30_days", "last_1_months", "last_3_months", "last_6_months", "last_9_months", "last_12_months", "this_year", "custom"]);
    assert.deepEqual(customerHistoryFilters({period_type: "last_7_days", start_date: "2020-01-01", end_date: "2020-01-02", cursor: "stale"}), {type: "all", period_type: "last_7_days"});
    assert.ok(customerHistoryFilterErrors({period_type: "custom", start_date: "2026-02-30", end_date: "2026-03-01"}).start_date);
    assert.ok(customerHistoryFilterErrors({period_type: "custom", start_date: "2026-03-02", end_date: "2026-03-01"}).end_date);
    assert.deepEqual(customerHistoryFilterErrors({period_type: "custom", start_date: "2024-02-29", end_date: "2024-02-29"}), {});
    let requests = 0;
    const vm = panelHarness({page: async () => {requests++; return historyData();}});
    vm.draft = {period_type: "custom", start_date: "", end_date: ""};
    vm.applyFilters();
    assert.equal(requests, 0);
});

test("Ventas conserva doce meses al abrir, cambiar cliente y limpiar; Clientes conserva tres", async () => {
    const calls = [];
    const vm = panelHarness({page: async options => {calls.push(options); return historyData(options.id);}});
    vm.initialPeriod = "last_12_months";
    await vm.initialize();
    assert.equal(calls.at(-1).filters.period_type, "last_12_months");
    vm.draft.period_type = "last_7_days";
    await vm.clearFilters();
    assert.equal(vm.draft.period_type, "last_12_months");
    vm.customerId = 8;
    await vm.initialize();
    assert.equal(calls.at(-1).filters.period_type, "last_12_months");
    assert.equal(defaultCustomerHistoryFilters().period_type, "last_3_months");
    assert.equal(defaultCustomerHistoryFilters("custom").period_type, "last_3_months");
    assert.deepEqual(customerHistoryFilters(null), {type: "all", period_type: "last_3_months"});
    assert.match(read(root + "CustomerHistoryModal.vue"), /:initial-period="initialPeriod"/);
});

test("el cursor sólo aporta su token y nunca modifica cliente, filtros o tamaño", async () => {
    let request;
    const transport = {get: async (route, options) => {request = {route, ...options}; return {data: {bool: true, data: historyData()}};}};
    await fetchCustomerHistory({baseRoute: "http://alpha.localhost:57752/customers", id: 7, filters: {type: "sales", period_type: "custom", start_date: "2026-01-01", end_date: "2026-02-01"}, link: "https://other.test/customers/8/history?cursor=signed&per_page=999&type=attendances&page=100"}, undefined, transport);
    assert.equal(request.route, "http://alpha.localhost:57752/customers/7/history");
    assert.deepEqual(request.params, {type: "sales", period_type: "custom", start_date: "2026-01-01", end_date: "2026-02-01", per_page: 10, cursor: "signed"});
    assert.equal(request.headers.Accept, "application/json");
});

test("el contrato rechaza HTML de sesión, otra identidad y respuestas sin límite", async () => {
    const run = data => fetchCustomerHistory({baseRoute: "/customers", id: 7, filters: {}}, undefined, {get: async () => ({data})});
    await assert.rejects(run("<!DOCTYPE html><html>login</html>"), error => error.code === "SESSION_EXPIRED");
    await assert.rejects(run({bool: true, data: historyData(8)}), /La respuesta del historial del cliente no es válida/);
    await assert.rejects(run({bool: true, data: historyData(7, Array.from({length: 11}, (_, id) => ({id, type: "sales"})))}), /La página del historial del cliente no es válida/);
    await assert.rejects(run({bool: true, data: historyData(7, [{id: 1, type: "private"}])}), /La página del historial del cliente no es válida/);
});

test("los totales se solicitan de forma independiente, sin cursor ni cálculo de la página", async () => {
    let request;
    const summary = {active_sales_amounts: [{code: "PEN", sign: "S/", total: "999999999999.999"}], attendance_hours: "1.234"};
    const result = await fetchCustomerHistorySummary({baseRoute: "/customers", id: 7, filters: {type: "all", period_type: "this_year", cursor: "stale", per_page: 999}}, undefined, {get: async (route, options) => {request = {route, ...options}; return {data: {bool: true, data: {customer: {id: 7}, summary}}};}});
    assert.equal(request.route, "/customers/7/history-summary");
    assert.deepEqual(request.params, {type: "all", period_type: "this_year"});
    assert.equal(result.active_sales_amounts[0].total, "999999999999.999");
    let summaries = 0;
    const vm = panelHarness({summary: async () => {summaries++; return summary;}});
    await vm.initialize();
    assert.equal(summaries, 0);
    await vm.toggleSummary();
    assert.equal(summaries, 1);
    await vm.loadPage("/customers/7/history?cursor=next");
    assert.equal(summaries, 1, "paginar no recalcula todos los agregados");
    vm.draft.type = "attendances";
    await vm.applyFilters();
    assert.equal(vm.summary, null);
    assert.equal(vm.summaryVisible, false);
});

test("buscar captura filtros aplicados y paginar no aplica cambios pendientes", async () => {
    const calls = [];
    const pending = deferred();
    const result = {...historyData(), range: {period_type: "custom", from: "2026-01-01 00:00:00", to: "2026-02-01 23:59:59"}};
    const vm = panelHarness({page: options => {calls.push(options); return calls.length === 1 ? pending.promise : Promise.resolve(result);}});
    vm.range = historyData().range;
    vm.draft = {type: "sales", period_type: "custom", start_date: "2026-01-01", end_date: "2026-02-01"};
    const search = vm.applyFilters();
    assert.equal(vm.range, null, "no presenta el periodo anterior mientras consulta filtros nuevos");
    pending.resolve(result);
    await search;
    assert.deepEqual(vm.range, result.range, "el rango confirmado pertenece a la respuesta aplicada");
    vm.draft.type = "attendances";
    await vm.loadPage("/customers/7/history?cursor=next");
    assert.equal(calls[1].filters.type, "sales");
    assert.equal(calls[1].filters.start_date, "2026-01-01");
});

test("el directorio conserva la instancia del cursor durante la carga y retira un resultado vacío", async () => {
    const main = read(root + "main.vue");
    const pending = deferred();
    const vm = {entityList: {records: {...emptyCursorPagination(), data: [{id: 1}]}, extras: {route: "/customers/list", loading: false}, filters: {}},
        listRequest: createLatestRequest(), sortDirection: "asc", hadCustomerPagination: false};
    const list = option("methods", "listEntity", {emptyCursorPagination, fetchCustomerPage: () => pending.promise, MODULE: {config: {perPage: 10}}, customerQueryError: () => ""}, main);
    const visible = option("computed", "showCustomerPagination", {}, main);
    const loading = list.call(vm, "/customers/list?cursor=next");
    assert.equal(vm.entityList.extras.loading, true);
    assert.equal(visible.call(vm), true, "el cursor conserva su acción pendiente mientras las filas se sustituyen por el loader");
    pending.resolve(emptyCursorPagination());
    await loading;
    assert.equal(visible.call(vm), false, "un vacío confirmado no muestra conteo ni navegación");
});

test("cambiar cliente o cerrar descarta resultados tardíos y conserva el loader nuevo", async () => {
    const first = deferred(), second = deferred();
    let count = 0;
    const vm = panelHarness({page: () => (++count === 1 ? first.promise : second.promise)});
    const a = vm.loadPage();
    vm.customerId = 8;
    const b = vm.loadPage();
    first.resolve(historyData(7, [{id: 1, type: "sales"}]));
    await a;
    assert.equal(vm.loading, true);
    assert.deepEqual(vm.page.data, []);
    second.resolve(historyData(8, [{id: 2, type: "sales"}]));
    await b;
    assert.equal(vm.identity.id, 8);
    assert.equal(vm.loading, false);
    const late = deferred();
    const closed = panelHarness({page: () => late.promise});
    const pending = closed.loadPage();
    closed.cancelRequests();
    late.resolve(historyData(7, [{id: 3, type: "sales"}]));
    await pending;
    assert.deepEqual(closed.page.data, []);
});

test("un resumen viejo no aparece tras cambiar de filtros ni después de revocar acceso", async () => {
    const request = deferred();
    const vm = panelHarness({summary: () => request.promise});
    vm.summaryVisible = true;
    const pending = vm.loadSummary();
    await vm.clearFilters();
    request.resolve({sales_count: 1000000});
    await pending;
    assert.equal(vm.summary, null);
    vm.summaryVisible = true;
    vm.summary = {sales_count: 9};
    assert.equal(vm.handleAccessError({response: {status: 403}}), true);
    assert.equal(vm.summaryVisible, false);
    assert.equal(vm.summary, null);
    assert.deepEqual(vm.page.data, []);
    assert.match(vm.error, /Tu perfil/);
});

test("revocar el acceso desde el resumen cancela una página pendiente y conserva el estado terminal", async () => {
    const request = deferred();
    const vm = panelHarness({page: () => request.promise, summary: async () => {throw {response: {status: 403}};}});
    const pendingPage = vm.loadPage("/customers/7/history?cursor=next");
    vm.summaryVisible = true;
    await vm.loadSummary();
    assert.equal(vm.loading, false);
    assert.equal(vm.summaryLoading, false);
    assert.equal(vm.errorStatus, 403);
    assert.match(vm.error, /Tu perfil/);
    request.resolve(historyData(7, [{id: 9, type: "sales"}]));
    await pendingPage;
    assert.deepEqual(vm.page.data, []);
    assert.equal(vm.summary, null);
    assert.equal(vm.errorStatus, 403);
    assert.match(vm.error, /Tu perfil/);
});

test("errores usan mensajes claros y no muestran SQL ni un vacío falso", async () => {
    for(const status of [401, 403, 404, 419, 422, 500]) assert.doesNotMatch(customerHistoryError({response: {status, data: {message: "SQL password"}}}), /SQL|password/);
    const vm = panelHarness({page: async () => {throw {response: {status: 500}};}});
    await vm.loadPage();
    assert.match(vm.error, /No pudimos/);
    assert.equal(vm.loading, false);
    assert.deepEqual(vm.page.data, []);
});

test("se retiran los puntos de montaje y componentes del apartado independiente", () => {
    for(const file of ["resources/js/System/Pages/Customers/tracking_customers/main.vue", "resources/js/System/Pages/Customers/tracking_customers/main.js", "resources/views/system/general/Customers/tracking_customers/main.blade.php", "resources/js/System/Components/TrackingCustomers/Timeline.vue"]) assert.equal(existsSync(new URL("../../" + file, import.meta.url)), false, file);
    assert.doesNotMatch(read("resources/css/System/fg/modules/customer-operations.css"), /fg-customer-tracking-/);
});

test("las filas compactas conservan cada dato de venta, membresía y asistencia con detalles cerrados y texto seguro", async () => {
    const render = historyTableRenderer();
    const base = {id: 1, created_at: "2026-12-01 09:34:00", branch: {name: "Sucursal Ágata 李", address: "Av. Principal 456"}};
    const records = [
        {...base, type: "sales", status: "canceled", formatted_status: "Anulada", serie_sequential: "B001-00000123", issue_date: "2026-11-30", document_type: {name: "Boleta electrónica"}, total: "123456789012.123", currency: {code: "PEN", sign: "S/"}},
        {...base, type: "subscriptions", status: "active", formatted_status: "Activa", start_date: "2026-11-20 07:05:00", end_date: "2026-12-20 23:59:00", formatted_duration: "30 días", remaining_time_label: "Quedan 17 días"},
        {...base, type: "attendances", status: "finalized", formatted_status: "Finalizada", start_date: "2026-12-01 07:15:00", end_date: "2026-12-01 08:30:00", worked_hours: "1.250"},
        {...base, id: 2, type: "attendances", status: "active", formatted_status: "Activa", start_date: "2026-12-01 10:45:00", end_date: null, worked_hours: null},
        {...base, id: 2, type: "sales", status: "active", formatted_status: "Activa", serie_sequential: "F001-00000001", issue_date: "2026-12-01", document_type: null, total: "0.000", currency: {code: "USD", sign: ""}},
    ];
    const snapshot = structuredClone(records);
    const inventory = ["Venta", "Membresía", "Asistencia", base.branch.name, base.branch.address,
        "B001-00000123", "Boleta electrónica", "Anulada", "Finalizada", "Activa", "30 días", "Quedan 17 días", "Pendiente", "En curso",
        formatCurrencyAmount(records[0].total, records[0].currency), `${separatorNumber(records[2].worked_hours)} h`,
        formatCurrencyAmount(records[4].total, records[4].currency),
        legibleFormatDate({dateString: base.created_at, type: "date"}), legibleFormatDate({dateString: base.created_at, type: "time"}),
        legibleFormatDate({dateString: records[0].issue_date, type: "date"}),
        ...records.slice(1).flatMap(record => [record.start_date, record.end_date].filter(Boolean).map(dateString => legibleFormatDate({dateString})))];
    for(const compact of [true, false]) {
        const html = await render({records, compact});
        for(const value of inventory) assert.ok(html.includes(value), `${compact ? "Compacto" : "Ventas"} conserva ${value}`);
        assert.match(html, /fg-table-scroll/);
        const disclosures = html.match(/<details\b[^>]*>/g) || [];
        if(compact) {
            assert.equal(disclosures.length, records.length);
            assert.ok(disclosures.every(tag => !/\sopen(?:\s|=|>)/.test(tag)), "ningún detalle llega abierto por defecto");
            assert.equal((html.match(/<summary\b/g) || []).length, records.length);
        }else assert.equal(disclosures.length, 0, "Ventas mantiene la fila previa sin disclosures nuevos");
    }
    assert.deepEqual(records, snapshot, "la presentación no transforma los datos originales");
    const unsafe = await render({compact: true, records: [{...records[0], branch: {name: "<script>bad()</script>", address: '<img src=x onerror="bad()">'}, document_type: {name: "<b>Documento</b>"}}]});
    assert.match(unsafe, /&lt;script&gt;/); assert.match(unsafe, /&lt;img/); assert.match(unsafe, /&lt;b&gt;/);
    assert.doesNotMatch(unsafe, /<script>|<img src=x|<b>Documento/);
});

test("el modo compacto reutiliza los estados de carga, vacío, error y recuperación de cursor", async () => {
    const render = historyTableRenderer();
    for(const compact of [true, false]) {
        const empty = await render({compact, records: []});
        assert.match(empty, /No hay actividad en este periodo/); assert.doesNotMatch(empty, /Limpiar filtros/);
        assert.doesNotMatch(empty, /<details\b|fg-empty__actions|Mostrando 0|Anterior|Siguiente/);
        const loading = await render({compact, records: [], loading: true});
        assert.match(loading, /Cargando historial…/); assert.match(loading, /role="status"/);
        const failed = await render({compact, records: [], failed: true, error: "No se pudo consultar", hasCursor: true});
        assert.match(failed, /No se pudo consultar/); assert.match(failed, /Volver al inicio/);
        assert.doesNotMatch(failed, /No hay actividad en este periodo/);
        const cursor = await render({compact, records: [], hasCursor: true});
        assert.match(cursor, /Volver al inicio/); assert.doesNotMatch(cursor, /Limpiar filtros/);
    }
});
