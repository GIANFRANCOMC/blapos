import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import * as Vue from 'vue';
import {compile} from '@vue/compiler-dom';
import {parse, compileTemplate} from '@vue/compiler-sfc';
import {renderToString} from '@vue/server-renderer';
import {createLatestRequest} from '../../resources/js/System/Helpers/LatestRequest.js';
import {DEFAULT_TABLE_COLOR, FLOOR_BACKGROUND_COLORS, TABLE_COLORS, restaurantCapacityLabel, tablePositionStyle, tableDragPosition} from '../../resources/js/Shared/restaurantLayout.js';
import {branchRestaurantLayoutRoute, newRestaurantFloor, newRestaurantArea, newRestaurantTable, restaurantLayoutPayload, fetchBranchRestaurantLayout, saveBranchRestaurantLayout} from '../../resources/js/System/Pages/Organizations/branches/branchRestaurantLayout.js';

globalThis.window = {location: {origin: 'http://blapos.test'}};
const {systemFieldAttrs, systemFormLimitErrors} = await import('../../resources/js/System/Helpers/SystemFormLimits.js');

const modalSource = readFileSync(new URL('../../resources/js/System/Pages/Organizations/branches/BranchRestaurantLayoutModal.vue', import.meta.url), 'utf8');
const boardSource = readFileSync(new URL('../../resources/js/System/Components/RestaurantFloorPlan.vue', import.meta.url), 'utf8');
const pickerSource = readFileSync(new URL('../../resources/js/System/Components/RestaurantColorPicker.vue', import.meta.url), 'utf8');
const floor = {id: 3, name: 'Salón', code: 'P01', status: 'active', background_color: '#ffffff'};
const area = {id: 5, service_floor_id: 3, name: 'Zona de juegos', code: 'A01', sort_order: 1, description: '', status: 'active'};
const table = {id: 8, service_floor_id: 3, service_floor_area_id: null, name: 'Mesa principal', code: 'M01', station_type: 'table', capacity: 4, position_x: 25, position_y: 30, shape: 'round', color: TABLE_COLORS[0], status: 'active', has_active_session: false};
const stationColorOptions = [{value: DEFAULT_TABLE_COLOR, label: 'Marrón nogal'}, {value: '#d2b48c', label: 'Beige arena'}];
const boardRoute = '/branches/{branchId}/restaurant-layout';
const routes = {
    list: boardRoute,
    floors: `${boardRoute}/floors`, updateFloor: `${boardRoute}/floors/{floorId}`,
    areas: `${boardRoute}/areas`, updateArea: `${boardRoute}/areas/{areaId}`,
    tables: `${boardRoute}/tables`, updateTable: `${boardRoute}/tables/{tableId}`, tableLayout: `${boardRoute}/tables/{tableId}/layout`
};
const response = (branchId = 1, overrides = {}) => ({branch: {id: branchId, name: `Sucursal ${branchId}`, status: 'active'}, actions: {view: true, create: true, update: true}, floors: [{...floor}], areas: [{...area}], tables: [{...table}], options: {stationTypes: [{code: 'table', label: 'Mesa'}], stationShapes: [{code: 'round', label: 'Redonda'}, {code: 'square', label: 'Cuadrada'}], stationMaterials: [{code: 'solid', label: 'Liso'}, {code: 'wood', label: 'Madera'}, {code: 'glass', label: 'Vidrio'}, {code: 'plastic', label: 'Plástico'}], statuses: [{code: 'active', label: 'Activo'}, {code: 'inactive', label: 'Inactivo'}], stationColors: TABLE_COLORS, stationColorOptions}, ...overrides});
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};
const descriptionDefinition = {type: 'string', required: false, nullable: true, lengthUnit: 'codePoint', maxLength: 500};
const positionDefinition = {type: 'number', required: false, nullable: true, min: 0, max: 100};
function withRestaurantLimits(action) {
    const previous = globalThis.window;
    globalThis.window = {systemFormLimits: {
        branchRestaurantFloors: {version: 1, fields: {description: descriptionDefinition}},
        branchRestaurantAreas: {version: 1, fields: {
            name: {...descriptionDefinition, required: true, nullable: false, maxLength: 150, messages: {required: 'Ingresa el nombre del área.'}},
            code: {...descriptionDefinition, required: true, nullable: false, maxLength: 50},
            sort_order: {type: 'integer', required: false, nullable: true, min: 1, max: 999},
            description: descriptionDefinition
        }},
        branchRestaurantTables: {version: 1, fields: {description: descriptionDefinition, position_x: positionDefinition, position_y: positionDefinition}}
    }};
    try {return action();} finally {globalThis.window = previous;}
}

