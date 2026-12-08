import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {compileScript, compileTemplate, parse as parseVue} from "@vue/compiler-sfc";
import {createFileExportTask, emptyFileExportProgress, isFileExportActive, isFileExportReady} from "../../resources/js/System/Helpers/FileExportTask.js";

const origin = "https://tenant-a.blapos.test";
const base = "/customers/exports";
const id = "d02461a0-21b1-4939-9134-a9a7c2a075a1";
const otherId = "d02461a0-21b1-4939-9134-a9a7c2a075a2";
const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const flush = async () => {for(let i = 0; i < 8; i++) await Promise.resolve();};
const deferred = () => {let resolve, reject; const promise = new Promise((yes, no) => {resolve = yes; reject = no;}); return {promise, resolve, reject};};
const httpError = (status, data = {}, headers = {}) => ({response: {status, data, headers}});
const task = (status = "queued", overrides = {}) => ({id, status, rows: 0, bytes: 0, filters: {word: "Ágata", status: "active", sort_direction: "asc"}, expires_at: "2026-12-02T17:00:00Z", message: "", status_url: `${base}/${id}`, advance_url: `${base}/${id}/advance`, cancel_url: `${base}/${id}`, download_url: status === "ready" ? `${base}/${id}/download` : null, ...overrides});
const response = (status, overrides = {}) => ({data: {bool: true, data: task(status, overrides)}});

function harness({requests = [], storageValues = [], userId = 17, tenantOrigin = origin} = {}) {
    const calls = [], changes = [], ready = [], timers = new Map(), values = new Map(storageValues);
    let serial = 0;
    const storage = {getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, value), removeItem: key => values.delete(key)};
    const workflow = createFileExportTask({baseUrl: base, origin: tenantOrigin, userId, storage,
        client: {request: config => {calls.push(config); const next = requests.shift(); return typeof next === "function" ? next(config) : Promise.resolve(next ?? response("queued"));}},
        onChange: state => changes.push(state), onReady: task => ready.push({task, progress: workflow.getState()}), schedule: (callback, delay) => {const token = ++serial; timers.set(token, {callback, delay}); return token;}, unschedule: token => timers.delete(token), now: () => Date.parse("2026-12-02T15:00:00Z")
    });
    const runTimer = async () => {assert.equal(timers.size, 1); const [token, timer] = timers.entries().next().value; timers.delete(token); timer.callback(); await flush();};
    return {workflow, calls, changes, ready, timers, values, storage, runTimer};
}

test("la exportación usa metadatos, snapshot sin cursor y una sola tanda hasta el enlace nativo listo", async () => {
    const h = harness({requests: [response("queued"), response("processing", {rows: 25000}), response("finalizing", {rows: 2000001}), response("ready", {rows: "2000001", bytes: "98765432"})]});
    const filters = {word: "Ágata", status: "active", cursor: "viejo", page: 99, per_page: 100, pagination: "cursor", sort_direction: "asc"};
    await h.workflow.start(filters);
    filters.word = "pendiente";
    assert.deepEqual(h.calls[0].data, {word: "Ágata", status: "active", sort_direction: "asc"});
    assert.equal(h.calls[0].url, origin + base);
    assert.equal(h.calls[0].timeout, 20000);
    assert.equal(h.workflow.getState().task.status, "queued");
    assert.equal(h.ready.length, 0, "encolar no confirma que el archivo esté listo");
    assert.equal(h.timers.size, 1);
    await h.runTimer();
    assert.equal(h.workflow.getState().task.rows, "25000");
    assert.equal(h.calls[1].timeout, 130000, "la finalización del ZIP dispone del límite del servidor");
    await h.runTimer();
    assert.equal(isFileExportActive(h.workflow.getState().task), true);
    await h.runTimer();
    assert.equal(h.workflow.getState().task.download_url, `${base}/${id}/download`);
    assert.equal(h.workflow.getState().task.rows, "2000001");
    assert.equal(h.timers.size, 0);
    assert.equal(h.ready.length, 1);
    assert.equal(isFileExportReady(h.ready[0].progress), true, "el aviso recibe un estado descargable, sin pending ni error");
    assert.equal(h.ready[0].task.download_url, `${base}/${id}/download`);
    assert.equal(h.calls.every(call => !call.responseType), true, "nunca carga el Excel completo como Blob");
    assert.deepEqual(h.calls.map(call => call.method), ["post", "post", "post", "post"]);
    assert.equal(h.workflow.clear(), true);
    assert.deepEqual(h.workflow.getState(), emptyFileExportProgress());
    assert.equal(h.values.size, 0);
});

