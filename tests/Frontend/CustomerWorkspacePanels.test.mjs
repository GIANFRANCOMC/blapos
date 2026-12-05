import assert from "node:assert/strict";
import test from "node:test";
import {readFileSync} from "node:fs";
import {parse} from "@vue/compiler-sfc";
import {parse as parseJs} from "@babel/parser";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import * as history from "../../resources/js/System/Pages/Customers/customers/customerHistory.js";
import * as notifications from "../../resources/js/System/Pages/Customers/customers/customerNotifications.js";

const path = "resources/js/System/Pages/Customers/customers/";
const identity = id => ({id, name: `Cliente ${id}`, document_number: "00000123"});
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};
const flush = async () => {for(let turn = 0; turn < 8; turn++) {await Promise.resolve(); await Vue.nextTick();}};
const list = (id, kind) => ({customer: identity(id), range: {from: "2026-09-03", to: "2026-12-03"}, page: {...emptyCursorPagination(), data: [{id: 1, type: kind === "history" ? "sales" : "SubscriptionExpired", status: "failed"}]}});

// Renderless mounting keeps Vue's actual props, watchers, lifecycle and request guards.
// Detailed visual markup and response validation remain covered in the panel suites.
function component(file, dependencies, render = false) {
    const source = readFileSync(new URL("../../" + path + file, import.meta.url), "utf8");
    const {descriptor, errors} = parse(source); assert.deepEqual(errors, []);
    let script = descriptor.script.content;
    const imports = parseJs(script, {sourceType: "module"}).program.body.filter(node => node.type === "ImportDeclaration");
    const scope = {...history, ...notifications, emptyCursorPagination, createLatestRequest, ...dependencies};
    for(const declaration of imports) for(const binding of declaration.specifiers) {
        const key = binding.local.name;
        if(!(key in scope)) {
            if(/^[A-Z]/.test(key)) scope[key] = {};
            else if(key in Vue) scope[key] = Vue[key];
            else if(!["legibleFormatDate", "separatorNumber", "formatCurrencyTotals"].includes(key)) throw new Error(`Missing real dependency ${key}`);
        }
    }
    for(const declaration of imports.reverse()) script = script.slice(0, declaration.start) + script.slice(declaration.end);
    const result = new Function(...Object.keys(scope), script.replace("export default", "return"))(...Object.values(scope));
    result.render = render ? new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue) : () => null;
    return result;
}

function mountPanel(kind, overrides = {}, {embedded = true} = {}) {
    const calls = [], pending = [];
    const read = async (operation, options, signal) => {
        calls.push({operation, options: JSON.parse(JSON.stringify(options)), signal});
        return overrides[operation] ? overrides[operation](options, signal) : operation === "summary" ? {sales_count: 2} : list(options.id, kind);
    };
    const dependencies = {
        fetchCustomerHistory: (options, signal) => read("page", options, signal),
        fetchCustomerHistorySummary: (options, signal) => read("summary", options, signal),
        fetchCustomerNotifications: (options, signal) => read("page", options, signal),
        fetchCustomerNotification: (options, signal) => read("detail", options, signal),
        retryCustomerNotification: (options, signal) => read("retry", options, signal),
        document: {activeElement: null, getElementById: () => null}
    };
    const Component = component(kind === "history" ? "CustomerHistoryPanel.vue" : "CustomerNotificationsPanel.vue", dependencies);
    const props = Vue.reactive({customerId: 7, customer: identity(7), baseRoute: "/customers", active: false, canRetry: true, embedded});
    const renderer = Vue.createRenderer({
        createComment: text => ({text}), createText: text => ({text}), createElement: tag => ({tag, children: []}),
        insert(node, parent) {parent.children.push(node); node.parent = parent;},
        remove(node) {node.parent.children.splice(node.parent.children.indexOf(node), 1);},
        setText(node, text) {node.text = text;}, setElementText(node, text) {node.text = text;},
        parentNode: node => node.parent, nextSibling: () => null, patchProp() {}
    });
    let vm;
    const app = renderer.createApp({render: () => Vue.h(Component, {...props, ref: value => {vm = value;}})});
    app.mount({children: []});
    return {get vm() {return vm;}, props, calls, pending, close() {app.unmount();}};
}