function component(source, dependencies) {
    const descriptor = parse(source).descriptor;
    const script = descriptor.script.content.replace(/^import .*;\s*$/gm, '').replace('export default', 'return');
    const options = new Function(...Object.keys(dependencies), script)(...Object.values(dependencies));
    options.render = new Function('Vue', compile(descriptor.template.content, {mode: 'function', prefixIdentifiers: true}).code)(Vue);
    return options;
}
const wrapper = (name, tag = 'div') => Vue.defineComponent({name, inheritAttrs: false, setup(_, {attrs, slots}) {return () => Vue.h(tag, attrs, [slots.body?.(), slots.default?.({id: 'test-field', describedBy: undefined}), slots.footer?.()]);}});
const FormModal = wrapper('FormModal');
const CopyButton = Vue.defineComponent({props: ['value', 'label', 'type'], render() {return Vue.h('button', {type: this.type, 'aria-label': `Copiar ${this.label.toLowerCase()} ${this.value}`});}});
const InputText = Vue.defineComponent({inheritAttrs: false, props: ['title', 'modelValue', 'disabled'], render() {return Vue.h('label', [this.title, Vue.h('input', {...this.$attrs, value: this.modelValue, disabled: this.disabled})]);}});
const FgSelect = Vue.defineComponent({inheritAttrs: false, props: ['modelValue', 'disabled'], render() {return Vue.h('select', {...this.$attrs, disabled: this.disabled});}});
function environment(overrides = {}) {
    const events = new Map(), modalCalls = [], notifications = [], focus = [], document = {activeElement: null, getElementById: () => ({querySelector: () => ({focus: options => focus.push(options)})})};
    const window = {addEventListener: (type, callback) => events.set(type, callback), removeEventListener: (type, callback) => {if(events.get(type) === callback) events.delete(type);}};
    const FgEmptyState = wrapper('FgEmptyState');
    const FgField = wrapper('FgField');
    const RestaurantTableVisual = Vue.defineComponent({props: ['table'], render() {return Vue.h('svg', {'data-table-visual': '', 'data-material': this.table.material, 'data-shape': this.table.shape, 'data-capacity': this.table.capacity, 'data-color': this.table.color});}});
    const RestaurantFloorPlan = component(boardSource, {restaurantCapacityLabel, tablePositionStyle, tableDragPosition, window, FgEmptyState, RestaurantTableVisual});
    const RestaurantColorPicker = component(pickerSource, {FgField});
    const dependencies = {FormModal, CopyButton, FgButton: wrapper('FgButton', 'button'), FgField, FgSelect, ListOrderSelect: wrapper('ListOrderSelect'), InputText, InputTextArea: InputText, InputNumber: InputText, FgListLoading: wrapper('FgListLoading'), FgEmptyState: wrapper('FgEmptyState'), ResponsiveTable: wrapper('ResponsiveTable'), RecordListStateRow: wrapper('RecordListStateRow', 'tr'), RestaurantFloorPlan, RestaurantColorPicker, RestaurantTableVisual, createLatestRequest, beginFormValidation: async () => ({close: async () => {}, showErrors: async () => ({})}), focusValidationField: (_, field) => focus.push(field), FLOOR_BACKGROUND_COLORS, TABLE_COLORS, restaurantCapacityLabel, Alerts: {modals: value => modalCalls.push(value), toastrs: value => notifications.push(value)}, newRestaurantFloor, newRestaurantArea, newRestaurantTable, fetchBranchRestaurantLayout: async id => response(id), saveBranchRestaurantLayout: async (_, __, form) => ({bool: true, msg: 'Guardado', data: {id: form.id ?? 12}}), document, ...overrides};
    dependencies.systemFieldAttrs = (...args) => withRestaurantLimits(() => systemFieldAttrs(...args));
    dependencies.systemFormLimitErrors = (...args) => withRestaurantLimits(() => systemFormLimitErrors(...args));
    return {Modal: component(modalSource, dependencies), Board: RestaurantFloorPlan, dependencies, events, modalCalls, notifications, focus, document};
}
function instance(env = environment()) {
    const options = env.Modal, vm = {...options.data(), allowed: true, modalId: 'layout', $refs: {}, $nextTick: async callback => callback?.(), $emit() {}};
    for(const [key, method] of Object.entries(options.methods)) vm[key] = method.bind(vm);
    for(const [key, getter] of Object.entries(options.computed)) Object.defineProperty(vm, key, {get: () => getter.call(vm)});
    return vm;
}
function mount(Component, props = {}) {
    const node = (type, text = '') => ({type, tagName: type.toUpperCase(), text, children: [], props: {}, parent: null, addEventListener() {}, removeEventListener() {}, focus() {this.focused = true;}, querySelector(selector) {const walk = item => item.children.flatMap(child => [child, ...walk(child)]); return walk(this).find(item => selector.startsWith('input') ? item.type === 'input' && !item.props.disabled : item.type === 'button');}});
    const renderer = Vue.createRenderer({createElement: node, createText: text => node('text', text), createComment: text => node('comment', text), setText: (el, text) => el.text = text, setElementText: (el, text) => el.text = text, patchProp: (el, name, _, value) => el.props[name] = value, insert(el, parent, anchor = null) {if(el.parent) el.parent.children.splice(el.parent.children.indexOf(el), 1); const index = anchor ? parent.children.indexOf(anchor) : -1; parent.children.splice(index < 0 ? parent.children.length : index, 0, el); el.parent = parent;}, remove(el) {if(el.parent) el.parent.children.splice(el.parent.children.indexOf(el), 1); el.parent = null;}, parentNode: el => el.parent, nextSibling: el => el.parent?.children[el.parent.children.indexOf(el) + 1] || null});
    const root = node('root'), app = renderer.createApp(Component, props); const vm = app.mount(root);
    return {vm, root, app};
}

