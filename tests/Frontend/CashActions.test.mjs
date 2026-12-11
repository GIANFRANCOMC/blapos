import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test, {beforeEach, afterEach} from "node:test";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {compile} from "@vue/compiler-dom";
import {parse, compileScript} from "@vue/compiler-sfc";
import CashActionsMixin, {projectCashActions, canUseCashAction} from "../../resources/js/System/Pages/Finance/cash_shared/cashActions.js";
import * as Numbers from "../../resources/js/Shared/Numbers.js";
import {emptyCursorPagination, cursorRequest} from "../../resources/js/System/Helpers/CursorPagination.js";
import {cashRegisterTabs} from "../../resources/js/System/Pages/Finance/cash_registers/cashRegisterWorkspace.js";
import * as CashForms from "../../resources/js/System/Pages/Finance/cash_shared/cashForms.js";
import * as CashInventoryCount from "../../resources/js/System/Pages/Finance/cash_registers/cashInventoryCount.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {newCashExpenseForm} from "../../resources/js/System/Pages/Finance/cash_shared/cashForms.js";
import {cashFormValidation} from "./support/cashFormValidation.mjs";

const base = "resources/js/System/";
const all = () => ({view: true, history: true, create: true, operate: true, export: true});
const Pass = {inheritAttrs: false, render() {return Vue.h("div", {}, this.$slots.default?.());}};
const deferred = () => {let resolve; const promise = new Promise(done => {resolve = done;}); return {promise, resolve};};
let originalDocument, originalWindow;
beforeEach(() => {originalDocument = globalThis.document; originalWindow = globalThis.window; globalThis.document = {getElementById: id => ({id}), querySelector: () => null}; globalThis.window = {bootstrap: {Modal: {getInstance: () => ({hide() {}}), getOrCreateInstance: () => ({hide() {}})}}};});
afterEach(() => {globalThis.document = originalDocument; globalThis.window = originalWindow;});

function component(path, dependencies = {}) {
    const source = readFileSync(new URL("../../" + path, import.meta.url), "utf8");
    const descriptor = path.endsWith(".vue") ? parse(source, {filename: path}).descriptor : null;
    const script = descriptor?.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}).content : descriptor?.script.content || source;
    const scope = {...cashFormValidation, presentFormErrors: async () => {}, ...dependencies};
    const code = script.replace(/import\s+([\s\S]*?)\s+from\s+["']([^"']+)["'];?/g, (_all, specifier, module) => {
        const names = specifier.trim().startsWith("{") ? specifier.replace(/[{}]/g, "").split(",") : [specifier.replace(/^\* as\s+/, "")];
        for(const name of names) {const [original, alias = original] = name.trim().split(/\s+as\s+/); scope[alias] ??= module === "vue" ? Vue[original] : Pass;}
        return "";
    }).replace(/^import\s+["'][^"']+["'];?\s*$/gm, "").replace("export default", "return");
    const result = new Function(...Object.keys(scope), code)(...Object.values(scope));
    if(descriptor && !descriptor.scriptSetup) result.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return result;
}

