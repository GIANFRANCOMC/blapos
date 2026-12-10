const uuidPattern = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
const dateFormatters = new Map();

export const centralErrorContext = () => ({type: "central", id: null, label: "Plataforma central", status: null});
export const emptyErrorFilters = () => ({uuid: "", code: "", date_from: "", date_to: "", per_page: 25});

export function errorEndpoint(context, centralApi, tenantErrorApi) {
    return context.type === "tenant" ? tenantErrorApi.replace("__tenant__", encodeURIComponent(context.id)) : centralApi;
}

export function isErrorUuid(value) {
    return typeof value === "string" && uuidPattern.test(value);
}

export function matchesErrorContext(context, expectedContext = null) {
    return Boolean(context && typeof context.label === "string"
        && (context.type === "central" ? context.id === null : context.type === "tenant" && isErrorUuid(context.id))
        && (!expectedContext || (context.type === expectedContext.type && context.id === expectedContext.id)));
}

export function normalizeErrorFilters(filters = {}) {
    return {
        uuid: String(filters.uuid || "").trim().toLowerCase(),
        code: String(filters.code || "").trim(),
        date_from: String(filters.date_from || ""),
        date_to: String(filters.date_to || ""),
        per_page: Number(filters.per_page) === 50 ? 50 : 25,
        ...(filters.sort_direction === "asc" ? {sort_direction: "asc"} : {})
    };
}

export function errorLocationState(location, initialContext = null) {
    const query = new URLSearchParams(location.search || "");
    const tenantId = query.get("tenant")?.trim().toLowerCase() || null;
    const candidate = location.state?.httpErrorContext || initialContext;
    const candidateId = typeof candidate?.id === "string" ? candidate.id.toLowerCase() : null;
    const context = tenantId ? {
        type: "tenant", id: tenantId,
        label: candidateId === tenantId ? candidate.label : tenantId,
        status: candidateId === tenantId ? candidate.status : null
    } : centralErrorContext();

    return {
        context,
        filters: normalizeErrorFilters(Object.fromEntries(query)),
        cursor: query.get("cursor") || null
    };
}

export function errorLocationUrl(base, context, filters, cursor = null, origin = "http://localhost") {
    const url = new URL(base, origin);
    url.search = "";
    if(context.type === "tenant") url.searchParams.set("tenant", context.id);
    for(const [name, value] of Object.entries(normalizeErrorFilters(filters))) {
        if(value !== "" && !(name === "per_page" && value === 25)) url.searchParams.set(name, String(value));
    }
    if(cursor) url.searchParams.set("cursor", cursor);
    return `${url.pathname}${url.search}`;
}

export function resolvePlatformPage(pathname, routes = {}) {
    const cleanPath = value => new URL(value, "http://localhost").pathname.replace(/\/$/, "");
    const path = cleanPath(pathname);
    const errors = cleanPath(routes.httpErrors || "/http-errors");
    if(path === errors || (routes.legacyHttpErrors && path === cleanPath(routes.legacyHttpErrors))) {
        return {section: "httpErrors", tenantId: null};
    }
    const tenants = cleanPath(routes.tenants || "/tenants");
    const segment = path.startsWith(`${tenants}/`) ? path.slice(tenants.length + 1) : "";
    let tenantId = null;
    if(segment && !segment.includes("/")) {
        try { tenantId = decodeURIComponent(segment); } catch { tenantId = null; }
    }
    return {section: "tenants", tenantId};
}

function invalidResponse() {
    const error = new Error("No pudimos verificar la respuesta. Vuelve a intentar la consulta.");
    error.code = "PLATFORM_RESPONSE_INVALID";
    return error;
}

export function isExpiredPlatformSession(error) {
    return error?.code === "PLATFORM_SESSION_EXPIRED" || [401, 419].includes(error?.response?.status);
}

