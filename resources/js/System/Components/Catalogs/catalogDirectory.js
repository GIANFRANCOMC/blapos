import axios from "axios";
import {cursorRequest} from "../../Helpers/CursorPagination.js";

export function hasCatalogCursor(link) {
    return Boolean(cursorRequest("", link).data.cursor);
}

export function catalogQueryError(error) {
    const status = error?.response?.status;
    if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") return "Tu sesión terminó. Vuelve a iniciar sesión para continuar.";
    if(status === 403) return "No tienes permiso para consultar este listado.";
    if(status === 422 && error.response.data?.errors?.cursor) return "La página dejó de estar disponible. Vuelve al inicio para continuar con los filtros aplicados.";
    if(status === 422) return "Revisa los filtros y vuelve a realizar la búsqueda.";
    if(error?.code === "ECONNABORTED") return "La consulta tardó demasiado. Vuelve a intentarlo.";
    return "Revisa tu conexión y vuelve a intentarlo.";
}

export async function fetchCatalogPage({route, link, filters, perPage = 10}, signal, transport = axios) {
    const request = cursorRequest(route, link, {...filters, pagination: "cursor", per_page: perPage});
    const response = await transport.get(request.route, {
        params: request.data,
        signal,
        timeout: 20000,
        headers: {Accept: "application/json"}
    });
    const page = response?.data;
    if(page?.pagination_type !== "cursor" || !Array.isArray(page.data)) {
        const expired = typeof page === "string" && /<html|<!doctype/i.test(page);
        throw Object.assign(new Error("Invalid catalog page"), {code: expired ? "SESSION_EXPIRED" : "INVALID_RESPONSE"});
    }
    return page;
}
