import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {emptyPagination} from "../../resources/js/System/Helpers/ListState.js";
import {cursorRequest, emptyCursorPagination, hasListCursor} from "../../resources/js/System/Helpers/CursorPagination.js";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

function alertsRequest({
    download = async () => ({bool: true}),
    showExportReady = async () => {}
} = {}) {
    const events = [];
    const requests = [];
    let resolveRequest;
    let rejectRequest;
    const source = read("resources/js/System/Pages/Warehouses/inventory/inventoryState.js");
    const dependencies = {};
    for(const match of source.matchAll(/^import (.+) from ".*";$/gm)) {
        for(const name of match[1].replace("* as ", "").replace(/[{}\s]/g, "").split(",")) dependencies[name] = {};
    }
    const context = {
        appliedFilters: {warehouse: {code: 1}},
        requestVersion: 1,
        loadingStock: false,
        loadingAlerts: false,
        stockAlerts: emptyCursorPagination(),
        appliedAlertProductSearch: "",
        alertProductSearch: "",
        alertMinimumStatus: {code: ""},
        appliedAlertMinimumStatus: "",
        alertSortDirection: "desc",
        async $nextTick() { events.push("render"); }
    };
    dependencies.Alerts = {
        loading() { events.push("loading"); },
        close() { events.push("close"); },
        async showExportReady(options) {
            events.push(`ready:${options.format}`);
            await showExportReady(options);
        },
        toastrs({subtitle}) { events.push(`error:${subtitle}`); },
        modals({id}) {
            assert.equal(id, "inventoryStockAlertsModal");
            assert.equal(context.loadingAlerts, false);
            events.push("modal");
        }
    };
    dependencies.Requests = {
        emptyPagination,
        config: () => "/alerts",
        get(options) {
            events.push("request");
            requests.push(options);
            return new Promise((resolve, reject) => {
                resolveRequest = resolve;
                rejectRequest = reject;
            });
        },
        async download(options) {
            events.push("download");
            requests.push(options);
            return download(options);
        }
    };
    Object.assign(dependencies, {cursorRequest, emptyCursorPagination, hasListCursor});
    const component = new Function(...Object.keys(dependencies), source
        .replace(/^import .*;\s*$/gm, "")
        .replace("export default", "return"))(...Object.values(dependencies));
    let pending;
    context.listStockAlerts = options => pending = component.methods.listStockAlerts.call(context, options);
    return {
        context,
        events,
        requests,
        run: context.listStockAlerts,
        get pending() { return pending; },
        search: component.methods.searchStockAlerts.bind(context),
        sort: component.methods.sortStockAlerts.bind(context),
        download: component.methods.downloadStockAlerts.bind(context),
        respond: result => resolveRequest(result),
        reject: () => rejectRequest(new Error("network error"))
    };
}

test("Stock mínimo conserva el filtro aplicado en búsqueda, paginación y descargas", async () => {
    for(const minimum of ["", "configured", "unconfigured"]) {
        const request = alertsRequest();
        request.context.alertProductSearch = " tuerca ";
        request.context.alertMinimumStatus = {code: minimum};
        request.search();
        assert.equal(request.requests[0].data.product_search, "tuerca");
        assert.equal(request.requests[0].data.minimum_status, minimum);
        assert.equal(request.requests[0].data.per_page, 10);
        assert.equal(request.requests[0].data.pagination, "cursor");
        request.respond({bool: true, data: {...emptyCursorPagination(), count: 1, data: [{id: 1}]}});
        await request.pending;

        const page = request.run({url: "/alerts?cursor=NEXT"});
        assert.equal(request.requests[1].data.cursor, "NEXT");
        assert.equal(request.requests[1].data.minimum_status, minimum);
        assert.equal(request.requests[1].data.per_page, 10);
        assert.equal(request.requests[1].data.product_search, "tuerca");
        request.respond({bool: true, data: {...emptyCursorPagination(), count: 1, data: [{id: 2}]}});
        await page;

        request.context.alertMinimumStatus = {code: "draft-change"};
        request.context.alertProductSearch = "borrador";
        const reordered = request.sort("asc");
        assert.equal(request.requests.at(-1).route, "/alerts");
        assert.equal(request.requests.at(-1).data.sort_direction, "asc");
        assert.equal(request.requests.at(-1).data.minimum_status, minimum);
        assert.equal(request.requests.at(-1).data.product_search, "tuerca");
        assert.equal(request.requests.at(-1).data.cursor, undefined);
        request.respond({bool: true, data: {...emptyCursorPagination(), count: 1, data: [{id: 1}]}});
        await reordered;

        for(const format of ["pdf", "excel"]) {
            await request.download(format);
            assert.equal(request.requests.at(-1).data.minimum_status, minimum);
            assert.equal(request.requests.at(-1).data.product_search, "tuerca");
            assert.equal(request.requests.at(-1).data.export, format);
            assert.equal(request.requests.at(-1).data.sort_direction, "asc");
            assert.equal(request.requests.at(-1).data.cursor, undefined);
            assert.equal(request.requests.at(-1).expectedFormat, format === "pdf" ? "PDF" : "Excel");
        }
    }
});

