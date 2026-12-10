import assert from "node:assert/strict";
import {readFileSync, existsSync} from "node:fs";
import test from "node:test";
import {canOpenCustomerWorkspace} from "../../resources/js/System/Pages/Customers/customers/customerWorkspace.js";
import {parse as parseJs} from "@babel/parser";
import {parse, compileScript, compileTemplate} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {getStatusLabel, getStatusLabelClasses} from "../../resources/js/System/Helpers/ModuleConstants.js";
import {legibleFormatDate} from "../../resources/js/System/Helpers/DateUtils.js";
import {customerHistoryIdentity} from "../../resources/js/System/Pages/Customers/customers/customerHistory.js";
import {defaultCustomerNotificationFilters, customerNotificationFilters, customerNotificationFilterErrors, customerNotificationError, fetchCustomerNotifications, fetchCustomerNotification, retryCustomerNotification} from "../../resources/js/System/Pages/Customers/customers/customerNotifications.js";

const root = "resources/js/System/Pages/Customers/customers/";
const read = file => readFileSync(new URL("../../" + file, import.meta.url), "utf8");
const panelSource = read(root + "CustomerNotificationsPanel.vue");
const customer = {id: 7, name: "Ágata 李", document_number: "00000123"};
const row = {id: 11, to: "cliente@ejemplo.test", subject: "Tu membresía", type: "SubscriptionExpired", formatted_type: "Membresía vencida", status: "failed", formatted_status: "Fallida", attempts: 3, max_attempts: 3, created_at: "2026-12-03 09:10:00", can_retry: true};
const data = (id = 7, rows = [row]) => ({customer: {...customer, id}, filters: defaultCustomerNotificationFilters(), available_statuses: [{code: "all", label: "Todos los estados"}, {code: "failed", label: "Fallidas"}], available_types: [{code: "all", label: "Todas las notificaciones"}], page: {...emptyCursorPagination(), per_page: 10, data: rows}});
const response = value => ({data: {bool: true, data: value}});
const options = extra => ({baseRoute: "/customers", id: 7, origin: "https://tenant.blapos.test", ...extra});
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};