for(const kind of ["history", "notifications"]) {
    test(`${kind}: montar inactivo no consulta; volver conserva filtros, cursor y página sin lecturas ocultas`, async () => {
        const env = mountPanel(kind);
        assert.equal(env.calls.length, 0);
        env.props.active = true; await flush();
        assert.equal(env.calls.length, 1);
        env.vm.draft = kind === "history" ? {...history.defaultCustomerHistoryFilters(), type: "sales"} : {...notifications.defaultCustomerNotificationFilters(), status: "failed"};
        await env.vm.applyFilters();
        const cursor = `/customers/7/${kind}?cursor=opaque-current`;
        await env.vm.loadPage(cursor);
        const applied = structuredClone(Vue.toRaw(env.vm.applied));
        const draft = structuredClone(Vue.toRaw(env.vm.draft));
        const page = env.vm.page;
        const count = env.calls.length;
        env.props.active = false; await flush();
        assert.equal(env.calls.length, count);
        env.props.active = true; await flush();
        assert.equal(env.calls.length, count, "una pestaña cargada no vuelve a consultar al revelarla");
        assert.deepEqual(Vue.toRaw(env.vm.applied), applied);
        assert.deepEqual(Vue.toRaw(env.vm.draft), draft);
        assert.equal(env.vm.lastLink, cursor);
        assert.equal(env.vm.page, page);
        env.close();
    });

    test(`${kind}: salir aborta la lectura y una respuesta tardía no se publica; reanuda el cursor pendiente`, async () => {
        const response = deferred(); let requests = 0;
        const env = mountPanel(kind, {page: options => ++requests === 1 ? list(options.id, kind) : requests === 2 ? response.promise : list(options.id, kind)});
        env.props.active = true; await flush();
        const cursor = `/customers/7/${kind}?cursor=pending`;
        const reading = env.vm.loadPage(cursor);
        const ticket = env.calls.at(-1);
        env.props.active = false; await flush();
        assert.equal(ticket.signal.aborted, true);
        response.resolve({...list(7, kind), page: {...list(7, kind).page, data: [{id: 999, type: "sales"}]}});
        await reading; await flush();
        assert.equal(env.vm.page.data.some(item => item.id === 999), false);
        const count = env.calls.length;
        env.props.active = true; await flush();
        assert.equal(env.calls.length, count + 1);
        assert.equal(env.calls.at(-1).options.link, cursor);
        assert.equal(env.vm.lastLink, cursor);
        env.close();
    });

    test(`${kind}: cambiar de cliente oculta datos anteriores y cerrar cancela la última lectura`, async () => {
        const first = deferred(), second = deferred();
        const env = mountPanel(kind, {page: options => options.id === 7 ? first.promise : second.promise});
        env.props.active = true; await flush();
        const old = env.calls[0];
        env.props.customerId = 8; env.props.customer = identity(8); await flush();
        assert.equal(old.signal.aborted, true);
        assert.deepEqual(env.vm.page.data, []);
        assert.equal(env.vm.identity.id, 8);
        first.resolve(list(7, kind)); await flush();
        assert.deepEqual(env.vm.page.data, []);
        assert.equal(env.vm.identity.id, 8);
        const current = env.calls.at(-1);
        env.close(); assert.equal(current.signal.aborted, true);
        second.resolve(list(8, kind)); await flush();
    });
}

test("historial sólo consulta el resumen al pedirlo y descarta el resumen oculto hasta reanudar", async () => {
    const first = deferred(); let summaries = 0;
    const env = mountPanel("history", {summary: () => ++summaries === 1 ? first.promise : {sales_count: 3}}, {embedded: false});
    env.props.active = true; await flush();
    assert.equal(env.calls.filter(call => call.operation === "summary").length, 0);
    const reading = env.vm.toggleSummary();
    const summaryCall = env.calls.at(-1);
    env.props.active = false; await flush();
    assert.equal(summaryCall.signal.aborted, true);
    first.resolve({sales_count: 999}); await reading; await flush();
    assert.equal(env.vm.summary, null);
    assert.equal(summaries, 1);
    env.props.active = true; await flush();
    assert.equal(summaries, 2); assert.equal(env.vm.summary.sales_count, 3);
    assert.equal(env.calls.filter(call => call.operation === "page").length, 1);
    env.close();
});