function page(kind, overrides = {}) {
    const calls = [];
    const Requests = {
        config: ({entity}) => ({routes: Object.fromEntries(["initParams", "list", "store", "consult", "open", "close", "export"].map(key => [key, `/${entity}/${key}`]))}),
        valid: ({result}) => result?.bool === true,
        get: async request => {calls.push(["get", request]); return {bool: true, data: {config: {}, data: {}}};},
        post: async request => {calls.push(["post", request]); return {bool: false, data: {msg: "Revisa los datos."}};},
        patch: async request => {calls.push(["patch", request]); return {bool: false, data: {msg: "Revisa los datos."}};},
        download: async request => {calls.push(["download", request]); return {bool: true};}, ...overrides.Requests
    };
    const Alerts = {toastrs() {}, swals() {}, confirmAction: async () => {calls.push(["confirm"]); return true;}, ...overrides.Alerts};
    const FgButton = component(base + "Components/Figma/FgButton.vue");
    const FgPageHeader = component(base + "Components/Figma/FgPageHeader.vue");
    const FgEmptyIllustration = component(base + "Components/Figma/FgEmptyIllustration.vue");
    const FgEmptyState = component(base + "Components/Figma/FgEmptyState.vue", {FgEmptyIllustration});
    const FgListLoading = component(base + "Components/Figma/FgListLoading.vue", {loadingIcon: "/spinner.svg"});
    const RecordListStateRow = component(base + "Components/Generics/RecordListStateRow.vue", {FgButton, FgEmptyState, FgListLoading});
    const RecordListSection = component(base + "Components/Generics/RecordListSection.vue", {separatorNumber: Numbers.separatorNumber});
    const dependencies = {Requests, Alerts, Utils: Numbers, FgButton, FgPageHeader, FgEmptyState, FgListLoading, RecordListStateRow, RecordListSection,
        ...CashInventoryCount, CashActionsMixin, InitialPageMixin: {data: () => ({initialLoading: false})}, emptyCursorPagination, cursorRequest, cashRegisterTabs, newCashExpenseForm,
        showModalWithFocusReturn: element => calls.push(["modal", element.id]), clearModalFocusReturn() {}, navbarItem() {}, bootstrap: globalThis.window.bootstrap};
    dependencies.CashPageMixin = component(base + "Pages/Finance/cash_shared/CashPageMixin.js", dependencies);
    const Main = component(base + `Pages/Finance/${kind}/main.vue`, dependencies);
    const parts = value => [...(value.mixins || []).flatMap(parts), value];
    const context = actions => {
        const vm = {$options: Main};
        for(const part of parts(Main)) for(const [key, method] of Object.entries(part.methods || {})) vm[key] = method.bind(vm);
        for(const part of parts(Main)) Object.assign(vm, part.data?.call(vm) || {});
        for(const part of parts(Main)) for(const [key, getter] of Object.entries(part.computed || {})) Object.defineProperty(vm, key, {get: () => getter.call(vm), configurable: true});
        vm.cashActions = projectCashActions(actions); vm.initialLoading = false;
        return vm;
    };
    const register = {id: 1, name: "Caja Centro", code: "CENTRO", status: "active", is_open: true, open_session: {id: 21, expected_amount: 25}, current_amount: 25};
    const render = async (actions, {empty = false, initialLoading = false, tabs = null} = {}) => {
        const Actual = {...Main, data() {
            const own = Main.data.call(this), rows = empty ? [] : [register];
            return {...own, cashActions: projectCashActions(actions), initialLoading,
                options: {tabs: tabs || {history: actions?.history === true}, registers: rows, branches: [], paymentMethods: [], statuses: [], movementTypes: [], cashSessions: [], currencies: [], categories: [], users: []},
                activeWorkspace: "registers", workspaceVisited: {registers: true}, selectedRegisterId: 1, registers: rows,
                expenses: {...emptyCursorPagination(), data: empty ? [] : [{id: 5, concept: "Movilidad", expense_date: "2026-12-03", amount: 12, status: "active"}]}};
        }};
        const app = Vue.createSSRApp(Actual), warnings = [];
        app.component("InitialLoadTransition", Pass);
        app.config.warnHandler = warning => warnings.push(warning);
        const html = await renderToString(app); assert.deepEqual(warnings, []);
        return html;
    };
    return {Main, calls, context, render};
}