function member(section, name, dependencies = {}, source = panelSource) {
    const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
    const component = parseJs(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const property = component.properties.find(node => node.key?.name === section).value.properties.find(node => node.key?.name === name);
    const node = property?.value || property;
    assert.ok(node, `${section}.${name}`);
    return new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${node.params.map(param => script.slice(param.start, param.end)).join(",")}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}

function harness({list = async () => data(), detail = async () => ({customer, notification: {...row, body_text: "Mensaje"}}), retry = async () => ({id: row.id}), document = {activeElement: null, getElementById: () => null}} = {}) {
    const vm = {active: true, customerId: 7, customer, baseRoute: "/customers", canRetry: true, identity: customer,
        page: emptyCursorPagination(), applied: defaultCustomerNotificationFilters(), draft: defaultCustomerNotificationFilters(), filterErrors: {},
        pageRequest: createLatestRequest(), detailRequest: createLatestRequest(), retryRequest: createLatestRequest(),
        loading: false, hadPagination: false, lastLink: null, error: "", errorStatus: null, selectedId: null,
        detail: null, detailLoading: false, retryingId: null, retryDenied: false, retryUnconfirmed: false, feedback: "",
        $nextTick: callback => callback(), $refs: {}, $el: {querySelector: () => null}};
    const dependencies = {emptyCursorPagination, defaultCustomerNotificationFilters, customerNotificationFilters, customerNotificationFilterErrors, customerNotificationError, customerHistoryIdentity,
        fetchCustomerNotifications: list, fetchCustomerNotification: detail, retryCustomerNotification: retry, document};
    for(const name of ["initialize", "cancelRequests", "handleAccessError", "applyFilters", "clearFilters", "loadPage", "openDetail", "loadDetail", "closeDetail", "restoreRetryFocus", "retryNotification"]) vm[name] = member("methods", name, dependencies).bind(vm);
    for(const name of ["allowRetry", "showPagination", "terminalError", "hasFilters", "hasCursor"]) Object.defineProperty(vm, name, {get: member("computed", name).bind(vm)});
    return vm;
}

test("list uses selected customer, applied filters and ten rows; cursor cannot replace tenant/path/filter", async () => {
    const requests = [];
    const transport = {get: async (url, config) => {requests.push({url, config}); return response(data());}};
    const filters = {status: "failed", type: "SubscriptionExpired", start_date: "2024-02-29", end_date: "2026-12-03", page: 999};
    await fetchCustomerNotifications(options({filters, link: "/customers/7/notifications?cursor=opaque%2Bvalue&per_page=100&status=sent"}), null, transport);
    assert.equal(requests[0].url, "https://tenant.blapos.test/customers/7/notifications");
    assert.deepEqual(requests[0].config.params, {...customerNotificationFilters(filters), per_page: 10, cursor: "opaque+value"});
    assert.equal(requests[0].config.headers.Accept, "application/json");
    for(const link of ["https://other.blapos.test/customers/7/notifications?cursor=x", "/customers/8/notifications?cursor=x", "/tracking_notifications?cursor=x", "/customers/7/notifications?cursor=x#fragment"]) await assert.rejects(fetchCustomerNotifications(options({link}), null, transport), {code: "INVALID_CURSOR"});
    for(const invalid of [{baseRoute: "https://other.blapos.test/customers"}, {baseRoute: "/customers?tenant=2"}, {baseRoute: "/customers#fragment"}, {id: "../8"}, {id: 0}]) await assert.rejects(fetchCustomerNotifications(options(invalid), null, transport));
    assert.equal(requests.length, 1);
});

test("list rejects foreign identities and invalid pages and never retains message body", async () => {
    const value = data(7, [{...row, body_text: "private", body: "html", last_error: "detail only", extras: {data: "private"}}]);
    const result = await fetchCustomerNotifications(options(), null, {get: async () => response(value)});
    assert.equal(result.page.data[0].body_text, undefined);
    assert.equal(result.page.data[0].body, undefined);
    assert.equal(result.page.data[0].last_error, undefined);
    for(const bad of [data(8), {...data(), page: {...data().page, pagination_type: "lengthAware"}}, data(7, Array.from({length: 11}, () => row)), data(7, [{...row, status: "unknown"}])]) await assert.rejects(fetchCustomerNotifications(options(), null, {get: async () => response(bad)}));
    await assert.rejects(fetchCustomerNotifications(options(), null, {get: async () => ({data: "<!DOCTYPE html><html>login</html>"})}), {code: "SESSION_EXPIRED"});
});

test("detail and retry use scoped paths and reject mismatched notifications", async () => {
    const calls = [];
    const transport = {get: async (url, config) => {calls.push({url, config}); return response({customer, notification: {...row, body_text: "<script>alert(1)</script>", last_error: "SMTP no disponible"}});}, patch: async (url, body, config) => {calls.push({url, body, config}); return response({notification: {id: 11, status: "pending", can_retry: false}});}};
    const signal = new AbortController().signal;
    const result = await fetchCustomerNotification(options({notificationId: 11}), signal, transport);
    assert.equal(result.notification.body_text, "<script>alert(1)</script>");
    assert.equal(calls[0].url, "https://tenant.blapos.test/customers/7/notifications/11");
    assert.equal(calls[0].config.signal, signal);
    await retryCustomerNotification(options({notificationId: 11}), signal, transport);
    assert.equal(calls[1].url, "https://tenant.blapos.test/customers/7/notifications/11/retry");
    assert.deepEqual(calls[1].body, {});
    await assert.rejects(fetchCustomerNotification(options({notificationId: 12}), null, transport));
    await assert.rejects(retryCustomerNotification(options({notificationId: 12}), null, transport));
});

test("filters allow optional bounds, valid leap dates and reject reversed/invalid dates locally", async () => {
    for(const filters of [{}, {start_date: "2024-02-29"}, {end_date: "2026-12-03"}, {start_date: "2026-12-03", end_date: "2026-12-03"}]) assert.deepEqual(customerNotificationFilterErrors(filters), {});
    assert.ok(customerNotificationFilterErrors({start_date: "2026-02-29"}).start_date);
    assert.ok(customerNotificationFilterErrors({end_date: "2026-04-31"}).end_date);
    assert.ok(customerNotificationFilterErrors({start_date: "2026-12-03", end_date: "2026-12-02"}).end_date);
    let requests = 0;
    const vm = harness({list: async () => {requests++; return data();}});
    vm.draft = {...vm.draft, start_date: "2026-02-30"};
    vm.applyFilters();
    assert.equal(requests, 0);
    vm.draft = {...defaultCustomerNotificationFilters(), status: "failed", start_date: "2026-12-01"};
    await vm.applyFilters();
    assert.equal(requests, 1);
    assert.equal(vm.applied.status, "failed");
    assert.equal(vm.applied.start_date, "2026-12-01");
    await vm.clearFilters();
    assert.deepEqual(vm.applied, defaultCustomerNotificationFilters());
});

test("cursor, empty, loading and denied states never show a zero-results paginator", async () => {
    const vm = harness({list: async () => data(7, [])});
    assert.equal(vm.showPagination, false);
    await vm.loadPage();
    assert.equal(vm.showPagination, false);
    vm.page = data().page;
    assert.equal(vm.showPagination, true);
    vm.loading = true; vm.hadPagination = true; vm.page = emptyCursorPagination();
    assert.equal(vm.showPagination, true);
    vm.loading = false; vm.error = "Sin acceso"; vm.errorStatus = 403;
    assert.equal(vm.showPagination, false);
    assert.equal(vm.terminalError, true);
    vm.lastLink = "/customers/7/notifications?cursor=x";
    assert.equal(vm.hasCursor, true);
});

test("latest request wins and closing cancels list/detail/retry without publishing another customer's data", async () => {
    const first = deferred(), second = deferred(), detail = deferred(); let calls = 0;
    const vm = harness({list: () => ++calls === 1 ? first.promise : second.promise, detail: () => detail.promise});
    const a = vm.loadPage(), b = vm.loadPage();
    second.resolve(data()); await b;
    first.resolve(data(7, [{...row, subject: "obsolete"}])); await a;
    assert.equal(vm.page.data[0].subject, row.subject);
    const pending = vm.openDetail(row); vm.cancelRequests(); vm.customerId = 8;
    detail.resolve({customer, notification: row}); await pending;
    assert.equal(vm.detail, null);
    assert.equal(vm.loading, false);
    assert.equal(vm.retryingId, null);
});

test("retry requires own capability and record permission; duplicate clicks cannot repeat PATCH", async () => {
    let mutations = 0; const pending = deferred();
    const vm = harness({retry: () => {mutations++; return pending.promise;}});
    vm.canRetry = false; await vm.retryNotification(row);
    vm.canRetry = true; await vm.retryNotification({...row, can_retry: false}); await vm.retryNotification({...row, can_retry: "false"});
    assert.equal(mutations, 0);
    const request = vm.retryNotification(row); await vm.retryNotification(row);
    assert.equal(mutations, 1);
    pending.resolve({id: row.id}); await request;
    assert.equal(vm.retryingId, null);
    assert.equal(vm.feedback, "Notificación preparada para reintento.");
});

test("retry and 409 refresh the applied filters and cursor while preserving an unapplied draft", async () => {
    for(const conflict of [false, true]) {
        const calls = [];
        const vm = harness({list: async request => {calls.push(request); return data();}, retry: async () => {if(conflict) throw {response: {status: 409}}; return {id: row.id};}});
        vm.applied = {...defaultCustomerNotificationFilters(), status: "failed", type: "SubscriptionExpired", start_date: "2026-12-01"};
        vm.draft = {...defaultCustomerNotificationFilters(), status: "sent"};
        vm.lastLink = "/customers/7/notifications?cursor=current";
        await vm.retryNotification(row);
        assert.deepEqual(calls[0].filters, vm.applied);
        assert.equal(calls[0].link, "/customers/7/notifications?cursor=current");
        assert.equal(vm.draft.status, "sent");
        assert.equal(vm.applied.status, "failed");
        assert.equal(vm.feedbackError, conflict);
    }
});

test("retry permission revoked hides requeue; uncertain responses need a successful refresh", async () => {
    const denied = harness({retry: async () => {throw {response: {status: 403}};}});
    await denied.retryNotification(row); assert.equal(denied.allowRetry, false); assert.match(denied.feedback, /Tu perfil/);
    const uncertain = harness({retry: async () => {throw {code: "ECONNABORTED"};}, list: async () => {throw new Error("offline");}});
    await uncertain.retryNotification(row); assert.equal(uncertain.allowRetry, false); assert.match(uncertain.feedback, /antes de volver/);
    const expired = harness({retry: async () => {throw {response: {status: 419}};}});
    expired.page = data().page; expired.detail = row; await expired.retryNotification(row);
    assert.equal(expired.terminalError, true); assert.equal(expired.page.data.length, 0); assert.equal(expired.detail, null);
});

test("an access failure cancels concurrent reads and cannot be overwritten by their late results", async () => {
    const list = deferred(), detail = deferred();
    const vm = harness({list: () => list.promise, detail: () => detail.promise});
    const a = vm.loadPage(), b = vm.openDetail(row);
    detail.reject({response: {status: 403}}); await b;
    list.resolve(data()); await a;
    assert.equal(vm.terminalError, true); assert.equal(vm.page.data.length, 0); assert.equal(vm.detail, null); assert.equal(vm.selectedId, null);
    assert.equal(vm.loading, false); assert.equal(vm.detailLoading, false);
});

test("retry restores a removed action to its row or list control without stealing another focus", () => {
    for(const control of ["refreshButton", "searchButton"]) {
        const body = {}, focused = [], document = {body, activeElement: body};
        const fallback = {focus: () => focused.push(control)}, row = {focus: () => focused.push("row")};
        const restore = member("methods", "restoreRetryFocus", {document});
        const vm = {active: true, customerId: 7, selectedId: null, $nextTick: callback => callback(), $el: {querySelector: () => row}, $refs: {[control]: {$el: fallback}}};
        restore.call(vm, {isConnected: false}, 11, 7); assert.deepEqual(focused, ["row"]);
        vm.$el.querySelector = () => null; restore.call(vm, {isConnected: false}, 11, 7); assert.deepEqual(focused, ["row", control]);
        document.activeElement = {isConnected: true}; restore.call(vm, {isConnected: false}, 11, 7); assert.equal(focused.length, 2);
        document.activeElement = body; vm.customerId = 8; restore.call(vm, {isConnected: false}, 11, 7); assert.equal(focused.length, 2);
    }
});

function actualComponent(path, dependencies = {}) {
    const {descriptor, errors} = parse(read(path), {filename: path}); assert.deepEqual(errors, []);
    const compiled = descriptor.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}) : descriptor.script;
    const scope = {...dependencies};
    const source = compiled.content.replace(/import\s+([\s\S]*?)\s+from\s+['"]([^'"]+)['"];?/g, (_import, bindings, module) => {
        if(module === "vue") for(const binding of bindings.replace(/[{}]/g, "").split(",")) {const [original, alias = original] = binding.trim().split(/\s+as\s+/); scope[alias] = Vue[original];}
        return "";
    }).replace("export default", "return");
    const component = new Function(...Object.keys(scope), source)(...Object.values(scope));
    if(!descriptor.scriptSetup) component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return component;
}

