import assert from "node:assert/strict";
import test from "node:test";
import {readFileSync} from "node:fs";
import {parse, compileScript} from "@vue/compiler-sfc";
import {parse as parseJs} from "@babel/parser";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {getStatusLabel, getStatusLabelClasses} from "../../resources/js/System/Helpers/ModuleConstants.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {customerHistoryIdentity} from "../../resources/js/System/Pages/Customers/customers/customerHistory.js";
import {fetchCustomerDetail, customerQueryError} from "../../resources/js/System/Pages/Customers/customers/customerDirectory.js";
import {CUSTOMER_FORM_TABS} from "../../resources/js/System/Pages/Customers/customers/customerForm.js";
import {canOpenCustomerWorkspace, customerWorkspaceTabs} from "../../resources/js/System/Pages/Customers/customers/customerWorkspace.js";

const root = "resources/js/System/Pages/Customers/customers/";
const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const identity = (id = 7) => ({id, name: `Cliente ${id}`, document_number: "00000123", status: "active", medical_notes: `Privado ${id}`});
const allActions = () => ({view: true, subscriptions: true, history: true, notifications: true, complaints: true, retryNotification: true, update: true});
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};
const flush = async () => {for(let turn = 0; turn < 16; turn++) {await Promise.resolve(); await Vue.nextTick();}};