test("salir mientras se reintenta cancela la publicación; volver refresca el cursor sin repetir PATCH", async () => {
    const retry = deferred();
    const env = mountPanel("notifications", {retry: () => retry.promise});
    env.props.active = true; await flush();
    const cursor = "/customers/7/notifications?cursor=current";
    await env.vm.loadPage(cursor);
    const operation = env.vm.retryNotification({id: 1, can_retry: true});
    const mutation = env.calls.at(-1);
    assert.equal(mutation.operation, "retry");
    env.props.active = false; await flush();
    assert.equal(mutation.signal.aborted, true);
    retry.resolve({id: 1}); await operation; await flush();
    assert.equal(env.vm.feedback, "");
    assert.equal(env.calls.filter(call => call.operation === "retry").length, 1);
    env.props.active = true; await flush();
    assert.equal(env.calls.at(-1).operation, "page");
    assert.equal(env.calls.at(-1).options.link, cursor);
    assert.equal(env.calls.filter(call => call.operation === "retry").length, 1);
    env.close();
});

test("el historial embedded no consulta ni reanuda resumen aunque se invoquen los controles anteriores", async () => {
    const env = mountPanel("history");
    env.props.active = true; await flush();
    await env.vm.toggleSummary(); await env.vm.loadSummary();
    assert.equal(env.calls.some(call => call.operation === "summary"), false);
    env.vm.summaryInterrupted = true; env.vm.summaryVisible = true;
    env.props.active = false; await flush(); env.props.active = true; await flush();
    assert.equal(env.calls.some(call => call.operation === "summary"), false);
    assert.equal(env.calls.filter(call => call.operation === "page").length, 1);
    env.close();
});

test("los paneles embedded mantienen filtros sin Actualizar, rango ni resumen; el historial de Ventas conserva sus controles", async () => {
    const FgButton = {render() {return Vue.h("button", this.$attrs, this.$slots.default?.());}};
    const SearchButton = {render() {return Vue.h("button", this.$attrs, "Buscar");}};
    const FgField = {props: ["label", "inputId"], render() {return Vue.h("label", {}, [this.label, this.$slots.default?.({id: this.inputId, invalid: false})]);}};
    const FgSelect = {render: () => Vue.h("select")};
    const RecordListSection = {render() {return Vue.h("section", {}, [this.$slots.table?.(), this.$slots.footer?.()]);}};
    const dependencies = {FgButton, SearchButton, FgField, FgSelect, RecordListSection,
        CustomerHistoryTable: {props: ["compact"], render() {return Vue.h("table", {"data-compact": String(this.compact)});}},
        CustomerNotificationsTable: {props: ["compact"], render() {return Vue.h("table", {"data-compact": String(this.compact)});}},
        legibleFormatDate: ({dateString}) => dateString};
    const History = component("CustomerHistoryPanel.vue", dependencies, true);
    History.created = function() {this.range = {from: "2026-09-03", to: "2026-12-03"};};
    const Notifications = component("CustomerNotificationsPanel.vue", dependencies, true);
    const render = (Panel, embedded) => renderToString(Vue.createSSRApp({render: () => Vue.h(Panel, {customerId: 7, customer: identity(7), active: false, embedded})}));
    const embeddedHistory = await render(History, true);
    const embeddedNotifications = await render(Notifications, true);
    for(const html of [embeddedHistory, embeddedNotifications]) {
        assert.match(html, /Buscar/); assert.match(html, /Limpiar filtros/);
        assert.doesNotMatch(html, /Actualizar|Ver resumen del periodo|Resumen del periodo|2026-09-03|2026-12-03/);
    }
    assert.match(embeddedHistory, /Periodo/); assert.match(embeddedHistory, /Actividad/);
    assert.match(embeddedHistory, /data-compact="true"/);
    assert.match(embeddedNotifications, /Estado/); assert.match(embeddedNotifications, /Tipo de notificación/);
    assert.match(embeddedNotifications, /data-compact="true"/);
    const sales = await render(History, false);
    assert.match(sales, /Actualizar historial/); assert.match(sales, /Ver resumen del periodo/);
    assert.match(sales, /data-compact="false"/);
    assert.match(sales, /2026-09-03 – 2026-12-03/);
});