function notificationPresentation() {
    const FgButton = actualComponent("resources/js/System/Components/Figma/FgButton.vue");
    const FgListLoading = actualComponent("resources/js/System/Components/Figma/FgListLoading.vue", {loadingIcon: "/loading.svg"});
    const FgEmptyIllustration = actualComponent("resources/js/System/Components/Figma/FgEmptyIllustration.vue");
    const FgEmptyState = actualComponent("resources/js/System/Components/Figma/FgEmptyState.vue", {FgEmptyIllustration});
    const RecordListStateRow = actualComponent("resources/js/System/Components/Generics/RecordListStateRow.vue", {FgListLoading, FgEmptyState, FgButton});
    const ResponsiveTable = actualComponent("resources/js/Shared/ResponsiveTable.vue");
    const StatusBadge = actualComponent("resources/js/System/Components/Generics/StatusBadge.vue", {getStatusLabel, getStatusLabelClasses});
    const CustomerNotificationRow = actualComponent(root + "CustomerNotificationRow.vue", {FgButton, StatusBadge, legibleFormatDate});
    const Table = actualComponent(root + "CustomerNotificationsTable.vue", {ResponsiveTable, RecordListStateRow, FgButton, StatusBadge, CustomerNotificationRow, legibleFormatDate});
    const Detail = actualComponent(root + "CustomerNotificationDetail.vue", {FgButton, StatusBadge, legibleFormatDate});
    return {
        table: props => renderToString(Vue.createSSRApp({render: () => Vue.h(Table, props)})),
        detail: props => renderToString(Vue.createSSRApp({render: () => Vue.h(Detail, props)})),
        Detail,
    };
}

