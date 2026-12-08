import {ensurePlatformJsonResponse, isExpiredPlatformSession, errorReferenceFrom, normalizeErrorFilters} from "./httpErrors.js";

const uuidPattern = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
const activeStatuses = new Set(["queued", "processing"]);
const statuses = new Set([...activeStatuses, "ready", "failed", "cancelled", "expired"]);
const storageKey = "platform.httpErrorExport";
const advanceInterval = 1000;

export const isErrorExportActive = job => activeStatuses.has(job?.status);

export function isErrorExportReady(progress, now = Date.now()) {
    const job = progress?.job;
    return Boolean(!progress?.pending && !progress?.error && !progress?.sessionExpired && job?.status === "ready"
        && typeof job.download_url === "string" && job.download_url && Number(job.bytes) > 0 && Date.parse(job.expires_at) > now);
}

export function errorExportRetryDelay(error, now = Date.now()) {
    const headers = error?.response?.headers;
    const raw = String(headers?.get?.("retry-after") || headers?.["retry-after"] || "").trim();
    const seconds = /^\d+$/.test(raw) ? Number(raw) : null;
    const requested = seconds !== null ? seconds * 1000 : raw ? Date.parse(raw) - now : NaN;
    return Math.min(60000, Math.max(advanceInterval, Number.isFinite(requested) ? requested : 5000));
}

export function errorExportFilters(filters) {
    const {uuid, code, date_from, date_to, sort_direction} = normalizeErrorFilters(filters);
    return {uuid, code, date_from, date_to, ...(sort_direction ? {sort_direction} : {})};
}

export function errorExportSnapshot(context, filters, endpoint) {
    return Object.freeze({
        context: Object.freeze({...context}),
        filters: Object.freeze(errorExportFilters(filters)),
        endpoint: String(endpoint).replace(/\/$/, "")
    });
}

function invalidExportResponse() {
    const error = new Error("No pudimos verificar el estado del archivo. Vuelve a consultar su preparación.");
    error.code = "PLATFORM_EXPORT_RESPONSE_INVALID";
    return error;
}

function sameContext(first, second) {
    return first.type === second.type && first.id === second.id;
}

export function ensureErrorExportResponse(response, {baseUrl, origin, expectedId = null, snapshot = null} = {}) {
    const job = ensurePlatformJsonResponse(response).data;
    const context = job?.context;
    const validCount = value => (Number.isSafeInteger(value) && value >= 0) || (typeof value === "string" && /^\d{1,20}$/.test(value));
    if(!job || !uuidPattern.test(job.id) || (expectedId && job.id !== expectedId) || !statuses.has(job.status)
        || !validCount(job.rows) || !validCount(job.bytes) || !context || typeof context.label !== "string"
        || !["central", "tenant"].includes(context.type) || (context.type === "tenant" ? !uuidPattern.test(context.id) : context.id !== null)
        || !job.filters || typeof job.filters !== "object" || Array.isArray(job.filters)
        || typeof job.expires_at !== "string" || !/Z$/.test(job.expires_at) || Number.isNaN(Date.parse(job.expires_at))) throw invalidExportResponse();
    const filters = errorExportFilters(job.filters);
    if(snapshot && (!sameContext(context, snapshot.context) || JSON.stringify(filters) !== JSON.stringify(snapshot.filters))) throw invalidExportResponse();
    let downloadUrl = null;
    if(job.status === "ready") {
        if(Number(job.bytes) === 0 || Date.parse(job.expires_at) <= Date.now()) throw invalidExportResponse();
        try {
            const expected = new URL(`${baseUrl.replace(/\/$/, "")}/${job.id}/download`, origin);
            const actual = new URL(job.download_url, origin);
            if(typeof job.download_url !== "string" || actual.origin !== new URL(origin).origin || actual.href !== expected.href) throw invalidExportResponse();
            downloadUrl = `${actual.pathname}${actual.search}`;
        } catch { throw invalidExportResponse(); }
    }else if(job.download_url !== null && job.download_url !== undefined) throw invalidExportResponse();
    return {
        id: job.id, status: job.status, rows: String(job.rows), bytes: String(job.bytes), expires_at: job.expires_at,
        context: {...context}, filters, download_url: downloadUrl,
        failure_code: typeof job.failure_code === "string" ? job.failure_code : null,
        error_id: typeof job.error_id === "string" && uuidPattern.test(job.error_id) ? job.error_id : null
    };
}