function actualComponent(file, dependencies, {render = true} = {}) {
    const {descriptor, errors} = parse(read(file), {filename: file}); assert.deepEqual(errors, []);
    let script = descriptor.scriptSetup ? compileScript(descriptor, {id: file, inlineTemplate: true}).content : descriptor.script.content;
    const declarations = parseJs(script, {sourceType: "module"}).program.body.filter(node => node.type === "ImportDeclaration");
    const scope = {...dependencies};
    for(const declaration of declarations) for(const binding of declaration.specifiers) {
        const name = binding.local.name;
        if(name in scope) continue;
        if(declaration.source.value === "vue") scope[name] = Vue[binding.imported.name];
        else throw new Error(`Missing dependency ${name} from ${file}`);
    }
    for(const declaration of declarations.reverse()) script = script.slice(0, declaration.start) + script.slice(declaration.end);
    const component = new Function(...Object.keys(scope), script.replace(/\bimport\s*\(/g, "loadChunk(").replace("export default", "return"))(...Object.values(scope));
    if(!render) component.render = () => null;
    else if(!descriptor.scriptSetup) component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return component;
}

function environment({actions = allActions(), response = async id => identity(id), chunks = {}, compact = false, navigation = null} = {}) {
    const calls = [], imports = [], modals = [], mounted = [], unmounted = [], cancellations = [], emitted = [], focus = [], revoked = [], qr = [], warnings = [];
    const listeners = new Map(), mediaListeners = new Map();
    const document = {activeElement: null, querySelector: () => null, addEventListener: (name, handler) => listeners.set(name, handler), removeEventListener: (name, handler) => {if(listeners.get(name) === handler) listeners.delete(name);}};
    const media = {matches: compact, addEventListener: (name, handler) => mediaListeners.set(name, handler), removeEventListener: (name, handler) => {if(mediaListeners.get(name) === handler) mediaListeners.delete(name);}};
    const window = {company: {commercial_name: "Prueba"}, matchMedia: query => {assert.equal(query.replace(/\s+/g, ""), "(max-width:767.98px)"); return media;}};
    const slotBox = tag => ({inheritAttrs: false, render() {return Vue.h(tag, this.$attrs, [this.$slots.default?.(), this.$slots.body?.(), this.$slots.footer?.()]);}});
    const Button = slotBox("button");
    let formModal;
    const FormModal = {props: ["modalId", "title"], emits: ["hide", "hidden"], mounted() {formModal = this;}, render() {return Vue.h("section", {id: this.modalId, role: "dialog"}, [this.$slots.body?.(), this.$slots.footer?.()]);}};
    const AppTabs = actualComponent("resources/js/Shared/AppTabs.vue", {});
    const CustomerSectionNavigation = actualComponent("resources/js/Shared/SectionNavigation.vue", {AppTabs, document, window});
    const leaf = name => ({name, props: ["record", "customer", "customerId", "active", "canRetry"], methods: {cancelRequests() {cancellations.push(name);}}, mounted() {mounted.push({name, vm: this});}, beforeUnmount() {unmounted.push(name);}, render: () => Vue.h("div", {"data-panel": name})});
    const components = {"./CustomerProfile.vue": leaf("profile"), "./CustomerSubscriptionsPanel.vue": leaf("subscriptions"), "./CustomerHistoryPanel.vue": leaf("history"), "./CustomerNotificationsPanel.vue": leaf("notifications"), "./CustomerComplaintsPanel.vue": leaf("complaints")};
    const Carnet = actualComponent("resources/js/System/Components/Customers/CarnetCustomer.vue", {
        FgButton: Button, FgListLoading: slotBox("span"),
        createCustomerCarnetQrBlob: async (record, options) => {qr.push({...record}); options?.onGenerated?.({totalModules: 49}); return new Blob(["qr"], {type: "image/png"});},
        repaintCarnetQr() {}, URL: {createObjectURL: () => `blob:qr-${qr.length}`, revokeObjectURL: url => revoked.push(url)},
        window, document,
        loadChunk: async specifier => {throw new Error(`Unexpected export chunk ${specifier}`);}
    }, {render: false});
    components["@System/Components/Customers/CarnetCustomer.vue"] = Carnet;
    const loadChunk = async specifier => {
        imports.push(specifier);
        if(chunks[specifier]) await (typeof chunks[specifier] === "function" ? chunks[specifier]() : chunks[specifier]);
        assert.ok(components[specifier], specifier);
        return {default: components[specifier], [Symbol.toStringTag]: "Module"};
    };
    const LazySection = actualComponent("resources/js/System/Components/Generics/LazySection.vue", {FgButton: Button, FgListLoading: slotBox("span"), FgEmptyState: slotBox("div")});
    const Detail = actualComponent(root + "CustomerDetailModal.vue", {
        FormModal, LazySection, CustomerSectionNavigation, FgButton: Button, FgListLoading: slotBox("span"), FgEmptyState: slotBox("div"), StatusBadge: slotBox("span"),
        Alerts: {modals: options => modals.push(options)}, createLatestRequest, customerHistoryIdentity, customerQueryError, customerWorkspaceTabs,
        fetchCustomerDetail: (route, id, signal) => fetchCustomerDetail(route, id, signal, {get: async (url, config) => {
            calls.push({url, signal: config.signal});
            return {data: {bool: true, data: {customer: await response(id, signal)}}};
        }}), document, window, loadChunk
    });
    const node = (tag, text = "") => ({tag, tagName: tag.toUpperCase(), text, children: [], props: {}, style: {}, scrollTop: 0, clientWidth: 1200, scrollWidth: 1200, clientHeight: 320, scrollHeight: 320,
        querySelector(selector) {return this.querySelectorAll(selector)[0] || null;},
        querySelectorAll(selector) {return descendants(this).filter(child => matches(child, selector));},
        closest(selector) {for(let current = this; current; current = current.parent) if(matches(current, selector)) return current; return null;},
        contains(target) {return target === this || descendants(this).includes(target);},
        focus(options) {document.activeElement = this; focus.push({node: this, options});},
        getBoundingClientRect: () => ({left: 0, right: 1200, top: 0, bottom: 320}), scrollBy() {throw new Error("Unclipped tabs must not scroll");}
    });
    const descendants = target => target.children.flatMap(child => [child, ...descendants(child)]);
    const matches = (target, selector) => {
        const attributes = [...selector.matchAll(/\[([^=\]]+)="([^"]+)"\]/g)];
        const tag = selector.replace(/\[[^\]]+\]/g, "");
        return (!tag || target.tag === tag) && attributes.every(([, key, value]) => String(target.props[key]) === value);
    };
    const remove = child => {if(!child.parent) return; const at = child.parent.children.indexOf(child); if(at >= 0) child.parent.children.splice(at, 1); child.parent = null;};
    const renderer = Vue.createRenderer({
        createElement: tag => node(tag), createText: text => node("#text", text), createComment: text => node("#comment", text),
        insert(child, parent, anchor = null) {if(child.parent) remove(child); const index = anchor ? parent.children.indexOf(anchor) : -1; parent.children.splice(index < 0 ? parent.children.length : index, 0, child); child.parent = parent;},
        remove,
        setText(target, value) {target.text = value;}, setElementText(target, value) {target.text = value; target.children = [];},
        parentNode: target => target.parent, nextSibling: target => target.parent?.children[target.parent.children.indexOf(target) + 1] || null,
        patchProp(target, key, previous, value) {target.props[key] = value; if(key === "style" && value) Object.assign(target.style, value); if(key === "open") target.open = Boolean(value);}
    });
    const props = Vue.reactive(navigation ? {modelValue: "client", tabs: CUSTOMER_FORM_TABS, idPrefix: "customer-editor", controlsPrefix: "customer-editor", label: "Secciones del cliente", ...navigation} : {modalId: "customerDetailModal", baseRoute: "/customers", actions});
    let vm;
    const app = renderer.createApp({render: () => Vue.h(navigation ? CustomerSectionNavigation : Detail, {...props, ref: value => {vm = value;}, ...(navigation ? {"onUpdate:modelValue": value => {props.modelValue = value;}} : {onEdit: (...args) => emitted.push({event: "edit", args}), "onFallback-focus": () => emitted.push({event: "fallback-focus"})})})});
    app.config.warnHandler = message => warnings.push(message);
    const tree = node("root"); app.mount(tree);
    const dispatch = (target, type, extras = {}) => {
        let stopped = false;
        const event = {target, defaultPrevented: false, preventDefault() {this.defaultPrevented = true;}, stopPropagation() {stopped = true;}, ...extras};
        for(let current = target; current && !stopped; current = current.parent) {
            event.currentTarget = current;
            const handler = current.props?.["on" + type[0].toUpperCase() + type.slice(1)];
            for(const run of [handler].flat().filter(Boolean)) run(event);
        }
        return event;
    };
    return {get vm() {return vm;}, get formModal() {return formModal;}, props, calls, imports, modals, mounted, unmounted, cancellations, emitted, focus, revoked, qr, tree, document, media, listeners, mediaListeners, dispatch, nodes: () => descendants(tree), close() {app.unmount(); assert.deepEqual(warnings, []);}};
}