test('the branch transport fixes branch/entity IDs in the URL and discards ownership and operational payloads', async () => {
    const calls = [], transport = {post: async (...args) => {calls.push(['POST', ...args]); return {data: {bool: true, data: {id: 8}}};}, patch: async (...args) => {calls.push(['PATCH', ...args]); return {data: {bool: true, data: {id: 8}}};}};
    const form = {...newRestaurantTable(floor, 1, DEFAULT_TABLE_COLOR, area), branch_id: 900, company_id: 700, tenant_id: 600, service_station_id: 500, active_session: {id: 1}, position_x: 0, position_y: 0};
    await saveBranchRestaurantLayout(1, 'tables', form, undefined, false, routes, transport);
    await saveBranchRestaurantLayout(1, 'tables', {...form, id: 8}, undefined, true, routes, transport);
    assert.equal(calls[0][1], '/branches/1/restaurant-layout/tables'); assert.equal(calls[1][1], '/branches/1/restaurant-layout/tables/8/layout');
    assert.deepEqual(calls[1][2], {service_floor_id: 3, position_x: 0, position_y: 0, color: DEFAULT_TABLE_COLOR, shape: 'round'});
    assert.equal(calls[0][2].service_floor_area_id, 5);
    assert.equal(calls[0][2].material, 'wood'); assert.equal(calls[0][2].capacity, 2);
    assert.equal(calls[0][2].branch_id, undefined); assert.equal(calls[0][2].active_session, undefined);
    assert.deepEqual(Object.keys(restaurantLayoutPayload('floors', newRestaurantFloor())), ['name', 'code', 'level_number', 'sort_order', 'background_color', 'description', 'status']);
    for(const id of [0, -1, '../2', '1/2', '', null]) assert.throws(() => branchRestaurantLayoutRoute(routes, id), TypeError);
    assert.throws(() => branchRestaurantLayoutRoute(routes, 1, 'stations'), TypeError); assert.throws(() => branchRestaurantLayoutRoute(routes, 1, 'floors', 8, true), TypeError);
    const areaForm = {...newRestaurantArea(floor), name: '  Zona de juegos  ', description: ' ', branch_id: 900, company_id: 700};
    await saveBranchRestaurantLayout(1, 'areas', areaForm, undefined, false, routes, transport);
    await saveBranchRestaurantLayout(1, 'areas', {...areaForm, id: 8}, undefined, false, routes, transport);
    assert.deepEqual(calls[2].slice(0, 3), ['POST', '/branches/1/restaurant-layout/areas', {service_floor_id: 3, name: 'Zona de juegos', code: 'A01', sort_order: 1, description: null, status: 'active'}]);
    assert.equal(calls[3][1], '/branches/1/restaurant-layout/areas/8');
    assert.throws(() => branchRestaurantLayoutRoute(routes, 1, 'areas', 8, true), TypeError);
    assert.equal(branchRestaurantLayoutRoute({list: '/system/branches/{branchId}/restaurant-layout'}, 1), '/system/branches/1/restaurant-layout');
    assert.throws(() => branchRestaurantLayoutRoute({list: '//external.example/{branchId}'}, 1), TypeError);
});

