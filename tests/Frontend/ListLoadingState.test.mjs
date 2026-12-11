import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {emptyPagination, currentQueryRoute} from "../../resources/js/System/Helpers/ListState.js";
import {emptyCursorPagination, cursorRequest, hasListCursor} from "../../resources/js/System/Helpers/CursorPagination.js";
import {createLatestRequest, LatestListRequestMixin} from "../../resources/js/System/Helpers/LatestRequest.js";
import {customerQueryError} from "../../resources/js/System/Pages/Customers/customers/customerDirectory.js";
import {customerHistoryError, customerHistoryIdentity} from "../../resources/js/System/Pages/Customers/customers/customerHistory.js";
import {fetchCatalogPage, catalogQueryError, loadCatalogEntityPage} from "../../resources/js/System/Components/Catalogs/catalogDirectory.js";

const root = "resources/js/System/Pages/";
const read = file => readFileSync(new URL(`../../${file}`, import.meta.url), "utf8");
const noop = () => {};

test("Sucursales recupera la configuración antes de consultar sus registros", async () => {
    const attempts = [false, true];
    let lists = 0;
    let focused = false;
    const context = {
        initFailed: false,
        initialLoading: true,
        initParams: async () => attempts.shift(),
        listEntity: async () => { lists++; },
        $nextTick: async () => {},
        $refs: {directorySearch: {focus() { focused = true; }}}
    };
    const initialize = method(root + "Organizations/branches/main.vue", "initializeBranches", {Alerts: {tooltips: noop}});

    await initialize.call(context);
    assert.equal(context.initialLoading, false);
    assert.equal(context.initFailed, true);
    assert.equal(lists, 0);

    await initialize.call(context);
    assert.equal(context.initialLoading, false);
    assert.equal(context.initFailed, false);
    assert.equal(lists, 1);
    assert.equal(focused, true);
});

test("Sucursales conserva el estado aplicado al ordenar y recorrer el cursor y devuelve el foco al reiniciar", async () => {
    const path = root + "Organizations/branches/main.vue";
    const requests = [];
    const Requests = {get: async ({data}) => {
        requests.push(data);
        return {bool: true, data: emptyCursorPagination()};
    }};
    let focused = false;
    const context = {
        ...LatestListRequestMixin.methods,
        listEntity: method(path, "listEntity", {Requests}),
        sortDirection: "asc",
        entityList: {filters: {filter_by: {code: "name"}, word: "  Lima ", status: {code: "active"}}, extras: {route: "/branches/list"}},
        $nextTick: async () => {},
        $refs: {directorySearch: {focus() {focused = true;}}}
    };

    await method(path, "handleSearch", {}).call(context);
    context.entityList.filters.status = {code: "inactive"};
    await context.listEntity("/branches/list?cursor=next&status=inactive");
    await method(path, "changeSort", {}).call(context, "desc");
    await method(path, "resetListCursor", {}).call(context);
    assert.deepEqual(requests.map(({word, status, sort_direction, cursor}) => [word, status, sort_direction, cursor ?? null]), [
        ["Lima", "active", "asc", null],
        ["Lima", "active", "asc", "next"],
        ["Lima", "active", "desc", null],
        ["Lima", "active", "desc", null]
    ]);
    assert.equal(focused, true);

    focused = false;
    let notified = false;
    context.filterByOptions = [{code: "all"}];
    context.handleSearch = method(path, "handleSearch", {});
    await method(path, "clearBranchFilters", {ALL_STATUSES: {code: ""}, Alerts: {showFiltersCleared() {notified = true;}}}).call(context);
    assert.deepEqual(context.entityList.appliedFilters, {filter_by: {code: "all"}, word: "", status: {code: ""}});
    assert.equal(requests.at(-1).sort_direction, "desc");
    assert.ok(!Object.hasOwn(requests.at(-1), "status"));
    assert.equal(focused, true);
    assert.equal(notified, true);
});