test("abrir ficha sólo lee detalle; las seis pestañas descargan código y datos únicamente al elegirse", async () => {
    const env = environment();
    assert.deepEqual(env.calls, []); assert.deepEqual(env.imports, []);
    env.vm.open(identity(), "profile"); await flush();
    assert.deepEqual(env.calls.map(call => call.url), ["/customers/7"]);
    assert.deepEqual(env.imports, ["./CustomerProfile.vue"]);
    assert.deepEqual(env.qr, []);
    assert.equal(env.nodes().filter(node => node.props.role === "dialog").length, 1);
    assert.equal(env.nodes().find(node => node.props.role === "tablist").props["aria-orientation"], "vertical");
    assert.deepEqual(env.vm.tabs.map(({id, label}) => ({id, label})), [
        {id: "profile", label: "Datos del cliente"}, {id: "subscriptions", label: "Membresías"}, {id: "history", label: "Actividad"},
        {id: "notifications", label: "Notificaciones"}, {id: "complaints", label: "Reclamaciones"}, {id: "carnet", label: "Carnet"}
    ]);
    env.vm.activateTab("subscriptions"); await flush();
    assert.deepEqual(env.imports, ["./CustomerProfile.vue", "./CustomerSubscriptionsPanel.vue"]);
    env.vm.activateTab("history"); await flush();
    assert.deepEqual(env.imports, ["./CustomerProfile.vue", "./CustomerSubscriptionsPanel.vue", "./CustomerHistoryPanel.vue"]);
    env.vm.activateTab("notifications"); await flush();
    assert.equal(env.imports.at(-1), "./CustomerNotificationsPanel.vue");
    assert.equal(env.mounted.find(item => item.name === "notifications").vm.canRetry, true);
    assert.equal(env.calls.length, 1); assert.equal(env.qr.length, 0);
    env.vm.activateTab("complaints"); await flush();
    assert.equal(env.imports.at(-1), "./CustomerComplaintsPanel.vue");
    assert.equal(env.calls.length, 1);
    env.vm.activateTab("carnet"); await flush();
    assert.equal(env.imports.at(-1), "@System/Components/Customers/CarnetCustomer.vue");
    assert.equal(env.calls.length, 1, "carnet reutiliza la ficha consultada");
    assert.deepEqual(env.qr.map(record => record.id), [7]);
    env.close();
});

test("pestañas visitadas conservan instancia, estado y scroll; sólo la activa permite interacción", async () => {
    const env = environment(); env.vm.open(identity(), "history"); await flush();
    const panel = env.mounted.find(item => item.name === "history").vm;
    panel.localCursor = "opaque";
    env.vm.$refs.viewport.scrollTop = 120;
    env.vm.activateTab("notifications"); await flush();
    assert.equal(panel.active, false);
    env.vm.$refs.viewport.scrollTop = 45;
    env.vm.activateTab("history"); await flush();
    assert.equal(panel.active, true); assert.equal(panel.localCursor, "opaque");
    assert.equal(env.mounted.filter(item => item.name === "history").length, 1);
    assert.equal(env.vm.$refs.viewport.scrollTop, 120);
    const panels = env.nodes().filter(node => node.props.role === "tabpanel");
    assert.equal(panels.filter(node => node.props["aria-hidden"] !== true).length, 1);
    assert.ok(panels.filter(node => node.props["aria-hidden"] === true).every(node => node.props.inert === true));
    assert.equal(env.calls.length, 0, "los atajos no consultan la ficha privada de forma incidental");
    env.close();
});

test("cada permiso controla su pestaña y no revela ficha ni carnet a historial o notificaciones solos", async () => {
    for(const capability of ["history", "notifications"]) {
        const env = environment({actions: {[capability]: true}});
        env.vm.open(identity(), "profile"); await flush();
        assert.deepEqual(env.vm.tabs.map(tab => tab.id), [capability]);
        env.vm.activateTab("profile"); env.vm.activateTab("carnet"); await env.vm.loadProfile(); await flush();
        assert.equal(env.vm.activeTab, capability); assert.equal(env.calls.length, 0); assert.equal(env.qr.length, 0);
        assert.equal(env.imports.length, 1);
        if(capability === "notifications") assert.equal(env.mounted[0].vm.canRetry, false);
        env.close();
    }
    const denied = environment({actions: {retryNotification: true, update: true}});
    denied.vm.open(identity()); await flush();
    assert.equal(denied.vm.visible, false); assert.equal(denied.modals.length, 0); assert.equal(denied.calls.length, 0);
    denied.close();
});

test("membresías y reclamaciones complementan el acceso de Clientes y eligen la primera pestaña permitida", async () => {
    for(const actions of [{subscriptions: true}, {complaints: true}, {subscriptions: true, complaints: true}, {view: "true", subscriptions: true}]) {
        const denied = environment({actions});
        denied.vm.open(identity(), "subscriptions"); await flush();
        assert.equal(denied.vm.visible, false);
        assert.deepEqual(denied.imports, []); assert.deepEqual(denied.calls, []);
        denied.close();
    }
    for(const [actions, first] of [
        [{history: true, subscriptions: true, complaints: true}, "subscriptions"],
        [{notifications: true, complaints: true}, "notifications"],
        [{history: true, subscriptions: "true", complaints: 1}, "history"]
    ]) {
        const env = environment({actions});
        env.vm.open(identity(), "profile"); await flush();
        assert.equal(env.vm.activeTab, first);
        assert.equal(env.calls.length, 0); assert.equal(env.qr.length, 0);
        env.vm.activateTab("profile"); env.vm.activateTab("carnet"); await flush();
        assert.equal(env.vm.activeTab, first);
        assert.equal(env.imports.length, 1);
        env.close();
    }
});