test('responses with another branch or another saved ID are rejected before rendering', async () => {
    await assert.rejects(fetchBranchRestaurantLayout(1, undefined, routes, {get: async () => ({data: {bool: true, data: response(2)}})}));
    await assert.rejects(saveBranchRestaurantLayout(1, 'tables', table, undefined, false, routes, {patch: async () => ({data: {bool: true, data: {id: 90}}})}));
});

test('shared presentation preserves valid zero coordinates and bounded percentage drag without changing table records', () => {
    assert.equal(tablePositionStyle({...table, position_x: 0, position_y: 0})['--fg-station-x'], '0%');
    assert.equal(tablePositionStyle({...table, position_x: null})['--fg-station-x'], '10%');
    assert.deepEqual(tableDragPosition({left: 10, top: 20, width: 200, height: 100}, {clientX: 410, clientY: 0}), {position_x: 95, position_y: 5});
    assert.equal(tableDragPosition({width: 0, height: 1}, {}), null);
});

test('the mounted modal stays lazy and does not request any layout until the branch action is opened', async () => {
    const calls = [], env = environment({fetchBranchRestaurantLayout: async id => {calls.push(id); return response(id);}}), mounted = mount(env.Modal, {allowed: true});
    assert.deepEqual(calls, []);
    await mounted.vm.open({id: 1, name: 'Seleccionada'}); await Vue.nextTick();
    assert.deepEqual(calls, [1]); assert.equal(mounted.vm.branch.id, 1); assert.equal(mounted.vm.selectedFloorId, 3); assert.equal(mounted.vm.editor, null); assert.equal(mounted.vm.loading, false);
    mounted.app.unmount();
});

test('switching branch cancels the old read and ignores a late response including its capabilities', async () => {
    const reads = new Map(), signals = [], env = environment({fetchBranchRestaurantLayout: (id, signal) => {signals.push(signal); const request = deferred(); reads.set(id, request); return request.promise;}}), vm = instance(env);
    const first = vm.open({id: 1}); const second = vm.open({id: 2}); assert.equal(signals[0].aborted, true);
    reads.get(2).resolve(response(2, {actions: {view: true, create: false, update: false}, tables: [{...table, name: 'Beta'}]})); await second;
    reads.get(1).resolve(response(1)); await first;
    assert.equal(vm.branch.id, 2); assert.equal(vm.tables[0].name, 'Beta'); assert.equal(vm.actions.update, false); assert.equal(vm.loading, false);
});

test('closing during a read cancels publication and restores the branch menu trigger after hidden', async () => {
    const pending = deferred(); let signal, focused = null;
    const vm = instance(environment({fetchBranchRestaurantLayout: (_, value) => {signal = value; return pending.promise;}}));
    const trigger = {isConnected: true, focus: value => focused = value}; const opener = {closest: () => ({querySelector: () => trigger})};
    const read = vm.open({id: 1}, opener); vm.closing({}); vm.closed(); assert.equal(signal.aborted, true);
    pending.resolve(response()); await read; assert.equal(vm.visible, false); assert.deepEqual(vm.tables, []); assert.deepEqual(focused, {preventScroll: true});
});

test('read-only and inactive branch capabilities block editors, dragging, colors and writes', async () => {
    let writes = 0; const vm = instance(environment({saveBranchRestaurantLayout: async () => {writes++;}}));
    await vm.open({id: 1}); vm.actions = {view: true, create: false, update: false}; vm.editFloor(floor); vm.editTable(table); vm.editFloor(); vm.editTable(); await vm.saveLayout({...table, position_x: 50}); await vm.cycleColor(table);
    assert.equal(vm.editor, null); assert.equal(writes, 0);
    vm.actions.create = true; vm.actions.update = true; vm.branch.status = 'inactive'; vm.editFloor(); vm.editTable(); vm.editFloor(floor); vm.editTable(table); await vm.saveLayout({...table, position_x: 50}); await vm.cycleColor(table); assert.equal(vm.editor, null); assert.equal(writes, 0); assert.equal(vm.canCreate, false); assert.equal(vm.canUpdate, false);
});

