import assert from "node:assert/strict";
import test from "node:test";
import {readFile} from "node:fs/promises";
import {
    errorExportFilters, errorExportSnapshot, ensureErrorExportResponse, isErrorExportActive, isErrorExportReady,
    errorExportMessage, errorExportFailure, errorExportRetryDelay, readErrorExportId, createErrorExportWorkflow
} from "../../resources/js/Platform/httpErrorExports.js";

const origin = "https://platform.blapos.test";
const baseUrl = "/api/http-errors/exports";
const tenantApi = "/api/tenants";
const tenantErrorApi = `${tenantApi}/__tenant__/http-errors`;
const id = "cee35c90-2a39-4686-a122-8ddc5094b8b9";
const otherId = "40d4d06e-23c0-4de1-a40d-35e2e4a54bf0";
const tenantA = {type: "tenant", id: "2945c2a1-a32c-459d-b586-dbdc5da8b759", label: "Cliente A", status: "active"};
const tenantB = {type: "tenant", id: "4c1d8dd1-cffe-4ab8-b393-3a1c77db81a7", label: "Cliente B", status: "suspended"};
const central = {type: "central", id: null, label: "Plataforma central", status: null};
const filters = {uuid: "", code: "503", date_from: "2026-11-01", date_to: "2026-12-01"};
const snapshot = (context = tenantA, values = filters) => errorExportSnapshot(context, values, context.type === "tenant" ? `${tenantApi}/${context.id}/http-errors` : "/api/http-errors");
const job = (values = {}) => ({
    id, status: "queued", rows: 0, bytes: 3, context: tenantA, filters,
    expires_at: "2099-12-01T17:00:00.000000Z", download_url: null, failure_code: null, error_id: null, ...values
});
const readyJob = (values = {}) => job({status: "ready", bytes: 103, download_url: `${baseUrl}/${id}/download`, ...values});
const response = data => ({data: {data}, headers: {"content-type": "application/json"}});
const validate = (value, expected = {}) => ensureErrorExportResponse(response(value), {baseUrl, origin, ...expected});
const deferred = () => { let resolve; const promise = new Promise(done => { resolve = done; }); return {promise, resolve}; };
const makeStorage = (saved = null) => ({value: saved, getItem() { return this.value; }, setItem(key, value) { this.value = value; }, removeItem() { this.value = null; }});
function fixture(client = {}) {
    let timerId = 0;
    const timers = new Map();
    const changes = [];
    const ready = [];
    const storage = makeStorage();
    let expired = 0;
    const workflow = createErrorExportWorkflow({
        client, baseUrl, tenantErrorApi, origin, storage,
        onChange: state => changes.push(state), onReady: job => ready.push({job, published: changes.at(-1)}),
        onSessionExpired: () => { expired++; },
        setTimer: (callback, delay) => { timers.set(++timerId, {callback, delay}); return timerId; }, clearTimer: value => timers.delete(value)
    });
    return {workflow, storage, timers, changes, ready, expired: () => expired,
        runTimer() { const [id, timer] = timers.entries().next().value; timers.delete(id); return timer.callback(); }};
}

test("exportar copia sólo filtros aplicados y origen, sin cursor ni tamaño de página", () => {
    const applied = {...filters, code: " 503 ", per_page: 50, cursor: "cursor-visible", unexpected: "ignored"};
    const captured = snapshot(tenantA, applied);
    applied.code = "404";
    assert.deepEqual(captured.filters, filters);
    assert.equal(captured.context.id, tenantA.id);
    assert.equal(captured.endpoint, `/api/tenants/${tenantA.id}/http-errors`);
    assert.ok(Object.isFrozen(captured));
    assert.ok(Object.isFrozen(captured.filters));
    assert.ok(Object.isFrozen(captured.context));
    assert.deepEqual(errorExportFilters({code: null, per_page: 50}), {uuid: "", code: "", date_from: "", date_to: ""});
});