function method(file, name, dependencies) {
    const source = read(file);
    const script = file.endsWith(".vue") ? source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1] : source;
    const body = parse(script, {sourceType: "module"}).program.body;
    const component = body.find(node => node.type === "ExportDefaultDeclaration")?.declaration
        || body.find(node => node.type === "ExportNamedDeclaration").declaration.declarations[0].init;
    const methods = component.properties.find(node => node.key?.name === "methods")?.value.properties || [];
    const property = [...component.properties, ...methods].find(node => node.key?.name === name);
    const node = property?.value || property;
    assert.ok(node, `${file}: ${name}`);
    const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
    return new Function(...Object.keys(dependencies), `return async function(${params}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}

function deferred() {
    let resolve, reject;
    const promise = new Promise((res, rej) => { resolve = res; reject = rej; });
    return {promise, resolve, reject};
}

const lists = [
    ...["Assets/assets", "Catalogs/brands", "Catalogs/categories", "Catalogs/products", "Catalogs/services", "Catalogs/subscriptions", "Devices/biometric_devices", "Organizations/book_complaints", "Organizations/branches", "Organizations/users"]
        .map(path => [path + "/main.vue", "listEntity", "entityList.records", "entityList.extras.loading", path.startsWith("Catalogs/") ? "catalogCursor" : "object"]),
    ["Customers/customers/main.vue", "listEntity", "entityList.records", "entityList.extras.loading", "customerCursor"],
    ...["Assets/assets_management", "Customers/tracking_attendances", "Customers/tracking_subscriptions"]
        .map(path => [path + "/main.vue", "listEntity", "lists.entity.records", "lists.entity.extras.loading", "object"]),
    ["Sales/sales/list.vue", "listEntity", "lists.entity.records", "lists.entity.extras.loading", "object"],
    ["Catalogs/recipes/main.vue", "listRecipes", "records", "loading", "catalogCursor"],
    ["Devices/biometric_devices/main.vue", "listEvents", "eventsModal.records", "eventsModal.loading"],
    ...["accounts_payable", "accounts_receivable"].map(path => [`Finance/${path}/main.vue`, "loadAccounts", "accounts", "loading.list"]),
    ["Finance/cash_registers/main.vue", "getRegisters", "registers", "loading.registers", "array"],
    ["Operations/service_operations/main.vue", "getSessions", "sessions", "loading"],
    ["Essentials/reports/main.vue", "consultSettlements", "settlements.records", "settlements.loading", "array"],
    ["Organizations/roles/main.vue", "listRoles", "records", "loading", "object"],
    ["Organizations/users/main.vue", "listAuthenticationEvents", "authenticationEvents.records", "authenticationEvents.loading", "object"],
    ["Organizations/user_attendances/main.vue", "getRecords", "records", "loading"],
    ["Purchases/purchases/main.vue", "listPurchases", "records", "loading", "object"],
    ["Purchases/suppliers/main.vue", "listSuppliers", "records", "loading", "object"],
    ["Sales/quotations/main.vue", "listQuotations", "records", "loading.list", "object"],
    ["Sales/sales/deliveries.vue", "listDeliveries", "records", "loading", "object"],
    ...[["listStock", "stockRecords", "loadingStock"], ["listKardex", "kardexRecords", "loadingKardex"], ["listGuides", "guideRecords", "loadingGuides"], ["listStockAlerts", "stockAlerts", "loadingAlerts"]]
        .map(([fn, records, loading]) => ["Warehouses/inventory/inventoryState.js", fn, records, loading, "object"]),
    ["General/master_data/main.vue", "loadRecords", "records", "loading", "array"],
    ["../Helpers/CrudMixin.js", "listEntity", "lists.entity.records", "lists.entity.extras.loading", "object"]
];

// The legacy and cursor APIs coexist. These fixtures follow the actual endpoint mode,
// while every scenario keeps exercising clearing, navigation and failed requests.
const isCursorList = (path, argType) => argType !== "array" && (argType?.includes("Cursor") || /emptyCursorPagination|loadEntityCursorPage|CreditAccountListMixin/.test(read(root + path)));
const isFlatCursor = (path, name) => ["listEntity", "listRecipes", "listRoles", "listPurchases", "listSuppliers", "listQuotations", "listDeliveries"].includes(name) || path.endsWith("inventoryState.js");
const navigationArg = (argType, url) => argType === "object" ? {url} : url;

function catalogTransport(Requests) {
    return (options, signal) => fetchCatalogPage(options, signal, {
        get: async (route, {params, signal}) => {
            const response = await Requests.get({route, data: params, signal});
            if(!response?.bool) throw new Error("fallo de búsqueda");
            return {data: response.data};
        }
    });
}

for(const [path, name, recordsPath, loadingPath, argType] of lists.filter(([path]) => ["Assets/assets/", "Catalogs/", "Devices/biometric_devices/", "Organizations/book_complaints/", "Organizations/branches/", "Organizations/users/"].some(prefix => path.startsWith(prefix))).filter(([,name]) => ["listEntity", "listRecipes"].includes(name))) {
    test(`${path}: una respuesta anterior no sustituye la búsqueda nueva ni libera su loader`, async () => {
        const requests = [];
        const Requests = {emptyPagination, get: options => {const pending = deferred(); requests.push({...options, ...pending}); return pending.promise;}};
        const run = method(root + path, name, {Requests, emptyCursorPagination, cursorRequest, hasListCursor, createLatestRequest,
            inventoryPage: (type, link, filters) => cursorRequest("/list", link, {...filters, pagination: "cursor", per_page: 10}), fetchCatalogPage: catalogTransport(Requests), loadCatalogEntityPage: (view, options) => loadCatalogEntityPage(view, {...options, requestPage: catalogTransport(Requests)}), catalogQueryError, MODULE: {perPage: 10, config: {perPage: 10}}, CONFIG: {routes: {list: "/list"}}, window: {location: {origin: "https://example.test"}}, Alerts: {tooltips: noop}});
        const context = contextFor(loadingPath, argType);
        const first = run.call(context);
        const second = run.call(context);
        assert.equal(requests[0].signal.aborted, true);
        const latest = isCursorList(path, argType) ? {...emptyCursorPagination(), data: [{id: 22}], count: 1, per_page: 10} : {data: [{id: 22}], total: 1, links: []};
        requests[1].resolve({bool: true, data: latest}); await second;
        requests[0].resolve({bool: false, data: {data: []}}); await first;
        assert.equal(name === "listRecipes" ? context.records : context.entityList.records, latest);
        assert.equal(context.listFailed ?? context.entityList.extras.loadFailed, false);
        assert.equal(name === "listRecipes" ? context.loading : context.entityList.extras.loading, false);
        assert.match(read(root + path), /mixins: \[[^\]]*LatestListRequestMixin/);
    });
}

const valueAt = (context, path) => path.split(".").reduce((value, key) => value[key], context);
function setAt(context, path, value) {
    const keys = path.split(".");
    const last = keys.pop();
    keys.reduce((target, key) => target[key], context)[last] = value;
}

function contextFor(loadingPath, argType) {
    const routes = {list: "/list", sessions: "/list", deliveries: "/list", data: "/list", board: "/list", stations: "/list", consult: "/list"};
    const entityList = {filters: {filter_by: {code: "all"}, word: "producto", branch: {code: 1}}, records: emptyPagination(), extras: {loading: false, route: "/list"}};
    const context = {
        entity: "entity", entityList, lists: {entity: entityList},
        entityListRequest: createLatestRequest(),
        ...LatestListRequestMixin.methods,
        MODULE: {config: {perPage: 10}}, config: {routes, entity: {routes}}, routes,
        sessionConfig: {routes}, movementConfig: {routes}, summaryConfig: {routes}, summary: {}, routeActions: {store: "/list", consult: "/list"},
        filters: {word: "producto", warehouse: {code: 1}, productSearch: "producto"},
        appliedFilters: {word: "producto", warehouse: {code: 1}, productSearch: "producto"},
        eventsModal: {device: {id: 1}}, authenticationEvents: {user: {id: 1}, filters: {}},
        selectedBranch: {id: 1}, selectedFloor: {id: 1}, selectedStatus: {code: ""}, sessionsRequestSequence: 0, requestVersion: 0, settlements: {},
        loadingStock: false, loadingAlerts: false, listSequence: 0, sortDirection: "asc",
        listRequest: createLatestRequest(), detailRequest: createLatestRequest(),
        loadErrors: {registers: false, sessions: false, movements: false, summary: false},
        selectedResourceCode: "automatic",
        baseFilters: () => ({}), requestFilters: () => ({}), getListFilters: () => ({}), listFilters: () => ({}), purchaseListFilters: () => ({}), currentStockAdvancedFilters: () => ({}), currentReportFilters: () => ({}), resourceRoute: () => "/list",
        isDefined: value => value != null && (typeof value !== "object" || !("value" in value) || value.value != null),
        $nextTick: async () => {}, initChart: noop, notify: noop
    };
    if(loadingPath.startsWith("loading.")) context.loading = {};
    if(argType === "catalogCursor") {
        context.entityList.records = emptyCursorPagination();
        context.appliedFilters = {filter_by: "all", word: "producto", status: null};
        context.getListFilters = () => ({filter_by: "all", word: "producto", status: null, sort_direction: context.sortDirection});
    }
    return context;
}

test("el estado vacío no comparte filas ni enlaces entre tablas", () => {
    const first = emptyPagination();
    const second = emptyPagination();
    first.data.push({id: 1});
    first.links.push({url: "?page=2"});
    assert.deepEqual(second, {data: [], total: 0, links: [], current_page: 1, last_page: 1, from: null, to: null});
    const firstCursor = emptyCursorPagination();
    const secondCursor = emptyCursorPagination();
    firstCursor.data.push({id: 1});
    firstCursor.next_page_url = "/list?cursor=next";
    assert.deepEqual(secondCursor.data, []);
    assert.equal(secondCursor.next_page_url, null);
    for(const numberedField of ["total", "current_page", "last_page", "from", "to"]) {
        assert.equal(numberedField in secondCursor, false, "el cursor no inventa un total ni una posición numerada");
    }
});

test("los filtros actuales sustituyen los incluidos en un enlace anterior, incluso al vaciarlos", () => {
    const route = currentQueryRoute("/list?page=3&product_search=anterior&minimum_status=configured&filter[status]=active#table", {
        product_search: "", minimum_status: null, filter: {status: ""}
    });
    assert.equal(route, "/list?page=3#table");
    assert.equal(currentQueryRoute("/list?page=2&word=viejo", {word: "nuevo"}), "/list?page=2");
    assert.equal(currentQueryRoute("/list", {word: "nuevo"}), "/list");
});

test("el listado compartido conserva el estado aplicado al paginar y lo omite en Todos los estados", async () => {
    const requests = [];
    const context = {
        ...LatestListRequestMixin.methods,
        sortDirection: "desc",
        entityList: {
            filters: {filter_by: {code: "name"}, word: "Equipo", status: {code: "blocked"}},
            appliedFilters: {filter_by: {code: "name"}, word: "Equipo", status: {code: "inactive"}},
            extras: {route: "/list"}
        }
    };
    const get = async request => {
        requests.push(request);
        return {bool: true, data: emptyCursorPagination()};
    };

    await context.loadEntityCursorPage({url: "/list?cursor=next&status=active"}, get);
    assert.deepEqual(requests[0].data, {
        pagination: "cursor", per_page: 10, filter_by: "name", word: "Equipo",
        sort_direction: "desc", status: "inactive", cursor: "next"
    });

    context.entityList.appliedFilters.status = {code: ""};
    await context.loadEntityCursorPage(null, get);
    assert.equal(Object.hasOwn(requests[1].data, "status"), false);
    assert.equal(Object.hasOwn(requests[1].data, "cursor"), false);
});

test("Asistencia del personal muestra el resumen del último colaborador consultado", async () => {
    const requests = [];
    const Requests = {
        valid: ({result}) => Boolean(result?.bool && result.data?.bool),
        get: options => {
            const reply = deferred();
            requests.push({...options, ...reply});
            return reply.promise;
        }
    };
    const path = root + "Organizations/user_attendances/main.vue";
    const load = method(path, "getSummary", {Requests, createLatestRequest});
    const context = {config: {routes: {weekly: "/weekly"}}, appliedFilters: {user: {id: 1}, branch: {id: 4}, weekStart: "2026-12-07"}};
    const first = load.call(context);
    context.appliedFilters.user = {id: 2};
    const second = load.call(context);
    assert.equal(requests[0].signal.aborted, true);
    assert.deepEqual(requests[1].data, {user_id: 2, branch_id: 4, week_start: "2026-12-07"});
    requests[0].resolve({bool: true, data: {bool: true, summary: {total_hours: 4}}});
    await first;
    assert.equal(context.summary, null);
    assert.equal(context.summaryLoading, true);
    requests[1].resolve({bool: true, data: {bool: true, summary: {total_hours: 8}}});
    await second;
    assert.equal(context.summary.total_hours, 8);
    assert.equal(context.summaryLoading, false);
});

test("la nómina usa los filtros aplicados y el orden, sin llevar el cursor al CSV", async () => {
    const path = root + "Organizations/user_attendances/main.vue";
    const context = {
        actions: {export: true},
        config: {routes: {export: "/user-attendances/export"}},
        appliedFilters: {user: {id: 2}, branch: {id: 4}, weekStart: "2026-12-07"},
        filters: {user: {id: 42}},
        sortDirection: "asc",
        listHasCursor: true,
        listFilters: method(path, "listFilters", {})
    };
    // The extraction helper wraps methods in async functions, so test its returned value independently.
    const data = await context.listFilters();
    context.listFilters = () => data;
    let exported;
    const download = method(path, "exportPayroll", {Requests: {downloadExport: options => {exported = options;}}});
    await download.call(context);
    assert.equal(exported.format, "CSV");
    assert.deepEqual(exported.data, {user_id: 2, branch_id: 4, date_from: "2026-12-07", sort_direction: "asc"});
});

for(const [path, name, recordsPath, loadingPath, argType] of lists) {
    test(`${path}: ${name} limpia antes de buscar o paginar y permanece vacío si falla`, async () => {
        const isCursor = isCursorList(path, argType);
        let request;
        let calls = 0;
        const Requests = {
            emptyPagination, config: () => "/list", valid: ({result}) => Boolean(result?.bool && result?.data?.bool),
            get: ({route}) => { calls++; assert.equal(typeof route, "string", "la ruta debe ser texto, incluso al paginar"); return request.promise; }
        };
        const methodPath = name === "loadAccounts" ? "Finance/CreditAccountListMixin.js" : path;
        const run = method(root + methodPath, name, {
            Requests, emptyCursorPagination, cursorRequest, hasListCursor, createLatestRequest,
            emptySummary: () => ({accounts: 0, overdue_accounts: 0, amounts: []}),
            inventoryPage: (type, link, filters) => cursorRequest("/list", link, {...filters, pagination: "cursor", per_page: 10}), fetchCatalogPage: catalogTransport(Requests), loadCatalogEntityPage: (view, options) => loadCatalogEntityPage(view, {...options, requestPage: catalogTransport(Requests)}), catalogQueryError, Utils: {cloneJson: structuredClone}, Alerts: {tooltips: noop, loading: noop, close: noop, swals: noop, generateAlert: noop},
            fetchCustomerPage: async ({route, filters, perPage}, signal) => {
                calls++;
                assert.equal(typeof route, "string", "la ruta debe ser texto, incluso al paginar");
                assert.equal(filters.word, "producto", "el transporte recibe los filtros aplicados");
                assert.equal(perPage, 10);
                assert.ok(signal instanceof AbortSignal, "el transporte debe poder cancelarse");
                const response = await request.promise;
                if(!response?.bool) throw new Error("fallo de búsqueda");
                return response.data;
            }, customerQueryError,
            MODULE: {perPage: 10, config: {perPage: 10}}, CONFIG: {routes: {list: "/list"}}, STOCK_PAGE_SIZE: 10, window: {location: {origin: "https://example.test"}}
        });
        for(const [index, url] of [null, isCursor ? "/list?cursor=next&per_page=15" : "/list?page=2"].entries()) {
            const context = contextFor(loadingPath, argType);
            const previous = isCursor ? {...emptyCursorPagination(), data: [{id: 1}], count: 1, next_page_url: "/list?cursor=next", per_page: 10} : {data: [{id: 1}], total: 25, links: [{url: "?page=2"}]};
            setAt(context, recordsPath, previous);
            request = deferred();
            const pagedEvent = index && !["loadExpenses", "loadAccounts"].includes(name) ? {url} : url;
            const pending = run.call(context, argType === "object" ? {url} : pagedEvent);
            const outcome = pending.then(() => null, error => error);
            assert.equal(calls, index + 1, "debe iniciar la petición");
            assert.equal(valueAt(context, loadingPath), true);
            const cleared = valueAt(context, recordsPath);
            assert.notEqual(cleared, previous);
            assert.deepEqual(argType === "array" ? cleared : cleared.data, []);
            if(isCursor) {
                assert.equal(cleared.next_page_url, null);
                assert.equal(cleared.prev_page_url, null);
                assert.equal("total" in cleared, false);
            }else if(argType !== "array") {
                assert.equal(cleared.total, 0);
                assert.deepEqual(cleared.links, []);
            }
            assert.equal(context.filters.word, "producto", "conserva los filtros");
            if(["customerCursor", "catalogCursor"].includes(argType)) {
                assert.equal(context.listRequestLink, url, "el reintento conserva la página solicitada");
                assert.equal(url ? new URL(context.listRequestLink, "https://example.test").searchParams.get("cursor") : null, index ? "next" : null);
            }else if(argType === "cursor") {
                const prefix = name === "getSessions" ? "sessions" : name === "getMovements" ? "movements" : "expenses";
                assert.equal(context[`${prefix}RequestLink`], url, "el reintento conserva la página solicitada");
                assert.equal(context[`${prefix}Cursor`], index ? "next" : null);
            }
            if(index) request.reject(new Error("fallo de red"));
            else request.resolve({bool: false, data: {msg: "fallo de búsqueda"}});
            const error = await outcome;
            if(error) assert.equal(error.message, "fallo de red");
            const result = valueAt(context, recordsPath);
            assert.deepEqual(argType === "array" ? result : result.data, []);
            if(isCursor) assert.equal("total" in result, false);
            else if(argType !== "array") assert.equal(result.total, 0);
            assert.equal(valueAt(context, loadingPath), false);
            if(["customerCursor", "catalogCursor"].includes(argType)) {
                assert.equal(context.listFailed, true, "el fallo no se presenta como un directorio vacío exitoso");
                assert.ok(context.listError, "el error tiene un mensaje visible");
            }
        }
        if(/^Finance\/cash_registers\//.test(path) || argType === "customerCursor") {
            const context = contextFor(loadingPath, argType);
            if(argType === "customerCursor") {
                context.documentRequest = createLatestRequest();
                context.cancelDocumentSearch = method(root + path, "cancelDocumentSearch", {Alerts: {swals: noop}}).bind(context);
            }
            const lifecycleSource = argType === "customerCursor" ? root + path : root + "Finance/cash_shared/CashPageMixin.js";
            const dispose = method(lifecycleSource, "beforeUnmount", {
                clearModalFocusReturn: noop,
                document: {getElementById: () => null}
            });
            request = deferred();
            const pending = run.call(context);
            await dispose.call(context);
            const page = isCursor ? {...emptyCursorPagination(), data: [{id: 42}], count: 1} : {...emptyPagination(), data: [{id: 42}], total: 1};
            const payload = name === "getRegisters" ? [{id: 42}] : page;
            request.resolve({bool: true, data: name === "loadExpenses" || argType === "customerCursor" ? page : {bool: true, data: payload}});
            await pending;
            const result = valueAt(context, recordsPath);
            assert.deepEqual(argType === "array" ? result : result.data, [], "descarta la respuesta al abandonar la página");
        }
        if(isCursor && (["customerCursor", "catalogCursor"].includes(argType) || /beginEntityListRequest|loadEntityCursorPage|runLatestEntityListRequest/.test(read(root + path))) && !path.startsWith("Customers/tracking_")) {
            const context = contextFor(loadingPath, argType);
            const first = deferred();
            const second = deferred();
            request = first;
            const firstPending = run.call(context, navigationArg(argType, "/list?cursor=first&per_page=15"));
            request = second;
            const secondPending = run.call(context, navigationArg(argType, "/list?cursor=second&per_page=15"));
            const latestPage = {...emptyCursorPagination(), data: [{id: 42}], count: 1};
            second.resolve({bool: true, data: isFlatCursor(path, name) ? latestPage : {bool: true, data: latestPage}});
            await secondPending;
            const previousPage = {...emptyCursorPagination(), data: [{id: 99}], count: 1};
            first.resolve({bool: true, data: isFlatCursor(path, name) ? previousPage : {bool: true, data: previousPage}});
            await firstPending;
            assert.deepEqual(valueAt(context, recordsPath).data, [{id: 42}], "una navegación anterior no reemplaza la respuesta más reciente");
        }
    });
}

test("POS restaurante conserva el plano del mismo contexto ante fallos transitorios, con carga silenciosa o explícita", async () => {
    const path = root + "Operations/service_operations/main.vue";
    for(const silent of [false, true]) for(const rejected of [false, true]) {
        const request = deferred(), calls = [];
        const load = method(path, "getBoard", {Requests: {
            get: options => {calls.push(options); return request.promise;}, valid: ({result}) => Boolean(result?.bool && result?.data?.bool)
        }, Alerts: {modals: noop}});
        const stations = [{id: 7, name: "Mesa del salón", active_session: {id: 19}}], session = {id: 19, items: [{id: 8}]};
        const context = {restaurantDisposed: false, selectedBranch: {id: 1}, selectedFloor: {id: 2}, boardAccessDenied: false,
            boardRequestSequence: 0, loading: false, saving: false, boardRefreshing: false, stations, selectedSession: session,
            config: {routes: {board: "/board"}}, applyOperationalActions: noop, syncStationMetadata: noop};
        const pending = load.call(context, {silent});
        assert.deepEqual(calls, [{route: "/board", data: {branch_id: 1, service_floor_id: 2}}]);
        assert.equal(context.loading, !silent); assert.equal(context.boardRefreshing, true);
        assert.equal(context.stations, stations, "el refresco del mismo piso no borra las mesas ni sus pedidos");
        if(rejected) request.reject(new Error("conexión perdida")); else request.resolve({bool: false, code: 500});
        await pending;
        assert.equal(context.stations, stations); assert.equal(context.selectedSession, session);
        assert.equal(context.loading, false); assert.equal(context.boardRefreshing, false);
        assert.match(context.boardError, /última información disponible/);
    }
});

test("POS restaurante cambia de piso por el board vigente y nunca conserva mesas del piso anterior si falla", async () => {
    const path = root + "Operations/service_operations/main.vue", request = deferred(), calls = [];
    const load = method(path, "getBoard", {Requests: {
        get: options => {calls.push(options); return request.promise;}, valid: ({result}) => Boolean(result?.bool && result?.data?.bool)
    }, Alerts: {modals: noop}});
    const select = method(path, "selectFloor", {});
    const nextFloor = {id: 3, name: "Terraza"};
    const context = {restaurantDisposed: false, selectedBranch: {id: 1}, selectedFloor: {id: 2}, boardAccessDenied: false,
        boardRequestSequence: 0, detailRequestSequence: 0, loading: false, saving: false, boardRefreshing: false,
        stations: [{id: 7, name: "Mesa del salón anterior"}], selectedSession: {id: 19},
        config: {routes: {board: "/board"}}, applyOperationalActions: noop, syncStationMetadata: noop};
    context.getBoard = load.bind(context);
    const pending = select.call(context, nextFloor);
    assert.equal(context.selectedFloor, nextFloor); assert.deepEqual(context.stations, []); assert.equal(context.selectedSession, null);
    assert.equal(context.loading, true); assert.equal(context.detailRequestSequence, 1);
    assert.deepEqual(calls, [{route: "/board", data: {branch_id: 1, service_floor_id: 3}}]);
    request.resolve({bool: false, code: 500}); await pending;
    assert.deepEqual(context.stations, []); assert.equal(context.selectedFloor, nextFloor);
    assert.equal(context.loading, false); assert.equal(context.boardRefreshing, false); assert.ok(context.boardError);
});

test("clientes devuelve el foco al buscador después de retirar el botón de limpiar del vacío", async () => {
    const request = deferred();
    let focusCount = 0;
    let searchCount = 0;
    const allFields = {code: "all", label: "Todos los filtros"};
    const allStatuses = {code: "", label: "Todos los estados"};
    const context = {
        entityList: {filters: {filter_by: {code: "name"}, word: "sin coincidencias", status: {code: "active"}}},
        filterByOptions: [allFields], statusFilterOptions: [allStatuses],
        handleSearch: () => {searchCount++; return request.promise;},
        focusCustomerDirectory: () => {focusCount++;}
    };
    const clear = method(root + "Customers/customers/main.vue", "clearCustomerFilters", {});
    const pending = clear.call(context);
    assert.deepEqual(context.entityList.filters, {filter_by: allFields, word: "", status: allStatuses});
    assert.equal(searchCount, 1);
    assert.equal(focusCount, 0, "el buscador recupera el foco cuando termina la recarga");
    request.resolve();
    await pending;
    assert.equal(focusCount, 1);
});

test("Platform vacía el listado al consultar y permite reintentar la página que falló", async () => {
    const requests = [];
    const run = method("resources/js/Platform/pages/TenantIndex.vue", "loadTenants", {
        api: {get: (route, options) => {
            const request = deferred();
            requests.push({route, options, request});
            return request.promise;
        }},
        errorMessage: () => "fallo"
    });
    const context = {apiBase: "/tenants", tenants: [{id: 1}], meta: {total: 25, last_page: 3}, appliedFilters: {search: "cliente"}, sortDirection: "desc", listRequest: createLatestRequest()};
    const pending = run.call(context, 2);
    assert.deepEqual(context.tenants, []);
    assert.deepEqual(context.meta, {current_page: 1, last_page: 1, total: 0});
    requests[0].request.reject(new Error("fallo de red"));
    await pending;
    assert.deepEqual(context.tenants, []);
    assert.equal(context.loading, false);
    assert.equal(context.listError, "fallo");
    const retry = run.call(context, context.requestedPage);
    assert.equal(context.listError, "");
    assert.deepEqual(requests[1].options.params, {search: "cliente", sort_direction: "desc", page: 2, per_page: 20});
    requests[1].request.resolve({data: {data: [{id: 2}], meta: {current_page: 2, last_page: 3, total: 25}}});
    await retry;
    assert.deepEqual(context.tenants, [{id: 2}]);
    assert.equal(context.meta.current_page, 2);
    assert.equal(context.loading, false);
});

test("Platform aplica Buscar y Limpiar por separado del orden y conserva la consulta hasta el siguiente envío", async () => {
    const file = "resources/js/Platform/pages/TenantIndex.vue";
    const calls = [];
    const context = {
        loading: false,
        filters: {search: "  brasas  ", status: "active"},
        appliedFilters: {search: "", status: ""},
        sortDirection: "asc",
        sortOptions: [{code: "asc"}, {code: "desc"}],
        searchTenants: method(file, "searchTenants", {
            platformValidation: (_contract, _name, values) => ({available: true, errors: {}, payload: {...values, search: values.search.trim()}})
        }),
        loadTenants(page) {calls.push({page, ...this.appliedFilters, sortDirection: this.sortDirection});},
        $refs: {tenantSearch: {focus: () => calls.push("focus")}}
    };
    await context.searchTenants();
    context.filters = {search: "borrador", status: "inactive"};
    method(file, "changeSort", {}).call(context, "desc");
    method(file, "changeSort", {}).call(context, "desc");
    method(file, "changeSort", {}).call(context, "invalid");
    assert.deepEqual(context.filters, {search: "borrador", status: "inactive"});
    await method(file, "clearTenantFilters", {}).call(context);
    assert.deepEqual(context.filters, {search: "", status: ""});
    assert.deepEqual(calls, [
        {page: 1, search: "brasas", status: "active", sortDirection: "asc"},
        {page: 1, search: "brasas", status: "active", sortDirection: "desc"},
        {page: 1, search: "", status: "", sortDirection: "desc"},
        "focus"
    ]);
});

test("Platform ignora el resultado antiguo y una respuesta inesperada muestra un error de consulta", async () => {
    const requests = [];
    const run = method("resources/js/Platform/pages/TenantIndex.vue", "loadTenants", {
        api: {get: (_route, options) => {
            const request = deferred();
            requests.push({options, request});
            return request.promise;
        }},
        errorMessage: () => "fallo"
    });
    const context = {apiBase: "/tenants", appliedFilters: {search: ""}, sortDirection: "asc", listRequest: createLatestRequest()};
    const first = run.call(context);
    context.sortDirection = "desc";
    const second = run.call(context);
    assert.equal(requests[0].options.signal.aborted, true);
    requests[0].request.resolve({data: {data: [{id: 1}], meta: {current_page: 1}}});
    await first;
    assert.equal(context.loading, true);
    assert.deepEqual(context.tenants, []);
    requests[1].request.resolve({data: "<html>Inicio de sesión</html>"});
    await second;
    assert.equal(context.loading, false);
    assert.equal(context.listError, "fallo");
    assert.deepEqual(context.tenants, []);
});

test("el expediente de clientes elimina el resultado anterior al buscar y refrescar, incluso ante errores", async () => {
    for(const rejected of [false, true]) {
        const request = deferred();
        const run = method(root + "Customers/customers/CustomerHistoryPanel.vue", "loadPage", {
            fetchCustomerHistory: () => request.promise, emptyCursorPagination, customerHistoryError, customerHistoryIdentity
        });
        const context = {
            active: true, customerId: 1, baseRoute: "/customers", applied: {type: "all", period_type: "last_3_months"},
            page: {data: [{id: 7, type: "sales"}]}, pageRequest: createLatestRequest(), handleAccessError: () => false, resetSummary: noop
        };
        const pending = run.call(context);
        assert.deepEqual(context.page.data, []);
        assert.equal(context.loading, true);
        if(rejected) request.reject(new Error("fallo de red"));
        else request.resolve({customer: {id: 1, name: "Ana"}, page: {...emptyCursorPagination(), data: [{id: 8, type: "attendances"}]}, range: {}});
        await pending;
        assert.deepEqual(context.page.data.map(record => record.id), rejected ? [] : [8]);
        assert.equal(context.loading, false);
        if(rejected) assert.match(context.error, /No pudimos consultar/);
    }
});

test("Mi empresa conserva su skeleton hasta que el editor recibe los datos", async () => {
    const pending = deferred();
    const context = {
        routeActions: {initParams: "/companies/init-params"}, options: {}, identityDocumentTypes: [],
        entityForms: {data: {}}, initialLoading: false
    };
    const initialize = method(root + "Organizations/companies/main.vue", "initialize", {
        Requests: {get: () => pending.promise, valid: ({result}) => Boolean(result?.bool)},
        initialData: {id: null, legal_name: ""}
    });

    const opening = initialize.call(context);
    assert.equal(context.initialLoading, true);
    pending.resolve({bool: true, data: {config: {company: {records: [{id: 7, legal_name: "Empresa de prueba"}]}, actions: {update: false}}}});
    await opening;
    assert.equal(context.initialLoading, false);
    assert.equal(context.loadError, "");
    assert.equal(context.entityForms.data.legal_name, "Empresa de prueba");
    assert.equal(context.canUpdate, false);
});

for(const path of ["Catalogs/brands", "Catalogs/categories", "Catalogs/products", "Catalogs/services", "Catalogs/subscriptions", "Organizations/branches", "Organizations/users", "Organizations/roles"]) {
    test(`${path}: el skeleton termina con initParams mientras el primer listado sigue pendiente`, async () => {
        const params = deferred();
        const list = deferred();
        const started = deferred();
        const events = [];
        const run = method(root + path + "/main.vue", "mounted", {
            navbarItem: noop, Alerts: {tooltips: noop, swals: options => events.push(options)},
            document: {getElementById: () => null}
        });
        const load = () => { started.resolve(); return list.promise; };
        const context = {
            config: {entity: {page: {menu: {id: "menu"}}}}, initialLoading: true,
            initParams: () => params.promise, listEntity: load, listRoles: load, initOthers: load,
            $nextTick: async () => {}, initModalListeners: noop, brandForm: {extras: {modals: {default: {id: "brand"}}}}
        };
        if(path === "Organizations/branches") context.initializeBranches = method(root + path + "/main.vue", "initializeBranches", {Alerts: {tooltips: noop}});
        if(path === "Organizations/roles") context.initializeRoles = method(root + path + "/main.vue", "initializeRoles", {});
        const pending = run.call(context);
        assert.equal(context.initialLoading, true);
        assert.deepEqual(events, []);
        params.resolve(true);
        await started.promise;
        assert.equal(context.initialLoading, false);
        assert.deepEqual(events, []);
        list.resolve();
        await pending;
    });
}

for(const resource of ["movements", "miscExpenses"]) test(resource + ": el panel integrado limpia, conserva cursor y filtros y descarta respuestas tardías", async () => {
    const path=root+"Finance/cash_registers/CashRegisterRecordsPanel.vue";
    let request, calls=0;
    const dependencies={emptyCursorPagination, fetchCashRecordPage:({filters,link},signal)=>{
        calls++; assert.deepEqual(filters,{search:"HIST-QA",cash_source:"unlinked"}); assert.ok(signal instanceof AbortSignal); return request.promise;
    },cashHistoryError:()=>"No pudimos consultar los registros."};
    const load=method(path,"loadPage",dependencies);
    const make=()=>{
        const context={resource,active:true,optionsReady:true,registerId:null,baseRoute:"/cash-registers",options:{actions:{create:true}},
            applied:{search:"HIST-QA",cash_source:"unlinked"},page:{data:[{id:1}],next_page_url:"/next"},readRequest:createLatestRequest(),
            optionsRequest:createLatestRequest(),writeRequest:createLatestRequest(),downloadRequest:createLatestRequest(),detailRequest:createLatestRequest(),$emit:noop};
        context.cancelTransaction=method(path,"cancelTransaction",{}).bind(context);
        context.context=()=>({resource:context.resource,id:context.registerId,baseRoute:context.baseRoute});
        context.sameContext=old=>context.active&&old.resource===context.resource&&old.id===context.registerId&&old.baseRoute===context.baseRoute;
        return context;
    };
    for(const rejected of [false,true]) {
        const context=make(); request=deferred(); const pending=load.call(context,"/cash-registers/movements?cursor=opaque");
        assert.deepEqual(context.page.data,[]); assert.equal(context.loading,true); assert.equal(context.lastLink,"/cash-registers/movements?cursor=opaque");
        if(rejected) request.reject(new Error("fallo de red")); else request.resolve({...emptyCursorPagination(),data:[{id:42}]});
        await pending; assert.equal(context.loading,false); assert.deepEqual(context.page.data,rejected?[]:[{id:42}]);
        if(rejected) assert.ok(context.error); assert.equal("total" in context.page,false);
    }
    const context=make(),first=deferred(),second=deferred(); request=first; const prior=load.call(context,"/first"); request=second; const latest=load.call(context,"/second");
    second.resolve({...emptyCursorPagination(),data:[{id:42}]}); await latest; first.resolve({...emptyCursorPagination(),data:[{id:99}]}); await prior;
    assert.deepEqual(context.page.data,[{id:42}]);
    request=deferred(); const abandoned=load.call(context,"/third"); const cancel=method(path,"cancelRequests",{emptyCursorPagination}); await cancel.call(context); request.resolve({...emptyCursorPagination(),data:[{id:99}]}); await abandoned;
    assert.deepEqual(context.page.data,[]); assert.equal(context.optionsReady,false);
    const forbidden=make(); request=deferred(); const denied=load.call(forbidden); request.reject({response:{status:403}}); await denied;
    assert.deepEqual(forbidden.page.data,[]); assert.equal(forbidden.optionsReady,false); assert.deepEqual(forbidden.options,{}); assert.equal(calls,6);
});
