import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import {parse as parseScript} from "@babel/parser";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {LatestListRequestMixin, createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {cursorRequest, emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";

const source = readFileSync(new URL("../../resources/js/System/Pages/Sales/sales/list.vue", import.meta.url), "utf8");
const deferred = () => {let resolve; const promise = new Promise(yes => {resolve = yes;}); return {promise, resolve};};
const sale = overrides => ({id: 8, status: "active", serie_sequential: "BV1-8", holder: {name: "Cliente"}, total: 25, currency: {sign: "S/"}, ...overrides});
const ok = data => ({bool: true, data: {bool: true, ...data}});

function environment({confirm = async () => true, patch = async () => ok({sale: sale({status: "canceled"}), msg: "Venta anulada. El stock no fue modificado. La anulación no registra una devolución de dinero en caja."}), get = async () => ({bool: true, data: {...emptyCursorPagination(), data: [sale({status: "canceled"})], count: 1, per_page: 10}})} = {}) {
    const script = parse(source).descriptor.script.content.replace(/^import .*;\s*$/gm, "").replace("export default", "return");
    const reads = [], writes = [], confirmations = [], notifications = [], modals = [], loaders = [], focused = [];
    const modal = {classList: {contains: () => false}, querySelector: () => ({focus: () => focused.push("modal-close")})};
    const dependencies = {
        window: {location: {origin: "http://alpha.localhost"}}, document: {getElementById: () => modal},
        LatestListRequestMixin, emptyCursorPagination, cursorRequest, InitialPageMixin: {}, createOptionSearch: () => ({}), navbarItem() {}, SearchInput: {}, ListOrderSelect: {}, TableActionsDropdown: {}, SaleRefundModal: {},
        Constants: {generalConfig: {forms: {classes: {title: []}, errors: {labels: {required: "Obligatorio"}}}, messages: {errorValidate: "Revisa los datos"}}},
        Utils: {uuid: () => "sale-modal", isDefined: ({value}) => value !== null && value !== undefined && value !== "", cloneJson: value => structuredClone(value), separatorNumber: value => Number(value || 0).toFixed(2), truncate: ({value}) => value, diffDaysLegible: () => "Hoy", legibleFormatDate: () => "Hoy"},
        DateUtils: {getCurrentDate: () => "2026-12-04"},
        Requests: {config: ({type} = {}) => type === "list" ? "/sales/list" : ({routes: {initParams: "/sales/init-params", list: "/sales/list", cancel: "/sales"}}), emptyPagination: () => ({data: [], links: []}), valid: ({result}) => Boolean(result?.bool && result?.data?.bool),
            get: async options => {reads.push(options); return get(options);}, patch: async options => {writes.push(options); return patch(options);}},
        Alerts: {confirmAction: async options => {confirmations.push(options); return confirm(options);}, toastrs: options => notifications.push(options), modals: options => modals.push(options), swals: options => loaders.push(options), tooltips() {}, showFiltersCleared() {}}
    };
    const component = new Function(...Object.keys(dependencies), script)(...Object.values(dependencies));
    const vm = {...component.data.call({defaultFilters: component.methods.defaultFilters}), entityListRequest: createLatestRequest(), beginEntityListRequest() {return this.entityListRequest.start();}, $refs: {}, $nextTick: async callback => callback?.()};
    for(const [key, value] of Object.entries(component.methods)) vm[key] = value.bind(vm);
    for(const [key, getter] of Object.entries(component.computed)) Object.defineProperty(vm, key, {get: () => getter.call(vm)});
    return {vm, component, reads, writes, confirmations, notifications, modals, loaders, modal, focused};
}

async function renderPage(state = {}) {
    const {component} = environment();
    const render = new Function("Vue", compile(parse(source).descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const blank = {render: () => null};
    const slot = {render() {return Vue.h("div", [this.$slots.default?.(), this.$slots.actions?.(), this.$slots.extraGroupAppend?.()]);}};
    const Page = {...component, mixins: [], render, data: () => ({...component.data.call({defaultFilters: component.methods.defaultFilters}), initialLoading: false, remoteOptions: {customers: {loading: false}}, ...state}), components: Object.fromEntries(["FgPageHeader", "InitialLoadTransition", "PageSkeleton", "FgEmptyState", "FgResponsiveFilters", "InputSlot", "FgSelect", "SearchInput", "InputDate", "FgListLoading", "StatusBadge", "ResponsiveTable", "Paginator", "PrintSale", "InputText", "SaleRefundModal"].map(name => [name, blank]))};
    Object.assign(Page.components, {FgPageHeader: slot, InitialLoadTransition: slot, ResponsiveTable: slot, TableActionsDropdown: slot, PrintSale: slot});
    return renderToString(Vue.createSSRApp(Page));
}

test("list capabilities deny by default and refresh actor/policy values from initParams", async () => {
    const config = {actions: {create: false, cancel: true}, cancellationPolicy: {restoreStock: true, automaticRefund: false}, branches: {records: []}, salesHeader: {statuses: []}};
    const {vm} = environment({get: async () => ok({config})});
    assert.deepEqual(vm.actions, {create: false, cancel: false, refund: false});
    assert.equal(await vm.initParams({}), true);
    assert.deepEqual(vm.actions, {create: false, cancel: true, refund: false});
    assert.deepEqual(vm.cancellationPolicy, {restoreStock: true, automaticRefund: false});
    config.actions = {}; config.cancellationPolicy = {};
    await vm.initParams({});
    assert.deepEqual(vm.actions, {create: false, cancel: false, refund: false});
    assert.equal(vm.cancellationPolicy.restoreStock, false);
});

test("readers, closed records and disposed pages cannot request a cancellation", async () => {
    const env = environment();
    assert.equal(await env.vm.cancelRecord({record: sale()}), false);
    env.vm.actions.cancel = true;
    assert.equal(await env.vm.cancelRecord({record: sale({status: "canceled"})}), false);
    env.component.beforeUnmount.call(env.vm);
    assert.equal(await env.vm.cancelRecord({record: sale()}), false);
    assert.equal(env.confirmations.length, 0); assert.equal(env.writes.length, 0);
});

test("confirmation uses plain text, the stock policy and explicit no-refund warning without hiding detail", async () => {
    for(const restoreStock of [false, true]) {
        const env = environment({confirm: async () => false});
        env.vm.actions.cancel = true; env.vm.cancellationPolicy.restoreStock = restoreStock;
        assert.equal(await env.vm.cancelRecord({record: sale({serie_sequential: "<sale>"})}), false);
        const options = env.confirmations[0];
        assert.equal(options.actionIcon, "warning"); assert.equal(options.confirmTone, "danger");
        assert.equal("html" in options, false);
        assert.match(options.text, /<sale>/);
        assert.match(options.text, /no registra una devolución de dinero en caja/);
        assert.match(options.text, restoreStock ? /se repondrán/ : /stock no se modificará/);
        assert.deepEqual(env.modals, []); assert.deepEqual(env.writes, []);
        assert.equal(env.vm.cancelPending, false);
    }
});

test("one pending confirmation blocks duplicates and stale/revoked confirmations never write", async () => {
    for(const stale of ["none", "record", "permission", "unmount"]) {
        const decision = deferred(), env = environment({confirm: () => decision.promise});
        env.vm.actions.cancel = true;
        const pending = env.vm.cancelRecord({record: sale()});
        assert.equal(env.vm.cancelPending, true);
        assert.equal(await env.vm.cancelRecord({record: sale({id: 99})}), false);
        assert.equal(env.confirmations.length, 1);
        if(stale === "record") env.vm.forms.entity.createUpdate.extras.modals.actions.data = sale({id: 99});
        if(stale === "permission") env.vm.actions.cancel = false;
        if(stale === "unmount") env.component.beforeUnmount.call(env.vm);
        decision.resolve(true);
        await pending;
        assert.equal(env.writes.length, stale === "none" ? 1 : 0);
        assert.equal(env.vm.cancelPending, false);
    }
});

test("a server rejection preserves the detail, contact draft, filters and current page", async () => {
    const env = environment({patch: async () => ({bool: false, code: 422, data: {bool: false, msg: "La venta ya no está activa."}})});
    env.vm.actions.cancel = true; env.modal.classList.contains = () => true;
    const detail = {...sale(), whatsapp: "51999999999", email: "qa@example.test"};
    env.vm.forms.entity.createUpdate.extras.modals.actions.data = detail;
    env.vm.activeListUrl = "/sales/list?cursor=page-four";
    env.vm.lists.entity.appliedFilters = {branch: {code: 2}, status: {code: "active"}};
    assert.equal(await env.vm.cancelEntity({}), false);
    assert.equal(env.vm.forms.entity.createUpdate.extras.modals.actions.data, detail);
    assert.equal(env.vm.activeListUrl, "/sales/list?cursor=page-four");
    assert.equal(env.reads.length, 0); assert.equal(env.modals.length, 0);
    assert.match(env.notifications[0].subtitle, /ya no está activa/);
    assert.deepEqual(env.focused, ["modal-close"]);
    assert.equal(env.loaders.at(-1).show, false); assert.equal(env.vm.cancelPending, false);
});

test("an uncertain request releases loader and pending guard without false success or closing detail", async () => {
    const env = environment({patch: async () => {throw Error("Network interrupted");}});
    env.vm.actions.cancel = true; env.vm.forms.entity.createUpdate.extras.modals.actions.data = sale();
    assert.equal(await env.vm.cancelEntity({}), false);
    assert.equal(env.vm.forms.entity.createUpdate.extras.modals.actions.data.status, "active");
    assert.equal(env.vm.cancelPending, false); assert.equal(env.loaders.at(-1).show, false);
    assert.match(env.notifications[0].subtitle, /Revisa el estado de la venta antes/);
    assert.deepEqual(env.modals, []); assert.equal(env.reads.length, 0);
});

test("successful cancellation uses actual response and reloads the same filtered page without another write", async () => {
    const env = environment({patch: async () => ok({sale: sale({status: "canceled", stock_restored_on_cancellation: true}), msg: "Productos devueltos al stock. La anulación no registra una devolución de dinero en caja."})});
    env.vm.actions.cancel = true;
    env.vm.forms.entity.createUpdate.extras.modals.actions.data = {...sale(), email: "qa@example.test"};
    env.vm.activeListUrl = "/sales/list?cursor=page-four";
    const filters = {branch: {code: 2}, status: {code: "active"}};
    env.vm.lists.entity.appliedFilters = filters;
    assert.equal(await env.vm.cancelEntity({}), true);
    assert.equal(env.writes.length, 1); assert.equal(env.writes[0].id, 8);
    assert.equal(env.reads[0].route, "/sales/list");
    assert.equal(env.reads[0].data.cursor, "page-four");
    assert.equal(env.reads[0].data.branch_id, 2);
    assert.equal(env.reads[0].data.status, "active");
    assert.equal(env.reads[0].data.pagination, "cursor");
    assert.equal(env.vm.lists.entity.appliedFilters, filters);
    const detail = env.vm.forms.entity.createUpdate.extras.modals.actions.data;
    assert.equal(detail.status, "canceled"); assert.equal(detail.email, "qa@example.test");
    assert.equal(detail.stock_restored_on_cancellation, true);
    assert.match(env.notifications[0].subtitle, /Productos devueltos/);
    assert.equal(await env.vm.cancelEntity({}), false); assert.equal(env.writes.length, 1);
});

test("list and detail show no cancellation or normal-sale link to a reader; busy controls retain their geometry", async () => {
    const env = environment();
    env.vm.lists.entity.records = {...emptyCursorPagination(), count: 1, data: [sale()], per_page: 10};
    env.vm.forms.entity.createUpdate.extras.modals.actions.data = sale();
    const state = {lists: env.vm.lists, forms: env.vm.forms};
    const readOnly = await renderPage(state);
    assert.doesNotMatch(readOnly, /Anular venta|href="\/sales\/create"/);
    const operator = await renderPage({...state, actions: {create: true, cancel: true}});
    assert.match(operator, /Anular venta/); assert.match(operator, /href="\/sales\/create"/);
    const busy = await renderPage({...state, actions: {create: false, cancel: true}, cancelPending: true});
    assert.match(busy, /class="fg-menu__item" disabled[^>]*>Anular venta/);
    assert.match(busy, /class="fg-button fg-button--link fg-icon-danger"[^>]*disabled/);
    const closed = await renderPage({...state, actions: {create: false, cancel: true}, forms: {...env.vm.forms, entity: {createUpdate: {extras: {modals: {actions: {id: "closed", data: sale({status: "canceled"})}}}}}}, lists: {entity: {...env.vm.lists.entity, records: {...emptyCursorPagination(), count: 1, data: [sale({status: "canceled"})], per_page: 10}}}});
    assert.doesNotMatch(closed, />Anular venta</); assert.match(closed, /no registra una devolución de dinero en caja/);
});

test("shared confirmation tone is opt-in and preserves existing normal/export confirmations", async () => {
    const alerts = readFileSync(new URL("../../resources/js/System/Helpers/Alerts.js", import.meta.url), "utf8");
    const declaration = parseScript(alerts, {sourceType: "module"}).program.body.find(node => node.type === "FunctionDeclaration" && node.id.name === "actionConfirmation");
    const calls = [];
    const confirm = new Function("Swal", "document", "SWAL_INSTANT_TRANSITION", "feedbackIconHtml", "escapeFeedbackText", `return ${alerts.slice(declaration.start, declaration.end)};`)({fire: options => {calls.push(options); return Promise.resolve({isConfirmed: true});}}, {body: {}}, {}, type => `<img data-icon="${type}">`, value => value);
    await confirm({actionIcon: "warning", confirmTone: "danger", confirmButtonText: "Anular venta"});
    assert.equal(calls[0].customClass.confirmButton, "fg-button fg-button--danger");
    assert.match(calls[0].iconHtml, /warning/);
    await confirm({actionIcon: "export", showConfirmIcon: false});
    assert.equal(calls[1].customClass.confirmButton, "fg-button");
    await confirm({confirmButtonText: "Guardar"});
    assert.equal(calls[2].customClass.confirmButton, "fg-button");
});