test("real table SSR shares responsive FG states and only exposes permitted text actions", async () => {
    const render = notificationPresentation();
    for(const compact of [false, true]) {
        for(const hasFilters of [false, true]) {
            const empty = await render.table({records: [], compact, hasFilters});
            assert.match(empty, /fg-table-scroll/); assert.doesNotMatch(empty, /Limpiar filtros|fg-empty__actions|Mostrando 0|Anterior|Siguiente/);
            assert.match(empty, hasFilters ? /No encontramos notificaciones/ : /Aún no hay notificaciones/);
        }
        const cursor = await render.table({records: [], compact, hasFilters: true, hasCursor: true});
        assert.match(cursor, /Volver al inicio/); assert.doesNotMatch(cursor, /Limpiar filtros/);
        const loading = await render.table({records: [], compact, loading: true}); assert.match(loading, /Cargando notificaciones…/); assert.match(loading, /width="32"/);
        const failed = await render.table({records: [], compact, failed: true, error: "Consulta no disponible"}); assert.match(failed, /Consulta no disponible/); assert.match(failed, /Volver a intentar/);
        const readonly = await render.table({records: [row], compact, canRetry: false}); assert.match(readonly, /Ver detalle/); assert.doesNotMatch(readonly, />Reintentar</);
        const editable = await render.table({records: [row], compact, canRetry: true}); assert.match(editable, />Reintentar</); assert.match(editable, /Fallida/); assert.match(editable, /Membresía vencida/);
    }
    const detailHtml = await render.detail({record: {...row, body_text: '<img src=x onerror="alert(1)">', last_error: "<script>bad()</script>"}});
    assert.match(detailHtml, /&lt;img/); assert.match(detailHtml, /&lt;script&gt;/); assert.doesNotMatch(detailHtml, /<script>|<img src=x/);
});

