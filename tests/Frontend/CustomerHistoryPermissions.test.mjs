import test from "node:test";
import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import {parse as parseSfc} from "@vue/compiler-sfc";
import {parse} from "@babel/parser";

const source = readFileSync("resources/js/System/Pages/Organizations/roles/main.vue", "utf8");
const script = parseSfc(source).descriptor.script.content;
const object = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
function method(name, section = "methods") {
    const methods = object.properties.find(node => node.key?.name === section).value;
    const node = methods.properties.find(node => node.key?.name === name);
    return Function(`return ({${script.slice(node.start, node.end)}}).${name};`)();
}
const codes = ["view", "create", "update", "delete", "export", "import", "operate", "history"];
const productActions = codes.filter(code => code !== "history");
const customers = {id: 40, available_actions: codes, independent_actions: ["history"]};
const products = {id: 50, available_actions: productActions, independent_actions: []};
const cashRegisters = {id: 100, available_actions: codes, independent_actions: ["history", "operate"]};
function context() {
    const options = {sections: [{sub_sections: [customers, products, cashRegisters]}]};
    const vm = {
        permissionActions: codes.map(code => ({code, label: code})),
        form: {selectedActions: {40: ["history"]}, isFullAccess: false},
        availableSections: method("availableSections", "computed").call({options}),
    };
    for(const name of ["actionsForModule", "actionCodesForModule", "moduleById", "actionRequiresView", "toggleAction", "viewRequired", "hasAction"]) vm[name] = method(name).bind(vm);
    return vm;
}

test("Ver historial coincide con la disponibilidad de Clientes y Cajas y el alcance delegable", () => {
    const vm = context();
    assert.deepEqual(vm.actionsForModule(customers).map(item => item.code), codes);
    assert.deepEqual(vm.actionsForModule(cashRegisters).map(item => item.code), codes);
    assert.equal(vm.actionsForModule(products).some(item => item.code === "history"), false);
    assert.deepEqual(vm.actionsForModule({...customers, delegable_actions: ["history"]}).map(item => item.code), ["history"]);
    assert.deepEqual(vm.actionsForModule({...cashRegisters, delegable_actions: ["view"]}).map(item => item.code), ["view"]);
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

test("Cajas conserva las acciones independientes que devuelve el servidor", () => {
    const vm = context();
    vm.form.selectedActions[100] = ["history"];
    vm.toggleAction(100, "operate");
    assert.deepEqual(vm.form.selectedActions[100], ["history", "operate"]);
    assert.equal(vm.viewRequired(100), false);
});

test("el editor restaura únicamente los módulos con acciones concedidas", () => {
    const vm = context();
    Object.assign(vm, {
        defaultForm: () => ({}), matchOptions: () => [], branchOptions: [], cashRegisterOptions: [], warehouseOptions: [],
        statusOptions: [{code: "active"}], roleActions: {update: true},
        $nextTick: () => {}
    });
    method("openModal").call(vm, {id: 9, name: "Consulta", status: "active", is_full_access: false, role_sub_sections: [
        {sub_section_id: 40, actions: ["view"]},
        {sub_section_id: 50, actions: null},
        {sub_section_id: 100, actions: []},
    ]});
    assert.deepEqual(vm.form.selectedIds, [40]);
    assert.deepEqual(vm.form.selectedActions, {40: ["view"]});
    assert.match(source, /action\.code === 'view' && viewRequired\(module\.id\)/);
});
