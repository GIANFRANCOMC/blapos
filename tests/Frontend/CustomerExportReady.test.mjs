import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {emptyFileExportProgress, isFileExportReady} from "../../resources/js/System/Helpers/FileExportTask.js";

const read = path => readFileSync(new URL(`../../resources/js/System/${path}`, import.meta.url), "utf8");
const customerSource = read("Pages/Customers/customers/main.vue");
const statusSource = read("Components/Generics/FileExportStatus.vue");
const task = (id = "d02461a0-21b1-4939-9134-a9a7c2a075a1") => ({id, status: "ready", expires_at: "2099-12-09T15:00:00Z", download_url: `/customers/exports/${id}/download`});
const deferred = () => {let resolve; const promise = new Promise(yes => {resolve = yes;}); return {promise, resolve};};
const flush = async () => {for(let i = 0; i < 16; i++) await Promise.resolve();};

function methods(source, dependencies) {
    const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
    const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const nodes = [...component.properties, ...component.properties.find(node => node.key?.name === "methods").value.properties];
    const selected = nodes.filter(node => node.type === "ObjectMethod");
    return Object.fromEntries(selected.map(node => {
        const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
        return [node.key.name, new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${params}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies))];
    }));
}

function harness({overlay = "", rejectDialog = false} = {}) {
    const dialogs = [], focused = [], listeners = new Map(), observers = [], dialog = deferred(), workflows = [];
    let surface = overlay;
    const document = {body: {}, querySelector: () => surface ? {kind: surface} : null,
        addEventListener: (type, handler) => listeners.set(type, handler),
        removeEventListener: (type, handler) => {if(listeners.get(type) === handler) listeners.delete(type);}};
    const window = {location: {origin: "https://tenant.test"}, user: {id: 1}, sessionStorage: null,
        MutationObserver: class {
            constructor(callback) {this.callback = callback; this.active = false; observers.push(this);}
            observe(target, options) {assert.equal(target, document.body); assert.deepEqual(options, {childList: true}); this.active = true;}
            disconnect() {this.active = false;}
        }};
    const context = {
        exportDisposed: false, exportReadyTask: null, exportReadyFocusId: null, exportReadyOpening: false, exportReadyWatchCleanup: null,
        customerActions: {export: true}, exportProgress: {...emptyFileExportProgress(), task: task()}, routeActions: {consult: "/customers"},
        $nextTick: async () => {}, $refs: {customerExportStatus: {focusDownload: id => focused.push(id)}},
        listRequest: {cancel() {}}, detailRequest: {cancel() {}}, cancelDocumentSearch() {}
    };
    const actual = methods(customerSource, {isFileExportReady, window, document, Alerts: {showExportReady: options => {
        dialogs.push(options);
        if(rejectDialog) return Promise.reject(new Error("dialog unavailable"));
        surface = "swal";
        return dialog.promise;
    }}, createFileExportTask: options => {workflows.push(options); return {restore() {}};}});
    for(const name of ["customerExportReadyIsCurrent", "customerExportOverlayOpen", "watchCustomerExportReady", "announceCustomerExportReady", "flushCustomerExportReady", "ensureCustomerExportWorkflow"]) context[name] = actual[name].bind(context);
    return {context, dialogs, focused, listeners, observers, dialog, workflows,
        dispose: () => actual.beforeUnmount.call(context),
        removeOverlay() {surface = ""; listeners.get("hidden.bs.modal")?.(); observers.filter(observer => observer.active).forEach(observer => observer.callback());}
    };
}

