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
import {newCashExpenseForm} from "../../resources/js/System/Pages/Finance/cash_shared/cashForms.js";

const base = "resources/js/System/";
const all = () => ({view: true, history: true, create: true, operate: true, export: true});
const Pass = {inheritAttrs: false, render() {return Vue.h("div", {}, this.$slots.default?.());}};
const deferred = () => {let resolve; const promise = new Promise(done => {resolve = done;}); return {promise, resolve};};
let originalDocument, originalWindow;
beforeEach(() => {originalDocument = globalThis.document; originalWindow = globalThis.window; globalThis.document = {getElementById: id => ({id})}; globalThis.window = {bootstrap: {Modal: {getInstance: () => ({hide() {}}), getOrCreateInstance: () => ({hide() {}})}}};});
afterEach(() => {globalThis.document = originalDocument; globalThis.window = originalWindow;});

function component(path, dependencies = {}) {
    const source = readFileSync(new URL("../../" + path, import.meta.url), "utf8");
    const descriptor = path.endsWith(".vue") ? parse(source, {filename: path}).descriptor : null;
    const script = descriptor?.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}).content : descriptor?.script.content || source;
    const scope = {...dependencies};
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
        CashActionsMixin, InitialPageMixin: {data: () => ({initialLoading: false})}, emptyCursorPagination, cursorRequest, cashRegisterTabs, newCashExpenseForm,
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
                selectedRegisterId: 1, registers: rows,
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

test("las capacidades de caja sólo admiten booleanos true del actor actual", () => {
    for(const value of [null, undefined, {}, [], {view: 1, history: "true", create: "true", operate: 1, export: "1"}]) assert.deepEqual(projectCashActions(value), {view: false, history: false, create: false, operate: false, export: false});
    const vm = {cashActions: all()};
    assert.equal(canUseCashAction(vm, "create"), true);
    assert.equal(canUseCashAction(vm, "delete"), false);
    for(const property of ["initialLoading", "initError", "pageDisposed"]) assert.equal(canUseCashAction({...vm, [property]: true}, "operate"), false);
    assert.equal(canUseCashAction({...vm, loadErrors: {init: true}}, "export"), false);
});

for(const kind of ["cash_registers", "misc_expenses"]) {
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

test("Cajas distingue crear de operar; sólo operar monta apertura y arqueo", async () => {
    const env = page("cash_registers"), creator = await env.render({create: true}), operator = await env.render({operate: true});
    assert.ok(creator.includes("Agregar caja")); assert.ok(!creator.includes("Arqueo y cierre"));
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
    const env = page("misc_expenses"), creator = await env.render({create: true}), operator = await env.render({operate: true});
    assert.ok(creator.includes("Registrar gasto")); assert.ok(!creator.includes("Anular gasto"));
    assert.ok(operator.includes("Anular gasto")); assert.ok(!operator.includes("Registrar gasto"));
    assert.ok(!(await env.render({})).includes('class="text-center fg-cash-table__actions"'));
});

test("un evento directo sin permiso no abre modales ni ejecuta POST, PATCH, preparación o descarga", async () => {
    const env = page("cash_registers"), vm = env.context({});
    for(const type of ["register", "open", "close", "unknown"]) await vm.openModal(type, {id: 4});
    for(const name of ["submitRegister", "submitOpen", "submitClose", "prepareClose"]) await vm[name]();
    vm.fillInventoryCountWithSystemStock(); vm.showModal("cashRegisterModal");
    assert.deepEqual(env.calls, []);
    const expenseEnv = page("misc_expenses"), expense = expenseEnv.context({});
    expense.openCreate(); await expense.submit(); await expense.cancelExpense({id: 5, status: "active"});
    assert.deepEqual(expenseEnv.calls, []);
});

test("las acciones autorizadas conservan payloads y rutas existentes", async () => {
    const env = page("cash_registers"), vm = env.context(all());
    await vm.openModal("register"); assert.deepEqual(env.calls.shift(), ["modal", "cashRegisterModal"]);
    vm.forms.register = {branch: {id: 3}, name: "Mostrador", code: "CAJA", status: {id: "active"}};
    await vm.submitRegister();
    assert.deepEqual(env.calls.shift(), ["post", {route: vm.config.routes.store, data: {branch_id: 3, name: "Mostrador", code: "CAJA", status: "active"}}]);
    vm.forms.open = {cash_register: {id: 7}, opening_amount: "20.50", observation: "Fondo"}; await vm.submitOpen();
    assert.equal(env.calls.shift()[1].route, vm.sessionConfig.routes.open);
    vm.forms.close = {cash_session_id: 21, expected_amount: 25, payments: [], requires_inventory_count: false, inventory_counts: [], observation: "Cierre"}; await vm.submitClose();
    const close = env.calls.shift(); assert.equal(close[0], "post"); assert.equal(close[1].route, vm.sessionConfig.routes.close); assert.equal(close[1].data.cash_session_id, 21); assert.ok(!("requires_inventory_count" in close[1].data));
    vm.showModal("unrelatedModal"); assert.deepEqual(env.calls, []);
    const expenses = page("misc_expenses"), expense = expenses.context({create: true, operate: true});
    expense.form = {concept: "Movilidad", amount: "12.30"}; await expense.submit(); assert.equal(expenses.calls[0][0], "post"); assert.deepEqual(expenses.calls[0][1].data, expense.form);
    await expense.cancelExpense({id: 5, status: "active"}); assert.deepEqual(expenses.calls.slice(1).map(call => call[0]), ["confirm", "patch"]);
});

test("anular revalida el permiso y el cierre del turno después de confirmar", async () => {
    const confirmation = deferred(), env = page("misc_expenses", {Alerts: {confirmAction: () => confirmation.promise}}), vm = env.context({operate: true});
    const pending = vm.cancelExpense({id: 5, status: "active"}); vm.applyCashActions({operate: false}); confirmation.resolve(true); await pending;
    assert.deepEqual(env.calls, []);
    const locked = {id: 6, cash_session: {status: "closed"}}; vm.applyCashActions({operate: true}); await vm.cancelExpense(locked); assert.deepEqual(env.calls, []);
    const laterConfirmation = deferred(), laterEnv = page("misc_expenses", {Alerts: {confirmAction: () => laterConfirmation.promise}}), laterVm = laterEnv.context({operate: true});
    const closing = {id: 7, cash_session: {status: "open"}}, laterPending = laterVm.cancelExpense(closing);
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
    assert.deepEqual(hidden, ["cashRegisterModal", "cashOpenModal", "cashCloseModal"]);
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

for(const kind of ["cash_registers", "misc_expenses"]) {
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