test('the mounted branch modal preserves all metadata, fixes context and sends only one request while saving', async () => {
    const pending = deferred(), writes = [], env = environment({saveBranchRestaurantLayout: async (...args) => {writes.push(args); return pending.promise;}}), mounted = mount(env.Modal, {allowed: true}), vm = mounted.vm;
    await vm.open({id: 1}); vm.editTable(table); vm.form.capacity = 7; vm.form.shape = 'square'; vm.form.material = 'glass'; vm.form.position_x = 0; vm.form.position_y = 55; vm.form.description = 'Cerca de ventana';
    const write = vm.save(); await Vue.nextTick(); await vm.save();
    let prevented = false; vm.closing({preventDefault() {prevented = true;}}); vm.selectFloor(999); vm.open({id: 2});
    assert.equal(prevented, true); assert.equal(vm.branch.id, 1); assert.equal(vm.selectedFloorId, 3); assert.equal(writes.length, 1); assert.equal(writes[0][0], 1); assert.equal(writes[0][1], 'tables'); assert.equal(writes[0][2].capacity, 7); assert.equal(writes[0][2].material, 'glass'); assert.equal(writes[0][2].position_x, 0); assert.equal(writes[0][2].description, 'Cerca de ventana');
    pending.resolve({bool: true, data: {id: 8}}); await write; await Vue.nextTick(); assert.equal(vm.editor, null); assert.equal(vm.saving, false); assert.equal(vm.visible, true); mounted.app.unmount();
});

test('the editor previews live shape, material, color and capacity and keeps legacy colors', async () => {
    const env = environment(), {vm, root, app} = mount(env.Modal, {allowed: true});
    const descendants = node => [node, ...node.children.flatMap(descendants)];
    const visual = () => descendants(root).find(node => node.type === 'svg' && 'data-table-visual' in node.props);
    await vm.open({id: 1});
    vm.editTable();
    await Vue.nextTick();
    assert.equal(visual().props['data-material'], 'wood');
    assert.equal(visual().props['data-color'], DEFAULT_TABLE_COLOR);

    Object.assign(vm.form, {shape: 'square', material: 'glass', capacity: 1, color: '#d2b48c'});
    await Vue.nextTick();
    assert.equal(visual().props['data-material'], 'glass');
    assert.equal(visual().props['data-shape'], 'square');
    assert.equal(visual().props['data-color'], '#d2b48c');
    assert.equal(visual().props['data-capacity'], 1);
    assert.ok(descendants(root).some(node => node.text === '1 persona'));
    assert.ok(descendants(root).some(node => node.text === 'Mesa · Cuadrada · Vidrio'));

    vm.editTable({...table, material: null});
    await Vue.nextTick();
    assert.equal(visual().props['data-color'], table.color);
    assert.equal(vm.form.material, null);
    assert.ok(descendants(root).some(node => node.text === 'Mesa · Redonda · Liso'));
    app.unmount();
});

test('the palette names natural colors and accommodates a saved custom color', async () => {
    const picker = environment().dependencies.RestaurantColorPicker;
    const props = {label: 'Color de mesa', modelValue: '#D2B48C', colors: stationColorOptions, showSelection: true};
    const named = await renderToString(Vue.createSSRApp(picker, props));
    assert.match(named, /aria-label="Beige arena" aria-pressed="true"/);
    assert.match(named, />Beige arena<\/p>/);

    const custom = await renderToString(Vue.createSSRApp(picker, {...props, modelValue: '#A0522D'}));
    assert.match(custom, /aria-label="Color personalizado #a0522d" aria-pressed="true"/);
});

test('validation stays above the open modal, preserves data and returns focus to the specific invalid field', async () => {
    let shown = null; const failure = Object.assign(new Error('Validation'), {response: {status: 422, data: {errors: {code: ['El código ya existe.']}}}});
    const env = environment({saveBranchRestaurantLayout: async () => {throw failure;}, beginFormValidation: async () => ({close: async () => {}, showErrors: async value => {shown = value; return {field: 'code'};}})}), vm = instance(env);
    await vm.open({id: 1}); vm.editFloor(); vm.form.name = 'Terraza'; vm.form.code = 'P01'; await vm.save();
    assert.equal(vm.visible, true); assert.equal(vm.editor, 'floors'); assert.equal(vm.form.name, 'Terraza'); assert.equal(vm.saving, false); assert.deepEqual(vm.errors, failure.response.data.errors); assert.equal(shown.labels.code, 'Código'); assert.deepEqual(env.focus, ['code']); assert.deepEqual(env.modalCalls.map(value => value.type), ['show']);
});