test("los nuevos paneles mantienen filtros y cursor al alternar y se cancelan antes de cambiar de cliente", async () => {
    const env = environment({actions: {history: true, subscriptions: true, complaints: true}});
    env.vm.open(identity(), "subscriptions"); await flush();
    const subscriptions = env.mounted.find(item => item.name === "subscriptions").vm;
    subscriptions.cursor = "signed-cursor-tenant";
    subscriptions.filters = {status: "active"};
    env.vm.$refs.viewport.scrollTop = 80;
    env.vm.activateTab("complaints"); await flush();
    const complaints = env.mounted.find(item => item.name === "complaints").vm;
    complaints.cursor = "signed-complaint-cursor";
    assert.equal(subscriptions.active, false); assert.equal(complaints.active, true);
    assert.equal(subscriptions.customer.medical_notes, undefined);
    env.vm.activateTab("subscriptions"); await flush();
    assert.equal(subscriptions.cursor, "signed-cursor-tenant");
    assert.deepEqual(subscriptions.filters, {status: "active"});
    assert.equal(env.vm.$refs.viewport.scrollTop, 80);
    env.vm.activateTab("complaints"); await flush();
    assert.equal(complaints.cursor, "signed-complaint-cursor");
    assert.equal(env.imports.length, 2); assert.equal(env.calls.length, 0);
    const cancellations = env.cancellations.length;
    env.vm.open(identity(8), "complaints");
    assert.ok(env.cancellations.length > cancellations, "el cliente saliente se cancela antes de montar el siguiente");
    await flush();
    assert.ok(env.unmounted.includes("subscriptions")); assert.ok(env.unmounted.includes("complaints"));
    const current = env.mounted.filter(item => item.name === "complaints").at(-1).vm;
    assert.equal(current.customerId, 8); assert.equal(current.cursor, undefined);
    assert.equal(env.calls.length, 0); assert.equal(env.qr.length, 0);
    env.close();
});

test("revocar un dominio cancela su chunk, conserva el panel permitido y restaura foco sólo si desaparece su sección", async () => {
    const pending = deferred();
    const env = environment({actions: {history: true, subscriptions: true, complaints: true}, chunks: {"./CustomerComplaintsPanel.vue": pending.promise}});
    env.vm.open(identity(), "subscriptions"); await flush();
    const subscriptions = env.mounted[0].vm;
    subscriptions.cursor = "conservado";
    env.vm.activateTab("complaints"); await flush();
    const oldTab = env.nodes().find(node => node.props.role === "tab" && node.props.id.endsWith("-complaints"));
    oldTab.focus({preventScroll: true});
    env.props.actions = {history: true, subscriptions: true}; await flush();
    assert.equal(env.vm.activeTab, "subscriptions");
    assert.equal(env.document.activeElement.props.id, "customerDetailModal-tab-trigger-subscriptions");
    assert.equal(subscriptions.cursor, "conservado");
    assert.equal(env.vm.visited.complaints, undefined);
    pending.resolve(); await flush();
    assert.equal(env.mounted.some(item => item.name === "complaints"), false);
    assert.equal(env.calls.length, 0);
    env.close();

    const mobile = environment({compact: true});
    mobile.vm.open(identity(), "complaints"); await flush();
    mobile.nodes().find(node => node.props.id === "customerDetailModal-tab-complaints").focus({preventScroll: true});
    mobile.props.actions = {history: true}; await flush();
    assert.equal(mobile.vm.activeTab, "history");
    assert.equal(mobile.document.activeElement, mobile.vm.$refs.sectionNavigation.$refs.sectionSummary);
    const external = {};
    mobile.document.activeElement = external;
    mobile.props.actions = {notifications: true}; await flush();
    assert.equal(mobile.vm.activeTab, "notifications");
    assert.equal(mobile.document.activeElement, external, "actualizar permisos no roba un foco ajeno al panel retirado");
    mobile.close();
});

test("salir o cambiar de cliente aborta el detalle y ninguna respuesta obsoleta repuebla la ficha", async () => {
    const old = deferred(), current = deferred();
    const env = environment({response: id => id === 7 ? old.promise : current.promise});
    env.vm.open(identity(7), "profile"); await flush();
    const first = env.calls[0]; env.vm.activateTab("history"); await flush();
    assert.equal(first.signal.aborted, true);
    old.resolve(identity(7)); await flush(); assert.equal(env.vm.profile, null);
    env.vm.open(identity(8), "profile"); await flush();
    assert.equal(env.vm.selected.id, 8); assert.equal(env.vm.profile, null);
    const latest = env.calls.at(-1); env.vm.closed(); await flush();
    assert.equal(latest.signal.aborted, true);
    current.resolve(identity(8)); await flush();
    assert.equal(env.vm.profile, null); assert.equal(env.vm.selected, null); assert.deepEqual(env.vm.visited, {});
    env.close();
});

