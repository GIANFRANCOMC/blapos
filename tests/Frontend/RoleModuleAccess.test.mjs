import test from "node:test";
import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import {parse as parseSfc} from "@vue/compiler-sfc";
import {parse} from "@babel/parser";

const source = readFileSync("resources/js/System/Pages/Organizations/roles/main.vue", "utf8");
const {descriptor} = parseSfc(source);
const script = descriptor.script.content;
const object = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;

function method(name, section = "methods", dependencies = {}) {
    const members = object.properties.find(node => node.key?.name === section).value;
    const node = members.properties.find(node => node.key?.name === name);
    return Function(...Object.keys(dependencies), `return ({${script.slice(node.start, node.end)}}).${name};`)(...Object.values(dependencies));
}

const directory = [
    {id: 1, dom_label: "Operaciones", sub_sections: [{id: 40, dom_label: "Clientes"}, {id: 100, dom_label: "Gestión de cajas"}]},
    {id: 2, dom_label: "Inventario y catálogo", sub_sections: [{id: 50, dom_label: "Productos"}]}
];

function createEditor(selectedIds = []) {
    const editor = {
        options: {sections: directory},
        form: {selectedIds, isFullAccess: false},
        moduleSearch: "",
        showSelectedOnly: false,
        saving: false
    };
    for(const name of ["selectedModuleIds", "availableSections", "sections", "allModuleIds", "allModulesSelected"]) {
        Object.defineProperty(editor, name, {get: method(name, "computed").bind(editor)});
    }
    for(const name of ["isSelected", "toggleModules", "isSectionSelected", "selectedInSection"]) {
        editor[name] = method(name).bind(editor);
    }
    return editor;
}

test("el selector presenta una casilla accesible por módulo y conserva las acciones del perfil", () => {
    const template = descriptor.template.content;
    const moduleList = template.match(/<ul class="fg-roles__modules"[^>]*>([\s\S]*?)<\/ul>/)[1];

    assert.equal([...moduleList.matchAll(/type="checkbox"/g)].length, 1);
    assert.match(moduleList, /:aria-labelledby="\x60role-module-\$\{module.id\}\x60"/);
    assert.match(template, /data-validation-field="sub_section_ids"/);
    assert.match(template, /v-if="role.can_edit"/);
    assert.match(template, /v-if="role.can_duplicate"/);
    assert.doesNotMatch(source, /role_sub_sections|selectedActions|permissionActions|delegable_actions|toggleAction/);
});

test("el alcance del perfil presenta únicamente el selector múltiple de sucursales", () => {
    const scope = descriptor.template.content.match(/<section v-if="!form.isFullAccess"[^>]*aria-label="Sucursales">([\s\S]*?)<\/section>/)[1];
    assert.match(scope, /role="switch"[^>]*aria-labelledby="role-branches-label"[^>]*aria-describedby="role-branches-help"/);
    assert.match(scope, /<FgField v-if="form.branchScopeMode === 'restricted'" data-validation-field="branch_ids"[\s\S]*?<FgSelect [^>]*v-model="form.branches"[\s\S]*? multiple placeholder=/);
    assert.doesNotMatch(source, /cash_register_|warehouse_|cashRegisters|warehouses|scopeDefinitions/);
});

test("las selecciones individuales y por mundo se aplican sin duplicados", () => {
    const editor = createEditor([40]);
    const world = editor.availableSections[0];

    assert.equal(editor.isSectionSelected(world), false);
    editor.toggleModules(world.moduleIds);
    assert.deepEqual(editor.form.selectedIds, [40, 100]);
    assert.equal(editor.isSectionSelected(world), true);

    editor.toggleModules([50]);
    assert.equal(editor.allModulesSelected, true);
    editor.toggleModules(world.moduleIds);
    assert.deepEqual(editor.form.selectedIds, [50]);
    editor.toggleModules(editor.allModuleIds);
    assert.deepEqual(editor.form.selectedIds, [50, 40, 100]);
    editor.toggleModules(editor.allModuleIds);
    assert.deepEqual(editor.form.selectedIds, []);
});