test('a capability revoked while preparing feedback prevents the mutation from starting', async () => {
    const ready = deferred(); let writes = 0;
    const vm = instance(environment({beginFormValidation: () => ready.promise, saveBranchRestaurantLayout: async () => {writes++;}}));
    await vm.open({id: 1}); vm.editFloor(); const saving = vm.save(); vm.actions.create = false; ready.resolve({close: async () => {}}); await saving;
    assert.equal(writes, 0); assert.equal(vm.saving, false); assert.equal(vm.editor, 'floors');
});

test('revoking the parent capability on a mounted modal aborts the write and clears all tenant context', async () => {
    const pending = deferred(); let signal;
    const env = environment({saveBranchRestaurantLayout: async (_, __, ___, value) => {signal = value; return pending.promise;}});
    const props = Vue.reactive({allowed: true}), Parent = Vue.defineComponent({setup() {return () => Vue.h(env.Modal, {...props, ref: 'modal'});}}), mounted = mount(Parent), vm = mounted.vm.$refs.modal;
    await vm.open({id: 1}); vm.editTable(table); const write = vm.save(); await Vue.nextTick(); props.allowed = false; await Vue.nextTick();
    assert.equal(signal.aborted, true); assert.deepEqual(vm.tables, []); assert.equal(vm.editor, null); assert.equal(vm.saving, false); assert.equal(vm.actions.view, false);
    pending.resolve({bool: true, data: {id: 8}}); await write; assert.deepEqual(vm.tables, []); assert.equal(env.notifications.length, 0); mounted.app.unmount();
});

test('color and drag use the scoped layout route with the existing floor and never mutate the source table optimistically', async () => {
    const writes = [], vm = instance(environment({saveBranchRestaurantLayout: async (...args) => {writes.push(args); return {bool: true, data: {id: 8}};}}));
    await vm.open({id: 1}); await vm.saveLayout({id: 8, position_x: 65, position_y: 40}); await vm.cycleColor(vm.tables[0]);
    assert.equal(writes.length, 2); assert.equal(writes[0][0], 1); assert.equal(writes[0][2].service_floor_id, 3); assert.equal(writes[0][2].position_x, 65); assert.equal(writes[0][4], true); assert.equal(writes[1][2].color, TABLE_COLORS[1]); assert.equal(vm.tables[0].position_x, 25);
});

test('the mounted read-only floor plan has no configuration controls or pointer listeners', async () => {
    const env = environment(), mounted = mount(env.Board, {tables: [table], floor});
    const html = await renderToString(Vue.createSSRApp(env.Board, {tables: [table], floor}));
    assert.doesNotMatch(html, /Mover Mesa|Cambiar color|Editar Mesa|fg-service-map-station__drag|fg-service-map-station__color/);
    mounted.vm.startDrag({pointerId: 1, button: 0}, table); assert.equal(env.events.size, 0); mounted.app.unmount();
});

test('the editable floor plan emits one bounded layout and cleans pointer/cancel/escape listeners', () => {
    const env = environment(), layouts = [], mounted = mount(env.Board, {tables: [table], floor, editable: true, onLayout: value => layouts.push(value)}), vm = mounted.vm;
    vm.$refs.plan.getBoundingClientRect = () => ({left: 0, top: 0, width: 100, height: 100});
    vm.startDrag({pointerId: 3, button: 0}, table); assert.equal(env.events.size, 4); env.events.get('pointermove')({pointerId: 3, clientX: 500, clientY: -20, preventDefault() {}});
    assert.equal(table.position_x, 25); env.events.get('pointerup')({pointerId: 3}); assert.deepEqual(layouts, [{id: 8, position_x: 95, position_y: 5}]); assert.equal(env.events.size, 0);
    vm.startDrag({pointerId: 4, button: 0}, table); env.events.get('pointermove')({pointerId: 4, clientX: 50, clientY: 50, preventDefault() {}}); env.events.get('pointercancel')(); assert.equal(layouts.length, 1); assert.equal(env.events.size, 0);
    vm.startDrag({pointerId: 5, button: 0}, table); env.events.get('keydown')({key: 'Escape', preventDefault() {}, stopImmediatePropagation() {}}); assert.equal(layouts.length, 1); assert.equal(env.events.size, 0); mounted.app.unmount();
});