test("el contrato verifica tarea, fuente, filtros, progreso y descarga privada del mismo origen", () => {
    assert.equal(validate(job(), {snapshot: snapshot()}).rows, "0");
    assert.equal(validate(job({status: "ready", rows: 1000000, download_url: `${baseUrl}/${id}/download`})).rows, "1000000");
    assert.equal(validate(job({status: "ready", download_url: `${origin}${baseUrl}/${id}/download`})).download_url, `${baseUrl}/${id}/download`);
    for(const invalid of [
        job({id: "invalid"}), job({id: [id]}), job({rows: -1}), job({rows: 9007199254740992}), job({status: "invented"}),
        job({expires_at: "invalid"}), job({context: {...central, id: tenantA.id}}), job({download_url: "/early.csv"}),
        job({status: "ready", download_url: `https://other.test${baseUrl}/${id}/download`}),
        job({status: "ready", download_url: `javascript:alert(1)`}), job({status: "ready", download_url: `${baseUrl}/${otherId}/download`}),
        job({status: "ready", download_url: `${baseUrl}/${id}/download?tenant=other`})
    ]) assert.throws(() => validate(invalid), {code: "PLATFORM_EXPORT_RESPONSE_INVALID"});
    assert.throws(() => validate(job({context: tenantB}), {snapshot: snapshot()}), {code: "PLATFORM_EXPORT_RESPONSE_INVALID"});
    assert.throws(() => validate(job({filters: {...filters, code: "404"}}), {snapshot: snapshot()}), {code: "PLATFORM_EXPORT_RESPONSE_INVALID"});
    assert.throws(() => validate(job(), {expectedId: otherId}), {code: "PLATFORM_EXPORT_RESPONSE_INVALID"});
});

test("exportar congela el orden ascendente y valida el orden devuelto por el servidor", () => {
    const applied = {...filters, sort_direction: "asc", cursor: "page-two"};
    const captured = snapshot(tenantA, applied);
    applied.sort_direction = "desc";
    const ascending = {...filters, sort_direction: "asc"};
    assert.deepEqual(captured.filters, ascending);
    assert.equal(validate(job({filters: ascending}), {snapshot: captured}).filters.sort_direction, "asc");
    assert.throws(() => validate(job(), {snapshot: captured}), {code: "PLATFORM_EXPORT_RESPONSE_INVALID"});
});

test("start envía una copia mínima y conserva el origen inicial al cambiar el listado de A a B", async () => {
    const waiting = deferred();
    const calls = [];
    const f = fixture({post: async (...args) => { calls.push(args); return waiting.promise; }});
    const applied = {...filters, cursor: "deep-page", per_page: 50};
    const promise = f.workflow.start(snapshot(tenantA, applied));
    applied.code = "404";
    const currentView = snapshot(tenantB, applied);
    waiting.resolve(response(job()));
    await promise;
    assert.equal(currentView.context.id, tenantB.id);
    assert.equal(f.workflow.state().snapshot.context.id, tenantA.id);
    assert.equal(calls[0][0], `/api/tenants/${tenantA.id}/http-errors/exports`);
    assert.deepEqual(calls[0][1], filters);
    assert.equal(f.storage.value, id);
    assert.equal(f.workflow.state().job.status, "queued");
    assert.equal(f.timers.size, 1);
    f.workflow.dispose();
});

test("progreso acotado llega a archivo listo sin leer el CSV ni descargarlo automáticamente", async () => {
    const calls = [];
    let advances = 0;
    const f = fixture({post: async (url, body) => {
        calls.push([url, body]);
        if(url.endsWith("/advance")) return response(job(++advances === 1
            ? {status: "processing", rows: 1000, bytes: 160000}
            : {status: "ready", rows: 1000000, bytes: 160000000, download_url: `${baseUrl}/${id}/download`}));
        return response(job());
    }});
    await f.workflow.start(snapshot());
    assert.equal(f.ready.length, 0);
    await f.workflow.advance();
    assert.equal(f.workflow.state().job.rows, "1000");
    assert.equal(f.ready.length, 0);
    await f.workflow.advance();
    assert.equal(f.workflow.state().job.rows, "1000000");
    assert.equal(f.workflow.state().job.download_url, `${baseUrl}/${id}/download`);
    assert.equal(isErrorExportActive(f.workflow.state().job), false);
    assert.equal(f.ready.length, 1);
    assert.equal(f.ready[0].job.id, id);
    assert.equal(isErrorExportReady(f.ready[0].published), true);
    assert.deepEqual(calls.slice(1), [[`${baseUrl}/${id}/advance`, {}], [`${baseUrl}/${id}/advance`, {}]]);
    assert.ok(calls.every(([url]) => !url.endsWith("/download")));
    f.workflow.dispose();
});