test("doble clic, sondeo y reintento no superponen peticiones; cancelar ignora la tanda antigua", async () => {
    const creating = deferred(), advancing = deferred(), cancelling = deferred();
    const h = harness({requests: [() => creating.promise, () => advancing.promise, () => cancelling.promise]});
    const pending = h.workflow.start({word: "Ágata"});
    await h.workflow.start({word: "otra"});
    await h.workflow.advance();
    await h.workflow.retry();
    assert.equal(h.calls.length, 1);
    creating.resolve(response("queued")); await pending;
    const processing = h.workflow.advance();
    assert.equal(h.timers.size, 0);
    await h.workflow.advance();
    await h.workflow.retry();
    assert.equal(h.calls.length, 2);
    const cancelled = h.workflow.cancel();
    assert.equal(h.calls[1].signal.aborted, true);
    assert.equal(h.calls[2].method, "delete");
    cancelling.resolve(response("cancelled")); await cancelled;
    advancing.resolve(response("ready", {rows: 2000000})); await processing;
    assert.equal(h.workflow.getState().task.status, "cancelled", "una respuesta antigua no restaura un archivo cancelado");
    assert.equal(h.ready.length, 0, "la tanda cancelada no puede publicar un éxito tardío");
    assert.equal(h.timers.size, 0);
    assert.equal(h.values.size, 0);
});

test("salir de la vista aborta, limpia el temporizador e ignora respuestas tardías", async () => {
    const pending = deferred();
    const h = harness({requests: [response("queued"), () => pending.promise]});
    await h.workflow.start({word: "Ágata"});
    const advancing = h.workflow.advance();
    const changes = h.changes.length;
    h.workflow.dispose();
    assert.equal(h.calls[1].signal.aborted, true);
    pending.resolve(response("ready")); await advancing;
    assert.equal(h.changes.length, changes);
    assert.equal(h.ready.length, 0);
    assert.equal(h.timers.size, 0);
    await h.workflow.start({});
    assert.equal(h.calls.length, 2);
    const queued = harness(); await queued.workflow.start({}); queued.workflow.dispose();
    assert.equal(queued.timers.size, 0);
});

test("el conflicto recupera el trabajo autorizado y conserva sus filtros originales", async () => {
    const h = harness({requests: [() => Promise.reject(httpError(409, {active_export: task("processing", {rows: 8000})}))]});
    await h.workflow.start({word: "filtros nuevos"});
    assert.equal(h.workflow.getState().conflict, true);
    assert.equal(h.workflow.getState().task.status, "processing");
    assert.equal(h.workflow.getState().filters.word, "Ágata");
    assert.equal(h.timers.size, 1);
    await h.workflow.start({word: "no duplicar"});
    assert.equal(h.calls.length, 1);
    const duplicate = harness({requests: [{data: {bool: true, duplicate: true, data: task()}}]});
    await duplicate.workflow.start({word: "Ágata"});
    assert.equal(duplicate.workflow.getState().conflict, true);
    h.workflow.dispose(); duplicate.workflow.dispose();
});

test("recuperar valida en el servidor y la clave de sesión separa tenant, usuario y recurso", async () => {
    const h = harness(); await h.workflow.start({word: "Ágata"});
    const stored = [...h.values.entries()];
    assert.deepEqual(JSON.parse(stored[0][1]), {id}, "no persiste datos personales ni filtros en sessionStorage");
    assert.match(stored[0][0], /https:\/\/tenant-a\.blapos\.test:17:\/customers\/exports$/);
    const resumed = harness({storageValues: stored, requests: [response("processing", {rows: 15000})]});
    await resumed.workflow.restore();
    assert.equal(resumed.calls[0].method, "get");
    assert.equal(resumed.calls[0].url, `${origin}${base}/${id}`);
    assert.equal(resumed.workflow.getState().conflict, true);
    for(const options of [{userId: 18}, {tenantOrigin: "https://tenant-b.blapos.test"}]) {
        const different = harness({...options, storageValues: stored}); await different.workflow.restore(); assert.equal(different.calls.length, 0);
    }
    const invalid = harness({storageValues: [[stored[0][0], '{"id":"../../otros"}']]});
    await invalid.workflow.restore(); assert.equal(invalid.calls.length, 0); assert.equal(invalid.values.size, 0);
    h.workflow.dispose(); resumed.workflow.dispose();
});