export function errorExportMessage(error) {
    if(isExpiredPlatformSession(error)) return "Tu sesión de Platform terminó. Vuelve a ingresar para continuar.";
    const status = error?.response?.status;
    if(status === 403) return "Tu cuenta ya no tiene acceso a esta exportación.";
    if(status === 404 || status === 410) return "El archivo ya no está disponible. Genera una nueva exportación.";
    if(status === 422) return "Revisa los filtros aplicados antes de exportar.";
    if(status === 429) return "Hay muchas exportaciones en preparación. Inténtalo en un momento.";
    return "No pudimos confirmar el estado del archivo. Puedes volver a consultar su preparación.";
}

export function errorExportFailure(job) {
    if(job?.status === "expired") return "Venció el plazo para descargar el archivo. Puedes generarlo otra vez.";
    if(job?.status === "cancelled") return "Se canceló la preparación del archivo.";
    if(job?.failure_code === "size_limit") return "El archivo supera el tamaño permitido. Aplica un periodo o un código más específico.";
    if(job?.failure_code === "source_unavailable") return "El origen no está disponible. Intenta generar el archivo cuando se restablezca.";
    if(job?.failure_code === "source_changed") return "El origen cambió durante la preparación. Revisa el tenant y genera el archivo otra vez.";
    if(job?.failure_code === "permissions_changed") return "Tu acceso cambió durante la preparación. Vuelve a ingresar antes de exportar.";
    if(["storage_unavailable", "artifact_incomplete"].includes(job?.failure_code)) return "No pudimos guardar el archivo completo. Puedes generarlo otra vez.";
    return "No se pudo completar el archivo. Intenta generarlo otra vez.";
}

export function readErrorExportId(storage) {
    try {
        const id = storage?.getItem(storageKey);
        if(typeof id === "string" && uuidPattern.test(id)) return id.toLowerCase();
        storage?.removeItem(storageKey);
    } catch { /* La exportación sigue disponible durante esta visita si el almacenamiento está deshabilitado. */ }
    return null;
}

function rememberExport(storage, id) {
    try { id ? storage?.setItem(storageKey, id) : storage?.removeItem(storageKey); } catch { /* Almacenamiento opcional. */ }
}