test("compact rows preserve subject, type, state and attempts while the full recipient and delivery dates remain in detail", async () => {
    const render = notificationPresentation();
    const record = {...row, subject: "Bienvenida Ágata 李", to: "agata+李@example.test", attempts: 2, max_attempts: 5,
        created_at: "2026-12-03 10:45:00", status: "pending", formatted_status: "Pendiente", can_retry: false,
        next_attempt_at: "2026-12-04 07:30:00", body_text: "Cuerpo sólo en el detalle", last_error: "Error sólo en el detalle"};
    const snapshot = structuredClone(record);
    for(const compact of [true, false]) {
        const html = await render.table({records: [record], compact, canRetry: true});
        for(const value of [record.subject, record.formatted_type, record.formatted_status, "2 de 5", legibleFormatDate({dateString: record.created_at, type: "date"}), legibleFormatDate({dateString: record.created_at, type: "time"})]) assert.ok(html.includes(value), value);
        assert.doesNotMatch(html, /Reintentar|Cuerpo sólo en el detalle|Error sólo en el detalle/);
        if(compact) assert.equal(html.includes(record.to), false);
        else {assert.ok(html.includes(record.to)); assert.ok(html.includes(legibleFormatDate({dateString: record.next_attempt_at})));}
    }
    const detail = await render.detail({record});
    for(const value of [record.to, record.body_text, record.last_error, "2 de 5", legibleFormatDate({dateString: record.created_at}), legibleFormatDate({dateString: record.next_attempt_at})]) assert.ok(detail.includes(value), value);
    assert.deepEqual(record, snapshot);
    const unsafe = await render.table({records: [{...record, subject: "<script>bad()</script>", formatted_type: '<img src=x onerror="bad()">'}], compact: true});
    assert.match(unsafe, /&lt;script&gt;/); assert.match(unsafe, /&lt;img/); assert.doesNotMatch(unsafe, /<script>|<img src=x/);
});

