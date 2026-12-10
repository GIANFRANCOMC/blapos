import assert from "node:assert/strict";
import test, {beforeEach, afterEach} from "node:test";
import {readFileSync} from "node:fs";
import {parse, compileScript} from "@vue/compiler-sfc";
import {parse as parseJs} from "@babel/parser";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import VueSelect from "vue-select";
import {renderToString} from "@vue/server-renderer";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {createCustomerReadOnlyPanel} from "../../resources/js/System/Pages/Customers/customers/customerReadOnlyPanel.js";
import {customerSubscriptionDisplayStatus, customerSubscriptionSecondaryLabel} from "../../resources/js/System/Pages/Customers/customers/customerSubscriptions.js";
import {customerComplaintStatusLabel, customerComplaintStatusOptions} from "../../resources/js/System/Pages/Customers/customers/customerComplaints.js";
import {defaultCustomerRelatedFilters} from "../../resources/js/System/Pages/Customers/customers/customerRelatedRecords.js";
import {legibleFormatDate} from "../../resources/js/System/Helpers/DateUtils.js";
import {getStatusLabel, getStatusLabelClasses} from "../../resources/js/System/Helpers/ModuleConstants.js";
import {separatorNumber} from "../../resources/js/Shared/Numbers.js";
import {formatValidationDetail} from "../../resources/js/Shared/ValidationFeedback.js";
import {positionSelectDropdown} from "../../resources/js/System/Helpers/SelectOverlay.js";
import * as localizedDate from "../../resources/js/Shared/LocalizedDate.js";
import {getAppLocale} from "../../resources/js/Shared/Locale.js";

const directory = "resources/js/System/Pages/Customers/customers/";
const customer = id => ({id, name: `Ágata 李 ${id}`, document_number: "00000123"});
const subscription = {id: 11, plan_name: "Plan Ñandú", type: "manual", formatted_type: "Manual", status: "active", formatted_status: "Vigente", formatted_duration: "1 mes", start_date: "2026-12-03 09:00:00", end_date: "2027-01-03 23:59:59", remaining_time_label: "Quedan 31 días", attendance_limit_per_day: null, branch: {id: 2, name: "Sucursal Lima"}, created_at: "2026-12-03 09:00:00"};
const complaint = {id: 13, tracking_code: "ABCD1234EFGH", type: "complaint", formatted_type: "Reclamo", status: "pending", formatted_status: "Pendiente", created_at: "2026-12-03 09:00:00", branch: {id: 2, name: "Sucursal Lima"}};
const page = (id, row) => ({customer: customer(id), as_of_date: "2026-12-03", available_statuses: [{code: "all", label: "Todos los estados"}], available_types: [{code: "all", label: "Todos los tipos"}], available_branches: [{id: 2, name: "Sucursal Lima"}], page: {...emptyCursorPagination(), data: [row], per_page: 10}});
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};
const flush = async () => {for(let index = 0; index < 8; index++) {await Promise.resolve(); await Vue.nextTick();}};
let oldDocument;
beforeEach(() => {oldDocument = globalThis.document; globalThis.document = {activeElement: null, getElementById: () => null};});
afterEach(() => {globalThis.document = oldDocument;});

function actualComponent(path, dependencies = {}) {
    const {descriptor, errors} = parse(readFileSync(new URL("../../" + path, import.meta.url), "utf8"), {filename: path});
    assert.deepEqual(errors, []);
    const compiled = descriptor.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}) : descriptor.script;
    const scope = {...dependencies};
    let script = compiled.content;
    const imports = parseJs(script, {sourceType: "module"}).program.body.filter(node => node.type === "ImportDeclaration");
    for(const declaration of imports) for(const binding of declaration.specifiers) {
        const name = binding.local.name;
        if(declaration.source.value === "vue") scope[name] = Vue[binding.imported.name];
        else assert.ok(name in scope, `Missing real dependency ${name} in ${path}`);
    }
    for(const declaration of imports.reverse()) script = script.slice(0, declaration.start) + script.slice(declaration.end);
    const component = new Function(...Object.keys(scope), script.replace("export default", "return"))(...Object.values(scope));
    if(!descriptor.scriptSetup) component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return component;
}

