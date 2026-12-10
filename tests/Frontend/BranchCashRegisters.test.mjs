import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {parse, compileTemplate} from '@vue/compiler-sfc';
import {branchCashRegisterRoute, branchCashRegisterPayload, newBranchCashRegister, fetchBranchCashRegisters, saveBranchCashRegister} from '../../resources/js/System/Pages/Organizations/branches/branchCashRegisters.js';
import {createLatestRequest} from '../../resources/js/System/Helpers/LatestRequest.js';

globalThis.window = {location: {origin: 'http://blapos.test'}};
const {systemFieldAttrs, systemFormLimitErrors} = await import('../../resources/js/System/Helpers/SystemFormLimits.js');

const source = readFileSync(new URL('../../resources/js/System/Pages/Organizations/branches/BranchCashRegistersModal.vue', import.meta.url), 'utf8');
const registerLimits = {version: 1, fields: {
    name: {type: 'string', required: true, nullable: false, lengthUnit: 'codePoint', maxLength: 100, messages: {maxLength: 'Usa :max caracteres o menos.'}},
    code: {type: 'string', required: false, nullable: true, lengthUnit: 'codePoint', maxLength: 30}
}};
function withRegisterLimits(action) {
    const previous = globalThis.window;
    globalThis.window = {systemFormLimits: {branchCashRegisters: registerLimits}};
    try {return action();} finally {globalThis.window = previous;}
}

function instance(overrides = {}) {
    const components = Object.fromEntries(['FormModal', 'CopyButton', 'FgButton', 'FgField', 'FgSelect', 'InputText', 'SearchInput', 'RecordListSection', 'ListOrderSelect', 'RecordListStateRow', 'ResponsiveTable'].map(name => [name, {}]));
    const dependencies = {...components, createLatestRequest, newBranchCashRegister, Alerts: {modals() {}, toastrs() {}}, document: {activeElement: null}, beginFormValidation: async () => ({close: async () => {}, showErrors: async () => ({field: null})}), focusValidationField() {}, fetchBranchCashRegisters, saveBranchCashRegister, systemFieldAttrs: (...args) => withRegisterLimits(() => systemFieldAttrs(...args)), systemFormLimitErrors: (...args) => withRegisterLimits(() => systemFormLimitErrors(...args)), ...overrides};
    const script = parse(source).descriptor.script.content.replace(/^import .*;\s*$/gm, '').replace('export default', 'return');
    const options = new Function(...Object.keys(dependencies), script)(...Object.values(dependencies));
    const vm = {...options.data(), modalId: 'test-registers', $refs: {}, $nextTick: async fn => fn?.(), $emit() {}};
    for(const [name, method] of Object.entries(options.methods)) vm[name] = method.bind(vm);
    for(const [name, getter] of Object.entries(options.computed)) Object.defineProperty(vm, name, {get: () => getter.call(vm)});
    return vm;
}

test('branch register transport fixes context in the path and only sends editable metadata', async () => {
    const calls = [], form = {...newBranchCashRegister(), name: '  Caja nueva  ', code: ' B-1 ', branch_id: 999, cash_register_id: 99, company_id: 8, current_amount: 500};
    const transport = {post: async (...args) => {calls.push(['POST', ...args]); return {data: {bool: true, data: {id: 8}}};}, patch: async (...args) => {calls.push(['PATCH', ...args]); return {data: {bool: true, data: {id: 8}}};}};
    await saveBranchCashRegister(2, form, undefined, transport);
    await saveBranchCashRegister(2, {...form, id: 8}, undefined, transport);
    assert.equal(calls[0][1], '/branches/2/cash-registers'); assert.equal(calls[1][1], '/branches/2/cash-registers/8');
    assert.deepEqual(calls[0][2], {code: 'B-1', name: 'Caja nueva', is_main: false, status: 'active'});
    assert.deepEqual(branchCashRegisterPayload({...form, code: ''}).code, null);
    for(const id of ['0', '../4', '1/2', '-1', '', null]) assert.throws(() => branchCashRegisterRoute(id), TypeError);
});

test('a response from another branch or edited register never replaces the selected context', async () => {
    await assert.rejects(fetchBranchCashRegisters(2, undefined, {get: async () => ({data: {bool: true, data: {branch: {id: 3}, actions: {}, records: []}}})}));
    await assert.rejects(saveBranchCashRegister(2, {...newBranchCashRegister(), id: 8}, undefined, {patch: async () => ({data: {bool: true, data: {id: 9}}})}));
});

test('the branch management modal compiles with standard responsive tables and no nested editor modal', () => {
    const parsed = parse(source); assert.equal(parsed.errors.length, 0);
    const template = compileTemplate({source: parsed.descriptor.template.content, filename: 'BranchCashRegistersModal.vue', id: 'branch-registers'});
    assert.equal(template.errors.length, 0); assert.equal((source.match(/<FormModal\s/g) || []).length, 1);
    assert.match(source, /<ResponsiveTable>/); assert.match(source, /beginFormValidation/);
    const branches = readFileSync(new URL('../../resources/js/System/Pages/Organizations/branches/main.vue', import.meta.url), 'utf8');
    assert.doesNotMatch(branches, /Breadcrumb|breadcrumbTitles/); assert.match(branches, /v-if="cashRegisterActions\.view"/);
});

