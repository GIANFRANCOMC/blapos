import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {markModalBackdrop} from "../../resources/js/Shared/modal-backdrop.js";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

class Node extends EventTarget {
    constructor(id, classes = []) {
        super();
        this.id = id;
        this.inert = false;
        this.isConnected = true;
        this.attributes = new Map();
        this.classes = new Set(classes);
        this.classList = {
            add: (...names) => names.forEach(name => this.classes.add(name)),
            remove: (...names) => names.forEach(name => this.classes.delete(name)),
            contains: name => this.classes.has(name)
        };
    }
    setAttribute(name, value) {this.attributes.set(name, value);}
    getAttribute(name) {return this.attributes.get(name) ?? null;}
}

function methods(path, names, dependencies = {}) {
    const script = read(path).match(/<script>([\s\S]*?)<\/script>/)[1];
    const options = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const entries = options.properties.find(node => node.key?.name === "methods").value.properties;
    const code = entries.filter(node => names.includes(node.key.name)).map(node => script.slice(node.start, node.end)).join(",\n");
    return new Function(...Object.keys(dependencies), `return {${code}};`)(...Object.values(dependencies));
}

function environment() {
    const body = new Node("body", ["modal-open"]);
    const nodes = new Map();
    const backdrops = [];
    const log = [];
    const instances = new Map();
    const documentListeners = new Map();
    const document = {
        body,
        addEventListener(name, callback) {
            const listeners = documentListeners.get(name) ?? [];
            listeners.push(callback);
            documentListeners.set(name, listeners);
        },
        dispatchModalEvent(name, target) {
            for(const callback of documentListeners.get(name) ?? []) callback({target});
        },
        getElementById: id => nodes.get(id),
        querySelector: selector => selector === ".modal.show" ? [...nodes.values()].find(node => node.classList.contains("show")) : null,
        querySelectorAll() {assert.fail("No lifecycle may inspect or remove global backdrops");}
    };
    class Modal {
        constructor(node, options = {}) {
            this.node = node;
            this._isShown = false;
            this._isTransitioning = false;
            this._config = {backdrop: options.backdrop ?? "static", keyboard: false};
            this._backdrop = {_config: {isVisible: this._config.backdrop !== false}, _element: null};
            this._scrollBar = {hide() {log.push("scroll:hide");}, reset() {log.push("scroll:reset");}};
            this._focustrap = {
                _isActive: false,
                activate() {this._isActive = true; log.push(`focus:${node.id}`);},
                deactivate() {this._isActive = false;}
            };
            instances.set(node, this);
        }
        static getInstance(node) {return instances.get(node);}
        static getOrCreateInstance(node, options) {return instances.get(node) ?? new Modal(node, options);}
        show() {
            document.dispatchModalEvent("show.bs.modal", this.node);
            if(this.preventShow) return;
            this._isShown = true;
            this._scrollBar.hide();
            if(this._backdrop._config.isVisible) {
                this._backdrop._element = new Node(`${this.node.id}-backdrop`, ["modal-backdrop"]);
                backdrops.push(this._backdrop._element);
            }
            this.node.classList.add("show");
            body.classList.add("modal-open");
            this._focustrap.activate();
            this.node.dispatchEvent(new Event("shown.bs.modal"));
        }
        hide() {
            this._isShown = false;
            this._focustrap.deactivate();
            this.node.classList.remove("show");
            const ownBackdrop = this._backdrop._element;
            if(ownBackdrop) ownBackdrop.isConnected = false;
            this._backdrop._element = null;
            body.classList.remove("modal-open");
            this._scrollBar.reset();
            this.node.dispatchEvent(new Event("hidden.bs.modal"));
        }
    }
    const bootstrap = {Modal};
    const source = read("resources/js/System/Helpers/Alerts.js");
    const declarations = parse(source, {sourceType: "module"}).program.body;
    const functions = declarations
        .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node)
        .filter(node => node?.type === "FunctionDeclaration" && ["prepareModal", "showStackedModal"].includes(node.id.name))
        .map(node => source.slice(node.start, node.end)).join("\n");
    const globalListeners = declarations.filter(node => node.type === "IfStatement" && source.slice(node.start, node.end).includes('typeof document !== "undefined"'))
        .map(node => source.slice(node.start, node.end)).join("\n");
    const alerts = new Function("document", "window", "HTMLElement", "tooltips", `${functions}\n${globalListeners}\nreturn {prepareModal,showStackedModal};`)(document, {bootstrap}, Node, () => {});
    const make = id => {const node = new Node(id, ["modal", "fg-modal"]); nodes.set(id, node); return node;};
    return {document, bootstrap, log, alerts, make, backdrops, instances, visibleBackdrops: () => backdrops.filter(node => node.isConnected)};
}