function expensePanel(actions = {}, overrides = {}) {
    const calls = [], modalCalls = [], Alerts = {toastrs() {}, confirmAction: async () => {calls.push(["confirm"]); return true;}, ...overrides.Alerts};
    const options = {actions, branches: [], statuses: [], cashSessions: [], currencies: [], categories: [], users: []};
    const dependencies = {Alerts, ...CashForms, FgField: {props: ["label"], render() {return Vue.h("div", {}, [this.label, this.$slots.default?.({id:"test-field", describedBy:null, invalid:false})]);}}, RecordListSection: {render() {return Vue.h("section", {}, [this.$slots.table?.(), this.$slots.footer?.()]);}}, emptyCursorPagination, createLatestRequest, separatorNumber: Numbers.separatorNumber, formatCurrencyAmount: Numbers.formatCurrencyAmount,
        emptyCashRecordFilters: () => ({search: "", status: "", date_from: "", date_to: "", branch_id: null, cash_source: ""}),
        fetchCashRecordOptions: async () => options, fetchCashRecordPage: async () => emptyCursorPagination(),
        storeCashRecord: async request => {calls.push(["post", request]); return {data: {id: 5}};},
        cancelCashRecord: async request => {calls.push(["patch", request]); return {data: {id: request.expenseId}};},
        downloadCashRecords: async request => {calls.push(["download", request]);},
        cashHistoryError: () => "No pudimos consultar los gastos.", cashHistoryFilterErrors: () => ({}),
        beginFormValidation: async () => ({active: true, close: async () => {}, showErrors: async () => ({})}), focusValidationField() {}, ...overrides.dependencies};
    const Main = component(base + "Pages/Finance/cash_registers/CashRegisterRecordsPanel.vue", dependencies);
    function context() {
        const vm = {resource: "miscExpenses", active: true, registerId: null, baseRoute: "/cash-registers", sourceOptions: [], sourceBusy: false, expenseCreateAvailable: false,
            $emit() {}, $refs: {transaction: {open: async value => {modalCalls.push(["open", value]); return true;}, close: async value => {modalCalls.push(["close", value]);}, focusField: value => modalCalls.push(["focus", value])}}, $nextTick: async callback => {callback?.();}};
        for(const [key, method] of Object.entries(Main.methods)) vm[key] = method.bind(vm);
        Object.assign(vm, Main.data.call(vm), {options, optionsReady: true});
        for(const [key, getter] of Object.entries(Main.computed)) Object.defineProperty(vm,key,{get:()=>getter.call(vm),configurable:true});
        return vm;
    }
    async function render({empty = false, initializing = false, resource = "miscExpenses", records = null} = {}) {
        const Actual = {...Main, watch: {}, data() {return {...Main.data.call(this), options, optionsReady: !initializing,
            page: {...emptyCursorPagination(), data: empty ? [] : records || [{id: 5, concept: "Movilidad", expense_date: "2026-12-03", amount: 12, status: "active"}]}};}};
        Actual.components = {...Main.components, FgButton: component(base + "Components/Figma/FgButton.vue")};
        const app = Vue.createSSRApp(Actual, {resource, active: true}); const warnings=[]; app.config.warnHandler=w=>warnings.push(w);
        const html=await renderToString(app); assert.deepEqual(warnings,[]); return html;
    }
    return {Main, calls, modalCalls, context, render};
}

test("las capacidades de caja sólo admiten booleanos true del actor actual", () => {
    for(const value of [null, undefined, {}, [], {view: 1, history: "true", create: "true", operate: 1, export: "1"}]) assert.deepEqual(projectCashActions(value), {view: false, history: false, create: false, operate: false, export: false});
    const vm = {cashActions: all()};
    assert.equal(canUseCashAction(vm, "create"), true);
    assert.equal(canUseCashAction(vm, "delete"), false);
    for(const property of ["initialLoading", "initError", "pageDisposed"]) assert.equal(canUseCashAction({...vm, [property]: true}, "operate"), false);
    assert.equal(canUseCashAction({...vm, loadErrors: {init: true}}, "export"), false);
});

for(const kind of ["cash_registers"]) {
    test(`${kind}: consulta simple, metadata ausente e inicialización no montan acciones ni formularios`, async () => {
        const env = page(kind);
        for(const actions of [undefined, {}, {create: "true", operate: 1, export: "1"}]) {
            for(const empty of [false, true]) {
                const html = await env.render(actions, {empty});
                for(const text of ["Agregar caja", "Abrir caja", "Arqueo y cierre", "Confirmar cierre", "Registrar movimiento", "Generando reporte", "Registrar gasto", "Anular gasto"]) assert.ok(!html.includes(text), `${kind}: acción inesperada ${text}`);
                assert.ok(!html.includes('class="modal-content"'), "los marcos Bootstrap pueden permanecer, pero no el formulario sin permiso");
            }
        }
        const initializing = await env.render(all(), {initialLoading: true});
        assert.ok(!initializing.includes('class="modal-content"'));
    });
}

test("Gestión de cajas retira el alta y conserva sólo la operación autorizada", async () => {
    const env = page("cash_registers"), creator = await env.render({create: true}), operator = await env.render({operate: true});
    assert.ok(!creator.includes("Agregar caja")); assert.ok(!creator.includes("Arqueo y cierre")); assert.ok(creator.includes("Gestión de cajas")); assert.equal(env.Main.methods.submitRegister, undefined);
    assert.ok(operator.includes("Arqueo y cierre")); assert.ok(operator.includes("Confirmar cierre")); assert.ok(!operator.includes("Agregar caja"));
    assert.ok(operator.slice(0, operator.indexOf('</thead>')).includes('Sesión actual'));
    assert.ok(!operator.slice(0, operator.indexOf('</thead>')).includes('Esperado'), 'operar muestra el estado del turno sin inventar saldos del directorio');
});