test("buscar y mostrar solo los seleccionados conserva la selección y el conteo por mundo", () => {
    const editor = createEditor([40, 50]);
    editor.moduleSearch = "  clientes ";

    assert.deepEqual(editor.sections.map(world => world.subSections.map(module => module.id)), [[40]]);
    assert.deepEqual(editor.sections[0].moduleIds, [40, 100]);
    assert.equal(editor.selectedInSection(editor.sections[0]), 1);

    editor.moduleSearch = "Operaciones";
    assert.deepEqual(editor.sections[0].subSections.map(module => module.id), [40, 100]);
    editor.showSelectedOnly = true;
    assert.deepEqual(editor.sections[0].subSections.map(module => module.id), [40]);
    assert.deepEqual(editor.form.selectedIds, [40, 50]);
});

test("acceso total muestra todos los módulos seleccionados y conserva el borrador parcial", () => {
    const editor = createEditor([40]);
    editor.form.isFullAccess = true;

    assert.equal(editor.allModulesSelected, true);
    assert.equal(editor.selectedInSection(editor.availableSections[0]), 2);
    editor.toggleModules(editor.allModuleIds);
    editor.form.isFullAccess = false;
    assert.deepEqual(editor.form.selectedIds, [40]);
    assert.equal(editor.allModulesSelected, false);
});

test("el editor recupera los módulos y sucursales de un perfil editable", () => {
    const editor = createEditor();
    const branchOptions = [{code: 12, label: "Sede Principal"}, {code: 20, label: "Sucursal Norte"}];
    Object.assign(editor, {
        defaultForm: method("defaultForm"), branchOptions,
        statusOptions: [{code: "active"}], $nextTick() {}
    });
    const openModal = method("openModal").bind(editor);
    const profile = {id: 9, name: "Catálogo", status: "active", sub_section_ids: [40, 50], branch_scope_mode: "restricted", branches: [{id: "12"}]};

    openModal({...profile, can_edit: false});
    assert.equal(editor.editingId, undefined);
    openModal({...profile, can_edit: true});
    assert.equal(editor.editingId, 9);
    assert.deepEqual(editor.form.selectedIds, [40, 50]);
    assert.equal(editor.form.branchScopeMode, "restricted");
    assert.deepEqual(editor.form.branches, [branchOptions[0]]);
});

test("guardar envía los identificadores de módulos y solo la restricción de sucursales", async () => {
    const editor = createEditor([40, 50]);
    const requests = [];
    const saveRole = method("saveRole", "methods", {
        Requests: {post: async request => {requests.push(request); return {data: {}};}, valid: () => true},
        Alerts: {modals() {}, generateAlert() {}},
        ROLE_LABELS: {},
        systemFormLimitErrors: () => ({})
    }).bind(editor);
    Object.assign(editor, {
        config: {entity: {routes: {store: "/roles"}}},
        confirmRoleImpact: async () => true,
        beginEntityFeedback: async () => ({active: true, close: async () => {}}),
        $nextTick: async () => {},
        listRoles: async () => {}
    });
    Object.assign(editor.form, {
        name: "Catálogo", status: {code: "active"}, branchScopeMode: "restricted", branches: [{code: "12", label: "Sede Principal"}]
    });

    await saveRole();
    assert.deepEqual(requests[0], {
        route: "/roles",
        data: {
            name: "Catálogo", status: "active", is_full_access: false, sub_section_ids: [40, 50], branch_scope_mode: "restricted",
            branch_ids: [12]
        }
    });

    editor.form.isFullAccess = true;
    await saveRole();
    assert.deepEqual(requests[1].data.sub_section_ids, []);
    assert.equal(requests[1].data.branch_scope_mode, "all");
    assert.equal("branch_ids" in requests[1].data, false);

    editor.form.isFullAccess = false;
    method("setBranchRestriction").call(editor, false);
    await saveRole();
    assert.deepEqual(requests[2].data.sub_section_ids, [40, 50]);
    assert.equal(requests[2].data.branch_scope_mode, "all");
    assert.equal("branch_ids" in requests[2].data, false);
    assert.deepEqual(editor.form.branches, []);
});