test('a stale branch read cannot publish records after switching branches', async () => {
    const pending = new Map();
    const vm = instance({fetchBranchCashRegisters: id => new Promise(resolve => pending.set(id, resolve))});
    vm.visible = true; vm.branch = {id: 1}; const first = vm.load(); vm.branch = {id: 2}; const second = vm.load();
    pending.get(2)({branch: {id: 2, name: 'Beta'}, actions: {create: true, update: false}, records: [{id: 8, name: 'Beta'}]}); await second;
    pending.get(1)({branch: {id: 1, name: 'Alpha'}, actions: {create: false, update: true}, records: [{id: 4, name: 'Alpha'}]}); await first;
    assert.equal(vm.branch.id, 2); assert.deepEqual(vm.records, [{id: 8, name: 'Beta'}]); assert.deepEqual(vm.actions, {create: true, update: false}); assert.equal(vm.loading, false);
});

test('read-only capabilities prevent opening either metadata editor', () => {
    const vm = instance(); vm.branch = {id: 1, status: 'active'}; vm.actions = {create: false, update: false};
    vm.edit(); assert.equal(vm.editing, false); vm.edit({id: 4}); assert.equal(vm.editing, false);
    vm.actions.update = true; vm.edit({id: 4, name: 'Principal', is_main: true, has_open_session: true});
    assert.equal(vm.editing, true); assert.equal(vm.form.has_open_session, true); assert.equal(vm.form.is_main, true);
});

test('validation feedback preserves the editor, its values and field focus while keeping the parent modal visible', async () => {
    let focus = null, shown = null;
    const failure = Object.assign(new Error('Validation'), {response: {status: 422, data: {errors: {name: ['Ingresa el nombre de la caja.']}}}});
    const vm = instance({saveBranchCashRegister: async () => {throw failure;}, beginFormValidation: async () => ({close: async () => {}, showErrors: async value => {shown = value; return {field: 'name'};}}), focusValidationField: (_, field) => {focus = field;}});
    vm.visible = true; vm.branch = {id: 1}; vm.editing = true; vm.actions.create = true; vm.form.name = 'Dato que debe permanecer';
    await vm.save();
    assert.equal(vm.visible, true); assert.equal(vm.editing, true); assert.equal(vm.form.name, 'Dato que debe permanecer'); assert.equal(vm.saving, false); assert.equal(focus, 'name'); assert.equal(shown.labels.name, 'Nombre de la caja'); assert.deepEqual(vm.errors, failure.response.data.errors);
});

test('the branch register editor rejects a name past the published limit before writing', async () => {
    let writes = 0, focused;
    const vm = instance({
        saveBranchCashRegister: async () => {writes++;},
        beginFormValidation: async () => ({close: async () => {}, showErrors: async () => ({field: 'name'})}),
        focusValidationField: (_, field) => {focused = field;}
    });
    vm.visible = true; vm.branch = {id: 1}; vm.editing = true; vm.actions.create = true; vm.form.name = '😀'.repeat(101);
    await vm.save();
    assert.equal(writes, 0);
    assert.equal(focused, 'name');
    assert.deepEqual(vm.errors.name, ['Usa 100 caracteres o menos.']);
    assert.equal(vm.systemFieldAttrs('branchCashRegisters', 'name').maxlength, 100);
});

test('a pending write prevents dismissal and filter search does not change the register identity', () => {
    const vm = instance(); let prevented = false; vm.saving = true; vm.closing({preventDefault() {prevented = true;}}); assert.equal(prevented, true);
    vm.records = [{id: 1, name: 'Caja principal', code: 'MAIN'}, {id: 2, name: 'Caja acceso', code: 'SIDE'}]; vm.search = ' side ';
    assert.deepEqual(vm.filteredRecords.map(row => row.id), [2]);
});

test('sorts the entire filtered collection without changing the register list used for editing', () => {
    const vm = instance();
    vm.records = [{id: 1, name: 'Caja 10'}, {id: 2, name: 'Mesa 2'}, {id: 3, name: 'Caja 2'}];
    vm.search = 'Caja';
    assert.deepEqual(vm.filteredRecords.map(row => row.id), [3, 1]);
    vm.sortDirection = 'desc';
    assert.deepEqual(vm.filteredRecords.map(row => row.id), [1, 3]);
    assert.deepEqual(vm.records.map(row => row.id), [1, 2, 3]);
});

test('native branch actions remain separate from physical cash-register configuration permissions', () => {
    const branches = readFileSync(new URL('../../resources/js/System/Pages/Organizations/branches/main.vue', import.meta.url), 'utf8');
    assert.match(branches, /<FgButton v-if="branchActions\.create"[^>]*@click="openModal\(\)"/);
    assert.match(branches, /<li v-if="branchActions\.update">\s*<button[^>]+@click="openModal\(record\)"/);
    assert.match(branches, /branchActions: \{create: false, update: false\}/);
    assert.match(branches, /if\(!\(this\.isDefined\(record\) \? this\.branchActions\.update : this\.branchActions\.create\)\) return/);
    assert.match(branches, /this\.isSaving \|\| !\(this\.isUpdate \? this\.branchActions\.update : this\.branchActions\.create\)/);
});