/** Controla sólo metadatos pequeños: el navegador descarga el CSV mediante un enlace nativo. */
export function createErrorExportWorkflow({client, baseUrl, tenantApi, origin, storage, onChange = () => {}, onReady = () => {}, onSessionExpired = () => {}, setTimer = setTimeout, clearTimer = clearTimeout}) {
    let state = {job: null, snapshot: null, pending: "", error: "", errorReference: null, conflict: false, sessionExpired: false, recoverable: false};
    let sequence = 0;
    let controller;
    let timer;
    let disposed = false;
    const readyJobs = new Set();
    const publish = patch => { state = {...state, ...patch}; if(!disposed) onChange(state); };
    const clearSchedule = () => { if(timer) clearTimer(timer); timer = null; };
    const begin = pending => {
        clearSchedule(); controller?.abort(); controller = new AbortController();
        const current = ++sequence;
        publish({pending, error: "", errorReference: null});
        return {signal: controller.signal, current: () => !disposed && current === sequence && !controller.signal.aborted};
    };
    const snapshotFor = job => errorExportSnapshot(job.context, job.filters,
        job.context.type === "tenant" ? `${tenantApi.replace(/\/$/, "")}/${encodeURIComponent(job.context.id)}/httpErrors` : baseUrl.replace(/\/exports\/?$/, ""));
    const accept = (job, snapshot = snapshotFor(job), {conflict = false, silent = false} = {}) => {
        rememberExport(storage, job.id);
        publish({job, snapshot, pending: "", error: "", errorReference: null, conflict, recoverable: true});
        if(isErrorExportActive(job)) timer = setTimer(() => advance(), advanceInterval);
        else if(job.status === "ready") timer = setTimer(() => refresh(), Math.min(2147483647, Math.max(1000, Date.parse(job.expires_at) - Date.now() + 100)));
        if(disposed || !isErrorExportReady(state) || readyJobs.has(job.id)) return;
        readyJobs.add(job.id);
        if(!silent) onReady(job);
    };
    const failure = error => {
        if(isExpiredPlatformSession(error)) {
            rememberExport(storage, null);
            publish({job: null, snapshot: null, pending: "", error: errorExportMessage(error), errorReference: null, sessionExpired: true, recoverable: false});
            onSessionExpired();
        }else if([404, 410].includes(error?.response?.status)) {
            rememberExport(storage, null);
            publish({job: null, pending: "", error: errorExportMessage(error), errorReference: errorReferenceFrom(error), recoverable: false});
        }else publish({pending: "", error: errorExportMessage(error), errorReference: errorReferenceFrom(error)});
    };
    const retryRateLimit = (error, id, action = "refresh") => {
        if(error?.response?.status !== 429 || !id) return false;
        clearSchedule();
        publish({pending: action === "cancel" ? "cancelling" : "waiting", error: "", errorReference: null});
        timer = setTimer(() => {
            timer = null;
            if(disposed || state.sessionExpired) return;
            publish({pending: ""});
            return action === "cancel" ? cancel() : refresh(id);
        }, errorExportRetryDelay(error));
        return true;
    };
    async function start(snapshot, recoverConflict = true) {
        if(disposed || state.sessionExpired || state.pending || isErrorExportActive(state.job)) return;
        const request = begin("starting");
        publish({job: null, snapshot, conflict: false});
        try {
            const response = await client.post(`${snapshot.endpoint}/exports`, {...snapshot.filters}, {signal: request.signal});
            if(!request.current()) return;
            accept(ensureErrorExportResponse(response, {baseUrl, origin, snapshot}), snapshot);
        } catch(error) {
            if(!request.current()) return;
            if(recoverConflict && error?.response?.status === 409 && error?.response?.data?.data) {
                try { accept(ensureErrorExportResponse(error.response, {baseUrl, origin}), undefined, {conflict: true, silent: true}); return; } catch(validationError) { failure(validationError); return; }
            }
            failure(error);
        }
    }
    async function refresh(id = state.job?.id || readErrorExportId(storage), restoring = false) {
        if(disposed || state.sessionExpired || !id || state.pending) return;
        const silent = !state.job && !state.snapshot;
        const request = begin(restoring ? "restoring" : "refreshing");
        publish({recoverable: true});
        try {
            const response = await client.get(`${baseUrl}/${encodeURIComponent(id)}`, {signal: request.signal});
            if(!request.current()) return;
            accept(ensureErrorExportResponse(response, {baseUrl, origin, expectedId: id, snapshot: state.job?.id === id ? state.snapshot : null}), undefined, {silent});
        } catch(error) { if(request.current() && !retryRateLimit(error, id)) failure(error); }
    }
    async function advance() {
        if(disposed || state.sessionExpired || state.pending || !isErrorExportActive(state.job)) return;
        const id = state.job.id;
        const request = begin("advancing");
        try {
            const response = await client.post(`${baseUrl}/${encodeURIComponent(id)}/advance`, {}, {signal: request.signal});
            if(!request.current()) return;
            accept(ensureErrorExportResponse(response, {baseUrl, origin, expectedId: id, snapshot: state.snapshot}), state.snapshot, {conflict: state.conflict});
        } catch(error) { if(request.current() && !retryRateLimit(error, id)) failure(error); }
    }
    async function cancel() {
        if(disposed || state.sessionExpired || !isErrorExportActive(state.job) || state.pending === "cancelling") return;
        const id = state.job.id;
        const request = begin("cancelling");
        try {
            const response = await client.post(`${baseUrl}/${encodeURIComponent(id)}/cancel`, {}, {signal: request.signal});
            if(!request.current()) return;
            accept(ensureErrorExportResponse(response, {baseUrl, origin, expectedId: id, snapshot: state.snapshot}), undefined, {silent: true});
        } catch(error) { if(request.current() && !retryRateLimit(error, id, "cancel")) failure(error); }
    }
    return {
        state: () => state, start, refresh, advance, cancel,
        restore: () => refresh(readErrorExportId(storage), true),
        retry: () => state.job && (isErrorExportActive(state.job) || state.error) ? refresh() : state.snapshot ? start(state.snapshot) : refresh(),
        dispose() { disposed = true; sequence++; controller?.abort(); clearSchedule(); },
        expireSession() { if(state.sessionExpired) return; sequence++; controller?.abort(); clearSchedule(); failure({code: "PLATFORM_SESSION_EXPIRED"}); }
    };
}