function presentation() {
    const FgButton = actualComponent("resources/js/System/Components/Figma/FgButton.vue");
    const SearchButton = actualComponent("resources/js/Shared/SearchButton.vue", {tooltipOptionsFor: () => ({}), window: {}});
    const FgListLoading = actualComponent("resources/js/System/Components/Figma/FgListLoading.vue", {loadingIcon: "/loading.svg"});
    const FgEmptyIllustration = actualComponent("resources/js/System/Components/Figma/FgEmptyIllustration.vue");
    const FgEmptyState = actualComponent("resources/js/System/Components/Figma/FgEmptyState.vue", {FgEmptyIllustration});
    const FgField = actualComponent("resources/js/System/Components/Figma/FgField.vue", {formatValidationDetail});
    const FgSelect = actualComponent("resources/js/System/Components/Figma/FgSelect.vue", {VueSelect, positionSelectDropdown});
    const ListOrderSelect = actualComponent("resources/js/System/Components/Generics/ListOrderSelect.vue", {FgField, FgSelect});
    const ResponsiveTable = actualComponent("resources/js/Shared/ResponsiveTable.vue");
    const RecordListStateRow = actualComponent("resources/js/System/Components/Generics/RecordListStateRow.vue", {FgListLoading, FgEmptyState, FgButton});
    const RecordListSection = actualComponent("resources/js/System/Components/Generics/RecordListSection.vue", {separatorNumber});
    const CursorPaginator = actualComponent("resources/js/System/Components/CursorPaginator.vue", {separatorNumber, FgButton});
    const StatusBadge = actualComponent("resources/js/System/Components/Generics/StatusBadge.vue", {getStatusLabel, getStatusLabelClasses});
    const LocalizedDateField = actualComponent("resources/js/Shared/LocalizedDateField.vue", {...localizedDate, getAppLocale});
    const CustomerRelatedFilters = actualComponent(directory + "CustomerRelatedFilters.vue", {FgField, FgSelect, FgButton, SearchButton, LocalizedDateField});
    const CustomerRelatedTable = actualComponent(directory + "CustomerRelatedTable.vue", {ResponsiveTable, RecordListStateRow, FgButton});
    return {FgButton, FgListLoading, FgEmptyState, RecordListSection, ListOrderSelect, CursorPaginator, StatusBadge, CustomerRelatedFilters, CustomerRelatedTable, createCustomerReadOnlyPanel, legibleFormatDate, customerSubscriptionDisplayStatus, customerSubscriptionSecondaryLabel, customerComplaintStatusLabel, customerComplaintStatusOptions, getStatusLabel};
}

function panel(kind, dependencies = {}) {
    return actualComponent(directory + (kind === "subscriptions" ? "CustomerSubscriptionsPanel.vue" : "CustomerComplaintsPanel.vue"), {...presentation(),
        fetchCustomerSubscriptions: async () => page(7, subscription), fetchCustomerSubscription: async () => ({record: subscription}),
        fetchCustomerComplaints: async () => page(7, complaint), fetchCustomerComplaint: async () => ({record: complaint}), ...dependencies});
}

function mount(kind, overrides = {}) {
    const calls = [], row = kind === "subscriptions" ? subscription : complaint;
    const read = async (operation, options, signal) => {
        calls.push({operation, options: JSON.parse(JSON.stringify(options)), signal});
        return overrides[operation] ? overrides[operation](options, signal) : operation === "page" ? page(options.id, row) : {record: {...row, observation: "Detalle"}};
    };
    const Component = {...panel(kind, {fetchCustomerSubscriptions: (options, signal) => read("page", options, signal), fetchCustomerSubscription: (options, signal) => read("detail", options, signal), fetchCustomerComplaints: (options, signal) => read("page", options, signal), fetchCustomerComplaint: (options, signal) => read("detail", options, signal)}), render: () => null};
    const props = Vue.reactive({customerId: 7, customer: customer(7), baseRoute: "/customers", active: false, embedded: true});
    const renderer = Vue.createRenderer({
        createComment: text => ({text, querySelector: () => null}), createText: text => ({text}), createElement: tag => ({tag, children: []}),
        insert(node, parent) {parent.children.push(node); node.parent = parent;}, remove(node) {node.parent.children.splice(node.parent.children.indexOf(node), 1);},
        setText(node, text) {node.text = text;}, setElementText(node, text) {node.text = text;}, parentNode: node => node.parent, nextSibling: () => null, patchProp() {}
    });
    let vm;
    const app = renderer.createApp({render: () => Vue.h(Component, {...props, ref: value => {vm = value;}})});
    app.mount({children: []});
    return {get vm() {return vm;}, props, calls, close() {app.unmount();}};
}

