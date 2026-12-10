import axios from "axios";
import {cursorRequest} from "../../../Helpers/CursorPagination.js";

export function customerFilters(filters = {}) {
    return {
        filter_by: filters?.filter_by?.code || "all",
        word: String(filters?.word || "").trim(),
        status: filters?.status?.code || ""
    };
}

export function customerSort(direction = "asc") {
    return {sort_by: "name", sort_direction: direction === "desc" ? "desc" : "asc"};
}

export function customerQueryError(error, operation = "consultar los clientes") {
    const status = error?.response?.status;
    if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") return "Tu sesión terminó. Vuelve a iniciar sesión para continuar.";
    if(status === 403) return "No tienes permiso para realizar esta consulta.";
    if(status === 404) return "El cliente ya no está disponible. Actualiza el listado para continuar.";
    if(error?.code === "ECONNABORTED") return "La consulta tardó demasiado. Vuelve a intentarlo.";
    if(status === 422) return "Los filtros o la página dejaron de ser válidos. Vuelve al inicio y realiza la búsqueda nuevamente.";
    return `No pudimos ${operation}. Revisa tu conexión y vuelve a intentarlo.`;
}

function assertJson(response) {
    if(!response?.data || typeof response.data !== "object" || Array.isArray(response.data)) {
        throw Object.assign(new Error("La respuesta de clientes no es válida."), {code: typeof response?.data === "string" && /<html|<!doctype/i.test(response.data) ? "SESSION_EXPIRED" : "INVALID_RESPONSE"});
    }
    return response.data;
}

export async function fetchCustomerPage({route, link, filters, sortDirection = "asc", perPage = 10}, signal, transport = axios) {
    const request = cursorRequest(route, link, {...customerFilters(filters), ...customerSort(sortDirection), pagination: "cursor", per_page: perPage});
    const response = await transport.get(request.route, {params: request.data, signal, timeout: 20000, headers: {Accept: "application/json"}});
    const page = assertJson(response);
    if(!Array.isArray(page.data) || page.pagination_type !== "cursor") throw new Error("La página de clientes no es válida.");
    return page;
}

export async function fetchCustomerDetail(route, id, signal, transport = axios) {
    const response = await transport.get(`${route}/${encodeURIComponent(id)}`, {signal, timeout: 20000, headers: {Accept: "application/json"}});
    const payload = assertJson(response);
    const record = payload?.data?.customer;
    if(payload.bool !== true || !record || String(record.id) !== String(id)) throw new Error("El detalle del cliente no es válido.");
    return record;
}
