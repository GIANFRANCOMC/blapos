import assert from "node:assert/strict";
import test from "node:test";
import {readFileSync} from "node:fs";
import {parse} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";

const source = readFileSync(new URL("../../resources/js/System/Components/Generics/FormModal.vue", import.meta.url), "utf8");
const {descriptor, errors} = parse(source); assert.deepEqual(errors, []);
const options = new Function(descriptor.script.content.replace("export default", "return"))();
const render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);

test("FormModal bloquea el cierre durante el envío y vuelve a admitirlo al terminar", () => {
    const calls = [];
    const event = {preventDefault: () => calls.push("prevented")};
    const vm = {closeDisabled: true, $emit: (...args) => calls.push(args)};
    options.methods.onHide.call(vm, event);
    assert.deepEqual(calls, ["prevented"]);
    vm.closeDisabled = false;
    options.methods.onHide.call(vm, event);
    assert.deepEqual(calls, ["prevented", ["hide", event]]);
});

test("FormModal distingue hide inmediato de hidden final y entrega el evento original sin fabricar cierres", async () => {
    const emitted = [];
    let modal;
    const FormModal = {...options, render() {const tree = render(this, []); modal = tree.children[0]; return tree;}};
    await renderToString(Vue.createSSRApp({render: () => Vue.h(FormModal, {modalId: "detail", title: "Ficha del cliente", onHide: event => emitted.push(["hide", event]), onHidden: event => emitted.push(["hidden", event])})}));
    assert.deepEqual(emitted, []);
    assert.ok(options.emits.includes("hide"));
    assert.ok(options.emits.includes("hidden"));
    const beginning = {type: "hide.bs.modal", defaultPrevented: false};
    modal.props["onHide.bs.modal"](beginning);
    assert.deepEqual(emitted, [["hide", beginning]]);
    const completed = {type: "hidden.bs.modal"};
    modal.props["onHidden.bs.modal"](completed);
    assert.deepEqual(emitted, [["hide", beginning], ["hidden", completed]]);
});
