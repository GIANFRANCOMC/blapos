import assert from "node:assert/strict";
import test from "node:test";
import {readFileSync} from "node:fs";
import {parse} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";

const source = readFileSync(new URL("../../resources/js/Shared/AppTabs.vue", import.meta.url), "utf8");
const {descriptor, errors} = parse(source);
assert.deepEqual(errors, []);
const component = new Function(descriptor.script.content.replace("export default", "return"))();
component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
const records = [{id: "profile", label: "Ficha"}, {id: "history", label: "Historial"}, {id: "carnet", label: "Carnet"}];

function instance(orientation = "horizontal") {
    const focused = [];
    const vm = {
        tabs: records, modelValue: "profile", orientation,
        $emit(name, id) {assert.equal(name, "update:modelValue"); this.modelValue = id;},
        $nextTick(callback) {callback();},
        selectedTab() {return {focus: options => focused.push({id: this.modelValue, options})};}
    };
    for(const name of ["selectTab", "selectAndFocus", "handleKeydown"]) vm[name] = component.methods[name].bind(vm);
    Object.defineProperty(vm, "activeIndex", {get: component.computed.activeIndex.bind(vm)});
    const press = key => {let prevented = false; vm.handleKeydown({key, preventDefault() {prevented = true;}}); return prevented;};
    return {vm, press, focused};
}

test("AppTabs conserva vertical por defecto y anuncia la orientación horizontal explícita", async () => {
    assert.equal(component.props.orientation.default, "vertical");
    assert.equal(component.props.orientation.validator("horizontal"), true);
    assert.equal(component.props.orientation.validator("diagonal"), false);
    const render = props => renderToString(Vue.createSSRApp({render: () => Vue.h(component, {tabs: records, modelValue: "history", label: "Ficha del cliente", idPrefix: "customer-detail", controlsPrefix: "customer-detail", ...props})}));
    assert.match(await render({}), /aria-orientation="vertical"/);
    const html = await render({orientation: "horizontal"});
    assert.match(html, /role="tablist"[^>]*aria-label="Ficha del cliente"[^>]*aria-orientation="horizontal"/);
    assert.match(html, /id="customer-detail-tab-trigger-history"[^>]*role="tab"[^>]*aria-selected="true"[^>]*aria-controls="customer-detail-tab-history"[^>]*tabindex="0"/);
    assert.equal((html.match(/tabindex="0"/g) || []).length, 1);
});

test("horizontal navega con izquierda/derecha y Home/End conservando foco en la pestaña activa", () => {
    const {vm, press, focused} = instance();
    assert.equal(press("ArrowLeft"), true);
    assert.equal(vm.modelValue, "carnet");
    assert.equal(press("ArrowRight"), true);
    assert.equal(vm.modelValue, "profile");
    press("End"); assert.equal(vm.modelValue, "carnet");
    press("Home"); assert.equal(vm.modelValue, "profile");
    assert.deepEqual(focused.map(item => item.id), ["carnet", "profile", "carnet", "profile"]);
    assert.ok(focused.every(item => item.options.preventScroll === true));
});

test("horizontal no consume flechas verticales, Tab, Escape ni teclas de escritura", () => {
    const {vm, press, focused} = instance();
    for(const key of ["ArrowDown", "ArrowUp", "Tab", "Escape", "Enter", "a"]) assert.equal(press(key), false, key);
    assert.equal(vm.modelValue, "profile");
    assert.deepEqual(focused, []);
});

test("el modo vertical conserva las flechas previas y una lista vacía no bloquea el teclado", () => {
    const {vm, press, focused} = instance("vertical");
    press("ArrowDown"); assert.equal(vm.modelValue, "history");
    press("End"); assert.equal(vm.modelValue, "carnet");
    press("ArrowDown"); assert.equal(vm.modelValue, "profile");
    press("ArrowUp"); assert.equal(vm.modelValue, "carnet");
    press("Home"); assert.equal(vm.modelValue, "profile");
    press("ArrowRight"); assert.equal(vm.modelValue, "history");
    assert.deepEqual(focused.map(item => item.id), ["history", "carnet", "profile", "carnet", "profile", "history"]);
    assert.ok(focused.every(item => item.options.preventScroll === true));
    assert.equal(press("Escape"), false);
    vm.tabs = [];
    assert.equal(press("Home"), false);
});

test("revelar una pestaña no desplaza la página ni mueve una lista cuyo elemento ya cabe", () => {
    const movements = [];
    let bounds = {left: 20, right: 90};
    const vm = {
        $refs: {tabList: {clientWidth: 200, scrollWidth: 500, getBoundingClientRect: () => ({left: 10, right: 210}), scrollBy: value => movements.push(value)}},
        selectedTab: () => ({getBoundingClientRect: () => bounds})
    };
    component.methods.revealSelected.call(vm); assert.deepEqual(movements, []);
    bounds = {left: 190, right: 270};
    component.methods.revealSelected.call(vm);
    bounds = {left: -20, right: 60};
    component.methods.revealSelected.call(vm);
    assert.deepEqual(movements, [{left: 60, behavior: "instant"}, {left: -30, behavior: "instant"}]);
});