async function renderPanel(kind, state = {}) {
    const Component = panel(kind), mixin = Component.mixins[0];
    // SSR sets a supplied server-result state; lifecycle/network behavior is mounted separately below.
    const Preview = {...Component, mixins: [{...mixin, watch: {}, data() {return {...mixin.data.call(this), ...state};}}]};
    return renderToString(Vue.createSSRApp({render: () => Vue.h(Preview, {customerId: 7, active: false, embedded: true})}));
}

for(const kind of ["subscriptions", "complaints"]) {
    test(`${kind}: changing order reloads the first page using applied filters`, async () => {
        const env = mount(kind);
        env.props.active = true;
        await flush();
        env.vm.draft.status = "active";
        await env.vm.applyFilters();
        await env.vm.loadPage(`/customers/7/${kind}?cursor=previous-order`);
        env.vm.draft.status = "pending";
        await env.vm.changeSort("asc");
        assert.equal(env.calls.at(-1).options.link, null);
        assert.equal(env.calls.at(-1).options.sortDirection, "asc");
        assert.equal(env.calls.at(-1).options.filters.status, "active");
        assert.equal(env.vm.draft.status, "pending");
        env.close();
    });

    test(`${kind}: inactive mounting is lazy; successful tabs keep filters, page and cached details`, async () => {
        const env = mount(kind), row = kind === "subscriptions" ? subscription : complaint;
        assert.equal(env.calls.length, 0);
        env.props.active = true; await flush();
        assert.equal(env.calls.length, 1); assert.equal(env.calls[0].operation, "page");
        assert.equal(env.vm.asOfDate, "2026-12-03");
        env.vm.draft.status = "pending"; assert.equal(env.calls.length, 1); assert.equal(env.vm.applied.status, "all");
        await env.vm.applyFilters();
        env.vm.lastLink = `/customers/7/${kind}?cursor=opaque`;
        await env.vm.openDetail(row);
        env.vm.closeDetail({restoreFocus: false}); await env.vm.openDetail(row);
        assert.equal(env.calls.filter(call => call.operation === "detail").length, 1, "detail is read only on first expansion");
        env.props.active = false; await flush(); env.props.active = true; await flush();
        assert.equal(env.calls.length, 3); assert.equal(env.vm.lastLink, `/customers/7/${kind}?cursor=opaque`);
        assert.equal(env.vm.applied.status, "pending"); assert.equal(env.vm.selectedId, row.id);
        env.close();
    });

    test(`${kind}: switching customer or hiding aborts reads and discards old list/detail responses`, async () => {
        const first = deferred(), second = deferred(), detail = deferred(); let pages = 0;
        const env = mount(kind, {page: options => ++pages === 1 ? first.promise : second.promise, detail: () => detail.promise});
        env.props.active = true; await flush(); const oldSignal = env.calls[0].signal;
        env.props.customerId = 8; env.props.customer = customer(8); await flush();
        assert.equal(oldSignal.aborted, true);
        second.resolve(page(8, kind === "subscriptions" ? subscription : complaint)); await flush();
        first.resolve(page(7, {...complaint, tracking_code: "OLD"})); await flush();
        assert.equal(env.vm.identity.id, 8);
        const pending = env.vm.openDetail(env.vm.page.data[0]); await flush();
        const detailSignal = env.calls.at(-1).signal; env.props.active = false; await flush();
        assert.equal(detailSignal.aborted, true);
        detail.resolve({record: {...complaint, description: "Obsoleto"}}); await pending;
        assert.equal(env.vm.detail, null); assert.equal(env.vm.detailLoading, false);
        env.close();
    });

    test(`${kind}: an interrupted list resumes only when active; invalid dates and revoked access stay explicit`, async () => {
        const pending = deferred(); let reads = 0;
        const env = mount(kind, {page: () => ++reads === 1 ? pending.promise : page(7, kind === "subscriptions" ? subscription : complaint)});
        env.props.active = true; await flush(); env.props.active = false; await flush();
        assert.equal(env.calls[0].signal.aborted, true); assert.equal(reads, 1);
        env.props.active = true; await flush(); assert.equal(reads, 2);
        pending.resolve(page(7, complaint)); await flush();
        env.vm.draft.start_date = "2026-02-30"; env.vm.applyFilters();
        assert.equal(reads, 2); assert.ok(env.vm.filterErrors.start_date);
        env.close();
        const denied = mount(kind, {page: () => {throw {response: {status: 403, data: {message: "SQLSTATE private"}}};}});
        denied.props.active = true; await flush();
        assert.equal(denied.vm.terminalError, true); assert.equal(denied.vm.showPagination, false); assert.equal(denied.vm.page.data.length, 0);
        assert.doesNotMatch(denied.vm.error, /SQLSTATE|private/); denied.close();
    });

    test(`${kind}: an interrupted detail resumes under the same selection and paging bounds its cache`, async () => {
        const first = deferred(), second = deferred(); let reads = 0;
        const row = kind === "subscriptions" ? subscription : complaint;
        const env = mount(kind, {detail: () => ++reads === 1 ? first.promise : reads === 2 ? second.promise : {record: row}});
        env.props.active = true; await flush();
        const pending = env.vm.openDetail(row); await flush(); const signal = env.calls.at(-1).signal;
        env.props.active = false; await flush(); assert.equal(signal.aborted, true); assert.equal(reads, 1);
        env.props.active = true; await flush(); assert.equal(reads, 2);
        second.resolve({record: {...row, observation: "Actual"}}); await flush();
        first.resolve({record: {...row, observation: "Obsoleto"}}); await pending; await flush();
        assert.equal(env.vm.detail.observation, "Actual"); assert.equal(Object.keys(env.vm.detailCache).length, 1);
        await env.vm.loadPage(`/customers/7/${kind}?cursor=next`);
        assert.equal(env.vm.selectedId, null); assert.equal(Object.keys(env.vm.detailCache).length, 0);
        await env.vm.openDetail(row); assert.equal(reads, 3);
        env.close();
    });

    test(`${kind}: unmount and expired sessions cancel or clear protected data without presenting an empty success`, async () => {
        const pending = deferred(), env = mount(kind, {page: () => pending.promise});
        env.props.active = true; await flush(); const signal = env.calls[0].signal;
        env.close(); assert.equal(signal.aborted, true); pending.resolve(page(7, complaint)); await flush();
        const expired = mount(kind, {page: () => {throw {code: "SESSION_EXPIRED"};}});
        expired.props.active = true; await flush();
        assert.equal(expired.vm.sessionExpired, true); assert.equal(expired.vm.terminalError, true); assert.equal(expired.vm.showPagination, false); assert.deepEqual(expired.vm.detailCache, {});
        expired.close();
    });

    test(`${kind}: table SSR uses real FG responsive states, no empty clear CTA and paginator only with rows`, async () => {
        const empty = await renderPanel(kind);
        assert.match(empty, /fg-table-scroll/); assert.doesNotMatch(empty, /Mostrando 0|Anterior|Siguiente|fg-empty__actions/);
        const labels = empty.replace(/<!--[\s\S]*?-->/g, "");
        if(kind === "subscriptions") {assert.match(labels, />Registro desde<\/label>/); assert.match(labels, />Registro hasta<\/label>/);}
        else {assert.match(labels, />Desde<\/label>/); assert.match(labels, />Hasta<\/label>/); assert.doesNotMatch(labels, /Registro desde|Registro hasta/);}
        assert.equal((empty.match(/>Limpiar filtros</g) || []).length, 1, "only the filter toolbar has clear");
        const cursor = await renderPanel(kind, {lastLink: `/customers/7/${kind}?cursor=x`}); assert.match(cursor, /Volver al inicio/);
        const loading = await renderPanel(kind, {loading: true}); assert.match(loading, kind === "subscriptions" ? /Cargando membresías…/ : /Cargando reclamaciones…/); assert.match(loading, /width="32"/);
        const failed = await renderPanel(kind, {error: "Revisa tu conexión", errorStatus: 500}); assert.match(failed, /Volver a intentar/); assert.match(failed, /Revisa tu conexión/);
        const populated = await renderPanel(kind, {page: page(7, kind === "subscriptions" ? subscription : complaint).page}); assert.match(populated, /Anterior/); assert.match(populated, /Siguiente/);
        assert.ok(populated.indexOf('fg-record-list__footer') > populated.indexOf('</table>'));
        assert.doesNotMatch(populated, /Cargando el detalle|Descripción de la solicitud|Observaciones/);
    });
}