test("sin backdrop propio no se etiqueta el fondo de otra modal", () => {
    const env = environment();
    const parent = env.make("parent");
    env.bootstrap.Modal.getOrCreateInstance(parent).show();
    const child = env.make("child");
    env.bootstrap.Modal.getOrCreateInstance(child, {backdrop: false});
    const release = markModalBackdrop(child, "fg-quick-create-backdrop", env);
    assert.equal(env.visibleBackdrops().length, 1);
    assert.equal(env.visibleBackdrops()[0].classList.contains("fg-quick-create-backdrop"), false);
    release();
    markModalBackdrop(null, "fg-quick-create-backdrop", env)();
    assert.equal(env.visibleBackdrops().length, 1);
});

test("con dos fondos sólo se marca el dueño exacto y limpiar no elimina ningún backdrop", () => {
    const env = environment();
    const supplier = env.make("supplier");
    env.bootstrap.Modal.getOrCreateInstance(supplier).show();
    const supplierBackdrop = env.visibleBackdrops()[0];
    const unrelated = env.make("unrelated");
    env.bootstrap.Modal.getOrCreateInstance(unrelated).show();
    const otherBackdrop = env.visibleBackdrops()[1];
    const release = markModalBackdrop(supplier, "fg-quick-create-backdrop", env);
    assert.equal(supplierBackdrop.classList.contains("fg-quick-create-backdrop"), true);
    assert.equal(otherBackdrop.classList.contains("fg-quick-create-backdrop"), false);
    release(); release();
    assert.equal(supplierBackdrop.classList.contains("fg-quick-create-backdrop"), false);
    assert.equal(env.visibleBackdrops().length, 2);
});

test("la marca preexistente pertenece a su creador y no se retira al liberar", () => {
    const env = environment();
    const node = env.make("supplier");
    env.bootstrap.Modal.getOrCreateInstance(node).show();
    env.visibleBackdrops()[0].classList.add("fg-quick-create-backdrop");
    markModalBackdrop(node, "fg-quick-create-backdrop", env)();
    assert.equal(env.visibleBackdrops()[0].classList.contains("fg-quick-create-backdrop"), true);
});

test("categoría sobre producto mantiene el fondo padre intacto y restaura foco y scroll al cerrar y reabrir", () => {
    const env = environment();
    const parent = env.make("product");
    const parentModal = env.bootstrap.Modal.getOrCreateInstance(parent);
    parentModal.show();
    const parentBackdrop = env.visibleBackdrops()[0];
    const child = env.make("category");
    const childModal = env.bootstrap.Modal.getOrCreateInstance(child);
    const originalScrollbar = {...childModal._scrollBar};
    const quick = methods("resources/js/System/Components/Catalogs/QuickCreateCatalogEntity.vue", ["handleShown", "handleClose"], {document: env.document});
    let focused = 0;
    const context = {errors: {}, generalError: "", focusNameInput() {focused++;}};
    child.addEventListener("shown.bs.modal", () => quick.handleShown.call(context));
    child.addEventListener("hidden.bs.modal", () => quick.handleClose.call(context));
    let restored = 0;
    const open = () => env.alerts.showStackedModal({id: child.id, parent, onHidden() {restored++;}});

    for(let attempt = 1; attempt <= 2; attempt++) {
        open();
        const instance = env.instances.get(child);
        assert.equal(child.classList.contains("show"), true);
        assert.equal(child.classList.contains("fg-modal--stacked"), true);
        assert.equal(parent.inert, true);
        assert.equal(parentModal._focustrap._isActive, false);
        assert.equal(env.visibleBackdrops().length, 1);
        assert.equal(env.visibleBackdrops()[0], parentBackdrop);
        assert.equal(parentBackdrop.classList.contains("fg-quick-create-backdrop"), false);
        open(); // A repeated click cannot acquire another parent lifecycle.
        instance.hide();
        assert.equal(child.classList.contains("fg-modal--stacked"), false);
        assert.equal(parent.classList.contains("show"), true);
        assert.equal(parent.inert, false);
        assert.equal(parentModal._focustrap._isActive, true);
        assert.equal(env.document.body.classList.contains("modal-open"), true);
        assert.equal(parentBackdrop.isConnected, true);
        assert.equal(instance._scrollBar.hide, originalScrollbar.hide);
        assert.equal(instance._scrollBar.reset, originalScrollbar.reset);
        assert.equal(restored, attempt);
    }
    assert.equal(focused, 2);
});