test("sesión y permisos revocados detienen el flujo y borran la recuperación", async () => {
    for(const status of [401, 419, 403]) {
        const h = harness({requests: [response("queued"), () => Promise.reject(httpError(status))]});
        await h.workflow.start({word: "Ágata"}); await h.workflow.advance();
        const progress = h.workflow.getState();
        assert.equal(progress.task, null); assert.equal(h.values.size, 0); assert.equal(h.timers.size, 0);
        assert.equal(status === 403 ? progress.forbidden : progress.sessionExpired, true);
        assert.match(progress.error, status === 403 ? /perfil/ : /sesión/);
        assert.equal(h.ready.length, 0);
        await h.workflow.start({}); await h.workflow.retry(); await h.workflow.cancel();
        assert.equal(h.calls.length, 2);
    }
    const html = harness({requests: [{data: "<!doctype html><html><body>Login</body></html>"}]});
    await html.workflow.start({}); assert.equal(html.workflow.getState().sessionExpired, true);
});

test("404 y archivo vencido se muestran sin mantener enlaces ni tareas de otro contexto", async () => {
    for(const status of [404, 410]) {
        const h = harness({requests: [response("ready"), () => Promise.reject(httpError(status))]});
        await h.workflow.start({}); await h.workflow.retry();
        assert.equal(h.workflow.getState().task, null);
        assert.equal(h.values.size, 0); assert.equal(h.timers.size, 0);
        assert.match(h.workflow.getState().error, status === 410 ? /venció/ : /no está disponible/);
    }
});

test("un corte de red pausa y permite consultar el estado sin crear otra exportación", async () => {
    const h = harness({requests: [response("queued"), () => Promise.reject(new Error("network")), response("ready", {rows: 24})]});
    await h.workflow.start({word: "Ágata"}); await h.workflow.advance();
    assert.match(h.workflow.getState().error, /Consulta el estado/);
    assert.equal(h.timers.size, 0);
    await h.workflow.advance(); assert.equal(h.calls.length, 2);
    await h.workflow.retry();
    assert.equal(h.calls[2].method, "get");
    assert.equal(h.workflow.getState().task.status, "ready");
    assert.equal(h.workflow.getState().error, "");
});

test("el límite temporal respeta Retry-After y continúa sin sondeos simultáneos", async () => {
    for(const [retryAfter, expected] of [["7", 7000], ["0", 1000], ["99999", 60000], ["Wed, 02 Dec 2026 15:00:03 GMT", 3000], ["invalid", 5000]]) {
        const h = harness({requests: [response("queued"), () => Promise.reject(httpError(429, {}, {"retry-after": retryAfter}))]});
        await h.workflow.start({}); await h.workflow.advance();
        assert.equal(h.workflow.getState().error, "");
        assert.equal(h.timers.size, 1);
        assert.equal([...h.timers.values()][0].delay, expected);
        h.workflow.dispose();
    }
});

test("los metadatos rechazan URLs externas, otro UUID, filas inválidas y estados desconocidos", async () => {
    assert.throws(() => createFileExportTask({baseUrl: "https://otra.test/customers/exports", origin}), /invalid_file_export_origin/);
    for(const overrides of [{download_url: "https://otra.test/file.xlsx"}, {download_url: "/platform/errors/export"}, {download_url: `${base}/${id}/download#x`}, {status_url: "https://otra.test"}, {status: "unknown"}, {rows: -1}, {bytes: Number.MAX_SAFE_INTEGER + 1}]) {
        const h = harness({requests: [response("ready", overrides)]}); await h.workflow.start({});
        assert.equal(h.workflow.getState().task, null); assert.ok(h.workflow.getState().error); assert.equal(h.timers.size, 0);
    }
    const h = harness({requests: [response("queued"), response("ready", {id: otherId, status_url: `${base}/${otherId}`, advance_url: `${base}/${otherId}/advance`, cancel_url: `${base}/${otherId}`, download_url: `${base}/${otherId}/download`})]});
    await h.workflow.start({}); await h.workflow.advance();
    assert.equal(h.workflow.getState().task.id, id); assert.ok(h.workflow.getState().error); assert.equal(h.timers.size, 0);
    assert.equal(isFileExportActive({status: "finalizing"}), true);
    for(const status of ["ready", "failed", "cancelled", "expired"]) assert.equal(isFileExportActive({status}), false);
});