test("las descargas de alertas cierran la carga antes de confirmar el formato y mantienen el bloqueo hasta cerrar", async () => {
    let dismiss;
    const request = alertsRequest({showExportReady: () => new Promise(resolve => { dismiss = resolve; })});
    request.context.stockAlerts = {...emptyCursorPagination(), data: [{id: 1}], count: 1};
    const pending = request.download("pdf");
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(request.events, ["loading", "download", "close", "ready:PDF"]);
    assert.equal(request.context.downloadingAlerts, true);
    await request.download("excel");
    assert.equal(request.requests.length, 1);
    dismiss();
    await pending;
    assert.equal(request.context.downloadingAlerts, false);
});

test("un fallo al descargar alertas cierra la carga y conserva el mensaje sin confirmación", async () => {
    const request = alertsRequest({download: async () => ({bool: false, data: {msg: "Acceso denegado."}})});
    request.context.stockAlerts = {...emptyCursorPagination(), data: [{id: 1}], count: 1};
    await request.download("excel");
    assert.deepEqual(request.events, ["loading", "download", "close", "error:Acceso denegado."]);
    assert.equal(request.context.downloadingAlerts, false);
});

test("Ver alertas mantiene cerrada la modal durante la consulta y la abre con los resultados", async () => {
    const request = alertsRequest();
    const pending = request.run({showModal: true});
    await Promise.resolve();
    assert.deepEqual(request.events, ["loading", "request"]);
    assert.equal(request.context.loadingAlerts, true);
    await request.run({showModal: true});
    assert.deepEqual(request.events, ["loading", "request"]);
    const data = {...emptyCursorPagination(), count: 1, data: [{id: 10}]};
    request.respond({bool: true, data});
    await pending;
    assert.equal(request.context.stockAlerts, data);
    assert.deepEqual(request.events, ["loading", "request", "close", "render", "modal"]);
});

test("una respuesta vacía o fallida abre la modal después del loader con su estado correspondiente", async () => {
    for(const result of [{bool: true, data: emptyCursorPagination()}, {bool: false, data: {msg: "Error de consulta"}}, null]) {
        const request = alertsRequest();
        const pending = request.run({showModal: true});
        await Promise.resolve();
        assert.equal(request.events.includes("modal"), false);
        result ? request.respond(result) : request.reject();
        await pending;
        assert.deepEqual(request.events.slice(-3), ["close", "render", "modal"]);
        if(!result?.bool) assert.ok(request.context.stockAlertsError);
        else assert.equal(request.context.stockAlerts.count, 0);
    }
});

test("una respuesta de un contexto anterior no abre la modal de alertas", async () => {
    for(const change of [context => { context.requestVersion++; }, context => { context.appliedFilters.warehouse = {code: 2}; }]) {
        const request = alertsRequest();
        const pending = request.run({showModal: true});
        await Promise.resolve();
        change(request.context);
        request.respond({bool: true, data: {...emptyCursorPagination(), count: 1, data: [{id: 10}]}});
        await pending;
        assert.equal(request.events.includes("modal"), false);
        assert.equal(request.context.stockAlerts.count, 0);
    }
});