test("Cajas conserva consulta histórica sin exponer saldos ni operación y protege el evento directo", async () => {
    const env = page("cash_registers"), historical = await env.render({history: true});
    assert.match(historical, /Ver ficha/); assert.doesNotMatch(historical, /Sesión actual|Esperado|Arqueo y cierre|Abrir caja|Agregar caja/);
    const reader = await env.render({view: true}); assert.match(reader, /Esperado/); assert.doesNotMatch(reader, />Aperturas y cierres<|Arqueo y cierre/);
    const vm = env.context({}), opened = []; vm.$refs = {detail: {open: (...args) => opened.push(args)}}; vm.registers = [{id: 7}];
    vm.openDetail({id: 7}); assert.deepEqual(opened, []);
    vm.options.tabs = {history: true}; vm.openDetail({id: 8}); assert.deepEqual(opened, []); vm.openDetail({id: 7}); assert.equal(opened.length, 1);
});

test("Resumen independiente permite abrir ficha sin conceder saldos generales ni operar", async () => {
    const html = await page('cash_registers').render({}, {tabs: {summary: true}});
    assert.match(html, /Ver ficha/); assert.doesNotMatch(html, /Sesión actual|Esperado|Arqueo y cierre|Abrir caja|Agregar caja/);
});

test("Gastos distingue crear de anular y no muestra acciones vacías al lector", async () => {
    const env = expensePanel({create: true}), creator = await env.render(), operator = await expensePanel({operate: true}).render();
    assert.ok(creator.includes("Registrar gasto")); assert.ok(!creator.includes("Anular gasto"));
    assert.ok(operator.includes("Anular gasto")); assert.ok(!operator.includes("Registrar gasto"));
    assert.ok(!(await expensePanel({}).render()).includes('class="fg-cash-table__actions"'));
});

test("Movimientos presenta el reembolso por su origen y conserva el tipo genérico de otros retiros", async () => {
    const html = await expensePanel({}).render({resource: "movements", records: [
        {id: 6, movement_type: "withdrawal", origin_type: "sale_refund", movement_label: "Reembolso", amount: "-12.345", occurred_at: "2026-12-04T12:00:00", reference: "Refund UUID"},
        {id: 7, movement_type: "income", origin_type: "cash_manual", amount: "5.00", occurred_at: "2026-12-04T12:01:00", reference: "Ingreso manual"}
    ]});
    assert.match(html, />Reembolso</); assert.match(html, />Ingreso</); assert.match(html, /Refund UUID/);
    assert.doesNotMatch(html, /Ver gasto|Anular gasto/);
});

test("un evento directo sin permiso no abre modales ni ejecuta POST, PATCH, preparación o descarga", async () => {
    const env = page("cash_registers"), vm = env.context({});
    for(const type of ["register", "open", "close", "unknown"]) await vm.openModal(type, {id: 4});
    for(const name of ["submitOpen", "submitClose", "prepareClose"]) await vm[name]();
    vm.fillInventoryCountWithSystemStock(); vm.showModal("cashRegisterModal");
    assert.deepEqual(env.calls, []);
    const expenseEnv = expensePanel(), expense = expenseEnv.context();
    expense.openEditor(); expense.editing = true; await expense.saveRecord(); await expense.cancelExpense({id: 5, status: "active"});
    assert.deepEqual(expenseEnv.calls, []);
});

test("las acciones autorizadas conservan payloads y rutas existentes", async () => {
    const env = page("cash_registers"), vm = env.context(all());
    await vm.openModal("register"); assert.deepEqual(env.calls, [], "la creación de cajas ya pertenece a Sucursales");
    vm.forms.open = {cash_register: {id: 7}, opening_amount: "20.50", observation: "Fondo"}; await vm.submitOpen();
    assert.equal(env.calls.shift()[1].route, vm.sessionConfig.routes.open);
    vm.closePreviewOpen = true;
    vm.forms.close = {cash_session_id: 21, expected_amount: 25, payments: [], requires_inventory_count: false, inventory_counts: [], observation: "Cierre"}; await vm.submitClose();
    const close = env.calls.shift(); assert.equal(close[0], "post"); assert.equal(close[1].route, vm.sessionConfig.routes.close); assert.equal(close[1].data.cash_session_id, 21); assert.ok(!("requires_inventory_count" in close[1].data));
    vm.showModal("unrelatedModal"); assert.deepEqual(env.calls, []);
    const expenses = expensePanel({create: true, operate: true}), expense = expenses.context();
    expense.form = {...newCashExpenseForm(), cash_source: "unlinked", branch_id: 3, concept: "Movilidad", amount: "12.30"}; const expectedPayload = CashForms.globalCashExpensePayload(expense.form); expense.editing = true; await expense.saveRecord();
    assert.equal(expenses.calls[0][0], "post"); assert.deepEqual(expenses.calls[0][1].payload, expectedPayload);
    assert.equal(expenses.calls[0][1].id, null); assert.equal(expenses.calls[0][1].resource, "miscExpenses");
    const record = {id: 5, status: "active"}; expense.page.data = [record]; await expense.cancelExpense(record); assert.deepEqual(expenses.calls.slice(1).map(call => call[0]), ["confirm", "patch"]);
});