test("un archivo listo se anuncia una sola vez y recuperar uno ya terminado no repite el resultado", async () => {
    const h = harness({requests: [response("ready"), response("ready"), response("ready")]});
    await h.workflow.start({});
    await h.workflow.retry();
    await h.workflow.retry();
    assert.equal(h.ready.length, 1);
    const restored = harness({storageValues: [...h.values.entries()], requests: [response("ready"), response("ready")]});
    await restored.workflow.restore(); await restored.workflow.retry();
    assert.equal(restored.ready.length, 0, "volver al listado conserva el enlace y no vuelve a abrir un éxito antiguo");
    assert.equal(isFileExportReady(restored.workflow.getState()), true);

    const pending = harness({storageValues: [...h.values.entries()], requests: [response("processing"), response("ready")]});
    await pending.workflow.restore(); await pending.workflow.advance();
    assert.equal(pending.ready.length, 1, "una tarea retomada que termina durante la vista sí comunica el nuevo resultado");

    for(const initial of [{data: {bool: true, duplicate: true, data: task("ready")}}, () => Promise.reject(httpError(409, {active_export: task("ready")}))]) {
        const duplicate = harness({requests: [initial, response("ready")]});
        await duplicate.workflow.start({}); await duplicate.workflow.retry();
        assert.equal(duplicate.ready.length, 0);
        assert.equal(isFileExportReady(duplicate.workflow.getState()), true);
    }
});

test("fallos y metadatos sin una descarga vigente nunca anuncian Excel generado", async () => {
    for(const status of ["queued", "processing", "finalizing", "failed", "cancelled", "expired"]) {
        const h = harness({requests: [response(status)]});
        await h.workflow.start({});
        assert.equal(h.ready.length, 0);
        assert.equal(isFileExportReady(h.workflow.getState()), false);
        h.workflow.dispose();
    }
    for(const overrides of [{download_url: null}, {download_url: "https://otra.test/file.xlsx"}, {expires_at: "invalid"}, {expires_at: "2026-12-02T15:00:00Z"}]) {
        const h = harness({requests: [response("ready", overrides)]}); await h.workflow.start({});
        assert.equal(h.ready.length, 0);
        assert.equal(isFileExportReady(h.workflow.getState()), false);
        assert.ok(h.workflow.getState().error);
    }
});

function computed(source, name, dependencies = {}) {
    const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
    const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const property = component.properties.find(node => node.key?.name === "computed").value.properties.find(node => node.key?.name === name);
    return new Function(...Object.keys(dependencies), `return function() ${script.slice(property.body.start, property.body.end)}`)(...Object.values(dependencies));
}

test("el estado visual sólo ofrece el enlace nativo autorizado y comunica cantidades, nunca porcentajes inventados", () => {
    const source = read("resources/js/System/Components/Generics/FileExportStatus.vue");
    const vm = {progress: {...emptyFileExportProgress(), task: task("ready", {rows: "2000001"})}, format: "Excel", singular: "cliente", plural: "clientes"};
    for(const name of ["visible", "active", "downloadUrl", "canRetry", "restartable", "title", "details"]) {
        Object.defineProperty(vm, name, {get: () => computed(source, name, {isFileExportActive, isFileExportReady, numbers: new Intl.NumberFormat("es-PE")}).call(vm)});
    }
    assert.equal(vm.title, "Excel listo");
    assert.match(vm.details, /2[,.]000[,.]001 clientes/);
    assert.equal(vm.downloadUrl, `${base}/${id}/download`);
    for(const unsafe of [{pending: "checking"}, {error: "sin confirmar"}, {sessionExpired: true}, {forbidden: true}]) {
        vm.progress = {...emptyFileExportProgress(), task: task("ready"), ...unsafe}; assert.equal(vm.downloadUrl, null);
    }
    vm.progress = {...emptyFileExportProgress(), task: task("finalizing", {rows: 1})};
    assert.equal(vm.active, true); assert.equal(vm.details, "1 cliente procesado");
    vm.progress = {...emptyFileExportProgress(), task: task("processing"), error: "sin red"};
    assert.equal(vm.canRetry, true); assert.equal(vm.restartable, false);
    assert.match(source, /<a v-else-if="downloadUrl" ref="downloadLink" class="fg-button" :href="downloadUrl">Descargar \{\{ format \}\}<\/a>/);
    assert.match(source, /aria-live="polite"/);
    assert.doesNotMatch(source, /Axios|Requests\.download|responseType|icon=/);
});

test("la vista de clientes y el progreso compilan con el sistema visual existente", () => {
    for(const filename of ["resources/js/System/Pages/Customers/customers/main.vue", "resources/js/System/Components/Generics/FileExportStatus.vue"]) {
        const {descriptor, errors} = parseVue(read(filename), {filename}); assert.deepEqual(errors, []);
        const script = compileScript(descriptor, {id: "customer-export"});
        const result = compileTemplate({source: descriptor.template.content, filename, id: "customer-export", compilerOptions: {bindingMetadata: script.bindings}});
        assert.deepEqual(result.errors, []);
    }
});
