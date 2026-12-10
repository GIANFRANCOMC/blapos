import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {parse as parseSfc, compileScript, compileTemplate} from "@vue/compiler-sfc";
import {cursorRequest, emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {createLatestRequest, LatestListRequestMixin} from "../../resources/js/System/Helpers/LatestRequest.js";

const root = "resources/js/System/Pages/";
const read = file => readFileSync(new URL(`../../${root}${file}`, import.meta.url), "utf8");
const modules = [
    ["Sales/sales/list.vue", "listEntity", "lists.entity.records", "lists.entity.extras.loading", true, false, "ventas"],
    ["Sales/sales/deliveries.vue", "listDeliveries", "records", "loading", true, false, "entregas pendientes"],
    ["Sales/quotations/main.vue", "listQuotations", "records", "loading.list", true, false, "cotizaciones"],
    ["Purchases/purchases/main.vue", "listPurchases", "records", "loading", true, false, "compras"],
    ["Purchases/suppliers/main.vue", "listSuppliers", "records", "loading", true, false, "proveedores"],
    ["Finance/accounts_payable/main.vue", "loadAccounts", "accounts", "loading.list", false, true, "cuentas por pagar"],
    ["Finance/accounts_receivable/main.vue", "loadAccounts", "accounts", "loading.list", false, true, "cuentas por cobrar"],
    ["Operations/service_operations/main.vue", "getSessions", "sessions", "loading", false, true, "atenciones"]
];
const valueAt = (context, path) => path.split(".").reduce((value, key) => value[key], context);
const page = id => ({...emptyCursorPagination(), data: [{id}], count: 1, per_page: 10, next_page_url: "/list?cursor=next"});
const summary = {accounts: 18, overdue_accounts: 4, amounts: [{currency_code: "PEN", pending: "25.50"}]};
const response = (nested, id) => ({bool: true, data: nested ? {bool: true, data: page(id), summary} : page(id)});
const navigate = (objectArg, link) => objectArg ? {url: link} : link;
const deferred = () => {
    let resolve;
    const promise = new Promise(accept => {resolve = accept;});
    return {promise, resolve};
};

function methods(file, dependencies) {
    const source = read(file);
    const script = file.endsWith(".vue") ? source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1] : source;
    const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const nodes = component.properties.find(node => node.key?.name === "methods").value.properties;
    return Object.fromEntries(nodes.filter(node => node.type === "ObjectMethod").map(node => {
        const parameters = node.params.map(param => script.slice(param.start, param.end)).join(",");
        const body = script.slice(node.body.start, node.body.end);
        const method = new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${parameters}) ${body}`)(...Object.values(dependencies));
        return [node.key.name, method];
    }));
}

function listMethods(file, get) {
    if(file.startsWith("Finance/accounts_")) {
        assert.match(read(file), /mixins: \[CreditAccountListMixin,/);
        return methods("Finance/CreditAccountListMixin.js", {Requests: {get}, cursorRequest, emptyCursorPagination, emptySummary: () => ({accounts: 0, overdue_accounts: 0, amounts: []})});
    }
    return methods(file, {Requests: {get}, cursorRequest, emptyCursorPagination, Utils: {cloneJson: structuredClone}});
}

function fixture(file, loadingPath, get) {
    const filters = {
        word: "aplicado", search: "aplicado", sequential: "008", status: {code: "pending"},
        branch: {code: 3}, warehouse: {code: 9}, serie: {code: 2}, holder: {code: 7}, deliveryStatus: {code: "pending"}
    };
    const entity = {filters: structuredClone(filters), records: page(1), extras: {route: "/list", loading: false}};
    const context = {
        config: {routes: {list: "/list", sessions: "/list"}, entity: {routes: {list: "/list", deliveries: "/list"}}},
        lists: {entity}, filters: structuredClone(filters), records: page(1), accounts: page(1), sessions: page(1),
        loading: loadingPath.includes(".") && loadingPath.startsWith("loading.") ? {list: false} : false,
        sortDirection: "asc", sessionOrder: "asc", activeMode: "list", selectedBranch: {id: 3}, selectedStatus: {code: "pending"},
        sessionsRequestSequence: 0, word: "aplicado", appliedWord: "aplicado", cursorListLink: null,
        entityListRequest: createLatestRequest(), ...LatestListRequestMixin.methods,
        sortOptions: [{code: "asc"}, {code: "desc"}, {code: "priority"}],
        $refs: {cursorQuery: {focus: () => {context.focusCount++;}}}, focusCount: 0
    };
    const actual = listMethods(file, get);
    for(const [name, method] of Object.entries(actual)) context[name] = method.bind(context);
    return context;
}

for(const [file, load, recordsPath, loadingPath, objectArg, nested, entity] of modules) {
    test(`${file}: cursor utiliza su ruta, filtros aplicados y tamaño fijo; ordenar y buscar vuelven al inicio`, async () => {
        const requests = [];
        const context = fixture(file, loadingPath, async options => {requests.push(options); return response(nested, requests.length);});
        await context[load]();
        const first = {...requests[0].data};
        context.filters.word = "borrador";
        context.filters.search = "borrador";
        context.filters.status = {code: "paid"};
        context.lists.entity.filters.sequential = "999";
        context.word = "borrador";
        const next = "https://unexpected.test/another?cursor=opaque-token&word=intruso&status=paid&sort_direction=desc&per_page=100&page=99";
        await context[load](navigate(objectArg, next));
        assert.equal(requests[1].route, "/list");
        assert.deepEqual(requests[1].data, {...first, cursor: "opaque-token"});
        assert.equal(requests[1].data.per_page, 10);
        assert.equal(requests[1].data.pagination, "cursor");
        assert.equal("page" in requests[1].data, false);
        assert.ok(requests[1].signal instanceof AbortSignal);
        assert.deepEqual(valueAt(context, recordsPath).data, [{id: 2}]);

        await context[file.startsWith("Operations/") ? "changeSessionOrder" : "changeSort"]("desc");
        assert.equal(requests[2].data.cursor, undefined, "ordenar empieza una consulta nueva");
        assert.equal(requests[2].data.sort_direction, "desc");
        const sorted = {...requests[2].data}; delete sorted.sort_direction;
        const original = {...first}; delete original.sort_direction;
        assert.deepEqual(sorted, original, "ordenar no aplica el borrador");

        if(objectArg) await context[load]({url: next, applyFilters: true});
        else if(load === "loadAccounts") await context.searchAccounts();
        else {context.selectedStatus = {code: "completed"}; await context.getSessions();}
        assert.equal(requests[3].data.cursor, undefined, "Buscar y los filtros inmediatos regresan al inicio");
        const changed = requests[3].data.word ?? requests[3].data.search ?? requests[3].data.sequential ?? requests[3].data.status;
        assert.equal(changed, load === "listEntity" ? "999" : load === "getSessions" ? "completed" : "borrador");
        if(load === "loadAccounts") assert.equal(context.summary, summary, "el resumen sigue siendo global y llega fuera del paginador");
    });

    test(`${file}: cursor vencido, respuesta inválida y recuperación conservan consulta y devuelven el foco`, async () => {
        const requests = [];
        let result = {bool: false, code: 422, data: {bool: false, errors: {cursor: ["Caducó"]}}};
        const context = fixture(file, loadingPath, async options => {requests.push(options); return result;});
        const next = "/list?cursor=expired";
        await context[load](navigate(objectArg, next));
        assert.equal(valueAt(context, loadingPath), false);
        assert.deepEqual(valueAt(context, recordsPath).data, []);
        assert.match(context.cursorListError, /Vuelve al inicio/);
        assert.equal(context.cursorListLink, next);
        result = {bool: true, data: nested ? {bool: true, data: {data: [{id: 88}], total: 1}} : {data: [{id: 88}], total: 1}};
        await context.retryListCursor();
        assert.equal(requests[1].data.cursor, "expired", "Reintentar conserva el token de la consulta fallida");
        assert.deepEqual(valueAt(context, recordsPath).data, [], "un resultado incompatible se muestra como error");
        assert.ok(context.cursorListError);
        assert.equal(context.focusCount, 1);

        const pending = deferred();
        result = response(nested, 3);
        context[load] = async (...args) => {await pending.promise; return listMethods(file, async options => {requests.push(options); return result;})[load].apply(context, args);};
        const reset = context.resetListCursor();
        assert.equal(context.focusCount, 1, "espera la recarga antes de enfocar");
        pending.resolve(); await reset;
        assert.equal(requests.at(-1).data.cursor, undefined);
        assert.equal(context.cursorListLink, null);
        assert.equal(context.cursorListError, "");
        assert.equal(context.focusCount, 2);
        assert.deepEqual(valueAt(context, recordsPath).data, [{id: 3}]);
    });

    test(`${file}: la vista conserva CursorPaginator durante la carga y estados de recuperación accesibles`, () => {
        const source = read(file);
        const {descriptor, errors} = parseSfc(source);
        assert.deepEqual(errors, []);
        const script = compileScript(descriptor, {id: file});
        const template = compileTemplate({source: descriptor.template.content, filename: file, id: file, compilerOptions: {bindingMetadata: script.bindings}});
        assert.deepEqual(template.errors, []);
        const paginator = source.match(/<Paginator\b[^>]*>/)[0];
        assert.match(paginator, /\bcursor\s/);
        assert.match(paginator, /:has-cursor="hasListCursor"/);
        assert.match(paginator, /\|\| (?:lists\.entity\.extras\.)?loading(?:\.list)?\)/);
        assert.doesNotMatch(paginator, /:links/);
        assert.match(source, /@click="retryListCursor"/);
        assert.match(source, /@click="resetListCursor"/);
        assert.match(source, /ref="cursorQuery"/);
        assert.ok(source.includes(`No hay ${entity} en esta página`));
    });
}

test("compras pendientes conserva su estado implícito en navegación y exportación sin cursor", async () => {
    const requests = [], file = "Purchases/purchases/main.vue";
    const context = fixture(file, "loading", async options => {requests.push(options); return response(false, 1);});
    context.activeMode = "receipts";
    context.filters.status = {code: ""};
    await context.listPurchases();
    await context.listPurchases({url: "/list?cursor=next"});
    assert.equal(requests[0].data.status, "pending_receipt");
    assert.equal(requests[1].data.status, "pending_receipt");
    assert.deepEqual(context.purchaseListFilters(), {word: "aplicado", status: "pending_receipt", sort_direction: "asc"});
});

test("atenciones invalida el cursor y la petición anterior al perder la sucursal seleccionada", async () => {
    const request = deferred(), requests = [];
    const context = fixture("Operations/service_operations/main.vue", "loading", options => {requests.push(options); return request.promise;});
    Object.assign(context, {sessionForm: {station: null}, refresh: async () => {}});
    const pending = context.getSessions();
    context.selectedBranch = null;
    await context.handleBranchChange();
    assert.equal(requests[0].signal.aborted, true);
    assert.equal(context.loading, false);
    assert.deepEqual(context.sessions, emptyCursorPagination());
    assert.equal(context.sessionAppliedFilters, null);
    request.resolve(response(true, 99)); await pending;
    assert.deepEqual(context.sessions.data, [], "la respuesta tardía no repone datos de otra sucursal");
    assert.equal(context.sessionsError, false);
});