test('active table fields remain readable but floor/type/status are disabled, with keyboard position inputs retained', async () => {
    const env = environment(), vm = instance(env); await vm.open({id: 1}); vm.editTable({...table, has_active_session: true});
    const html = await renderToString(Vue.createSSRApp({...env.Modal, data: () => ({...env.Modal.data(), ...Object.fromEntries(Object.keys(env.Modal.data()).map(key => [key, vm[key]]))})}, {allowed: true}));
    for(const field of ['service_floor_id', 'station_type', 'status']) assert.match(html, new RegExp('data-validation-field="' + field + '"[\\s\\S]*?<select[^>]*disabled'));
    assert.match(html, /Posición horizontal/); assert.match(html, /Posición vertical/); assert.match(html, /Hay una atención en curso/);
});

test('the branch action uses fresh capabilities while POS keeps only floor selection and operational attention actions', () => {
    const branches = readFileSync(new URL('../../resources/js/System/Pages/Organizations/branches/main.vue', import.meta.url), 'utf8'), pos = readFileSync(new URL('../../resources/js/System/Pages/Operations/service_operations/main.vue', import.meta.url), 'utf8');
    assert.match(branches, /v-if="restaurantLayoutActions\.view"/); assert.match(branches, /:allowed="restaurantLayoutActions\.view"/); assert.match(branches, /restaurantLayoutActions\?\.view === true/);
    assert.match(branches, /:routes="restaurantLayoutRoutes"/); assert.match(branches, /config\.restaurantLayoutRoutes/);
    assert.match(pos, /@click="selectFloor\(floor\)"/); assert.match(pos, /<RestaurantFloorPlan[^>]*:table-class="stationClass"/); assert.match(pos, /station\.active_session \? selectSession\(station\.active_session, \$event\) : openSessionModal\(station\)/);
    assert.match(pos, /goToPos\(\)/); assert.match(pos, /changePreparationStatus/);
    assert.doesNotMatch(pos, /Agregar piso|Agregar mesa|Editar piso|Editar mesa|fgServiceFloorModal|fgServiceStationModal|openFloorModal|openStationModal|saveFloor|saveStation|stationForm|floorForm|startStationDrag|cycleStationColor|Arrastra|Breadcrumb/);
    assert.match(pos, /Los pisos y las mesas se configuran desde Sucursales/);
    for(const [file, source] of [['branch', modalSource], ['plan', boardSource]]) {const parsed = parse(source); assert.equal(parsed.errors.length, 0); assert.equal(compileTemplate({source: parsed.descriptor.template.content, filename: file + '.vue', id: file}).errors.length, 0);}
});