test("el cierre por lotes espera los conteos y tras un rechazo de inventario conserva el arqueo", async () => {
    const sent = [], reviewed = [];
    const error = ["Las existencias cambiaron."];
    const env = page("cash_registers", {Requests: {post: async request => {
        sent.push(request.data);
        return {bool: false, code: 422, errors: {inventory_counts: error}};
    }}});
    const vm = env.context({operate: true});
    const payments = [{payment_method_id: 1, counted_amount: 48}];
    vm.closePreviewOpen = true;
    vm.forms.close = {cash_session_id: 21, payments, requires_inventory_count: true, inventory_count_batched: {total: 501, counted: 501}, inventory_counts: [], observation: "Arqueo"};
    vm.$refs = {inventoryCountBatch: {reviewPending: async errors => reviewed.push(errors)}};
    await vm.submitClose();
    assert.deepEqual(sent, []);

    vm.closeBatchReady = true;
    await vm.submitClose();
    assert.deepEqual(sent, [{cash_session_id: 21, payments, inventory_count_batched: true, inventory_counts: [], observation: "Arqueo"}]);
    assert.deepEqual(reviewed, [error]);
    assert.equal(vm.closeBatchReady, false);
    assert.equal(vm.forms.close.payments, payments);
    assert.equal(vm.forms.close.observation, "Arqueo");
});

test("una reapertura rápida del arqueo espera la salida del diálogo y vuelve a consultar el lote", async () => {
    const preview = deferred(), requests = [];
    const env = page("cash_registers", {Requests: {get: request => {
        requests.push(request.route);
        return preview.promise;
    }}});
    const vm = env.context({operate: true});
    const modal = Object.assign(new EventTarget(), {id: "cashCloseModal"});
    globalThis.document.getElementById = id => id === modal.id ? modal : null;
    let reopened;
    vm.$nextTick = callback => { reopened = Promise.resolve().then(callback); };
    env.Main.mounted.call(vm);
    const register = {id: 1, is_main: true, open_session: {id: 21}};
    const progress = {total: 10001, counted: 4};
    vm.closePreviewOpen = true;
    vm.forms.close = {cash_session_id: 21, inventory_count_batched: progress, inventory_counts: [], payments: [], observation: "Arqueo QA"};

    modal.dispatchEvent(new Event("hide.bs.modal"));
    await vm.openModal("close", register);
    assert.equal(vm.canSubmitClose, false);
    assert.deepEqual(requests, []);
    assert.deepEqual(env.calls, []);
    assert.equal(vm.forms.close.inventory_count_batched, progress);

    modal.dispatchEvent(new Event("hidden.bs.modal"));
    await Promise.resolve();
    assert.deepEqual(env.calls, [["modal", "cashCloseModal"]]);
    assert.deepEqual(requests, [vm.sessionConfig.routes.consult + "/21/close-preview"]);
    assert.equal(vm.preparingClose, true);
    assert.equal(vm.canSubmitClose, false);
    preview.resolve({bool: true, data: {data: {expected_amount: 0, payments: [], inventory_counts: [], inventory_count_batched: progress}}});
    await reopened;
    assert.equal(vm.closePreviewOpen, true);
    assert.equal(vm.closePreviewHiding, false);
    assert.equal(vm.preparingClose, false);
    assert.deepEqual(vm.forms.close.inventory_count_batched, progress);
    assert.equal(vm.forms.close.observation, "Arqueo QA");
});