test("el enlace de descarga exige un CSV de tamaño positivo y todavía vigente, incluida una exportación sin filas", () => {
    const now = Date.UTC(2026, 11, 7, 20);
    const current = readyJob({rows: 0, expires_at: new Date(now + 1000).toISOString()});
    assert.equal(isErrorExportReady({job: current}, now), true);
    assert.equal(isErrorExportReady({job: current}, now + 1000), false);
    for(const overrides of [
        {pending: "refreshing"}, {error: "sin confirmar"}, {sessionExpired: true}, {job: null},
        {job: {...current, status: "processing"}}, {job: {...current, bytes: "0"}},
        {job: {...current, download_url: null}}, {job: {...current, expires_at: "invalid"}}
    ]) {
        assert.equal(isErrorExportReady({job: current, ...overrides}, now), false);
    }
});

test("avisar un CSV listo una sola vez distingue reconsulta, recuperación y conflicto", async () => {
    const centralReady = readyJob({context: central});
    const fresh = fixture({post: async () => response(centralReady), get: async () => response(centralReady)});
    await fresh.workflow.start(snapshot(central));
    await fresh.workflow.refresh();
    await fresh.workflow.refresh();
    assert.equal(fresh.ready.length, 1);
    assert.deepEqual(fresh.ready[0].job.context, central);
    fresh.workflow.dispose();

    const restored = fixture({get: async () => response(readyJob())});
    restored.storage.value = id;
    await restored.workflow.restore();
    await restored.workflow.refresh();
    assert.equal(restored.ready.length, 0);
    assert.equal(isErrorExportReady(restored.workflow.state()), true);
    restored.workflow.dispose();

    const pending = fixture({get: async () => response(job({status: "processing"})), post: async () => response(readyJob())});
    pending.storage.value = id;
    await pending.workflow.restore();
    assert.equal(pending.ready.length, 0);
    await pending.workflow.advance();
    assert.equal(pending.ready.length, 1);
    pending.workflow.dispose();

    const conflict = fixture({post: async () => { throw {response: {status: 409, ...response(readyJob())}}; }, get: async () => response(readyJob())});
    await conflict.workflow.start(snapshot(tenantB));
    await conflict.workflow.refresh();
    assert.equal(conflict.ready.length, 0);
    assert.equal(isErrorExportReady(conflict.workflow.state()), true);
    conflict.workflow.dispose();
});

test("metadatos inválidos, un archivo vencido y los estados terminales sin archivo nunca anuncian éxito", async () => {
    for(const payload of [
        readyJob({download_url: null}), readyJob({download_url: `https://other.test${baseUrl}/${id}/download`}),
        readyJob({context: tenantB}), readyJob({expires_at: "2020-01-01T00:00:00Z"}), readyJob({bytes: 0}),
        ...["failed", "cancelled", "expired"].map(status => job({status}))
    ]) {
        const f = fixture({post: async () => response(payload)});
        await f.workflow.start(snapshot());
        assert.equal(f.ready.length, 0);
        assert.equal(isErrorExportReady(f.workflow.state()), false);
        f.workflow.dispose();
    }
});

