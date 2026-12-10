import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {LatestListRequestMixin, createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {cursorRequest, emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {createRestaurantBoardSync, restaurantStationMetadata} from "../../resources/js/System/Pages/Operations/service_operations/restaurantBoardSync.js";
import {restaurantCapacityLabel} from "../../resources/js/Shared/restaurantLayout.js";

const source = readFileSync(new URL("../../resources/js/System/Pages/Operations/service_operations/main.vue", import.meta.url), "utf8");
const deferred = () => {let resolve; const promise = new Promise(yes => {resolve = yes;}); return {promise, resolve};};

function clock() {
    let nextId = 0;
    const timers = new Map(), listeners = new Map();
    const target = prefix => ({
        hidden: false,
        addEventListener: (name, handler) => listeners.set(`${prefix}:${name}`, handler),
        removeEventListener: (name, handler) => {if(listeners.get(`${prefix}:${name}`) === handler) listeners.delete(`${prefix}:${name}`);},
        setTimeout: (handler, delay) => {timers.set(++nextId, {handler, delay}); return nextId;},
        clearTimeout: id => timers.delete(id)
    });
    const windowTarget = target("window"), documentTarget = target("document");
    return {timers, listeners, windowTarget, documentTarget,
        emit: (prefix, event) => listeners.get(`${prefix}:${event}`)?.(),
        tick() {const [id, timer] = timers.entries().next().value; timers.delete(id); return timer.handler();}
    };
}

function environment(get = async () => success(), patch = async () => ({bool: true, data: {bool: true}})) {
    const script = parse(source).descriptor.script.content.replace(/^import .*;\s*$/gm, "").replace("export default", "return");
    const modals = [], notifications = [], events = [], writes = [], fakeWindow = {location: {pathname: "/service-operations/restaurant"}, setInterval: () => 9, clearInterval: id => events.push(["clearInterval", id])};
    const document = {activeElement: null};
    const dependencies = {
        window: fakeWindow, document, LatestListRequestMixin, cursorRequest, emptyCursorPagination, InitialPageMixin: {}, createOptionSearch: () => ({}),
        Requests: {config: () => ({routes: {board: "/board", sessions: "/sessions"}}), get, patch: async options => {writes.push(options); return patch(options);}, valid: ({result}) => Boolean(result?.bool && result?.data?.bool)},
        Alerts: {modals: value => modals.push(value), toastrs: value => notifications.push(value), loading() {}, close() {}}, Utils: {separatorNumber: value => Number(value).toFixed(2)}, navbarItem() {},
        createRestaurantBoardSync, restaurantStationMetadata, restaurantCapacityLabel,
        systemFieldAttrs: () => ({}), systemFormLimitErrors: () => ({}), presentFormErrors: async () => {}
    };
    for(const name of ["AppTabs", "CopyButton", "FgButton", "FgField", "FormModal", "ListOrderSelect", "LocalizedDateField", "StatusBadge", "TableActionsDropdown", "RestaurantFloorPlan", "CatalogImage", "CatalogImageGallery", "RestaurantItemOption"]) dependencies[name] = {};
    const component = new Function(...Object.keys(dependencies), script)(...Object.values(dependencies));
    const vm = {...component.data(), entityListRequest: createLatestRequest(), beginEntityListRequest() {return this.entityListRequest.start();}, $refs: {}, $nextTick: async callback => callback?.(), selectedBranch: {id: 1}, selectedFloor: {id: 2, name: "Salón"}};
    for(const [key, method] of Object.entries(component.methods)) vm[key] = method.bind(vm);
    for(const [key, getter] of Object.entries(component.computed)) Object.defineProperty(vm, key, {get: () => getter.call(vm)});
    return {vm, component, modals, notifications, events, writes, document, window: fakeWindow};
}
const table = (overrides = {}) => ({id: 7, service_floor_id: 2, name: "Mesa nueva", capacity: 6, color: "#815436", material: "wood", shape: "square", position_x: 35, position_y: 40, ...overrides});
const area = (id, name, overrides = {}) => ({id, name, service_floor_id: 2, status: "active", ...overrides});
const allowedActions = {openSession: true, operate: true, preparation: true, checkout: true};
const success = (overrides = {}) => ({bool: true, data: {bool: true, data: {actions: {...allowedActions}, floors: [{id: 2, name: "Salón renovado"}], selected_floor_id: 2, stations: [table()], ...overrides}}});

async function renderPage(state = {}) {
    const {component} = environment();
    const render = new Function("Vue", compile(parse(source).descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const blank = {render: () => null};
    const slots = {render() {return Vue.h("div", [this.$slots.default?.({id: "qa-field", describedBy: undefined}), this.$slots.actions?.()]);}};
    const Page = {...component, mixins: [], data: () => ({...component.data(), initialLoading: false, remoteOptions: {items: {loading: false}, customers: {loading: false}}, ...state}), render,
        components: Object.fromEntries(["AppTabs", "CopyButton", "FgButton", "FgField", "FormModal", "ListOrderSelect", "StatusBadge", "TableActionsDropdown", "RestaurantFloorPlan", "InitialLoadTransition", "FgEmptyState", "FgPageHeader", "FgSelect", "FgListLoading", "Paginator", "ResponsiveTable", "InputNumber", "InputText", "PageSkeleton"].map(name => [name, blank]))};
    Object.assign(Page.components, {
        InitialLoadTransition: slots, FgField: slots, FgPageHeader: slots,
        FgButton: {render() {return Vue.h("button", this.$attrs, this.$slots.default?.());}},
        StatusBadge: {props: ["formattedStatus"], render() {return Vue.h("span", this.formattedStatus);}},
        FgEmptyState: {props: ["title"], render() {return Vue.h("div", {"data-empty": true}, this.title);}},
        RestaurantFloorPlan: {props: ["tables"], render() {return Vue.h("div", this.tables.map(table => this.$slots.table?.({table})));}},
        CatalogImage: {props: ["src", "kind"], render() {return Vue.h("img", this.src ? {src: this.src} : {"data-kind": this.kind});}},
        CatalogImageGallery: {
            props: ["urls", "name"],
            render() {return Vue.h("div", {"data-gallery": this.name}, this.urls.map(url => Vue.h("img", {src: url})));}
        },
        RestaurantItemOption: {props: ["item"], render() {return Vue.h("span", {"data-option-image": this.item.image_urls?.[0]}, this.item.label);}},
        FgSelect: {
            props: ["options", "modelValue"],
            render() {
                return Vue.h("div", [
                    ...(this.options || []).map(option => this.$slots.option?.(option)),
                    this.modelValue && this.$slots["selected-option"]?.(this.modelValue)
                ]);
            }
        }
    });
    const context = {}, html = await renderToString(Vue.createSSRApp(Page), context);
    return html + Object.values(context.teleports || {}).join("");
}

test("restaurant orders display the cover and offer the available gallery to readers", async () => {
    const urls = ["https://example.com/dish.webp", "https://example.com/detail.webp"];
    const session = {
        id: 19,
        status: "in_progress",
        station: table(),
        items: [
            {id: 5, name: "Ceviche", status: "pending", item: {image_urls: urls}},
            {id: 6, name: "Agua", status: "pending", item: {image_urls: ["https://example.com/water.webp"]}},
            {id: 7, name: "Pan", status: "pending", item_type: "product", item: {is_dish: true}}
        ],
        events: []
    };
    const html = await renderPage({selectedSession: session});
    assert.match(html, /class="fg-restaurant-item-cover"><img src="https:\/\/example\.com\/dish\.webp">/);
    assert.match(html, /data-gallery="Ceviche"[^>]*><img src="https:\/\/example\.com\/dish\.webp"><img src="https:\/\/example\.com\/detail\.webp">/);
    assert.match(html, /<img src="https:\/\/example\.com\/water\.webp">/);
    assert.match(html, /class="fg-restaurant-item-cover"><img data-kind="recipe">/);
    assert.doesNotMatch(html, /Ver imágenes de Agua|Ver imágenes de Pan/);
    assert.match(html, /<strong>Pan<\/strong>/);
});

test("a reader can reach the image disclosure and cycle focus back to the close button", () => {
    const {vm, document} = environment();
    const close = {tabIndex: 0, getClientRects: () => [1], focus: () => { document.activeElement = close; }};
    const gallery = {tabIndex: 0, getClientRects: () => [1]};
    vm.$refs.sessionDetail = {querySelectorAll: selector => selector.includes("summary") ? [close, gallery] : [close]};
    document.activeElement = close;
    let trapped = false;
    const tab = {key: "Tab", preventDefault: () => { trapped = true; }};
    vm.handleDetailKeydown(tab);
    assert.equal(trapped, false, "el botón Cerrar permite avanzar al resumen de la galería");
    document.activeElement = gallery;
    vm.handleDetailKeydown(tab);
    assert.equal(trapped, true);
    assert.equal(document.activeElement, close);
});

test("restaurant item selection keeps the image URL on remote option and selected value", async () => {
    const item = {id: 5, name: "Ceviche", price: 20, image_urls: ["https://example.com/dish.webp"]};
    const {vm} = environment();
    vm.options.items.records = [item];
    assert.equal(vm.itemOptions[0].image_urls, item.image_urls);
    const html = await renderPage({
        selectedSession: {id: 19, status: "in_progress", station: table(), items: [], events: []},
        actions: allowedActions,
        detailForm: {item: vm.itemOptions[0], user: null},
        options: vm.options
    });
    assert.equal((html.match(/data-option-image="https:\/\/example\.com\/dish\.webp"/g) || []).length, 2);
});

test("the scheduler coalesces focus and visibility and never overlaps a pending automatic read", async () => {
    const time = clock(), pending = deferred(); let calls = 0;
    const sync = createRestaurantBoardSync({...time, refresh: () => {calls++; return pending.promise;}, canRefresh: () => true});
    sync.start(); sync.start(); assert.equal(time.timers.size, 1); assert.equal(time.listeners.size, 2);
    assert.equal([...time.timers.values()][0].delay, 30000);
    const first = time.tick(); await time.emit("window", "focus"); await time.emit("document", "visibilitychange");
    assert.equal(calls, 1); assert.equal(time.timers.size, 0);
    pending.resolve(); await first; assert.equal(time.timers.size, 1);
    sync.stop(); assert.equal(time.timers.size, 0); assert.equal(time.listeners.size, 0);
});

test("a hidden tab suspends periodic reads and returning visible refreshes immediately", async () => {
    const time = clock(); let calls = 0;
    const sync = createRestaurantBoardSync({...time, refresh: async () => calls++, canRefresh: () => true});
    sync.start(); time.documentTarget.hidden = true; await time.emit("document", "visibilitychange");
    await time.emit("window", "focus"); assert.equal(calls, 0); assert.equal(time.timers.size, 0);
    time.documentTarget.hidden = false; await time.emit("document", "visibilitychange");
    assert.equal(calls, 1); assert.equal(time.timers.size, 1); sync.stop();
});

test("saving or foreground loading postpones refresh, and stopping an in-flight read never restarts timers", async () => {
    const time = clock(), pending = deferred(); let allowed = false, calls = 0;
    const sync = createRestaurantBoardSync({...time, refresh: () => {calls++; return pending.promise;}, canRefresh: () => allowed});
    sync.start(); await time.tick(); assert.equal(calls, 0); assert.equal(time.timers.size, 1);
    allowed = true; const request = time.tick(); assert.equal(calls, 1);
    sync.stop(); pending.resolve(); await request; assert.equal(time.timers.size, 0); assert.equal(time.listeners.size, 0);
});

test("silent layout refresh updates a busy table without replacing its attention, order, forms or focus", async () => {
    const pending = deferred(), {vm, notifications} = environment(() => pending.promise);
    const items = [{id: 8, name: "Pedido vigente", preparation_status: "preparing"}], history = [{id: 3, event: "started"}];
    vm.selectedSession = {id: 19, status: "in_progress", station: {id: 7, name: "Mesa anterior", extra: "retain"}, items, events: history};
    vm.operationForm = {note: "Borrador sin enviar", user: {id: 4}}; vm.detailForm = {item: {id: 30}, user: {id: 4}};
    const originalSession = vm.selectedSession, originalForms = [vm.operationForm, vm.detailForm];
    vm.areas = [area(8, "Salón principal"), area(9, "Bar")]; vm.selectedArea = "8";
    vm.stations = [table({name: "Mesa anterior", service_floor_area_id: 8})];
    const request = vm.getBoard({silent: true});
    assert.equal(vm.loading, false); assert.equal(vm.boardRefreshing, true); assert.equal(vm.stations[0].name, "Mesa anterior");
    pending.resolve(success({areas: vm.areas, stations: [table({service_floor_area_id: 9, active_session: {id: 19, status: "in_progress"}})]})); await request;
    assert.equal(vm.selectedArea, "8"); assert.deepEqual(vm.visibleStations, []);
    assert.equal(vm.selectedSession, originalSession); assert.equal(vm.selectedSession.station.name, "Mesa nueva");
    assert.equal(vm.selectedSession.station.service_floor_area_id, 9);
    assert.equal(vm.selectedSession.station.extra, "retain"); assert.equal(vm.selectedSession.items, items); assert.equal(vm.selectedSession.events, history);
    assert.equal(vm.operationForm, originalForms[0]); assert.equal(vm.detailForm, originalForms[1]); assert.equal(vm.operationForm.note, "Borrador sin enviar");
    assert.equal(vm.selectedFloor.name, "Salón renovado"); assert.equal(vm.loading, false); assert.equal(vm.boardRefreshing, false); assert.deepEqual(notifications, []);
});

test("metadata projection excludes operational session payloads and does not mutate the source", () => {
    const station = table({service_floor_area_id: 10, active_session: {id: 9}, sessions: [], created_by: 1}); const projected = restaurantStationMetadata(station);
    assert.equal(projected.name, station.name); assert.equal(projected.active_session, undefined); assert.equal(projected.sessions, undefined); assert.equal(projected.created_by, undefined);
    assert.equal(projected.material, "wood");
    assert.equal(projected.service_floor_area_id, 10);
    assert.equal(restaurantStationMetadata(table({material: null})).material, null);
    assert.equal(restaurantStationMetadata(table({service_floor_area_id: null})).service_floor_area_id, null);
    projected.name = "Local"; assert.equal(station.name, "Mesa nueva");
});

test("the floor area's filter renders the same selection, count and capacity for the map and list", async () => {
    const areas = [area(8, "Salón principal"), area(9, "Bar"), area(10, "Zona de juegos")];
    const floors = [{id: 2, name: "Primer piso", stations_count: 3}];
    const stations = [
        table({name: "Mesa Central", service_floor_area_id: 8}),
        table({id: 13, name: "Mesa Taburetes", service_floor_area_id: 9, capacity: 2, active_session: {id: 4, status: "in_progress"}}),
        table({id: 14, name: "Mesa Histórica", service_floor_area_id: null, capacity: 3})
    ];
    const state = {areas, floors, stations, selectedFloor: floors[0], actions: allowedActions};
    const wholeFloor = await renderPage(state);
    assert.match(wholeFloor, /Todo el piso/);
    assert.match(wholeFloor, /Sin área/);
    assert.match(wholeFloor, /<strong>3 mesas<\/strong><span>Capacidad total 11 personas<\/span>/);
    assert.match(wholeFloor, /Mesa Central.*Mesa Taburetes.*Mesa Histórica/);
    for(const showMobileFloorPlan of [false, true]) {
        const bar = await renderPage({...state, selectedArea: "9", showMobileFloorPlan});
        assert.match(bar, /<strong>1 mesa<\/strong><span>Capacidad total 2 personas<\/span>/);
        assert.match(bar, /Disponibles 0.*Pendientes 0.*En atención 1/);
        assert.match(bar, /Mesa Taburetes/);
        assert.doesNotMatch(bar, /Mesa Central|Mesa Histórica/);
        assert.match(bar, showMobileFloorPlan ? /Ver lista/ : /Ver plano/);
    }
    const legacy = await renderPage({...state, selectedArea: "unassigned"});
    assert.match(legacy, /Mesa Histórica/);
    assert.doesNotMatch(legacy, /Mesa Central|Mesa Taburetes/);
    const empty = await renderPage({...state, selectedArea: "10"});
    assert.match(empty, /Esta área aún no tiene mesas/);
    assert.match(empty, /<strong>0 mesas<\/strong><span>Capacidad total 0 personas<\/span>/);
    assert.doesNotMatch(empty, /Ver plano/);
    const services = await renderPage({...state, isRestaurant: false});
    assert.doesNotMatch(services, /Todo el piso|Capacidad total/);
});

test("a refresh retains an available area and recovers when the active selection stops applying", async () => {
    let response;
    const {vm} = environment(async () => response);
    vm.selectedArea = "8";
    response = success({areas: [area(8, "Bar")], stations: [table({service_floor_area_id: 8}), table({id: 9})]});
    await vm.getBoard({silent: true});
    assert.equal(vm.selectedArea, "8"); assert.deepEqual(vm.visibleStations.map(station => station.id), [7]);

    response = {bool: false, code: 500};
    await vm.getBoard({silent: true});
    assert.equal(vm.selectedArea, "8"); assert.deepEqual(vm.areas.map(area => area.id), [8]);

    response = success({areas: [area(8, "Bar", {status: "inactive"}), area(9, "Otro piso", {service_floor_id: 99}), area(10, "Juegos")]});
    await vm.getBoard({silent: true});
    assert.equal(vm.selectedArea, ""); assert.deepEqual(vm.areas.map(area => area.id), [10]);
    assert.equal(vm.visibleStations, vm.stations);

    vm.selectedArea = "unassigned";
    response = success({areas: [area(10, "Juegos")], stations: [table({service_floor_area_id: 10})]});
    await vm.getBoard({silent: true});
    assert.equal(vm.selectedArea, ""); assert.equal(vm.visibleStations, vm.stations);
});

test("the table drawing distinguishes materials and shapes while capacity remains exact", async () => {
    const visual = readFileSync(new URL("../../resources/js/System/Components/RestaurantTableVisual.vue", import.meta.url), "utf8");
    const {descriptor, errors} = parse(visual);
    assert.deepEqual(errors, []);
    const render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const TableVisual = {...new Function(descriptor.script.content.replace("export default", "return"))(), render};
    const visualFor = (station) => renderToString(Vue.createSSRApp({render: () => Vue.h(TableVisual, {table: station})}));
    const wood = await visualFor(table({capacity: 6, material: "wood", shape: "rectangle"}));
    const glass = await visualFor(table({capacity: 2, material: "glass", shape: "round", color: "#abc1c4"}));
    const plastic = await visualFor(table({capacity: 18, material: "plastic", shape: "square", color: "#d9c7ab"}));
    const legacy = await visualFor(table({material: null, color: "#2899e5"}));

    assert.match(wood, /data-material="wood" data-shape="rectangle"/);
    assert.match(wood, /fg-restaurant-table-visual__grain/);
    assert.equal((wood.match(/class="fg-restaurant-table-visual__seat"/g) || []).length, 6);
    assert.match(glass, /data-material="glass" data-shape="round"/);
    assert.match(glass, /--fg-restaurant-table-color:#abc1c4/);
    assert.match(plastic, /data-material="plastic" data-shape="square"/);
    assert.equal((plastic.match(/class="fg-restaurant-table-visual__seat"/g) || []).length, 12);
    assert.match(legacy, /data-material="solid"/);
    assert.match(legacy, /--fg-restaurant-table-color:#2899e5/);
    assert.equal(restaurantCapacityLabel(18), "18 personas");
    assert.equal(restaurantCapacityLabel(1), "1 persona");
});

test("an open table form keeps its entered customer and item while physical fields change", async () => {
    const {vm} = environment(); vm.sessionForm = {...vm.sessionForm, station: table({name: "Anterior", material: "glass"}), customer: {id: 31}, item: {id: 12}, quantity: 3};
    const original = vm.sessionForm; await vm.getBoard({silent: true});
    assert.equal(vm.sessionForm, original); assert.equal(vm.sessionForm.station.name, "Mesa nueva"); assert.equal(vm.sessionForm.customer.id, 31); assert.equal(vm.sessionForm.item.id, 12); assert.equal(vm.sessionForm.quantity, 3); assert.equal(vm.sessionStationUnavailable, false);
    assert.equal(vm.sessionForm.station.material, "wood");
});

test("a detail read started before a board refresh cannot restore an old physical table label", async () => {
    const detail = deferred(), {vm} = environment(({route}) => route.startsWith("/sessions/") ? detail.promise : Promise.resolve(success()));
    vm.options.users = [{id: 4}]; const read = vm.selectSession({id: 19}); await vm.getBoard({silent: true});
    const items = [{id: 40, name: "Pedido"}]; detail.resolve({bool: true, data: {bool: true, data: {id: 19, station: table({name: "Nombre antiguo"}), assigned_user_id: 4, items}}}); await read;
    assert.equal(vm.selectedSession.station.name, "Mesa nueva"); assert.equal(vm.selectedSession.items, items);
});

test("a detail read issued after the last board keeps its newer physical table information", async () => {
    const {vm} = environment(async () => ({bool: true, data: {bool: true, data: {id: 19, station: table({name: "Más reciente que el plano"})}}}));
    vm.options.users = []; vm.stations = [table({name: "Plano anterior"})]; await vm.selectSession({id: 19});
    assert.equal(vm.selectedSession.station.name, "Más reciente que el plano");
});

test("a table removed or occupied elsewhere disables stale opening without discarding the form", async () => {
    for(const stations of [[], [table({active_session: {id: 99}})]]) {
        let writes = 0; const {vm} = environment(async () => success({stations}));
        vm.sessionForm.station = table(); vm.sessionForm.customer = {id: 31}; vm.perform = () => writes++;
        await vm.getBoard({silent: true}); await vm.saveSession();
        assert.equal(vm.sessionStationUnavailable, true); assert.equal(vm.sessionForm.customer.id, 31); assert.equal(writes, 0);
    }
});

test("a late response from a previous branch cannot overwrite the new branch or finish its loader", async () => {
    const reads = [], {vm} = environment(() => {const read = deferred(); reads.push(read); return read.promise;});
    const first = vm.getBoard(); vm.selectedBranch = {id: 4}; vm.selectedFloor = null;
    const second = vm.getBoard(); reads[0].resolve(success()); await first;
    assert.equal(vm.loading, true); assert.equal(vm.boardRefreshing, true); assert.deepEqual(vm.floors, []);
    reads[1].resolve(success({floors: [{id: 10, name: "Otra sucursal"}], selected_floor_id: 10, stations: [table({id: 50, service_floor_id: 10})]})); await second;
    assert.equal(vm.selectedFloor.id, 10); assert.equal(vm.stations[0].id, 50); assert.equal(vm.loading, false);
});

test("switching floors rejects a late board and accepts the server fallback when the chosen floor was inactivated", async () => {
    const reads = [], {vm} = environment(() => {const read = deferred(); reads.push(read); return read.promise;});
    const first = vm.getBoard({silent: true}); const second = vm.selectFloor({id: 6, name: "Terraza"});
    reads[1].resolve(success({floors: [{id: 9, name: "Piso disponible"}], selected_floor_id: 9, stations: [table({id: 51, service_floor_id: 9})]})); await second;
    reads[0].resolve(success()); await first;
    assert.equal(vm.selectedFloor.id, 9); assert.equal(vm.stations[0].id, 51); assert.equal(vm.loading, false);
});

test("a failed explicit floor change never shows the previous floor tables under the new floor", async () => {
    const pending = deferred(), {vm} = environment(() => pending.promise);
    vm.stations = [table({name: "Mesa del salón anterior"})];
    const read = vm.selectFloor({id: 6, name: "Terraza"});
    assert.equal(vm.selectedFloor.id, 6); assert.deepEqual(vm.stations, []); assert.equal(vm.loading, true);
    pending.resolve({bool: false, code: 500}); await read;
    assert.equal(vm.selectedFloor.id, 6); assert.deepEqual(vm.stations, []); assert.equal(vm.loading, false); assert.ok(vm.boardError);
});

test("automatic reads skip writes and foreground loading, and transient errors retain the last board with a retry message", async () => {
    let reads = 0; const {vm, notifications} = environment(async () => {reads++; return {bool: false, code: 500};});
    vm.stations = [table()]; const board = vm.stations;
    vm.saving = true; await vm.getBoard({silent: true}); vm.saving = false; vm.loading = true; await vm.getBoard({silent: true});
    assert.equal(reads, 0); vm.loading = false; await vm.getBoard({silent: true});
    assert.equal(reads, 1); assert.equal(vm.stations, board); assert.match(vm.boardError, /última información/); assert.deepEqual(notifications, []);
});

test("revoked access clears visible tenant data, closes the table form and stops polling without periodic alerts", async () => {
    for(const code of [401, 403]) {
        const {vm, modals, notifications} = environment(async () => ({bool: false, code})); let stopped = 0;
        vm.boardSync = {stop: () => stopped++}; vm.floors = [{id: 2}]; vm.stations = [table()]; vm.selectedSession = {id: 3, station: table()}; vm.sessionForm.station = table();
        await vm.getBoard({silent: true});
        assert.equal(vm.boardAccessDenied, true); assert.deepEqual(vm.floors, []); assert.deepEqual(vm.stations, []); assert.equal(vm.selectedSession, null); assert.equal(vm.sessionForm.station, null); assert.equal(stopped, 1);
        assert.deepEqual(modals, [{type: "hide", id: "fgServiceSessionModal"}]); assert.deepEqual(notifications, []); assert.match(vm.boardError, /acceso/);
    }
});

test("unmount invalidates a pending board and session read and removes the synchronization loop", async () => {
    const pending = deferred(), {vm, component, events} = environment(() => pending.promise); let stopped = 0;
    vm.timer = 9; vm.boardSync = {stop: () => stopped++}; const read = vm.getBoard({silent: true});
    component.beforeUnmount.call(vm); pending.resolve(success()); await read;
    assert.deepEqual(vm.floors, []); assert.equal(vm.restaurantDisposed, true); assert.equal(vm.detailRequestSequence, 1); assert.equal(stopped, 1); assert.deepEqual(events, [["clearInterval", 9]]);
});

test("unmount during initialization cannot create a late board poller", async () => {
    const pending = deferred(), {vm, component} = environment(); let reads = 0;
    vm.loadInitialParams = () => pending.promise; vm.refresh = async () => reads++;
    const mounted = component.mounted.call(vm); component.beforeUnmount.call(vm); pending.resolve(true); await mounted;
    assert.equal(reads, 0); assert.equal(vm.boardSync, undefined);
});

test("the component compiles with non-destructive sync and an explicit unavailable-table explanation", () => {
    assert.equal(parse(source).errors.length, 0);
    assert.match(source, /sessionStationUnavailable/); assert.match(source, /Esta mesa ya no está disponible/);
    assert.doesNotMatch(source, /async getStations\(/);
});

test("an empty board distinguishes unavailable access, unconfigured floors and recoverable errors", async () => {
    const selectedBranch = {code: 1, label: "Sucursal de prueba"};
    for(const [message, denied] of [["No se pudieron actualizar las mesas.", false], ["Tu acceso a las mesas ha cambiado.", true], ["", false]]) {
        const html = await renderPage({selectedBranch, boardError: message, boardAccessDenied: denied});
        if(message) {
            assert.doesNotMatch(html, /Esta sucursal aún no tiene pisos disponibles/); assert.ok(html.includes(message));
            assert.equal(html.includes("Reintentar"), !denied);
        } else {
            assert.match(html, /Esta sucursal aún no tiene pisos disponibles/); assert.doesNotMatch(html, /Reintentar/);
        }
    }
    const html = await renderPage({selectedBranch: null});
    assert.match(html, /No hay sucursales disponibles para el POS/);
    assert.doesNotMatch(html, /Esta sucursal aún no tiene pisos disponibles|Reintentar/);
});

test("operational capabilities default to denied, and direct stale intents cannot invoke a mutation or POS navigation", async () => {
    const {vm, modals} = environment(); let writes = 0;
    vm.selectedSession = {id: 19, status: "in_progress", items: [{id: 5}]}; vm.perform = async () => writes++;
    assert.deepEqual(vm.actions, {openSession: false, operate: false, preparation: false, checkout: false});
    assert.equal(vm.canEditSession, false); assert.equal(vm.canCheckoutSession, false);
    vm.openSessionModal(table()); await vm.saveSession(); await vm.addSessionItem(); await vm.changeSessionStatus("complete");
    await vm.changeItemStatus({id: 5}, "start"); await vm.changePreparationStatus({id: 5}, "ready"); await vm.reassignSession();
    await vm.pauseSession(); await vm.resumeSession(); await vm.cancelSession(); vm.goToPos();
    assert.equal(writes, 0); assert.deepEqual(modals, []); assert.equal(vm.sessionFormVisible, false);
});

test("fresh board capabilities revoke operation controls while preserving the selected attention and its order", async () => {
    const noActions = {openSession: false, operate: false, preparation: false, checkout: false};
    const {vm, modals} = environment(async () => success({actions: noActions}));
    vm.actions = {...allowedActions}; const items = [{id: 5}], session = {id: 19, status: "in_progress", station: table(), items};
    vm.selectedSession = session; vm.openSessionModal(table()); vm.sessionForm.customer = {id: 30};
    assert.equal(vm.canEditSession, true); assert.equal(vm.canCheckoutSession, true);
    await vm.getBoard({silent: true});
    assert.equal(vm.selectedSession, session); assert.equal(vm.selectedSession.items, items); assert.equal(vm.canEditSession, false); assert.equal(vm.canCheckoutSession, false);
    assert.equal(vm.sessionForm.customer.id, 30); assert.equal(vm.sessionStationUnavailable, true);
    assert.deepEqual(modals.at(-1), {type: "hide", id: "fgServiceSessionModal"});
});

test("initParams applies the same explicit capability contract to the service page and never interprets truthy strings as grants", async () => {
    const {vm} = environment(async () => ({bool: true, data: {bool: true, config: {branches: [], users: [], sessionStatuses: [], actions: {openSession: true, operate: "true", preparation: 1, checkout: false}}}}));
    vm.isRestaurant = false; await vm.initParams();
    assert.deepEqual(vm.actions, {openSession: true, operate: false, preparation: false, checkout: false});
    vm.applyOperationalActions(); assert.deepEqual(vm.actions, {openSession: false, operate: false, preparation: false, checkout: false});
});

test("revoking an action restores detail focus only when its focused control was removed", async () => {
    const {vm, document} = environment(); let focused = 0;
    vm.actions = {...allowedActions}; vm.selectedSession = {id: 19, status: "in_progress"};
    const control = {isConnected: true}; document.activeElement = control;
    vm.$refs.sessionDetail = {contains: element => element === control}; vm.$refs.closeSessionDetail = {focus: () => focused++};
    const ticks = []; vm.$nextTick = callback => ticks.push(callback);
    vm.applyOperationalActions({...allowedActions}); assert.equal(ticks.length, 0); assert.equal(focused, 0);
    vm.applyOperationalActions({...allowedActions, operate: false}); assert.equal(ticks.length, 1);
    ticks.shift()(); assert.equal(focused, 0);
    vm.actions = {...allowedActions}; vm.applyOperationalActions({...allowedActions, operate: false});
    control.isConnected = false; ticks.shift()(); assert.equal(focused, 1);
    document.activeElement = {}; vm.actions = {...allowedActions}; vm.applyOperationalActions({}); assert.equal(ticks.length, 0);
});

test("a reader sees the occupied table detail and order without operational controls, and cannot open a free table", async () => {
    const session = {id: 19, status: "in_progress", reference: "QA-19", station: table(), items: [{id: 5, name: "Pedido conservado", status: "pending", preparation_status: "pending"}], events: []};
    const html = await renderPage({selectedSession: session, floors: [{id: 2, name: "Salón"}], stations: [table({id: 8, name: "Mesa libre"})]});
    assert.match(html, /Pedido conservado/); assert.match(html, /Mesa nueva/);
    assert.doesNotMatch(html, /Gestión de la atención|Reasignar|Pausar|Cancelar atención|>Agregar<|>Preparar<|Cobrar en POS|Finalizar sin venta|Iniciar atención/);
    assert.match(html, /class="fg-service-map-station__body" disabled/);
});

test("an operator sees permitted attention and kitchen actions while checkout requires its own capability", async () => {
    const session = {id: 19, status: "in_progress", reference: "QA-19", station: table(), items: [{id: 5, name: "Pedido conservado", status: "pending", preparation_status: "pending"}], events: []};
    const html = await renderPage({selectedSession: session, actions: {...allowedActions, checkout: false}});
    assert.match(html, /Gestión de la atención/); assert.match(html, /Reasignar/); assert.match(html, /Pausar/); assert.match(html, /Preparar/); assert.match(html, /Finalizar sin venta/);
    assert.doesNotMatch(html, /Cobrar en POS/);
    const checkoutOnly = await renderPage({selectedSession: session, actions: {openSession: false, operate: false, preparation: false, checkout: true}});
    assert.match(checkoutOnly, /Cobrar en POS/); assert.doesNotMatch(checkoutOnly, /Gestión de la atención|Finalizar sin venta/);
});

test("restaurant order displays its stored quantity and unit price for the kitchen", async () => {
    const session = {id: 19, status: "in_progress", reference: "QA-19", station: table(), items: [{id: 5, name: "Pedido doble", quantity: "2.000", unit_price: "12.500", status: "pending", preparation_status: "preparing"}], events: []};
    const html = await renderPage({selectedSession: session});
    assert.match(html, /Pedido doble/);
    assert.match(html, /2 × S\/ 12\.50/);
    assert.match(html, /En preparación/);
});

test("return hints select only an available branch and let the scoped board resolve its floor", async () => {
    const config = {actions: {...allowedActions}, branches: [{id: 1, name: "Primera"}, {id: 9, name: "Autorizada"}], users: [], sessionStatuses: []};
    for(const [search, expectedBranch, expectedFloor] of [["?branch_id=9&service_floor_id=12", 9, 12], ["?branch_id=999&service_floor_id=12", 1, null], ["?branch_id=9&service_floor_id=bad", 9, null]]) {
        const env = environment(async () => ({bool: true, data: {bool: true, config}}));
        env.window.location.search = search;
        env.vm.selectedFloor = null;
        await env.vm.initParams();
        assert.equal(env.vm.selectedBranch.id, expectedBranch);
        assert.equal(env.vm.selectedFloor?.id || null, expectedFloor);
    }
    const services = environment(async () => ({bool: true, data: {bool: true, config}}));
    services.vm.isRestaurant = false; services.vm.selectedFloor = null; services.window.location.search = "?branch_id=9&service_floor_id=12";
    await services.vm.initParams();
    assert.equal(services.vm.selectedBranch.id, 9);
    assert.equal(services.vm.selectedFloor, null);
});

test("a sale return restores its area's selection only when confirmed on the requested branch and floor", async () => {
    const config = {actions: {...allowedActions}, branches: [{id: 1, name: "Primera"}, {id: 9, name: "Autorizada"}], users: [], sessionStatuses: []};
    const floors = [{id: 2, name: "Piso"}, {id: 3, name: "Respaldo"}];
    const cases = [
        ["branch_id=9&service_floor_id=2&service_floor_area_id=8", 2, area(8, "Bar"), "8"],
        ["branch_id=999&service_floor_id=2&service_floor_area_id=8", 2, area(8, "Bar"), ""],
        ["branch_id=9&service_floor_id=bad&service_floor_area_id=8", 2, area(8, "Bar"), ""],
        ["branch_id=9&service_floor_id=2&service_floor_area_id=1.3", 2, area(8, "Bar"), ""],
        ["branch_id=9&service_floor_id=2&service_floor_area_id=8", 2, area(8, "Bar", {status: "inactive"}), ""],
        ["branch_id=9&service_floor_id=2&service_floor_area_id=8", 3, area(8, "Bar de otro piso", {service_floor_id: 3}), ""]
    ];
    for(const [query, selectedFloorId, returnedArea, expectedArea] of cases) {
        const board = success({floors, selected_floor_id: selectedFloorId, areas: [returnedArea]});
        const reads = [], env = environment(async ({route, data}) => {
            if(route !== "/board") return {bool: true, data: {bool: true, config}};
            reads.push(data);
            return board;
        });
        env.vm.selectedFloor = null;
        env.window.location.search = `?${query}`;
        await env.vm.initParams();
        await env.vm.getBoard();
        assert.equal(env.vm.selectedArea, expectedArea, query);
        assert.equal(env.vm.selectedFloor.id, selectedFloorId);
        assert.deepEqual(Object.keys(reads[0]), ["branch_id", "service_floor_id"]);
    }
});

test("canceling an attention requires a trimmed reason and never sends whitespace or unauthorized actions", async () => {
    const env = environment();
    const {vm} = env;
    vm.selectedSession = {id: 19, status: "in_progress"};
    vm.actions = {...allowedActions};
    vm.operationForm.note = "   ";
    await vm.cancelSession();
    assert.equal(env.writes.length, 0);
    vm.operationForm.note = "  Solicitud del cliente  ";
    let operation;
    vm.perform = async options => {operation = options; await options.request();};
    await vm.cancelSession();
    assert.equal(env.writes.length, 1);
    assert.equal(env.writes[0].data.reason, "Solicitud del cliente");
    assert.equal(operation.sessionId, 19);
    vm.actions.operate = false;
    await vm.cancelSession();
    assert.equal(env.writes.length, 1);
});

test("a confirmed cancellation shows its terminal response even if the subsequent detail read fails", async () => {
    const canceled = {id: 19, status: "canceled", station: table(), duration_minutes: 6, items: [{id: 8, status: "canceled", duration_minutes: 4}], events: []};
    const env = environment(async request => request.route === "/board" ? success() : {bool: false, data: {bool: false, msg: "No disponible"}}, async () => ({bool: true, data: {bool: true, msg: "Atención cancelada", data: canceled}}));
    const {vm} = env;
    vm.selectedSession = {id: 19, status: "in_progress", station: table()};
    vm.actions = {...allowedActions}; vm.operationForm.note = "Sin consumo";
    await vm.cancelSession();
    assert.equal(env.writes.length, 1);
    assert.equal(vm.selectedSession.status, "canceled");
    assert.equal(vm.selectedSession.items[0].status, "canceled");
    assert.equal(vm.canEditSession, false); assert.equal(vm.canCheckoutSession, false);
    assert.equal(vm.operationForm.note, ""); assert.equal(vm.saving, false);
});

test("an interrupted mutation releases the loader guard while preserving the cancellation reason", async () => {
    const env = environment(async () => success(), async () => {throw Error("Connection lost");});
    const {vm} = env;
    vm.selectedSession = {id: 19, status: "in_progress"}; vm.actions = {...allowedActions}; vm.operationForm.note = "Conservar motivo";
    await vm.cancelSession();
    assert.equal(vm.saving, false); assert.equal(vm.operationForm.note, "Conservar motivo");
    assert.equal(vm.selectedSession.status, "in_progress");
    assert.equal(env.notifications.length, 1); assert.match(env.notifications[0].subtitle, /Revisa la atención/);
});

test("canceled restaurant detail shows the final item state and frozen time instead of active kitchen status", async () => {
    const session = {id: 19, status: "canceled", reference: "QA-CANCEL", station: table(), duration_minutes: 6, items: [{id: 8, name: "Pedido cancelado", quantity: 2, unit_price: 12.5, status: "canceled", preparation_status: "preparing", started_at: "2026-12-04T12:00:00", duration_minutes: 4}], events: []};
    const html = await renderPage({selectedSession: session, actions: {...allowedActions}});
    assert.match(html, /Cancelado/); assert.match(html, /4 min/);
    assert.doesNotMatch(html, /En preparación|>Preparar<|>Finalizar<|Cancelar atención|Cobrar en POS|Gestión de la atención/);
    const {vm} = environment();
    const item = session.items[0], before = vm.elapsedLabel(item); vm.now += 3600000;
    assert.equal(vm.elapsedLabel(item), before);
    assert.equal(vm.elapsedLabel({...item, started_at: null}), "Sin iniciar");
});

test("pause history remains visible for an active reader but never overrides a terminal attention state", async () => {
    const session = {id: 19, status: "in_progress", reference: "QA-PAUSED", station: table(), duration_minutes: 6, items: [], events: [{id: 1, event_type: "paused"}]};
    for(const status of ["pending", "in_progress"]) {
        const html = await renderPage({selectedSession: {...session, status}, actions: {openSession: false, operate: false, preparation: false, checkout: false}});
        assert.match(html, /fg-badge fg-badge--warning">Pausada/);
        assert.doesNotMatch(html, /Gestión de la atención|Reanudar<|Cobrar en POS/);
    }
    for(const [status, label] of [["canceled", "Cancelada"], ["completed", "Finalizada"]]) {
        const html = await renderPage({selectedSession: {...session, status, events: [...session.events, {id: 2, event_type: status}]}, actions: {...allowedActions}});
        assert.match(html, new RegExp(`<span[^>]*>${label}</span>`));
        assert.doesNotMatch(html, /fg-badge fg-badge--warning">Pausada|Gestión de la atención|Reanudar<|Cobrar en POS/);
    }
    const {vm} = environment();
    for(const record of [null, undefined, {}, {...session, status: "canceled"}, {...session, status: "completed"}]) assert.equal(vm.isSessionPaused(record), false);
    assert.equal(vm.isSessionPaused({...session, events: [...session.events, {id: 2, event_type: "resumed"}]}), false);
});