test("el conteo por lotes usa el cursor opaco y guarda el saldo técnico exacto", async () => {
    const routes = {page: "/cash-registers/sessions/__SESSION__/inventory-count", save: "/cash-registers/sessions/__SESSION__/inventory-count"};
    const calls = [];
    const transport = async request => {
        calls.push(request);
        return {data: {bool: true, data: {total: 501, counted: 1, data: []}}};
    };
    const row = CashInventoryCount.inventoryCountEntry({warehouse_id: 1, item_id: 4, counted_quantity: 0, system_quantity: "0.005"});
    await CashInventoryCount.requestInventoryCount({routes, action: "page", sessionId: 21, cursor: "opaque+/==", pendingOnly: true}, transport);
    await CashInventoryCount.requestInventoryCount({routes, action: "save", sessionId: 21, data: {inventory_counts: [row]}}, transport);
    assert.equal(calls[0].url, "/cash-registers/sessions/21/inventory-count");
    assert.deepEqual(calls[0].params, {pending_only: 1, cursor: "opaque+/=="});
    assert.equal(calls[1].method, "PUT");
    assert.deepEqual(calls[1].data, {inventory_counts: [{warehouse_id: 1, item_id: 4, system_quantity: "0.005", counted_quantity: 0, observation: null}]});
});

test("el editor por lotes conserva el borrador vigente al reabrir y solicita confirmación para completar", async () => {
    const calls = [], drafts = [];
    const rows = [{warehouse_id: 1, item_id: 4, system_quantity: "0.005", counted_quantity: null},
        {warehouse_id: 1, item_id: 5, system_quantity: "4.005", counted_quantity: null}];
    let saved = false, filled = false, confirmed = false;
    const Batch = component(base + "Pages/Finance/cash_registers/CashInventoryCountBatch.vue", {
        ...CashInventoryCount, ...Numbers, createLatestRequest,
        confirmAction: async () => confirmed,
        requestInventoryCount: async request => {
            calls.push(request);
            if(request.action === "save") saved = true;
            if(request.action === "fill") filled = true;
            return {data: filled ? [] : saved ? rows.slice(1) : rows, next_cursor: filled ? null : "next", total: 501, counted: filled ? 501 : saved ? 500 : 499};
        },
        requestErrorMessage: (_error, fallback) => fallback
    });
    const vm = {sessionId: 21, progress: {total: 501, counted: 499}, draft: {
        pendingOnly: true, cursor: "resumed", entries: {
            "1:4": {...rows[0], counted_quantity: 0, observation: "Contado"},
            "1:5": {...rows[1], system_quantity: "4.000", counted_quantity: 2}
        }
    }, $emit(event, value) { if(event === "update:draft") drafts.push(value); }};
    Object.assign(vm, Batch.data.call(vm));
    for(const [name, method] of Object.entries(Batch.methods)) vm[name] = method.bind(vm);
    for(const [name, getter] of Object.entries(Batch.computed)) Object.defineProperty(vm, name, {get: getter.bind(vm)});

    await vm.loadPage();
    assert.equal(calls[0].cursor, "resumed");
    assert.equal(vm.entry(rows[0]).counted_quantity, 0);
    assert.equal(vm.entry(rows[1]).counted_quantity, null);
    assert.deepEqual(Object.keys(drafts.at(-1).entries), ["1:4"]);
    assert.equal(vm.pagination.next_page_url, false);
    assert.equal(vm.ready, false);

    await vm.savePage();
    assert.deepEqual(calls[1].data, {inventory_counts: [{warehouse_id: 1, item_id: 4, system_quantity: "0.005", counted_quantity: "0.00", observation: "Contado"}]});
    assert.equal(vm.dirty, false);
    assert.equal(vm.pendingCount, 1);

    await vm.fillPending();
    assert.deepEqual(calls.map(call => call.action), ["page", "save", "page"]);
    confirmed = true;
    await vm.fillPending();
    assert.deepEqual(calls.map(call => call.action), ["page", "save", "page", "fill", "page"]);
    assert.equal(vm.ready, true);
});