test("restaurar un CSV ya listo tras un fallo de red o un 429 conserva el enlace sin repetir el aviso", async () => {
    const failures = [new Error("offline"), {response: {status: 429, headers: {"retry-after": "1"}}}];
    for(const failure of failures) {
        let reads = 0;
        const f = fixture({get: async () => {
            if(++reads === 1) throw failure;
            return response(readyJob());
        }});
        f.storage.value = id;
        await f.workflow.restore();
        if(f.workflow.state().pending === "waiting") await f.runTimer();
        else await f.workflow.retry();
        assert.equal(reads, 2);
        assert.equal(isErrorExportReady(f.workflow.state()), true);
        assert.equal(f.ready.length, 0);
        f.workflow.dispose();
    }
});

test("un avance ocupado rápido espera al menos un segundo antes de volver a pedir trabajo", async () => {
    const calls = [];
    const f = fixture({post: async url => { calls.push(url); return response(job({status: "processing", rows: 1500})); }});
    await f.workflow.start(snapshot());
    assert.equal(calls.length, 1);
    assert.equal([...f.timers.values()][0].delay, 1000);
    await f.runTimer();
    assert.equal(calls.length, 2);
    assert.equal([...f.timers.values()][0].delay, 1000);
    assert.equal(f.workflow.state().error, "");
    f.workflow.dispose();
});

test("Retry-After admite segundos y fecha HTTP, con espera de uno a sesenta segundos", () => {
    const now = Date.UTC(2026, 11, 1, 17);
    const retry = value => ({response: {headers: {"retry-after": value}}});
    assert.equal(errorExportRetryDelay(retry("2"), now), 2000);
    assert.equal(errorExportRetryDelay(retry("0"), now), 1000);
    assert.equal(errorExportRetryDelay(retry("120"), now), 60000);
    assert.equal(errorExportRetryDelay(retry("Tue, 01 Dec 2026 17:00:30 GMT"), now), 30000);
    assert.equal(errorExportRetryDelay(retry("Tue, 01 Dec 2026 16:59:59 GMT"), now), 1000);
    assert.equal(errorExportRetryDelay(retry("invalid"), now), 5000);
    assert.equal(errorExportRetryDelay({response: {headers: {get: () => "3"}}}, now), 3000);
});

test("429 de avance reconsulta automáticamente la misma tarea sin recrear CSV ni perder progreso", async () => {
    let starts = 0;
    let advances = 0;
    let reads = 0;
    const f = fixture({
        post: async url => {
            if(url.endsWith("/advance")) { advances++; throw {response: {status: 429, headers: {"retry-after": "2"}}}; }
            starts++; return response(job({status: "processing", rows: 1500}));
        },
        get: async url => { reads++; assert.equal(url, `${baseUrl}/${id}`); return response(job({status: "processing", rows: 2000})); }
    });
    await f.workflow.start(snapshot());
    await f.runTimer();
    assert.equal(f.workflow.state().job.rows, "1500");
    assert.equal(f.workflow.state().pending, "waiting");
    assert.equal(f.workflow.state().error, "");
    assert.equal([...f.timers.values()][0].delay, 2000);
    await f.runTimer();
    assert.equal(starts, 1);
    assert.equal(advances, 1);
    assert.equal(reads, 1);
    assert.equal(f.workflow.state().job.rows, "2000");
    assert.equal([...f.timers.values()][0].delay, 1000);
    f.workflow.dispose();
});

test("429 al recuperar una pestaña vuelve a consultar UUID y desmontar limpia la espera", async () => {
    let reads = 0;
    const f = fixture({get: async () => { if(++reads === 1) throw {response: {status: 429, headers: {"retry-after": "1"}}}; return response(job()); }});
    f.storage.value = id;
    await f.workflow.restore();
    assert.equal(f.workflow.state().pending, "waiting");
    assert.equal(f.workflow.state().error, "");
    await f.runTimer();
    assert.equal(f.workflow.state().job.id, id);
    assert.equal(reads, 2);
    f.workflow.dispose();
    assert.equal(f.timers.size, 0);
});