test("message and essential facts stay visible while delivery details are closed, escaped and permission-aware", async () => {
    const render = notificationPresentation();
    const record = {...row, to: "destinatario@example.test", attempts: 2, max_attempts: 5, body_text: "Mensaje principal con Unicode 李 y saltos\nSegunda línea.", last_error: "Fallo técnico <script>bad()</script>",
        sent_at: "2026-12-02 09:10:00", failed_at: "2026-12-03 08:15:00", next_attempt_at: "2026-12-04 07:30:00"};
    const html = await render.detail({record, canRetry: true});
    const disclosures = html.match(/<details\b[^>]*>[\s\S]*?<\/details>/g) || [];
    assert.equal(disclosures.length, 1);
    assert.doesNotMatch(disclosures[0].match(/^<details\b[^>]*>/)[0], /\sopen(?:\s|=|>)/);
    const essential = html.replace(disclosures[0], "");
    for(const value of [record.subject, record.formatted_type, record.to, record.formatted_status, "2 de 5", record.body_text, legibleFormatDate({dateString: record.created_at})]) assert.ok(essential.includes(value), value);
    assert.doesNotMatch(essential, /Fallo técnico|Reintentar/);
    assert.match(disclosures[0], /Fallo técnico &lt;script&gt;/);
    assert.ok(disclosures[0].includes(legibleFormatDate({dateString: record.sent_at})));
    assert.ok(disclosures[0].includes(legibleFormatDate({dateString: record.failed_at})));
    assert.equal(html.includes(legibleFormatDate({dateString: record.next_attempt_at})), false, "un correo fallido no se presenta como programado");
    assert.match(disclosures[0], /Reintentar/);
    for(const props of [{record, canRetry: false}, {record: {...record, can_retry: false}, canRetry: true}, {record: {...record, can_retry: "true"}, canRetry: true}]) assert.doesNotMatch(await render.detail(props), /Reintentar/);
    const clean = await render.detail({record: {...row, status: "sent", can_retry: false, attempts: 0, max_attempts: 5, body_text: "Mensaje sin incidencias"}});
    assert.match(clean, /0 de 5/); assert.doesNotMatch(clean, /<details\b|Reintentar/);

    let tree; const events = [];
    const Capture = {...render.Detail, setup(...args) {const view = render.Detail.setup(...args); return (...renderArgs) => {tree = view(...renderArgs); return tree;};}};
    await renderToString(Vue.createSSRApp({render: () => Vue.h(Capture, {record, canRetry: true, onRetryNotification: value => events.push(value)})}));
    const find = node => {if(!node || typeof node !== "object") return null; if(node.props?.onClick && node.type?.__name === "FgButton") return node; return (Array.isArray(node.children) ? node.children : []).map(find).find(Boolean);};
    const retry = find(tree); assert.ok(retry, "la acción real conserva su evento de reintento");
    retry.props.onClick(); assert.deepEqual(events, [record]);
});

test("back from notification detail preserves applied filters and cursor, cancels pending content and restores visible row focus", async () => {
    for(const connected of [true, false]) {
        const focused = [], restoration = [], pending = deferred(); let reads = 0, listReads = 0;
        const target = name => ({focus(options) {focused.push(name); restoration.push({type: "focus", target: name, options});}, scrollIntoView(options) {restoration.push({type: "reveal", target: name, options});}});
        const opener = {...target("opener"), isConnected: connected};
        const fallback = target("row");
        const document = {activeElement: opener, getElementById: () => null};
        const vm = harness({document, list: async () => {listReads++; return data();}, detail: () => {reads++; return pending.promise;}});
        vm.$refs.backButton = {$el: {focus: () => focused.push("back")}};
        vm.$el.querySelector = () => fallback;
        vm.page = data().page;
        vm.lastLink = "/customers/7/notifications?cursor=current";
        vm.applied = {...defaultCustomerNotificationFilters(), status: "failed"}; vm.draft = {...defaultCustomerNotificationFilters(), status: "sent"};
        const page = vm.page, applied = {...vm.applied}, draft = {...vm.draft}, cursor = vm.lastLink;
        const read = vm.openDetail(row); assert.equal(vm.selectedId, row.id); assert.deepEqual(focused, ["back"]);
        vm.closeDetail(); assert.deepEqual(focused, ["back", connected ? "opener" : "row"]);
        assert.deepEqual(restoration, [
            {type: "focus", target: connected ? "opener" : "row", options: {preventScroll: true}},
            {type: "reveal", target: connected ? "opener" : "row", options: {block: "nearest", inline: "nearest", behavior: "auto"}},
        ]);
        pending.resolve({customer, notification: {...row, body_text: "Obsoleto"}}); await read;
        assert.equal(vm.detail, null); assert.equal(vm.selectedId, null); assert.equal(vm.detailLoading, false);
        assert.equal(vm.page, page); assert.deepEqual(vm.applied, applied); assert.deepEqual(vm.draft, draft); assert.equal(vm.lastLink, cursor);
        assert.equal(reads, 1); assert.equal(listReads, 0);
    }
});

