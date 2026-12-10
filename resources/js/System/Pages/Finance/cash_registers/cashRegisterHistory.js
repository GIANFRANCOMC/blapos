import axios from "axios";
import {cursorRequest} from "../../../Helpers/CursorPagination.js";

export const emptyCashHistoryFilters = () => ({search: "", status: "", date_from: "", date_to: "", payment_method_id: null});

export function cashHistoryFilters(filters = {}) {
    return {...emptyCashHistoryFilters(), search: String(filters.search || "").trim(), status: filters.status || "",
        date_from: filters.date_from || "", date_to: filters.date_to || "", payment_method_id: filters.payment_method_id || null,
        ...(filters.sort_direction === "asc" ? {sort_direction: "asc"} : {})};
}

export function cashHistoryFilterErrors(filters, validateLimits) {
    const errors = validateLimits("cashRegisterFilters", {filter: filters});
    return Object.fromEntries(Object.entries(errors).map(([field, [message]]) => [field.replace(/^filter\./, ""), message]));
}

export function cashHistoryError(error, label = 'las aperturas y cierres') {
    const status = error?.response?.status;
    if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") return "Tu sesión terminó. Vuelve a iniciar sesión para continuar.";
    if(status === 403) return `No tienes permiso para consultar ${label} de esta caja.`;
    if(status === 404) return "Esta caja ya no está disponible en tus sucursales. Cierra esta ventana y actualiza el listado.";
    if(status === 422) return "Los filtros o la página dejaron de ser válidos. Realiza la búsqueda nuevamente.";
    if(error?.code === "ECONNABORTED") return "La consulta tardó demasiado. Vuelve a intentarlo.";
    return `No pudimos consultar ${label}. Revisa tu conexión y vuelve a intentarlo.`;
}

export async function fetchCashHistoryOptions({baseRoute = "/cash-registers", id}, signal, transport = axios) {
    if(!/^[1-9]\d{0,19}$/.test(String(id))) throw new TypeError("La caja no es válida.");
    const response = await transport.get(`${baseRoute.replace(/\/$/, "")}/${encodeURIComponent(id)}/sessions/init-params`, {signal, timeout: 20000, headers: {Accept: "application/json"}});
    const payload = response?.data;
    if(typeof payload === "string" && /<html|<!doctype/i.test(payload)) throw Object.assign(new Error("La sesión venció."), {code: "SESSION_EXPIRED"});
    if(payload?.bool === false || !Array.isArray(payload?.data?.paymentMethods) || !Array.isArray(payload?.data?.statuses)) throw new Error("Las opciones del historial de caja no son válidas.");
    return payload.data;
}

/** The selected register owns the route; a pagination link contributes only its opaque cursor. */
export async function fetchCashHistory({baseRoute = "/cash-registers", id, filters, link = null}, signal, transport = axios) {
    if(!/^[1-9]\d{0,19}$/.test(String(id))) throw new TypeError("La caja no es válida.");
    const route = `${baseRoute.replace(/\/$/, "")}/${encodeURIComponent(id)}/sessions`;
    const request = cursorRequest(route, link, {filter: cashHistoryFilters(filters), per_page: 10});
    const response = await transport.get(request.route, {params: request.data, signal, timeout: 20000, headers: {Accept: "application/json"}});
    const payload = response?.data, page = payload?.data;
    if(typeof payload === "string" && /<html|<!doctype/i.test(payload)) throw Object.assign(new Error("La sesión venció."), {code: "SESSION_EXPIRED"});
    if(payload?.bool === false || page?.pagination_type !== "cursor" || !Array.isArray(page?.data)
        || page.data.some(row => row.cash_register_id != null && String(row.cash_register_id) !== String(id))) throw new Error("La respuesta del historial de caja no es válida.");
    return page;
}