export function ensurePlatformJsonResponse(response) {
    const contentType = String(response?.headers?.get?.("content-type") || response?.headers?.["content-type"] || "");
    const finalUrl = response?.request?.responseURL || "";
    if(contentType.includes("text/html") || /\/login(?:[?#]|$)/.test(finalUrl) || (typeof response?.data === "string" && /^\s*<(?:!doctype|html|form)\b/i.test(response.data))) {
        const error = new Error("Tu sesión de Platform terminó. Vuelve a ingresar para consultar los errores.");
        error.code = "PLATFORM_SESSION_EXPIRED";
        throw error;
    }
    const payload = response?.data;
    if(!payload || typeof payload !== "object" || Array.isArray(payload)) throw invalidResponse();
    return payload;
}

export function ensureErrorResponse(response, kind, expectedContext = null, expectedUuid = null) {
    const payload = ensurePlatformJsonResponse(response);
    const nullableToken = value => value === null || value === undefined || typeof value === "string";
    const validRecord = row => row && typeof row === "object" && isErrorUuid(row.uuid)
        && Number.isInteger(row.status) && row.status >= 400 && row.status <= 599
        && typeof row.occurred_at === "string" && /Z$/.test(row.occurred_at) && !Number.isNaN(parseErrorDate(row.occurred_at).valueOf())
        && typeof row.method === "string";
    if(kind === "options") {
        if(!Array.isArray(payload.data) || !payload.meta || !nullableToken(payload.meta.next_cursor)
            || !payload.data.every(row => row && isErrorUuid(row.id) && typeof row.label === "string")) throw invalidResponse();
        return payload;
    }
    if(!matchesErrorContext(payload.context, expectedContext)) throw invalidResponse();
    if(kind === "detail") {
        if(!validRecord(payload.data) || payload.data.uuid !== expectedUuid) throw invalidResponse();
    }else if(!Array.isArray(payload.data) || !payload.data.every(validRecord) || !payload.meta
        || !nullableToken(payload.meta.next_cursor) || !nullableToken(payload.meta.previous_cursor)
        || payload.meta.timezone !== "America/Lima") throw invalidResponse();
    return payload;
}

export function errorQueryMessage(error, fallback = "No pudimos consultar este origen. Inténtalo nuevamente.") {
    if(isExpiredPlatformSession(error)) return "Tu sesión de Platform terminó. Vuelve a ingresar para consultar los errores.";
    const status = error?.response?.status;
    if(status === 403) return "Tu cuenta no tiene acceso a esta consulta.";
    if(status === 404) return "El registro o el origen ya no está disponible. Actualiza la consulta.";
    if(status === 422) return error?.response?.data?.errors?.cursor
        ? "Esta página ya no es válida. Busca otra vez desde la primera página."
        : "Revisa los filtros señalados y vuelve a buscar.";
    if(status >= 500) return fallback;
    return error?.code === "PLATFORM_RESPONSE_INVALID" ? error.message : fallback;
}

export function errorReferenceFrom(error) {
    const value = error?.response?.data?.error_id || error?.response?.headers?.["x-error-id"];
    return isErrorUuid(value) ? value : null;
}

export function formatErrorDate(value, timezone = "America/Lima") {
    const date = parseErrorDate(value);
    if(Number.isNaN(date.valueOf())) return {date: "Sin fecha", time: ""};
    if(!dateFormatters.has(timezone)) dateFormatters.set(timezone, {
        date: new Intl.DateTimeFormat("es-PE", {timeZone: timezone, year: "numeric", month: "2-digit", day: "2-digit"}),
        time: new Intl.DateTimeFormat("es-PE", {timeZone: timezone, hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23"})
    });
    const format = dateFormatters.get(timezone);
    return {date: format.date.format(date), time: format.time.format(date)};
}

function parseErrorDate(value) {
    return new Date(String(value || "").replace(/(\.\d{3})\d+(Z|[+-]\d{2}:\d{2})$/, "$1$2"));
}

export async function copyErrorReference(value, reference, clipboard) {
    try {
        if(!clipboard?.writeText) throw new Error("Clipboard unavailable");
        await clipboard.writeText(value);
        return {copied: true, selected: false};
    } catch {
        try {
            const selection = reference?.ownerDocument.defaultView?.getSelection();
            if(!reference || !selection) return {copied: false, selected: false};
            reference.focus({preventScroll: true});
            const range = reference.ownerDocument.createRange();
            range.selectNodeContents(reference);
            selection.removeAllRanges();
            selection.addRange(range);
            return {copied: false, selected: true};
        } catch { return {copied: false, selected: false}; }
    }
}