test("row action and profile shortcut enforce notification permission without requiring viewCustomers", () => {
    const source = read(root + "main.vue"); let opens = 0;
    const open = member("methods", "openCustomerProfile", {canOpenCustomerWorkspace}, source);
    for(const allowed of [false, true]) open.call({customerActions: {view: false, notifications: allowed}, $refs: {customerDetailModal: {open: (record, tab) => {assert.equal(record.id, customer.id); assert.equal(tab, "profile"); opens++;}}}}, customer);
    open.call({customerActions: {subscriptions: true, complaints: true}, $refs: {customerDetailModal: {open: () => opens++}}}, customer);
    assert.equal(opens, 1);
    assert.match(source, /<CustomerDetailModal v-if="customerActions\.view \|\| customerActions\.history \|\| customerActions\.notifications"/);
    assert.match(read(root + "CustomerDetailModal.vue"), /canRetry: actions\.retryNotification === true/);
    assert.match(read(root + "CustomerDirectoryTable.vue"), /v-if="canViewWorkspace"/);
    assert.match(read(root + "CustomerDirectoryTable.vue"), /computed\(\(\) => canOpenCustomerWorkspace\(props\.actions\)\)/);
    assert.doesNotMatch(read(root + "CustomerDirectoryTable.vue"), /Ver notificaciones|\$emit\('notifications'/);
    for(const file of ["CustomerDetailModal.vue", "CustomerNotificationsPanel.vue", "CustomerNotificationsTable.vue", "CustomerNotificationDetail.vue", "CustomerDirectoryTable.vue", "main.vue"]) {
        const {descriptor, errors} = parse(read(root + file), {filename: file}); assert.deepEqual(errors, [], file);
        const script = compileScript(descriptor, {id: file});
        assert.deepEqual(compileTemplate({source: descriptor.template.content, filename: file, id: file, compilerOptions: {bindingMetadata: script.bindings}}).errors, [], file);
    }
    assert.doesNotMatch(panelSource, /<Breadcrumb|showCharCounter|Mostrando 0|v-html/);
    assert.match(panelSource, /v-if="showPagination" #footer/);
    assert.doesNotMatch(read(root + "CustomerNotificationDetail.vue"), /v-html/);
    assert.equal(existsSync(new URL("../../" + root + "CustomerNotificationsModal.vue", import.meta.url)), false);
});

test("old tracking page, mount, Vite entry and module constant are removed", () => {
    for(const file of ["resources/js/System/Pages/Customers/tracking_notifications/main.vue", "resources/js/System/Pages/Customers/tracking_notifications/main.js", "resources/views/system/general/Customers/tracking_notifications/main.blade.php"]) assert.equal(existsSync(new URL("../../" + file, import.meta.url)), false);
    assert.doesNotMatch(read("vite.config.js"), /Customers\/tracking_notifications/);
    assert.doesNotMatch(read("resources/js/System/Helpers/ModuleConstants.js"), /TRACKING_NOTIFICATIONS/);
    assert.equal(customerNotificationError({response: {status: 403}}, "retry"), "Tu perfil ya no permite reintentar notificaciones.");
    assert.match(customerNotificationError({response: {status: 422}}), /fechas|inicio/);
});