test("complaint detail renders safe text, original identity and protected links inside the same tab", async () => {
    const detail = {...complaint, description: '<script>bad()</script>', request: '<img src=x onerror="bad()">', public_response: "Respuesta pública", admin_response: "Respuesta interna", evidence: "Dato original", responded_at: "2026-12-04 10:00:00", responded_by: {id: 1, name: "Responsable"}, declared_identity_differs: true, declared_customer: {name: "Nombre anterior", document_number: "00000999", identity_document_type: {name: "DNI"}}, attachments: [{id: 3, file_name: "evidencia.pdf", download_url: "https://alpha.blapos.test/customers/7/complaints/13/attachments/3/download"}]};
    const html = await renderPanel("complaints", {selectedId: 13, detail});
    for(const text of ["Volver a reclamaciones", "Nombre anterior", "00000999", "difieren de la ficha actual", "Respuesta pública", "Respuesta interna", "evidencia.pdf"]) assert.ok(html.includes(text), text);
    assert.match(html, /&lt;script&gt;/); assert.match(html, /&lt;img/); assert.doesNotMatch(html, /<script>|<img src=x/);
    assert.match(html, /href="https:\/\/alpha.blapos.test\/customers\/7\/complaints\/13\/attachments\/3\/download"/);
    assert.doesNotMatch(html, /role="dialog"/);
    const visible = html.replace(/<details\b[\s\S]*?<\/details>/g, "");
    assert.match(visible, /Nombre anterior/); assert.match(visible, /00000999/);
});