test('floor, area and table descriptions use the shared multiline field and server length and error contract', async () => {
    assert.match(modalSource, /<InputTextArea\b[^>]*v-model="form\.description" title="Descripción" :rows="2" v-bind="systemFieldAttrs\(editorConfig\.contract, 'description'\)" has-text-bottom :text-bottom-info="errors\.description" :disabled="saving"[^>]*\/>/);
    const env = environment(), vm = instance(env); await vm.open({id: 1});
    for(const [kind, edit] of [['branchRestaurantFloors', vm.editFloor], ['branchRestaurantAreas', vm.editArea], ['branchRestaurantTables', vm.editTable]]) {
        edit();
        assert.equal(vm.systemFieldAttrs(kind, 'description').maxlength, 500);
        vm.cancelEdit();
    }
    assert.doesNotMatch(modalSource, /<textarea/);
    const adapter = readFileSync(new URL('../../resources/js/System/Components/InputTextArea.vue', import.meta.url), 'utf8');
    assert.match(adapter, /<FgField\s+class="fg-field--textarea"/);
    assert.match(adapter, /<div :class="\['fg-field__control'/);
});

test('the table gives code, capacity and active attention their own visual line using shared utilities', async () => {
    const env = environment(), vm = instance(env); await vm.open({id: 1}); vm.view = 'list'; vm.tables[0].has_active_session = true;
    const snapshot = Object.fromEntries(Object.keys(env.Modal.data()).map(key => [key, vm[key]]));
    const html = await renderToString(Vue.createSSRApp({...env.Modal, data: () => snapshot}, {allowed: true}));
    assert.match(html, /Mesa principal<\/span><small class="fg-entity-table__meta fg-copy-value"><span>M01<\/span><button type="button" aria-label="Copiar código de mesa M01"/);
    assert.match(html, /Mesa · Liso<small class="d-block fg-help">4 personas<\/small>/);
    assert.match(html, /Sin área<small class="d-block fg-help">25 % · 30 %<\/small>/);
    assert.match(html, /<small class="d-block fg-help">En atención<\/small>/);
});

test('the area filter keeps unassigned tables visible and resets only when switching floors', async () => {
    const upperFloor = {...floor, id: 4, name: 'Segundo piso'};
    const upperArea = {...area, id: 6, service_floor_id: 4, name: 'Bar'};
    const assigned = {...table, id: 9, service_floor_area_id: area.id};
    const env = environment({fetchBranchRestaurantLayout: async id => response(id, {
        floors: [floor, upperFloor], areas: [area, upperArea], tables: [table, assigned, {...table, id: 10, service_floor_id: null}]
    })});
    const {vm, app} = mount(env.Modal, {allowed: true});
    await vm.open({id: 1});
    assert.deepEqual(vm.areaFilterOptions.map(option => option.label), ['Todas las áreas', 'Zona de juegos', 'Sin área']);
    assert.deepEqual(vm.visibleTables.map(row => row.id), [8, 9]);
    vm.selectArea('unassigned');
    assert.deepEqual(vm.visibleTables.map(row => row.id), [8]);
    vm.selectArea(String(area.id));
    await vm.load();
    assert.deepEqual(vm.visibleTables.map(row => row.id), [9]);
    vm.selectFloor(upperFloor.id);
    assert.equal(vm.areaFilter, 'all');
    assert.equal(vm.selectedFloor.id, upperFloor.id);
    vm.selectArea(String(area.id));
    assert.equal(vm.areaFilter, 'all');
    vm.selectFloor(null);
    assert.deepEqual(vm.visibleTables.map(row => row.id), [10]);
    app.unmount();
});

test('an area is saved in its floor, keeps the filter and is assignable to regular and occupied tables', async () => {
    const inactive = {...area, id: 6, status: 'inactive', name: 'Bar', code: 'A02'};
    const upperFloor = {...floor, id: 4};
    const writes = [];
    const env = environment({fetchBranchRestaurantLayout: async id => response(id, {floors: [floor, upperFloor], areas: [area, inactive]}),
        saveBranchRestaurantLayout: async (_, kind, form) => {writes.push([kind, form]); return {bool: true, data: {id: form.id ?? 12}};}
    });
    const {vm, app} = mount(env.Modal, {allowed: true});
    await vm.open({id: 1});
    vm.selectArea(String(area.id));
    vm.editArea();
    assert.equal(vm.form.service_floor_id, floor.id);
    assert.equal(vm.form.code, 'A03');
    vm.form.name = 'Terraza';
    await vm.save();
    assert.equal(vm.areaFilter, String(area.id));
    assert.equal(writes[0][0], 'areas');
    assert.equal(writes[0][1].name, 'Terraza');

    vm.editTable();
    assert.equal(vm.form.service_floor_area_id, String(area.id));
    assert.deepEqual(vm.tableAreaOptions.map(option => option.id), [String(area.id)]);
    vm.changeTableFloor(upperFloor.id);
    assert.equal(vm.form.service_floor_area_id, null);
    assert.deepEqual(vm.tableAreaOptions, []);
    vm.cancelEdit();

    vm.editTable({...table, has_active_session: true});
    vm.changeTableFloor(upperFloor.id);
    assert.equal(vm.form.service_floor_id, floor.id);
    vm.form.service_floor_area_id = String(area.id);
    await vm.save();
    assert.equal(writes[1][1].service_floor_area_id, String(area.id));
    assert.equal(vm.areaFilter, String(area.id));
    vm.editTable({...table, service_floor_area_id: inactive.id, status: 'inactive'});
    assert.equal(vm.tableAreaOptions[1].label, 'Bar · Inactiva');
    assert.equal(vm.form.service_floor_area_id, String(inactive.id));
    app.unmount();
});

test('area editors enforce the projected field limits and return focus to the area field', async () => {
    let writes = 0;
    const env = environment({saveBranchRestaurantLayout: async () => {writes++;},
        beginFormValidation: async () => ({close: async () => {}, showErrors: async () => ({field: 'name'})})
    });
    const vm = instance(env);
    await vm.open({id: 1});
    vm.editArea();
    assert.equal(vm.systemFieldAttrs(vm.editorConfig.contract, 'name').maxlength, 150);
    assert.equal(vm.systemFieldAttrs(vm.editorConfig.contract, 'code').maxlength, 50);
    await vm.save();
    assert.deepEqual(vm.errors.name, ['Ingresa el nombre del área.']);
    assert.equal(vm.editor, 'areas');
    assert.deepEqual(env.focus, ['name']);
    assert.equal(writes, 0);
});
