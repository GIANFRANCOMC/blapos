import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {cursorRequest} from "../../resources/js/System/Helpers/CursorPagination.js";
import {separatorNumber} from "../../resources/js/Shared/Numbers.js";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");
const source = read("resources/js/System/Components/Paginator.vue");
const {descriptor} = parse(source);
const paginator = new Function("ListResultCount", "CursorPaginator", descriptor.script.content
    .replace(/^import .*;\s*$/gm, "")
    .replace("export default", "return"))({}, {});

const context = () => {
    const instance = {align: "start"};
    for(const [name, method] of Object.entries(paginator.methods)) instance[name] = method.bind(instance);
    return instance;
};

test("el paginador compartido muestra primera y última página y bloquea extremos", () => {
    globalThis.window = {location: {origin: "http://demo.blapos.test"}};
    const instance = context();
    const links = instance.buildWindowedLinks([
        {url: null, label: "&laquo; Previous", active: false},
        {url: "/items?page=1", label: "1", active: true},
        {url: "/items?page=2", label: "2", active: false},
        {url: null, label: "...", active: false},
        {url: "/items?page=100", label: "100", active: false},
        {url: "/items?page=2", label: "Next &raquo;", active: false}
    ]);

    assert.equal(instance.displayLabel(links[0], 0), "Primera");
    assert.equal(instance.displayLabel(links.at(-1), links.length - 1), "Última");
    assert.equal(instance.navigable(links[0]), false);
    assert.equal(instance.navigable(links.at(-1)), true);
    assert.equal(links.at(-1).url, "/items?page=100");
    const emitted = [];
    instance.$emit = (event, payload) => emitted.push({event, payload});
    instance.onPageClick(links[0]);
    instance.onPageClick(links.find(link => link.active));
    assert.equal(emitted.length, 0);
    instance.onPageClick(links.at(-1));
    assert.equal(emitted.length, 1);

    const onlyPage = instance.buildWindowedLinks([
        {url: null, label: "&laquo; Previous", active: false},
        {url: "/items?page=1", label: "1", active: true},
        {url: null, label: "Next &raquo;", active: false}
    ]);
    assert.equal(onlyPage[0].url, null);
    assert.equal(onlyPage.at(-1).lastPage, 1);
    assert.equal(onlyPage.at(-1).url, null);
    assert.equal(onlyPage.filter(link => link.active).length, 1);

    const finalPage = instance.buildWindowedLinks([
        {url: "/items?page=99", label: "&laquo; Previous", active: false},
        {url: "/items?page=1", label: "1", active: false},
        {url: null, label: "...", active: false},
        {url: "/items?page=100", label: "100", active: true},
        {url: null, label: "Next &raquo;", active: false}
    ]);
    assert.equal(finalPage[0].url, "/items?page=1");
    assert.equal(finalPage.at(-1).url, null);
    assert.equal(instance.navigable(finalPage.at(-1)), false);

    assert.match(source, /<button[\s\S]*?:disabled="!navigable\(link\)"/);
    assert.doesNotMatch(source, /href="javascript:void\(0\);"/);

    const filters = {filter: {search: "actual", cash_register_id: 7}, page: 99, cursor: "anterior"};
    const request = cursorRequest("/cash-registers/movements/list", {url: "https://otro.example/list?cursor=opaco%2Bfirmado%3D&per_page=25&page=999&filter[search]=viejo#tabla"}, filters);
    assert.deepEqual(request, {route: "/cash-registers/movements/list", data: {filter: filters.filter, cursor: "opaco+firmado=", per_page: 25}});
    assert.deepEqual(cursorRequest("/list", null, filters), {route: "/list", data: {filter: filters.filter}});
    assert.equal(filters.cursor, "anterior", "no modifica el estado de filtros del consumidor");

    const cursorSource = read("resources/js/System/Components/CursorPaginator.vue");
    const cursorDescriptor = parse(cursorSource).descriptor;
    const cursorPaginator = new Function("FgButton", "separatorNumber", cursorDescriptor.script.content
        .replace(/^import .*;\s*$/gm, "")
        .replace("export default", "return"))({}, separatorNumber);
    const navigations = [];
    const cursorContext = {loading: false, failed: false, pagination: {prev_page_url: "/list?cursor=anterior"}, $emit: (event, url) => navigations.push({event, url})};
    cursorPaginator.methods.navigate.call(cursorContext, null);
    cursorContext.loading = true;
    cursorPaginator.methods.navigate.call(cursorContext, "/list?cursor=siguiente");
    cursorContext.loading = false;
    cursorContext.failed = true;
    cursorPaginator.methods.navigate.call(cursorContext, "/list?cursor=siguiente");
    assert.deepEqual(navigations, []);
    cursorContext.failed = false;
    cursorPaginator.methods.navigate.call(cursorContext, "/list?cursor=siguiente");
    assert.deepEqual(navigations, [{event: "navigate", url: "/list?cursor=siguiente"}]);
    assert.equal(cursorContext.pendingFocus, "next");
    cursorPaginator.methods.navigate.call(cursorContext, "/list?cursor=anterior");
    assert.equal(cursorContext.pendingFocus, "previous");
    cursorContext.loading = true;
    cursorPaginator.methods.reset.call(cursorContext);
    assert.equal(navigations.length, 2, "el reinicio espera a que termine la consulta");
    cursorContext.loading = false;
    cursorPaginator.methods.reset.call(cursorContext);
    assert.deepEqual(navigations.at(-1), {event: "reset", url: undefined});

    const focusCalls = [];
    const focusTarget = {focus: options => focusCalls.push(options)};
    const focusContext = {pendingFocus: "next", $nextTick: run => run(), $refs: {navigation: {
        querySelector: selector => selector.includes('="next"') ? focusTarget : null
    }}};
    cursorPaginator.watch.loading.call(focusContext, true);
    assert.equal(focusCalls.length, 0);
    cursorPaginator.watch.loading.call(focusContext, false);
    assert.deepEqual(focusCalls, [{preventScroll: true}]);
    assert.equal(focusContext.pendingFocus, null);
    focusContext.pendingFocus = "next";
    focusContext.$refs.navigation.querySelector = selector => selector === "button:not(:disabled)" ? focusTarget : null;
    cursorPaginator.watch.loading.call(focusContext, false);
    assert.equal(focusCalls.length, 2, "al llegar al extremo mantiene el foco en una acción disponible");
    focusContext.pendingFocus = "reset";
    focusContext.$refs = {};
    assert.doesNotThrow(() => cursorPaginator.watch.loading.call(focusContext, false));
    assert.equal(cursorPaginator.computed.showReset.call({hasCursor: true, failed: false, visibleCount: 0}), true);
    assert.equal(cursorPaginator.computed.showReset.call({hasCursor: true, failed: true, visibleCount: 0}), true);
    assert.equal(cursorPaginator.computed.showReset.call({hasCursor: true, failed: false, visibleCount: 5}), false);
    assert.doesNotMatch(cursorSource, /Primera|Última|\.total|last_page|current_page/);
});