test("membership expansion preserves source and assistances semantics without adding operations", async () => {
    const detail = {...subscription, observation: "Observación <script>bad()</script>", motive: "Motivo original", created_by: {id: 1, name: "Operador"}, sale: {id: 5, reference: "B001-00000025"}};
    const html = await renderPanel("subscriptions", {page: page(7, subscription).page, selectedId: 11, detail});
    for(const text of ["Plan Ñandú", "Quedan 31 días", "No registra asistencias", "B001-00000025", "Operador", "Motivo original", "Ocultar detalles"]) assert.ok(html.includes(text), text);
    assert.match(html, /&lt;script&gt;/); assert.doesNotMatch(html, /<script>|Renovar|Anular membresía|Registrar asistencia/);
    assert.match(html, /aria-expanded="true"/);
    const past = {...subscription, remaining_days: -2, remaining_time_label: "Venció hace 2 días"};
    const expired = await renderPanel("subscriptions", {page: page(7, past).page});
    assert.match(expired, /Fecha de fin superada/); assert.match(expired, /Venció hace 2 días/); assert.doesNotMatch(expired, />Vigente</);
    const future = {...subscription, start_date: "2026-12-10 09:00:00", remaining_time_label: "Faltan 42 días"};
    const scheduled = await renderPanel("subscriptions", {page: page(7, future).page, asOfDate: "2026-12-03"});
    assert.match(scheduled, /Aún no inicia/); assert.match(scheduled, /Inicia el 10\/12\/2026/); assert.doesNotMatch(scheduled, />Vigente<|Faltan 42 días/);
    const canceled = {...subscription, status: "canceled", formatted_status: "Anulada", remaining_time_label: "Faltan 40 días"};
    const canceledHtml = await renderPanel("subscriptions", {page: page(7, canceled).page, asOfDate: "2026-12-03"});
    assert.match(canceledHtml, /Anulada/); assert.doesNotMatch(canceledHtml, /Faltan 40 días/);
});

test("complaint badges in list and detail use compact copy while retaining the full original title", async () => {
    for(const [status, formatted_status, compact] of [["pending", "Aún no ha sido revisado", "Pendiente"], ["in_progress", "Está en proceso de atención", "En atención"], ["resolved", "Ya ha sido atendido y cerrado", "Cerrada"]]) {
        const record = {...complaint, status, formatted_status};
        for(const state of [{page: page(7, record).page}, {selectedId: record.id, detail: record}]) {
            const html = await renderPanel("complaints", state);
            assert.ok(html.includes(`>${compact}</span>`)); assert.ok(html.includes(`title="${formatted_status}"`));
            assert.ok(!html.includes(`>${formatted_status}</span>`));
        }
    }
});

test("returning from detail keeps the list cursor and reveals the focused row without reading again", async () => {
    const env = mount("complaints"), events = [];
    env.props.active = true; await flush(); env.vm.lastLink = "/customers/7/complaints?cursor=opaque";
    env.vm.draft.status = "pending"; const pageBefore = env.vm.page;
    globalThis.document.activeElement = {isConnected: true, focus: options => events.push(["focus", options]), scrollIntoView: options => events.push(["reveal", options])};
    await env.vm.openDetail(complaint); env.vm.closeDetail(); await flush();
    assert.equal(env.calls.length, 2); assert.equal(env.vm.page, pageBefore); assert.equal(env.vm.lastLink, "/customers/7/complaints?cursor=opaque"); assert.equal(env.vm.draft.status, "pending");
    assert.deepEqual(events, [["focus", {preventScroll: true}], ["reveal", {block: "nearest", inline: "nearest", behavior: "auto"}]]);
    env.close();
});