test("desmontar o revocar sesión durante Retry-After invalida el temporizador sin nuevas consultas", async () => {
    for(const action of ["dispose", "expireSession"]) {
        let reads = 0;
        const f = fixture({get: async () => { reads++; throw {response: {status: 429, headers: {"retry-after": "60"}}}; }});
        f.storage.value = id;
        await f.workflow.restore();
        const callback = [...f.timers.values()][0].callback;
        f.workflow[action]();
        assert.equal(f.timers.size, 0);
        await callback();
        assert.equal(reads, 1);
        if(action === "expireSession") {
            assert.equal(f.workflow.state().sessionExpired, true);
            assert.equal(f.storage.value, null);
            f.workflow.dispose();
        }
    }
});

test("429 al cancelar conserva la intención y repite cancelación, sin volver a avanzar", async () => {
    let cancellations = 0;
    const calls = [];
    const f = fixture({post: async url => {
        calls.push(url);
        if(!url.endsWith("/cancel")) return response(job({status: "processing"}));
        if(++cancellations === 1) throw {response: {status: 429, headers: {"retry-after": "0"}}};
        return response(job({status: "cancelled"}));
    }});
    await f.workflow.start(snapshot());
    await f.workflow.cancel();
    assert.equal(f.workflow.state().pending, "cancelling");
    assert.equal([...f.timers.values()][0].delay, 1000);
    assert.equal(f.workflow.state().error, "");
    await f.runTimer();
    assert.equal(f.workflow.state().job.status, "cancelled");
    assert.equal(cancellations, 2);
    assert.equal(calls.some(url => url.endsWith("/advance")), false);
    assert.equal(f.timers.size, 0);
    f.workflow.dispose();
});

test("429 consultando un estado terminal no lo sustituye por un fallo de preparación", async () => {
    let reads = 0;
    const terminal = job({status: "failed", failure_code: "source_unavailable", error_id: otherId});
    const f = fixture({post: async () => response(terminal), get: async () => {
        if(++reads === 1) throw {response: {status: 429, headers: {"retry-after": "1"}}};
        return response(terminal);
    }});
    await f.workflow.start(snapshot());
    await f.workflow.refresh();
    assert.equal(f.workflow.state().job.status, "failed");
    assert.equal(f.workflow.state().job.error_id, otherId);
    assert.equal(f.workflow.state().error, "");
    await f.runTimer();
    assert.equal(f.workflow.state().job.status, "failed");
    assert.equal(f.timers.size, 0);
    f.workflow.dispose();
});

test("recuperar sesión de pestaña guarda sólo UUID y valida ownership/contexto en servidor", async () => {
    const calls = [];
    const f = fixture({get: async url => { calls.push(url); return response(job({context: tenantB})); }});
    f.storage.value = id;
    await f.workflow.restore();
    assert.deepEqual(calls, [`${baseUrl}/${id}`]);
    assert.equal(f.workflow.state().snapshot.context.id, tenantB.id);
    assert.equal(f.workflow.state().snapshot.endpoint, `${tenantApi}/${tenantB.id}/http-errors`);
    assert.equal(f.storage.value, id);
    f.workflow.dispose();
});

test("un UUID de otra cuenta o retirado devuelve404, borra storage y permite una exportación nueva", async () => {
    const f = fixture({get: async () => { throw {response: {status: 404}}; }});
    f.storage.value = id;
    await f.workflow.restore();
    assert.equal(f.storage.value, null);
    assert.equal(f.workflow.state().job, null);
    assert.equal(f.workflow.state().recoverable, false);
    assert.match(f.workflow.state().error, /nueva exportación/);
    f.workflow.dispose();
});

test("una recuperación interrumpida por red se reintenta consultando UUID, sin crear otro job", async () => {
    let calls = 0;
    const f = fixture({get: async () => { if(++calls === 1) throw new Error("offline"); return response(job()); }});
    f.storage.value = id;
    await f.workflow.restore();
    assert.equal(f.workflow.state().recoverable, true);
    assert.equal(f.workflow.state().snapshot, null);
    await f.workflow.retry();
    assert.equal(calls, 2);
    assert.equal(f.workflow.state().job.id, id);
    f.workflow.dispose();
});

