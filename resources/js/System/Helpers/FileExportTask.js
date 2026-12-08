import axios from "axios";

const uuid = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
const activeStatuses = new Set(["queued", "processing", "finalizing"]);
const statuses = new Set([...activeStatuses, "ready", "failed", "cancelled", "expired"]);
const count = value => (Number.isSafeInteger(value) && value >= 0) || (typeof value === "string" && /^\d{1,20}$/.test(value));

export const isFileExportActive = task => activeStatuses.has(task?.status);
export const emptyFileExportProgress = () => ({task: null, filters: null, pending: "", error: "", conflict: false, sessionExpired: false, forbidden: false});
export const isFileExportReady = progress => Boolean(!progress?.pending && !progress?.error && !progress?.sessionExpired && !progress?.forbidden
    && progress?.task?.status === "ready" && typeof progress.task.download_url === "string" && progress.task.download_url);

/** A background file remains on the server; the browser only receives its metadata. */
export function createFileExportTask({baseUrl, origin, userId, client = axios, storage = null, onChange = () => {}, onReady = () => {}, pollDelay = 250, schedule = setTimeout, unschedule = clearTimeout, now = Date.now} = {}) {
    const base = new URL(baseUrl, origin);
    const tenantOrigin = new URL(origin).origin;
    if(base.origin !== tenantOrigin || base.search || base.hash || base.username || base.password) throw new TypeError("invalid_file_export_origin");
    base.pathname = base.pathname.replace(/\/$/, "");
    const key = `blapos.fileExport:${tenantOrigin}:${String(userId || "")}:${base.pathname}`;
    let state = emptyFileExportProgress(), controller = null, timer = null, epoch = 0, disposed = false;
    const readyTasks = new Set();
    const publish = () => {if(!disposed) onChange({...state, task: state.task ? {...state.task} : null, filters: state.filters ? {...state.filters} : null});};
    const clearTimer = () => {if(timer !== null) unschedule(timer); timer = null;};
    const forget = () => {try {storage?.removeItem(key);} catch { /* Storage is optional. */ }};
    const persist = () => {
        if(!state.task || ["failed", "cancelled", "expired"].includes(state.task.status)) return forget();
        try {storage?.setItem(key, JSON.stringify({id: state.task.id}));} catch { /* A full or unavailable store does not block export. */ }
    };
    const snapshot = filters => {
        const copy = {...filters};
        for(const field of ["cursor", "page", "per_page", "pagination"]) delete copy[field];
        return copy;
    };
    const route = (id = "", action = "") => `${base.origin}${base.pathname}${id ? "/" + id : ""}${action ? "/" + action : ""}`;
    function checkedUrl(value, id, action = "") {
        const expected = new URL(route(id, action));
        if(value == null) return expected.pathname;
        const actual = new URL(value, tenantOrigin);
        if(actual.origin !== tenantOrigin || actual.pathname !== expected.pathname || actual.username || actual.password || actual.hash) throw new Error("invalid_file_export_response");
        return `${actual.pathname}${actual.search}`;
    }
    function taskFrom(value, expectedId = null) {
        if(!value || !uuid.test(value.id) || (expectedId && value.id !== expectedId) || !statuses.has(value.status) || !count(value.rows) || !count(value.bytes)) throw new Error("invalid_file_export_response");
        const task = {
            id: value.id, status: value.status, rows: String(value.rows), bytes: String(value.bytes),
            expires_at: typeof value.expires_at === "string" ? value.expires_at : "", message: typeof value.message === "string" ? value.message : "",
            status_url: checkedUrl(value.status_url, value.id), advance_url: checkedUrl(value.advance_url, value.id, "advance"), cancel_url: checkedUrl(value.cancel_url, value.id),
            download_url: null, filters: value.filters && typeof value.filters === "object" && !Array.isArray(value.filters) ? snapshot(value.filters) : state.filters
        };
        if(task.status === "ready") {
            if(typeof value.download_url !== "string") throw new Error("invalid_file_export_response");
            task.download_url = checkedUrl(value.download_url, value.id, "download");
            const expires = Date.parse(task.expires_at);
            if(!Number.isFinite(expires)) throw new Error("invalid_file_export_response");
            if(expires <= now()) throw Object.assign(new Error("file_export_expired"), {code: "FILE_EXPORT_EXPIRED"});
        }
        return task;
    }
    function apply(value, expectedId = null) {
        state.task = taskFrom(value, expectedId);
        state.filters = state.task.filters || state.filters;
        state.error = "";
        persist();
    }
    function queue(delay = pollDelay) {
        clearTimer();
        if(disposed || !isFileExportActive(state.task) || state.sessionExpired || state.forbidden || state.error) return;
        timer = schedule(() => {timer = null; void advance();}, delay);
    }
    function notifyReady(suppressed) {
        if(disposed || !isFileExportReady(state) || readyTasks.has(state.task.id)) return;
        readyTasks.add(state.task.id);
        // An already completed file restored or recovered from a duplicate is not a new result.
        if(suppressed) return;
        try {Promise.resolve(onReady({...state.task})).catch(() => {});} catch { /* The native download remains available if feedback fails. */ }
    }
    function failure(error) {
        const status = error?.response?.status;
        if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") {
            state.sessionExpired = true;
            state.task = null;
            state.error = "Tu sesión terminó. Vuelve a ingresar para consultar la exportación.";
            forget();
        } else if(status === 403) {
            state.forbidden = true;
            state.task = null;
            state.error = "Tu perfil ya no permite consultar o preparar esta exportación.";
            forget();
        } else if([404, 410].includes(status) || error?.code === "FILE_EXPORT_EXPIRED") {
            state.task = null;
            state.error = status === 410 || error?.code === "FILE_EXPORT_EXPIRED" ? "El archivo venció. Vuelve a generarlo." : "La exportación ya no está disponible. Vuelve a generarla.";
            forget();
        } else {
            state.error = "No pudimos confirmar la preparación. Consulta el estado para continuar.";
        }
    }
    async function request(kind, method, url, data, expectedId = null) {
        if(disposed) return null;
        clearTimer();
        controller?.abort();
        const ticket = ++epoch, active = new AbortController();
        controller = active;
        state.pending = kind;
        state.error = "";
        publish();
        let retryAfter = null;
        let suppressReady = kind === "restoring";
        try {
            const response = await client.request({method, url, ...(data ? {data} : {}), signal: active.signal, timeout: kind === "advancing" ? 130000 : 20000, headers: {Accept: "application/json"}});
            if(disposed || ticket !== epoch || active.signal.aborted) return null;
            const payload = response?.data;
            if(typeof payload === "string" && /<!doctype|<html/i.test(payload)) {
                const expired = new Error("session_expired"); expired.code = "SESSION_EXPIRED"; throw expired;
            }
            if(payload?.bool !== true || !payload.data) throw new Error("invalid_file_export_response");
            apply(payload.data, expectedId);
            if(kind === "restoring" || payload.duplicate === true) {state.conflict = true; suppressReady = true;}
        } catch(error) {
            if(disposed || ticket !== epoch || active.signal.aborted) return null;
            if(error?.response?.status === 409 && error.response.data?.active_export) {
                try {apply(error.response.data.active_export, kind === "starting" ? null : expectedId); state.conflict = true; suppressReady = true;}
                catch {failure(error);}
            } else if(error?.response?.status === 429 && state.task) {
                const raw = error.response.headers?.get?.("retry-after") || error.response.headers?.["retry-after"];
                const wait = /^\d+$/.test(String(raw || "")) ? Number(raw) * 1000 : Date.parse(raw || "") - now();
                retryAfter = Math.min(60000, Math.max(1000, Number.isFinite(wait) ? wait : 5000));
            } else failure(error);
        } finally {
            if(!disposed && ticket === epoch) {
                controller = null;
                state.pending = "";
                publish();
                queue(retryAfter ?? pollDelay);
                notifyReady(suppressReady);
            }
        }
        return state.task;
    }
    async function start(filters) {
        if(disposed || state.pending || isFileExportActive(state.task) || state.sessionExpired || state.forbidden) return null;
        state = {...emptyFileExportProgress(), filters: snapshot(filters)};
        forget();
        return request("starting", "post", route(), {...state.filters});
    }
    async function restore() {
        if(disposed || state.pending || state.task) return null;
        let saved;
        try {saved = JSON.parse(storage?.getItem(key) || "null");} catch {forget(); return null;}
        if(!saved) return null;
        if(!uuid.test(saved.id)) {forget(); return null;}
        return request("restoring", "get", route(saved.id), null, saved.id);
    }
    async function advance() {
        if(disposed || state.pending || !isFileExportActive(state.task) || state.error || state.sessionExpired || state.forbidden) return null;
        const id = state.task.id;
        return request("advancing", "post", route(id, "advance"), null, id);
    }
    async function retry() {
        if(disposed || state.pending || state.sessionExpired || state.forbidden) return null;
        if(state.task) return request("checking", "get", route(state.task.id), null, state.task.id);
        return state.filters ? start(state.filters) : null;
    }
    async function cancel() {
        if(disposed || !isFileExportActive(state.task) || state.pending === "cancelling" || state.sessionExpired || state.forbidden) return null;
        const id = state.task.id;
        return request("cancelling", "delete", route(id), null, id);
    }
    function clear() {
        if(state.pending || isFileExportActive(state.task)) return false;
        clearTimer(); forget(); state = emptyFileExportProgress(); publish(); return true;
    }
    function dispose() {
        disposed = true; ++epoch; clearTimer(); controller?.abort(); controller = null;
    }
    return {start, restore, advance, retry, cancel, clear, dispose, getState: () => ({...state, task: state.task ? {...state.task} : null, filters: state.filters ? {...state.filters} : null})};
}