test("Clientes confirma Excel listo y después de Entendido enfoca el enlace sin iniciar una descarga automática", async () => {
    const h = harness(), ready = h.context.exportProgress.task;
    const pending = h.context.announceCustomerExportReady(ready);
    await flush();
    assert.deepEqual(h.dialogs, [{format: "Excel", text: "El archivo de clientes está listo. Usa Descargar Excel para iniciar la descarga."}]);
    assert.deepEqual(h.focused, []);
    h.dialog.resolve(); await pending; await flush();
    assert.deepEqual(h.focused, [], "espera la destrucción del Swal antes de mover el foco");
    h.removeOverlay(); await flush();
    assert.deepEqual(h.focused, [ready.id]);
    assert.equal(h.listeners.size, 0);
    assert.ok(h.observers.every(observer => !observer.active));
    assert.match(customerSource, /<FileExportStatus ref="customerExportStatus"/);
    assert.doesNotMatch(customerSource.match(/async flushCustomerExportReady\([\s\S]*?\n        startCustomerExport/)[0], /Requests\.download|\.click\(|location\.href/);
});

for(const overlay of ["modal", "swal"]) {
    test(`Clientes espera el cierre de ${overlay} y no sustituye el editor ni la alerta activa`, async () => {
        const h = harness({overlay});
        await h.context.announceCustomerExportReady(h.context.exportProgress.task);
        assert.equal(h.dialogs.length, 0);
        assert.equal(h.listeners.size, 1);
        assert.equal(h.observers.filter(observer => observer.active).length, 1);
        h.removeOverlay(); await flush();
        assert.equal(h.dialogs.length, 1);
        h.dialog.resolve(); await flush(); h.removeOverlay(); await flush();
        assert.equal(h.dialogs.length, 1, "eventos repetidos de cierre no duplican el éxito");
    });
}

test("un ready pendiente no aparece al cambiar la tarea, revocar permiso o caducar el archivo", async () => {
    for(const change of [
        vm => {vm.exportProgress.task = task("d02461a0-21b1-4939-9134-a9a7c2a075a2");},
        vm => {vm.customerActions.export = false;},
        vm => {vm.exportProgress.forbidden = true;},
        vm => {vm.exportProgress.sessionExpired = true;},
        vm => {vm.exportProgress.task.expires_at = "2000-01-01T00:00:00Z";},
        vm => {vm.exportProgress = emptyFileExportProgress();}
    ]) {
        const h = harness({overlay: "modal"});
        await h.context.announceCustomerExportReady(h.context.exportProgress.task);
        change(h.context); h.removeOverlay(); await flush();
        assert.equal(h.dialogs.length, 0);
        assert.equal(h.context.exportReadyTask, null);
        assert.equal(h.listeners.size, 0);
    }
});

test("salir de Clientes retira observadores y evita avisos o foco tardíos", async () => {
    const waiting = harness({overlay: "modal"});
    await waiting.context.announceCustomerExportReady(waiting.context.exportProgress.task);
    waiting.dispose(); waiting.removeOverlay(); await flush();
    assert.equal(waiting.listeners.size, 0);
    assert.ok(waiting.observers.every(observer => !observer.active));
    assert.equal(waiting.dialogs.length, 0);

    const opened = harness();
    const pending = opened.context.announceCustomerExportReady(opened.context.exportProgress.task);
    await flush(); opened.dispose(); opened.dialog.resolve(); await pending; opened.removeOverlay(); await flush();
    assert.deepEqual(opened.focused, []);
    assert.equal(opened.listeners.size, 0);
});

test("si el aviso no abre, la franja y el enlace confirmado siguen disponibles", async () => {
    const h = harness({rejectDialog: true});
    await h.context.announceCustomerExportReady(h.context.exportProgress.task); await flush();
    assert.equal(isFileExportReady(h.context.exportProgress), true);
    assert.deepEqual(h.focused, [h.context.exportProgress.task.id]);
    assert.equal(h.context.exportProgress.error, "");
});

test("el callback listo del workflow se conecta al aviso y el cierre de página lo invalida", async () => {
    const h = harness();
    h.context.ensureCustomerExportWorkflow();
    assert.equal(h.workflows.length, 1);
    const pending = h.workflows[0].onReady(h.context.exportProgress.task);
    await flush(); assert.equal(h.dialogs.length, 1);
    h.context.exportDisposed = true;
    h.workflows[0].onChange({...emptyFileExportProgress(), forbidden: true});
    assert.equal(isFileExportReady(h.context.exportProgress), true, "una publicación tardía no cambia una página desmontada");
    h.dialog.resolve(); await pending;
    assert.deepEqual(h.focused, []);
});

test("FileExportStatus sólo enfoca su enlace nativo cuando el UUID y estado siguen vigentes", () => {
    const focus = methods(statusSource, {}).focusDownload, calls = [];
    const context = {progress: {task: task()}, downloadUrl: task().download_url, $refs: {downloadLink: {focus: options => calls.push(options)}}};
    assert.equal(focus.call(context, task().id), true);
    assert.deepEqual(calls, [{preventScroll: true}]);
    assert.equal(focus.call(context, "otro-uuid"), false);
    context.downloadUrl = null;
    assert.equal(focus.call(context, task().id), false);
    assert.equal(calls.length, 1);
});