test("409 recupera la tarea activa real sin confundirla con los filtros o tenant nuevos", async () => {
    const f = fixture({post: async () => { throw {response: {status: 409, ...response(job())}}; }});
    await f.workflow.start(snapshot(tenantB, {...filters, code: "404"}));
    assert.equal(f.workflow.state().job.context.id, tenantA.id);
    assert.equal(f.workflow.state().snapshot.filters.code, "503");
    assert.equal(f.workflow.state().snapshot.endpoint, `${tenantApi}/${tenantA.id}/http-errors`);
    assert.equal(f.workflow.state().conflict, true);
    f.workflow.dispose();
});

test("cancelar invalida el avance pendiente y nunca publica su respuesta tardía", async () => {
    const waiting = deferred();
    let advanceSignal;
    const f = fixture({post: async (url, body, config) => {
        if(url.endsWith("/advance")) { advanceSignal = config.signal; return waiting.promise; }
        return response(job(url.endsWith("/cancel") ? {status: "cancelled"} : {}));
    }});
    await f.workflow.start(snapshot());
    const advance = f.workflow.advance();
    await f.workflow.cancel();
    assert.equal(advanceSignal.aborted, true);
    waiting.resolve(response(readyJob()));
    await advance;
    assert.equal(f.workflow.state().job.status, "cancelled");
    assert.equal(f.workflow.state().job.download_url, null);
    assert.equal(f.ready.length, 0);
    assert.equal(f.timers.size, 0);
    f.workflow.dispose();
});

test("cancelación concurrente conserva el enlace de un archivo ya listo sin abrir el aviso", async () => {
    const f = fixture({post: async url => response(url.endsWith("/cancel") ? readyJob() : job())});
    await f.workflow.start(snapshot());
    await f.workflow.cancel();
    assert.equal(isErrorExportReady(f.workflow.state()), true);
    assert.equal(f.ready.length, 0);
    f.workflow.dispose();
});

test("fallo de red conserva los registros procesados y continuar hace GET antes del avance", async () => {
    const calls = [];
    const f = fixture({
        post: async url => { calls.push(url); if(url.endsWith("/advance")) throw new Error("offline"); return response(job({status: "processing", rows: 1500})); },
        get: async url => { calls.push(url); return response(job({status: "processing", rows: 2000})); }
    });
    await f.workflow.start(snapshot());
    await f.workflow.advance();
    assert.equal(f.workflow.state().job.rows, "1500");
    assert.match(f.workflow.state().error, /confirmar/);
    assert.equal(f.timers.size, 0);
    await f.workflow.retry();
    assert.equal(calls.at(-1), `${baseUrl}/${id}`);
    assert.equal(f.workflow.state().job.rows, "2000");
    f.workflow.dispose();
});

test("una confirmación fallida de un archivo listo reconsulta el estado sin reprocesar millones de errores", async () => {
    let starts = 0;
    let reads = 0;
    const ready = job({status: "ready", rows: 1000000, download_url: `${baseUrl}/${id}/download`});
    const f = fixture({
        post: async () => { starts++; return response(ready); },
        get: async () => { if(++reads === 1) throw new Error("offline"); return response(ready); }
    });
    await f.workflow.start(snapshot());
    await f.workflow.refresh();
    assert.ok(f.workflow.state().error);
    await f.workflow.retry();
    assert.equal(starts, 1);
    assert.equal(reads, 2);
    assert.equal(f.workflow.state().job.status, "ready");
    f.workflow.dispose();
});

test("sesiónHTML200,401o419 limpia recuperación y descarga, sin presentar éxito vacío", async () => {
    for(const failure of [
        {html: true}, {status: 401}, {status: 419}
    ]) {
        const f = fixture({post: async url => {
            if(!url.endsWith("/advance")) return response(job());
            if(failure.html) return {data: "<!doctype html><html>Login</html>", headers: {"content-type": "text/html"}, request: {responseURL: `${origin}/login`}};
            throw {response: {status: failure.status}};
        }});
        await f.workflow.start(snapshot());
        await f.workflow.advance();
        assert.equal(f.workflow.state().sessionExpired, true);
        assert.equal(f.workflow.state().job, null);
        assert.equal(f.storage.value, null);
        assert.equal(f.expired(), 1);
        f.workflow.dispose();
    }
});

