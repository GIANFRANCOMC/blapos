import test from "node:test";
import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import {parse as parseSfc} from "@vue/compiler-sfc";
import {parse} from "@babel/parser";

const source = readFileSync("resources/js/System/Pages/Organizations/roles/main.vue", "utf8");
const script = parseSfc(source).descriptor.script.content;
const object = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
function method(name) {
    const methods = object.properties.find(node => node.key?.name === "methods").value;
    const node = methods.properties.find(node => node.key?.name === name);
    return Function(`return ({${script.slice(node.start, node.end)}}).${name};`)();
}
const codes = ["view", "create", "update", "delete", "export", "import", "operate", "history"];
function context() {
    const vm = {
        permissionActions: codes.map(code => ({code, label: code})),
        form: {selectedActions: {40: ["history"]}, isFullAccess: false},
        availableSections: [{subSections: [{id: 40, dom_route: "customers.index"}, {id: 50, dom_route: "products.index"}]}],
    };
    for(const name of ["actionsForModule", "actionCodesForModule", "toggleAction", "viewRequired", "hasAction"]) vm[name] = method(name).bind(vm);
    return vm;
}

test("Ver historial sólo aparece en Clientes y conserva el límite delegable del actor", () => {
    const vm = context();
    assert.deepEqual(vm.actionsForModule({dom_route: "customers.index"}).map(item => item.code), codes);
    assert.equal(vm.actionsForModule({dom_route: "products.index", available_actions: codes}).some(item => item.code === "history"), false);
    assert.deepEqual(vm.actionsForModule({dom_route: "customers.index", delegable_actions: ["history"]}).map(item => item.code), ["history"]);
    assert.deepEqual(vm.actionsForModule({dom_route: "customers.index", delegable_actions: ["view"]}).map(item => item.code), ["view"]);
});

test("un perfil puede conservar sólo historial sin activar lectura de ficha ni CRUD", () => {
    const vm = context();
    vm.form.selectedActions[40] = ["view", "history"];
    assert.equal(vm.viewRequired(40), false);
    vm.toggleAction(40, "view");
    assert.deepEqual(vm.form.selectedActions[40], ["history"]);
    assert.equal(vm.hasAction(40, "view"), false);
    vm.toggleAction(40, "create");
    assert.deepEqual(vm.form.selectedActions[40], ["view", "history", "create"]);
    assert.equal(vm.viewRequired(40), true);
    vm.toggleAction(40, "view");
    assert.deepEqual(vm.form.selectedActions[40], ["view", "history", "create"]);
});

test("el acceso total muestra historial de Clientes sin inventar esa acción en otros módulos", () => {
    const vm = context();
    vm.form.isFullAccess = true;
    assert.equal(vm.hasAction(40, "history"), true);
    assert.equal(vm.hasAction(50, "history"), false);
});

test("editar permisos NULL históricos no selecciona Ver historial de forma implícita", () => {
    const vm = context();
    Object.assign(vm, {defaultForm: () => ({}), matchOptions: () => [], branchOptions: [], cashRegisterOptions: [], warehouseOptions: [], statusOptions: [{code: "active"}]});
    method("openModal").call(vm, {id: 9, name: "Consulta", status: "active", is_full_access: false, role_sub_sections: [{sub_section_id: 40, actions: null}]});
    assert.deepEqual(vm.form.selectedActions[40], codes.filter(code => code !== "history"));
    assert.match(source, /action\.code === 'view' && viewRequired\(module\.id\)/);
});