test("anular revalida el permiso y el cierre del turno después de confirmar", async () => {
    const confirmation = deferred(), env = expensePanel({operate: true}, {Alerts: {confirmAction: () => confirmation.promise}}), vm = env.context();
    const record = {id: 5, status: "active"}; vm.page.data = [record]; const pending = vm.cancelExpense(record); vm.options.actions = {operate: false}; confirmation.resolve(true); await pending;
    assert.deepEqual(env.calls, []);
    const locked = {id: 6, status: "active", cash_session: {status: "closed"}}; vm.page.data = [locked]; vm.options.actions = {operate: true}; await vm.cancelExpense(locked); assert.deepEqual(env.calls, []);
    const laterConfirmation = deferred(), laterEnv = expensePanel({operate: true}, {Alerts: {confirmAction: () => laterConfirmation.promise}}), laterVm = laterEnv.context();
    const closing = {id: 7, status: "active", cash_session: {id: 21, status: "open"}}; laterVm.page.data = [closing]; const laterPending = laterVm.cancelExpense(closing);
    closing.cash_session.status = "closed"; laterConfirmation.resolve(true); await laterPending;
    assert.deepEqual(laterEnv.calls, [], "un cierre ocurrido durante la confirmación impide el PATCH");
});

test("la retirada de capacidad oculta sólo las modales de esa acción y el desmontaje cierra las propias", () => {
    const hidden = [], env = page("cash_registers"), vm = env.context({create: true});
    globalThis.window.bootstrap.Modal.getInstance = element => ({hide: () => hidden.push(element.id)});
    CashActionsMixin.watch.cashActions.handler.call(vm);
    assert.deepEqual(hidden, ["cashOpenModal", "cashCloseModal"]);
    hidden.length = 0;
    CashActionsMixin.beforeUnmount.call(vm);
    assert.deepEqual(hidden, ["cashOpenModal", "cashCloseModal"]);
});

test("un arqueo iniciado antes de perder operar no publica importes ni inventario tardíos", async () => {
    const preview = deferred(), env = page("cash_registers", {Requests: {get: () => preview.promise}}), vm = env.context({operate: true});
    vm.forms.close = {cash_session_id: 21, expected_amount: 5, payments: [], inventory_counts: []};
    const pending = vm.prepareClose();
    vm.applyCashActions({operate: false});
    preview.resolve({bool: true, data: {data: {expected_amount: 900, payments: [], inventory_counts: [{item_id: 7, system_quantity: 20}]}}});
    await pending;
    assert.equal(vm.forms.close.expected_amount, 5);
    assert.deepEqual(vm.forms.close.inventory_counts, []);
    assert.equal(vm.preparingClose, false);
});

for(const kind of ["cash_registers"]) {
    test(`${kind}: init descarta capacidades anteriores y respuestas tardías de otro contexto`, async () => {
        const first = deferred(), second = deferred(), requests = [first, second];
        const env = page(kind, {Requests: {get: () => requests.shift().promise}}), vm = env.context(all()), name = kind === "misc_expenses" ? "initialize" : "initParams";
        const stale = vm[name](); assert.deepEqual(vm.cashActions, projectCashActions());
        const current = vm[name]();
        second.resolve({bool: true, data: {config: {actions: {}}, data: {actions: {}}}}); assert.equal(await current, true);
        first.resolve({bool: true, data: {config: {actions: all()}, data: {actions: all()}}}); assert.equal(await stale, false);
        assert.deepEqual(vm.cashActions, projectCashActions());
        const failure = page(kind, {Requests: {get: async () => ({bool: false, data: {config: {actions: all()}, data: {actions: all()}}})}}), failed = failure.context(all());
        assert.equal(await failed[name](), false); assert.deepEqual(failed.cashActions, projectCashActions());
    });
}

for(const actions of [undefined, {}, {create: "true", operate: 1}]) test("Gastos integrado oculta formularios y acciones sin booleanos del actor", async () => {
    const env=expensePanel(actions); for(const empty of [false,true]) {const html=await env.render({empty}); assert.doesNotMatch(html,/Registrar gasto|Anular gasto|fg-cash-detail__editor/);}
    assert.doesNotMatch(await expensePanel({create:true,operate:true}).render({initializing:true}),/Registrar gasto|Anular gasto/);
});