test("el paginador es compacto sin alterar globalmente los botones deshabilitados", () => {
    const styles = read("resources/css/Shared/components.css");
    assert.match(styles, /\.fg-pagination__links \{[^}]*flex-wrap: wrap;[^}]*gap: 4px;/);
    assert.match(styles, /\.fg-pagination__button:disabled:not\(\[aria-current\]\)/);
    assert.match(styles, /\.fg-pagination__button\[aria-current="page"\] \{[^}]*background: var\(--fg-primary\)/);

});

test("el cursor revela la acción enfocada después de actualizar el DOM, también en el último tramo", () => {
    const cursorSource = read("resources/js/System/Components/CursorPaginator.vue");
    const cursorDescriptor = parse(cursorSource).descriptor;
    const cursorPaginator = new Function("FgButton", "separatorNumber", cursorDescriptor.script.content
        .replace(/^import .*;\s*$/gm, "")
        .replace("export default", "return"))({}, separatorNumber);
    const calls = [];
    const ticks = [];
    const action = name => ({
        focus: options => calls.push([name, "focus", options]),
        scrollIntoView: options => calls.push([name, "reveal", options])
    });
    const next = action("next");
    const previous = action("previous");
    const instance = {pendingFocus: "next", $nextTick: callback => ticks.push(callback), $refs: {navigation: {
        querySelector: selector => selector.includes('="next"') ? next : null
    }}};

    cursorPaginator.watch.loading.call(instance, true);
    assert.equal(ticks.length, 0, "espera a que termine la carga");
    cursorPaginator.watch.loading.call(instance, false);
    assert.deepEqual(calls, [], "el botón se busca una vez renderizada la página nueva");
    ticks.shift()();
    assert.deepEqual(calls, [
        ["next", "focus", {preventScroll: true}],
        ["next", "reveal", {block: "nearest", inline: "nearest", behavior: "auto"}]
    ]);
    assert.equal(instance.pendingFocus, null);

    instance.pendingFocus = "next";
    instance.$refs.navigation.querySelector = selector => selector === "button:not(:disabled)" ? previous : null;
    cursorPaginator.watch.loading.call(instance, false);
    ticks.shift()();
    assert.deepEqual(calls.slice(2), [
        ["previous", "focus", {preventScroll: true}],
        ["previous", "reveal", {block: "nearest", inline: "nearest", behavior: "auto"}]
    ], "si Siguiente queda deshabilitado, revela la acción disponible");
    assert.equal(instance.pendingFocus, null);
});