test("buscar y paginar alertas actualiza los datos sin solicitar otra apertura", async () => {
    for(const options of [{}, {url: "/alerts?cursor=NEXT"}]) {
        const request = alertsRequest();
        const pending = request.run(options);
        request.respond({bool: true, data: emptyCursorPagination()});
        await pending;
        assert.deepEqual(request.events, ["loading", "request", "close"]);
    }
});

test("cada apertura de alertas restablece los filtros antes de consultar y limpia las filas anteriores", async () => {
    const request = alertsRequest();
    for(let opening = 0; opening < 2; opening++) {
        request.context.alertProductSearch = "filtro anterior";
        request.context.alertMinimumStatus = {code: "configured"};
        request.context.appliedAlertProductSearch = "búsqueda anterior";
        request.context.appliedAlertMinimumStatus = "unconfigured";
        request.context.stockAlerts = {...emptyCursorPagination(), data: [{id: 88}], count: 1};
        const pending = request.run({showModal: true});
        assert.deepEqual(request.context.stockAlerts.data, []);
        await Promise.resolve();
        assert.equal(request.context.alertProductSearch, "");
        assert.equal(request.context.alertMinimumStatus.code, "");
        assert.equal(request.requests.at(-1).data.product_search, "");
        assert.equal(request.requests.at(-1).data.minimum_status, "");
        request.respond({bool: true, data: {...emptyCursorPagination(), data: [{id: opening}], count: 1}});
        await pending;
    }
});

test("paginar alertas conserva los filtros aplicados hasta pulsar Buscar", async () => {
    const request = alertsRequest();
    request.context.appliedAlertProductSearch = "anterior";
    request.context.appliedAlertMinimumStatus = "configured";
    request.context.alertProductSearch = " actual ";
    request.context.alertMinimumStatus = {code: "unconfigured"};
    const pending = request.run({url: "https://example.test/maliciosa?cursor=NEXT&product_search=distinto"});
    assert.equal(request.requests[0].route, "/alerts");
    assert.equal(request.requests[0].data.cursor, "NEXT");
    assert.equal(request.requests[0].data.product_search, "anterior");
    assert.equal(request.requests[0].data.minimum_status, "configured");
    request.respond({bool: true, data: emptyCursorPagination()});
    await pending;
    request.search();
    assert.equal(request.requests[1].data.product_search, "actual");
    assert.equal(request.requests[1].data.minimum_status, "unconfigured");
    assert.equal(request.requests[1].data.cursor, undefined);
    request.respond({bool: true, data: emptyCursorPagination()});
    await request.pending;
});

test("las alertas se consultan al abrirlas y muestran un único listado con paginación", () => {
    const base = "resources/js/System/Pages/Warehouses/inventory/";
    const page = read(base + "stock.vue");
    const state = read(base + "inventoryState.js");
    const modal = read(base + "StockAlertsModal.vue");
    const listStock = state.slice(state.indexOf("async listStock("), state.indexOf("async listStockAlerts("));
    assert.doesNotMatch(listStock, /listStockAlerts|type: "alerts"/);
    const button = page.match(/<FgButton\b[^>]*\baria-label="Ver alertas"[^>]*>/)?.[0] || "";
    assert.match(button, /icon="fa-solid fa-bell fa-shake"/);
    assert.match(button, /:disabled="initialLoading \|\| !canViewStockAlerts"/);
    assert.match(button, /title="Ver alertas" data-bs-toggle="tooltip" @click="viewStockAlerts"/);
    assert.doesNotMatch(button, /data-bs-target/);
    assert.match(page, /viewStockAlerts\(event\)[\s\S]*?dismissTooltip\(event\.currentTarget\)[\s\S]*?this\.listStockAlerts\(\{showModal: true\}\)/);
    assert.match(state, /async listStockAlerts[\s\S]*?inventoryPage\("alerts", url,[\s\S]*?status: "open"/);
    assert.match(modal, /<FormModal modal-id="inventoryStockAlertsModal" title="Alertas de stock"[^>]*modal-size="modal-xl"/);
    assert.match(modal, /<InventoryTable[^>]*scroll-records[\s\S]*?v-for="alert in alerts\.data"[\s\S]*?<\/InventoryTable>\s*<Paginator[^>]*:pagination="alerts"[^>]*:loading="loading"/);
});