test("Gastos integrado descarta opciones de otro contexto y permisos tardíos al inicializar", async () => {
    const first=deferred(), second=deferred(), requests=[first,second];
    const env=expensePanel({create:true,operate:true},{dependencies:{fetchCashRecordOptions:()=>requests.shift().promise}}),vm=env.context();
    const stale=vm.initialize(); assert.equal(vm.optionsReady,false); assert.deepEqual(vm.options,{}); const current=vm.initialize();
    second.resolve({actions:{}}); await current; first.resolve({actions:{create:true,operate:true}}); await stale;
    assert.deepEqual(vm.options.actions,{}); assert.equal(vm.canCreate,false); assert.equal(vm.canCancel,false);
    const failure=expensePanel({create:true},{dependencies:{fetchCashRecordOptions:async()=>{throw Error("sin permiso");}}}),failed=failure.context(); await failed.initialize();
    assert.equal(failed.optionsReady,false); assert.deepEqual(failed.options,{}); assert.equal(failed.canCreate,false);
});


test("el root usa workspace del actor y entra directo a Gastos sin consultar registros cuando Cajas no está permitida", async () => {
    const requests=[];
    const env=page("cash_registers",{Requests:{get:async request=>{requests.push(request.route);return {bool:true,data:{config:{actions:{},workspace:{registers:false,movements:true},movementSources:{ledger:false,expenses:true},movementActions:{createExpense:false,createMovement:false}}}};}}});
    const vm=env.context({}); vm.$refs={detail:{dismiss() {}},movements:{cancelRequests() {}}};
    await vm.initParams(); vm.refreshActiveView();
    assert.deepEqual(requests,[vm.config.routes.initParams]); assert.equal(vm.activeWorkspace,"movements"); assert.deepEqual(vm.workspaceVisited,{movements:true});
    assert.deepEqual(vm.movementSources,{ledger:false,expenses:true}); assert.deepEqual(vm.registers,[]);
    await vm.activateWorkspace("registers"); assert.deepEqual(requests,[vm.config.routes.initParams]);
});

test("el root carga Cajas una vez y refresca sólo después de un cambio financiero vinculado", async () => {
    const requests=[];
    const env=page("cash_registers",{Requests:{get:async request=>{requests.push(request.route);return {bool:true,data:{data:[{id:1,name:"Caja Centro"}]}};}}});
    const vm=env.context({view:true}); vm.$refs={}; vm.options.workspace={registers:true,movements:true};
    await vm.activateWorkspace("registers"); assert.deepEqual(requests,[vm.config.routes.list]);
    await vm.activateWorkspace("movements"); await vm.activateWorkspace("registers"); assert.deepEqual(requests,[vm.config.routes.list]);
    vm.globalFinancialChange({cashSessionId:null}); await vm.activateWorkspace("movements"); await vm.activateWorkspace("registers"); assert.equal(requests.length,1);
    await vm.activateWorkspace("movements"); vm.globalFinancialChange({cashSessionId:21}); await vm.activateWorkspace("registers"); assert.equal(requests.length,2);
});

test("revocar workspaces cancela el panel, retira datos y descarta una lista tardía", async () => {
    const pending=deferred(),requests=[];let canceled=0,dismissed=0;
    const env=page("cash_registers",{Requests:{get:request=>{requests.push(request.route);return pending.promise;}}});
    const vm=env.context({view:true}); vm.$refs={movements:{cancelRequests(){canceled++;}},detail:{dismiss(){dismissed++;}}}; vm.options.workspace={registers:true,movements:true};
    const first=vm.activateWorkspace("registers"); vm.options.workspace={registers:false,movements:false}; vm.reconcileWorkspace();
    pending.resolve({bool:true,data:{data:[{id:99}]}}); await first;
    assert.deepEqual(vm.registers,[]); assert.deepEqual(vm.workspaceVisited,{}); assert.equal(vm.activeWorkspace,""); assert.equal(canceled,1); assert.equal(dismissed,1); assert.equal(requests.length,1);
});

test("abrir y cerrar el registro conserva la tabla, filtros y cursor y no envía una operación", async () => {
    const env=expensePanel({create:true}),vm=env.context(),page={...emptyCursorPagination(),data:[{id:17}]};
    vm.page=page; vm.applied={search:"conservado"};vm.lastLink="/cash-registers/movements/expenses?cursor=opaque";
    vm.openEditor({id:"trigger"}); await Promise.resolve(); assert.equal(vm.editing,true);assert.equal(env.modalCalls[0][0],"open");assert.equal(vm.page,page);
    await vm.closeEditor(); vm.transactionClosed(); assert.equal(vm.editing,false);assert.deepEqual(vm.form,{});assert.equal(vm.page,page);assert.deepEqual(vm.applied,{search:"conservado"});assert.match(vm.lastLink,/cursor=opaque/);assert.deepEqual(env.calls,[]);
});