test("revocar permisos retira paneles y datos privados sin dejar lecturas anteriores activas", async () => {
    const pending = deferred();
    const env = environment({response: () => pending.promise});
    env.vm.open(identity(), "profile"); await flush();
    env.props.actions = {history: true}; await flush();
    assert.equal(env.calls[0].signal.aborted, true);
    assert.deepEqual(env.vm.tabs.map(tab => tab.id), ["history"]);
    assert.equal(env.vm.activeTab, "history"); assert.equal(env.vm.profile, null);
    pending.resolve(identity()); await flush(); assert.equal(env.vm.profile, null);
    env.props.actions = {}; await flush();
    assert.equal(env.vm.visible, false); assert.equal(env.vm.selected, null);
    assert.deepEqual(env.modals.at(-1), {type: "hide", id: "customerDetailModal"});
    env.close();
});

test("carnet conserva un QR al alternar, revoca su URL al cerrar y no genera si el chunk termina oculto", async () => {
    const loading = deferred();
    const env = environment({chunks: {"@System/Components/Customers/CarnetCustomer.vue": loading.promise}});
    env.vm.open(identity(), "carnet"); await flush();
    assert.equal(env.qr.length, 0);
    env.vm.activateTab("history"); await flush(); loading.resolve(); await flush();
    assert.equal(env.qr.length, 0, "un chunk tardío no genera el QR de una pestaña oculta");
    env.vm.activateTab("carnet"); await flush(); assert.equal(env.qr.length, 1);
    env.vm.activateTab("notifications"); await flush(); env.vm.activateTab("carnet"); await flush();
    assert.equal(env.qr.length, 1); assert.equal(env.calls.length, 1);
    env.vm.closed(); await flush(); assert.deepEqual(env.revoked, ["blob:qr-1"]);
    assert.deepEqual(env.vm.visited, {}); assert.equal(env.vm.profile, null);
    env.close();
});

test("cerrar devuelve foco al disparador y editar espera el cierre sin abrir otra modal de detalle", async () => {
    const focused = [], opener = {isConnected: true, focus: value => focused.push(value)};
    const env = environment(); env.vm.open(identity(), "profile", opener); await flush();
    env.vm.closed(); await flush(); assert.deepEqual(focused, [{preventScroll: true}]);
    env.vm.open(identity(), "profile", opener); await flush(); env.vm.editCustomer();
    assert.equal(env.emitted.length, 0, "editar espera hidden para no superponer formularios");
    assert.deepEqual(env.modals.at(-1), {type: "hide", id: "customerDetailModal"});
    env.vm.closed(); await flush();
    assert.equal(env.emitted[0].event, "edit"); assert.equal(env.emitted[0].args[0].id, 7); assert.equal(Vue.toRaw(env.emitted[0].args[1]), opener);
    assert.equal(env.nodes().filter(node => node.props.role === "dialog").length, 1);
    env.close();
});

test("repetir el acceso activo no duplica GET y cambiar de cliente descarta el QR anterior", async () => {
    const pending = deferred();
    const loading = environment({response: () => pending.promise});
    loading.vm.open(identity(), "profile"); await flush();
    loading.vm.open(identity(), "profile"); loading.vm.activateTab("profile"); await flush();
    assert.equal(loading.calls.length, 1);
    assert.equal(loading.calls[0].signal.aborted, false);
    assert.equal(loading.modals.length, 1);
    pending.resolve(identity()); await flush(); loading.close();

    const env = environment(); env.vm.open(identity(7), "carnet"); await flush();
    env.vm.open(identity(8), "carnet"); await flush();
    assert.deepEqual(env.qr.map(record => record.id), [7, 8]);
    assert.deepEqual(env.revoked, ["blob:qr-1"]);
    assert.deepEqual(env.calls.map(call => call.url), ["/customers/7", "/customers/8"]);
    env.close(); assert.deepEqual(env.revoked, ["blob:qr-1", "blob:qr-2"]);
});