test("failed/cancelled/expired pueden rehacerse con su snapshot sin incorporar cambios posteriores", async () => {
    for(const status of ["failed", "cancelled", "expired"]) {
        const calls = [];
        const f = fixture({post: async (url, body) => { calls.push([url, body]); return response(job({status, context: central})); }});
        await f.workflow.start(snapshot(central));
        assert.equal(f.workflow.state().job.status, status);
        await f.workflow.retry();
        assert.equal(calls[1][0], "/api/http-errors/exports");
        assert.deepEqual(calls[1][1], filters);
        f.workflow.dispose();
    }
});

test("desmontar cancela transporte y timers, descarta respuestas y no cancela tarea de servidor", async () => {
    const waiting = deferred();
    let signal;
    const f = fixture({post: async (url, body, config) => { signal = config.signal; return waiting.promise; }});
    const starting = f.workflow.start(snapshot());
    const changes = f.changes.length;
    f.workflow.dispose();
    waiting.resolve(response(readyJob()));
    await starting;
    assert.equal(signal.aborted, true);
    assert.equal(f.changes.length, changes);
    assert.equal(f.storage.value, null);
    assert.equal(f.timers.size, 0);
    assert.equal(f.ready.length, 0);
});

test("una transición a listo recibida tras terminar la sesión no publica enlace ni éxito", async () => {
    const waiting = deferred();
    const f = fixture({post: async url => url.endsWith("/advance") ? waiting.promise : response(job())});
    await f.workflow.start(snapshot());
    const advance = f.workflow.advance();
    f.workflow.expireSession();
    waiting.resolve(response(readyJob()));
    await advance;
    assert.equal(f.ready.length, 0);
    assert.equal(f.workflow.state().sessionExpired, true);
    assert.equal(isErrorExportReady(f.workflow.state()), false);
    f.workflow.dispose();
});

test("almacenamiento bloqueado o corrupto no impide trabajar y jamás restaura datos arbitrarios", async () => {
    const storage = makeStorage('{"tenant":"private"}');
    assert.equal(readErrorExportId(storage), null);
    assert.equal(storage.value, null);
    assert.equal(readErrorExportId({getItem() { throw new Error("denied"); }}), null);
    const workflow = createErrorExportWorkflow({client: {post: async () => response(job())}, baseUrl, tenantErrorApi, origin,
        storage: {setItem() { throw new Error("denied"); }}, setTimer: () => 1, clearTimer() {}});
    await workflow.start(snapshot());
    assert.equal(workflow.state().job.id, id);
    workflow.dispose();
});

test("mensajes de exportación no filtran SQL ni confunden archivo listo con descargado", async () => {
    assert.doesNotMatch(errorExportMessage({response: {status: 503, data: {message: "SQLSTATE private_db"}}}), /SQLSTATE|private_db/);
    assert.match(errorExportFailure(job({status: "expired"})), /Venció/);
    assert.match(errorExportFailure(job({failure_code: "size_limit"})), /periodo/);
    const source = await readFile(new URL("../../resources/js/Platform/components/HttpErrorExport.vue", import.meta.url), "utf8");
    assert.match(source, /:href="downloadUrl"/);
    assert.doesNotMatch(source, /<a\b[^>]*\sdownload(?:\s|=|>)/);
    assert.match(source, /Archivo listo/);
    assert.doesNotMatch(source, /Descargado|new Blob|responseType.*blob|createObjectURL|FileSaver|fetch\(/);
    const page = await readFile(new URL("../../resources/js/Platform/pages/HttpErrorIndex.vue", import.meta.url), "utf8");
    assert.match(page, /:filters="appliedFilters"/);
    assert.doesNotMatch(source, /aria-modal|platform-modal|<progress/);
});