test("una instancia antes independiente no crea otro fondo al apilar y vuelve a funcionar independiente", () => {
    const env = environment();
    const child = env.make("category");
    const childModal = env.bootstrap.Modal.getOrCreateInstance(child);
    childModal.show(); childModal.hide();
    const parent = env.make("product");
    const parentModal = env.bootstrap.Modal.getOrCreateInstance(parent);
    parentModal.show();
    env.alerts.showStackedModal({id: child.id, parent});
    assert.equal(env.visibleBackdrops().length, 1);
    childModal.hide();
    parentModal.hide();
    env.alerts.prepareModal(child);
    childModal.show();
    assert.equal(env.visibleBackdrops().length, 1);
    assert.equal(child.classList.contains("fg-modal--stacked"), false);
    assert.equal(childModal._backdrop._element, env.visibleBackdrops()[0]);
});

test("apertura impedida libera la capa y un padre cerrado no recupera foco", () => {
    const env = environment();
    const parent = env.make("parent");
    const parentModal = env.bootstrap.Modal.getOrCreateInstance(parent);
    parentModal.show();
    const child = env.make("child");
    const instance = env.bootstrap.Modal.getOrCreateInstance(child);
    instance.preventShow = true;
    env.alerts.showStackedModal({id: child.id, parent});
    assert.equal(parent.inert, false);
    assert.equal(child.classList.contains("fg-modal--stacked"), false);
    instance.preventShow = false;
    let restored = false;
    env.alerts.showStackedModal({id: child.id, parent, onHidden() {restored = true;}});
    parentModal.hide();
    instance.hide();
    assert.equal(parent.inert, false);
    assert.equal(parentModal._focustrap._isActive, false);
    assert.equal(restored, false);
    assert.equal(env.visibleBackdrops().length, 0);
});

test("el lifecycle real de AddSupplier sólo estiliza y libera su propio fondo", () => {
    const env = environment();
    const parent = env.make("parent");
    env.bootstrap.Modal.getOrCreateInstance(parent).show();
    const supplier = env.make("supplier");
    const instance = env.bootstrap.Modal.getOrCreateInstance(supplier);
    instance.show();
    const ownBackdrop = instance._backdrop._element;
    const parentBackdrop = env.visibleBackdrops()[0];
    const supplierMethods = methods("resources/js/System/Components/Purchases/AddSupplier.vue", ["handleShown", "handleClose"], {
        document: env.document,
        markModalBackdrop: (modal, className) => markModalBackdrop(modal, className, env)
    });
    const context = {modalId: supplier.id, modalBackdropCleanup: null};
    supplierMethods.handleShown.call(context);
    assert.equal(ownBackdrop.classList.contains("fg-quick-create-backdrop"), true);
    assert.equal(parentBackdrop.classList.contains("fg-quick-create-backdrop"), false);
    supplierMethods.handleClose.call(context);
    assert.equal(ownBackdrop.isConnected, true, "Bootstrap conserva la propiedad del nodo");
    assert.equal(ownBackdrop.classList.contains("fg-quick-create-backdrop"), false);
    assert.equal(parentBackdrop.isConnected, true);
    assert.equal(context.modalBackdropCleanup, null);
    instance.hide();
    assert.equal(env.visibleBackdrops().length, 1);
    assert.equal(env.visibleBackdrops()[0], parentBackdrop);
});