test("el acceso único conserva los tres permisos del directorio y no los sustituye por capacidades de dominio", () => {
    const source = read(root + "main.vue");
    const script = parse(source).descriptor.script.content;
    const options = parseJs(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const computed = options.properties.find(node => node.key?.name === "computed").value.properties;
    const actionsNode = computed.find(node => node.key?.name === "customerActions");
    const project = new Function(`return ({${script.slice(actionsNode.start, actionsNode.end)}}).customerActions;`)();
    const projected = project.call({actionPermissions: {history: true, subscriptions: true, complaints: "true"}});
    assert.equal(projected.subscriptions, true); assert.equal(projected.complaints, false);
    const methods = options.properties.find(node => node.key?.name === "methods").value.properties;
    const calls = [], record = identity();
    const node = methods.find(node => node.key?.name === "openCustomerProfile");
    const run = new Function("canOpenCustomerWorkspace", `return ({${script.slice(node.start, node.end)}}).openCustomerProfile;`)(canOpenCustomerWorkspace);
    for(const actions of [{}, {update: true}, {retryNotification: true}, {subscriptions: true}, {complaints: true}, {subscriptions: true, complaints: true}, {view: true}, {history: true}, {notifications: true}, {history: true, subscriptions: true}, {notifications: true, complaints: true}]) {
        const vm = {customerActions: actions, $refs: {customerDetailModal: {open: (...args) => calls.push(args)}}};
        run.call(vm, record);
        if(actions.view || actions.history || actions.notifications) assert.deepEqual(calls.pop(), [record, "profile"]);
        else assert.equal(calls.length, 0);
    }
    assert.equal((source.match(/<CustomerDetailModal\b/g) || []).length, 1);
    assert.doesNotMatch(source, /<CustomerHistoryModal\b|<CustomerNotificationsModal\b|<CarnetCustomer\b|title="Ficha del cliente"/);
    assert.doesNotMatch(source, /@history=|@notifications=|@carnet=|\bopenCustomerHistory\b|\bopenCustomerNotifications\b|\bopenCarnetModal\b/);
});

test("la tabla real muestra un solo acceso a la ficha y reserva el menú para editar o registrar huella", async () => {
    const base = "resources/js/System/Components/Generics/";
    const FgButton = actualComponent("resources/js/System/Components/Figma/FgButton.vue", {});
    const ResponsiveTable = actualComponent("resources/js/Shared/ResponsiveTable.vue", {});
    const ActionsButton = actualComponent(base + "ActionsButton.vue", {createTooltip() {}});
    const ActionsDropdown = actualComponent(base + "ActionsDropdown.vue", {ActionsButton});
    const TableActionsDropdown = actualComponent(base + "TableActionsDropdown.vue", {ActionsDropdown});
    const StatusBadge = actualComponent(base + "StatusBadge.vue", {getStatusLabel, getStatusLabelClasses});
    const FgListLoading = actualComponent("resources/js/System/Components/Figma/FgListLoading.vue", {loadingIcon: "/loading.svg"});
    const FgEmptyIllustration = actualComponent("resources/js/System/Components/Figma/FgEmptyIllustration.vue", {});
    const FgEmptyState = actualComponent("resources/js/System/Components/Figma/FgEmptyState.vue", {FgEmptyIllustration});
    const RecordListStateRow = actualComponent(base + "RecordListStateRow.vue", {FgButton, FgListLoading, FgEmptyState});
    const Table = actualComponent(root + "CustomerDirectoryTable.vue", {FgButton, ResponsiveTable, TableActionsDropdown, StatusBadge, RecordListStateRow, canOpenCustomerWorkspace});
    const render = props => renderToString(Vue.createSSRApp({render: () => Vue.h(Table, {records: [{...identity(), email: "privado@example.test", phone_number: "999111222"}], ...props})}));
    for(const actions of [{view: true}, {history: true}, {notifications: true}, {view: true, history: true, notifications: true}, {history: true, subscriptions: true}, {notifications: true, complaints: true}]) {
        const html = await render({actions});
        assert.equal((html.match(/aria-label="Ver ficha de Cliente 7"/g) || []).length, 1);
        assert.doesNotMatch(html, /data-bs-toggle="dropdown"|Ver historial|Ver notificaciones|Visualizar carnet/);
        if(!actions.view) assert.doesNotMatch(html, /privado@example.test|999111222|>Contacto</);
    }
    const editable = await render({actions: {history: true, update: true}, canRegisterFingerprint: true});
    assert.match(editable, /data-bs-toggle="dropdown"/);
    assert.match(editable, /Editar cliente/); assert.match(editable, /Registrar huella/);
    assert.doesNotMatch(editable, /Ver historial|Ver notificaciones|Visualizar carnet/);
    assert.doesNotMatch(await render({actions: {}}), /aria-label="Ver ficha|data-bs-toggle="dropdown"/);
    assert.doesNotMatch(await render({actions: {subscriptions: true, complaints: true}}), /aria-label="Ver ficha|data-bs-toggle="dropdown"/);
    for(const hasFilters of [false, true]) {
        const empty = await render({records: [], actions: {view: true}, hasFilters});
        assert.doesNotMatch(empty, /Limpiar filtros|fg-empty__actions|Mostrando 0|Anterior|Siguiente/);
    }
    const cursor = await render({records: [], actions: {view: true}, hasFilters: true, hasCursor: true});
    assert.match(cursor, /Volver al inicio/); assert.doesNotMatch(cursor, /Limpiar filtros/);
    const failed = await render({records: [], actions: {view: true}, failed: true, error: "Consulta no disponible"});
    assert.match(failed, /Volver a intentar/); assert.doesNotMatch(failed, /Limpiar filtros/);
});

test("la ficha devuelve foco al botón del menú y no lo roba mientras otro diálogo permanece visible", async () => {
    const focused = [], toggle = {isConnected: true, focus: options => focused.push(options)};
    const env = environment();
    env.document.activeElement = {closest: selector => selector === ".dropdown" ? {querySelector: () => toggle} : null};
    env.vm.open(identity(), "history"); await flush(); env.vm.closed(); await flush();
    assert.deepEqual(focused, [{preventScroll: true}]);
    env.vm.open(identity(), "history", toggle); await flush();
    env.document.querySelector = () => ({role: "dialog"});
    env.vm.closed(); await flush(); assert.equal(focused.length, 1);
    env.close();
});

test("un chunk fallido muestra recuperación y sólo la acción explícita reintenta sin releer la ficha", async () => {
    let downloads = 0;
    const env = environment({chunks: {"./CustomerHistoryPanel.vue": async () => {if(++downloads === 1) throw new Error("private bundle failure");}}});
    env.vm.open(identity(), "history"); await flush();
    const lazy = env.vm.$refs.sections.find(section => section.loader === env.vm.sectionLoaders.history);
    assert.equal(lazy.failed, true); assert.equal(lazy.loading, false); assert.equal(lazy.section, null);
    assert.equal(env.mounted.length, 0); assert.equal(env.calls.length, 0); assert.equal(downloads, 1);
    await flush(); assert.equal(downloads, 1, "no hay reintentos silenciosos en bucle");
    await lazy.load(); await flush();
    assert.equal(lazy.failed, false); assert.ok(lazy.section); assert.equal(downloads, 2);
    assert.equal(env.mounted.filter(item => item.name === "history").length, 1);
    env.vm.activateTab("notifications"); await flush(); env.vm.activateTab("history"); await flush();
    assert.equal(downloads, 2); assert.equal(env.calls.length, 0);
    env.vm.closed(); await flush(); env.vm.open(identity(8), "history"); await flush();
    assert.equal(downloads, 2, "la caché conserva código y no registros del cliente anterior");
    assert.equal(env.mounted.at(-1).vm.customerId, 8);
    env.close();
});

test("hide cancela detalle y paneles al instante; hidden limpia datos y conserva edición hasta finalizar", async () => {
    const pending = deferred();
    const waiting = environment({response: () => pending.promise});
    waiting.vm.open(identity(), "profile"); await flush();
    waiting.formModal.$emit("hide", {type: "hide.bs.modal"});
    assert.equal(waiting.calls[0].signal.aborted, true);
    assert.equal(waiting.vm.isClosing, true);
    assert.equal(waiting.vm.selected.id, 7, "el contenido conserva su geometría durante el cierre");
    pending.resolve(identity()); await flush(); assert.equal(waiting.vm.profile, null);
    waiting.formModal.$emit("hidden", {type: "hidden.bs.modal"}); await flush();
    assert.equal(waiting.vm.selected, null); waiting.close();

    const env = environment(); env.vm.open(identity(), "history"); await flush();
    const count = env.cancellations.length;
    env.formModal.$emit("hide", {type: "hide.bs.modal"});
    assert.ok(env.cancellations.length > count, "el panel cancela antes de esperar el siguiente render");
    assert.equal(env.vm.visible, true);
    env.formModal.$emit("hidden", {type: "hidden.bs.modal"}); await flush();
    assert.deepEqual(env.vm.visited, {});
    env.vm.open(identity(), "profile"); await flush(); env.vm.editCustomer();
    env.formModal.$emit("hide", {type: "hide.bs.modal"});
    assert.equal(env.vm.pendingEdit.record.id, 7); assert.equal(env.emitted.filter(item => item.event === "edit").length, 0);
    env.formModal.$emit("hidden", {type: "hidden.bs.modal"}); await flush();
    assert.equal(env.emitted.filter(item => item.event === "edit").length, 1); assert.equal(env.vm.pendingEdit, null);
    env.close();
});

test("un chunk que termina durante hide no monta contenido ni se publica tras hidden", async () => {
    const pending = deferred();
    const env = environment({chunks: {"./CustomerNotificationsPanel.vue": pending.promise}});
    env.vm.open(identity(), "notifications"); await flush();
    assert.equal(env.mounted.length, 0);
    env.formModal.$emit("hide", {type: "hide.bs.modal"});
    pending.resolve(); await flush(); assert.equal(env.mounted.length, 0);
    env.formModal.$emit("hidden", {type: "hidden.bs.modal"}); await flush();
    assert.equal(env.vm.visible, false); assert.equal(env.mounted.length, 0);
    env.vm.open(identity(8), "notifications"); await flush();
    assert.equal(env.imports.length, 1, "el código descargado puede usarse sin datos ni montajes previos");
    assert.equal(env.mounted[0].vm.customerId, 8);
    env.close();
});

test("la navegación vertical conserva teclado y una sola lista; móvil cierra al elegir y restaura foco al selector", async () => {
    const env = environment({compact: true}); env.vm.open(identity(), "profile"); await flush();
    const navigation = env.vm.$refs.sectionNavigation;
    const nav = navigation.$refs.sectionNav, summary = navigation.$refs.sectionSummary;
    const tab = id => env.nodes().find(node => node.props.role === "tab" && node.props.id.endsWith("-" + id));
    assert.equal(nav.open, false);
    assert.equal(env.nodes().filter(node => node.props.role === "tablist").length, 1);
    assert.equal(env.nodes().find(node => node.props.role === "tablist").props["aria-orientation"], "vertical");
    nav.open = true;
    assert.equal(env.dispatch(tab("profile"), "keydown", {key: "ArrowDown"}).defaultPrevented, true); await flush();
    assert.equal(env.vm.activeTab, "subscriptions"); assert.equal(nav.open, true);
    assert.equal(env.document.activeElement, tab("subscriptions"));
    env.dispatch(tab("subscriptions"), "keydown", {key: "End"}); await flush();
    assert.equal(env.vm.activeTab, "carnet"); assert.equal(nav.open, true);
    env.dispatch(tab("carnet"), "keydown", {key: "Home"}); await flush(); assert.equal(env.vm.activeTab, "profile");
    for(const key of ["Enter", " "]) {
        nav.open = true;
        env.dispatch(tab("notifications"), "keydown", {key});
        env.dispatch(tab("notifications"), "click", {detail: 0}); await flush();
        assert.equal(env.vm.activeTab, "notifications"); assert.equal(nav.open, false);
        assert.equal(env.document.activeElement, summary);
    }
    nav.open = true;
    assert.equal(env.dispatch(tab("notifications"), "keydown", {key: "Escape"}).defaultPrevented, true); await flush();
    assert.equal(nav.open, false); assert.equal(env.document.activeElement, summary);
    assert.equal(env.nodes().filter(node => node.props.role === "tablist").length, 1);
    env.mediaListeners.get("change")({matches: false}); await flush();
    assert.equal(nav.open, true);
    assert.equal(env.document.activeElement, tab("notifications"), "al volver a desktop el foco abandona el summary oculto");
    env.dispatch(tab("profile"), "click"); await flush();
    assert.equal(nav.open, true, "desktop mantiene su lista lateral disponible tras seleccionar");
    assert.equal(new Set(env.nodes().filter(node => node.props.role === "tab").map(node => node.props.id)).size, 6);
    const contentFocus = {};
    env.document.activeElement = contentFocus;
    env.mediaListeners.get("change")({matches: true}); await flush();
    assert.equal(nav.open, false); assert.equal(env.document.activeElement, contentFocus);
    nav.open = true;
    env.listeners.get("pointerdown")({target: contentFocus}); await flush();
    assert.equal(nav.open, false); assert.equal(env.document.activeElement, contentFocus);
    env.close(); assert.equal(env.listeners.size, 0); assert.equal(env.mediaListeners.size, 0);
});

test("seis pestañas revelan sólo el elemento vertical recortado dentro de la lista móvil abierta", async () => {
    const env = environment({compact: true});
    env.vm.open(identity(), "profile"); await flush();
    const navigation = env.vm.$refs.sectionNavigation;
    const viewport = navigation.$refs.tabs.$el;
    const nav = navigation.$refs.sectionNav;
    const last = env.nodes().find(node => node.props.role === "tab" && node.props.id.endsWith("-carnet"));
    const scrolls = [];
    viewport.clientHeight = 152; viewport.scrollHeight = 320;
    viewport.getBoundingClientRect = () => ({left: 0, right: 1200, top: 100, bottom: 252});
    viewport.scrollBy = options => scrolls.push(options);
    last.getBoundingClientRect = () => ({left: 0, right: 1200, top: 500, bottom: 544});
    nav.open = true;
    env.dispatch(env.nodes().find(node => node.props.role === "tab" && node.props.id.endsWith("-profile")), "keydown", {key: "End"});
    await flush();
    assert.equal(env.vm.activeTab, "carnet");
    assert.equal(env.document.activeElement, last);
    assert.deepEqual(scrolls, [{top: 292, behavior: "instant"}]);
    last.getBoundingClientRect = () => ({left: 0, right: 1200, top: 120, bottom: 164});
    navigation.revealSelectedSection(); assert.equal(scrolls.length, 1);
    nav.open = false;
    last.getBoundingClientRect = () => ({left: 0, right: 1200, top: 500, bottom: 544});
    navigation.revealSelectedSection(); assert.equal(scrolls.length, 1, "el selector cerrado no mueve la lista ni la página");
    nav.open = true;
    last.getBoundingClientRect = () => ({left: 0, right: 1200, top: 80, bottom: 124});
    navigation.revealSelectedSection();
    assert.deepEqual(scrolls.at(-1), {top: -20, behavior: "instant"});
    env.close();
});

test("crear y editar comparten navegación sin iconos decorativos y conservan errores, IDs y selección programática", async () => {
    for(const compact of [false, true]) {
        const env = environment({compact, navigation: {hasErrors: id => id === "emergency", tabs: CUSTOMER_FORM_TABS.map(tab => ({...tab, icon: "fa-solid fa-user"}))}});
        await flush();
        const tab = id => env.nodes().find(node => node.props.role === "tab" && node.props.id.endsWith("-" + id));
        assert.equal(env.nodes().filter(node => node.props.role === "tablist").length, 1);
        assert.equal(env.nodes().find(node => node.props.role === "tablist").props["aria-orientation"], "vertical");
        assert.equal(tab("client").props["aria-controls"], "customer-editor-tab-client");
        assert.equal(tab("emergency").props["aria-controls"], "customer-editor-tab-emergency");
        assert.ok(env.nodes().some(node => node.props["aria-label"] === "Contiene errores"));
        assert.equal(env.nodes().some(node => String(node.props.class).includes("fa-user")), false);
        env.props.modelValue = "emergency"; await flush();
        assert.equal(tab("emergency").props["aria-selected"], true);
        assert.equal(env.vm.activeTabLabel, "Adicional");
        if(compact) {
            assert.equal(env.vm.$refs.sectionNav.open, false);
            env.vm.$refs.sectionNav.open = true;
            env.dispatch(tab("client"), "click"); await flush();
            assert.equal(env.props.modelValue, "client");
            assert.equal(env.vm.$refs.sectionNav.open, false);
            assert.equal(env.document.activeElement, env.vm.$refs.sectionSummary);
        }else {
            env.dispatch(tab("emergency"), "keydown", {key: "Home"}); await flush();
            assert.equal(env.props.modelValue, "client");
            assert.equal(env.document.activeElement, tab("client"));
        }
        assert.equal(env.calls.length, 0); assert.equal(env.imports.length, 0);
        env.close(); assert.equal(env.listeners.size, 0); assert.equal(env.mediaListeners.size, 0);
    }
});
