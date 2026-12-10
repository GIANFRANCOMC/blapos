import axios from "axios";
import {cursorRequest} from "../../../Helpers/CursorPagination.js";
import {isIsoCalendarDate} from "../../../Components/Customers/customerBirthdate.js";

export const defaultCustomerNotificationFilters = () => ({status: "all", type: "all", start_date: "", end_date: ""});
export const customerNotificationFilters = (filters = {}) => Object.fromEntries(Object.keys(defaultCustomerNotificationFilters()).map(key => [key, String(filters?.[key] || (key === "status" || key === "type" ? "all" : "")).trim()]));

export function customerNotificationFilterErrors(filters) {
    const errors = {};
    if(filters.start_date && !isIsoCalendarDate(filters.start_date)) errors.start_date = "Ingresa una fecha inicial válida.";
    if(filters.end_date && !isIsoCalendarDate(filters.end_date)) errors.end_date = "Ingresa una fecha final válida.";
    if(!Object.keys(errors).length && filters.start_date && filters.end_date && filters.start_date > filters.end_date) errors.end_date = "La fecha final debe ser igual o posterior a la inicial.";
    return errors;
}

function identity(value) {
    if(!/^[1-9]\d{0,19}$/.test(String(value))) throw new TypeError("El identificador de la notificación no es válido.");
    return String(value);
}

function endpoint({baseRoute, id, notificationId, origin = globalThis.location?.origin || "https://blapos.invalid"}) {
    const originUrl = new URL(origin);
    const url = new URL(String(baseRoute), originUrl);
    if(url.origin !== originUrl.origin || url.username || url.password || url.search || url.hash || !/^https?:$/.test(url.protocol)) throw new TypeError("El origen de la notificación no es válido.");
    url.pathname = `${url.pathname.replace(/\/$/, "")}/${identity(id)}/notifications${notificationId == null ? "" : `/${identity(notificationId)}`}`;
    return url;
}

function responseData(response) {
    const payload = response?.data;
    if(typeof payload === "string" && /<!doctype|<html/i.test(payload)) throw Object.assign(new Error("La sesión venció."), {code: "SESSION_EXPIRED"});
    if(payload?.bool !== true || !payload.data || typeof payload.data !== "object") throw new Error("La respuesta de la notificación no es válida.");
    return payload.data;
}

function customerData(response, id) {
    const data = responseData(response);
    if(String(data.customer?.id) !== String(id)) throw new Error("La notificación no corresponde al cliente.");
    return data;
}

function notificationRow(row) {
    identity(row?.id);
    if(!["pending", "sent", "failed"].includes(row.status)) throw new Error("El estado de la notificación no es válido.");
    // Keep the list projection small even if a future endpoint adds detail fields.
    return Object.fromEntries(["id", "to", "subject", "type", "formatted_type", "status", "formatted_status", "attempts", "max_attempts", "created_at", "next_attempt_at", "sent_at", "failed_at", "can_retry"].map(key => [key, row[key]]));
}

const requestOptions = signal => ({signal, timeout: 20000, headers: {Accept: "application/json"}});

export async function fetchCustomerNotifications(options, signal, transport = axios) {
    const url = endpoint(options);
    const address = typeof options.link === "object" ? options.link?.url : options.link;
    if(address) {
        const link = new URL(String(address), url);
        if(link.origin !== url.origin || link.pathname !== url.pathname || link.username || link.password || link.hash) throw Object.assign(new Error("El enlace de paginación de notificaciones no es válido."), {code: "INVALID_CURSOR"});
    }
    const filters = {...customerNotificationFilters(options.filters), per_page: 10};
    if(options.sortDirection === "asc") filters.sort_direction = "asc";
    const request = cursorRequest(url.href, address, filters);
    const data = customerData(await transport.get(request.route, {...requestOptions(signal), params: request.data}), options.id);
    if(data.page?.pagination_type !== "cursor" || !Array.isArray(data.page.data) || data.page.data.length > 10) throw new Error("La página de notificaciones no es válida.");
    return {...data, page: {...data.page, data: data.page.data.map(notificationRow)}};
}

export async function fetchCustomerNotification(options, signal, transport = axios) {
    const data = customerData(await transport.get(endpoint(options).href, requestOptions(signal)), options.id);
    if(String(data.notification?.id) !== String(options.notificationId)) throw new Error("El detalle de la notificación no es válido.");
    return {...data, notification: {...notificationRow(data.notification), body_text: String(data.notification.body_text || ""), last_error: String(data.notification.last_error || "")}};
}

export async function retryCustomerNotification(options, signal, transport = axios) {
    const data = responseData(await transport.patch(`${endpoint(options).href}/retry`, {}, requestOptions(signal)));
    if(String(data.notification?.id) !== String(options.notificationId)) throw new Error("La respuesta del reintento de notificación no es válida.");
    return data.notification;
}

export function customerNotificationError(error, operation = "list") {
    const status = error?.response?.status;
    if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") return "Tu sesión terminó. Vuelve a ingresar para consultar las notificaciones.";
    if(status === 403) return operation === "retry" ? "Tu perfil ya no permite reintentar notificaciones." : "Tu perfil no permite consultar estas notificaciones.";
    if(status === 404) return operation === "list" ? "El cliente ya no está disponible. Cierra esta ventana y actualiza Clientes." : "Esta notificación ya no está disponible. Vuelve al listado y actualízalo.";
    if(status === 409) return "El estado de la notificación cambió. Actualizamos el listado para mostrar su situación actual.";
    if(status === 422 || error?.code === "INVALID_CURSOR") return "Los filtros o la página cambiaron o vencieron. Revisa las fechas o vuelve al inicio.";
    if(error?.code === "ECONNABORTED") return operation === "retry" ? "El reintento no se pudo confirmar. Actualiza el listado antes de volver a intentarlo." : "La consulta tardó demasiado. Vuelve a intentarlo.";
    return operation === "retry" ? "No pudimos confirmar el reintento. Actualiza el listado antes de volver a intentarlo." : "No pudimos consultar las notificaciones. Revisa tu conexión y vuelve a intentarlo.";
}
