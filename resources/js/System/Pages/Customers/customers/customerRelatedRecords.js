import axios from "axios";
import {cursorRequest} from "../../../Helpers/CursorPagination.js";
import {isIsoCalendarDate} from "../../../Components/Customers/customerBirthdate.js";

export const CUSTOMER_RECORD_ORDER_OPTIONS = [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}];

export const defaultCustomerRelatedFilters = () => ({status: "all", type: "all", branch_id: "all", start_date: "", end_date: ""});
export const customerRelatedFilters = (filters = {}) => Object.fromEntries(Object.entries(defaultCustomerRelatedFilters()).map(([key, value]) => [key, String(filters[key] || value).trim()]));

export function customerRelatedFilterErrors(filters) {
    const errors = {};
    if(filters.start_date && !isIsoCalendarDate(filters.start_date)) errors.start_date = "Ingresa una fecha inicial válida.";
    if(filters.end_date && !isIsoCalendarDate(filters.end_date)) errors.end_date = "Ingresa una fecha final válida.";
    if(!Object.keys(errors).length && filters.start_date && filters.end_date && filters.start_date > filters.end_date) errors.end_date = "La fecha final debe ser igual o posterior a la inicial.";
    return errors;
}

export function customerRelatedId(value) {
    if(!/^[1-9]\d{0,19}$/.test(String(value))) throw new TypeError("El identificador del recurso del cliente no es válido.");
    return String(value);
}

export function customerRelatedEndpoint({baseRoute = "/customers", id, recordId, origin = globalThis.location?.origin || "https://blapos.invalid"}, resource) {
    if(!["subscriptions", "complaints"].includes(resource)) throw new TypeError("El recurso del cliente no es válido.");
    const base = new URL(origin), url = new URL(String(baseRoute), base);
    if(url.origin !== base.origin || url.username || url.password || url.search || url.hash || !/^https?:$/.test(url.protocol)) throw new TypeError("El origen del recurso del cliente no es válido.");
    url.pathname = `${url.pathname.replace(/\/$/, "")}/${customerRelatedId(id)}/${resource}${recordId == null ? "" : `/${customerRelatedId(recordId)}`}`;
    return url;
}

function payload(response, id) {
    const value = response?.data;
    if(typeof value === "string" && /<!doctype|<html/i.test(value)) throw Object.assign(new Error("La sesión venció."), {code: "SESSION_EXPIRED"});
    if(value?.bool !== true || !value.data || typeof value.data !== "object" || String(value.data.customer?.id) !== String(id)) throw new Error("La respuesta del recurso del cliente no es válida.");
    return value.data;
}

const requestOptions = signal => ({signal, timeout: 20000, headers: {Accept: "application/json"}});

export function createCustomerRelatedResource({resource, detailKey, projectRow, projectDetail}) {
    return {
        async fetchPage(options, signal, transport = axios) {
            const url = customerRelatedEndpoint(options, resource), address = typeof options.link === "object" ? options.link?.url : options.link;
            if(address) {
                const link = new URL(String(address), url);
                if(link.origin !== url.origin || link.pathname !== url.pathname || link.username || link.password || link.hash) throw Object.assign(new Error("El enlace de paginación del recurso del cliente no es válido."), {code: "INVALID_CURSOR"});
            }
            const filters = customerRelatedFilters(options.filters);
            if(filters.branch_id === "all") delete filters.branch_id;
            if(options.sortDirection === "asc") filters.sort_direction = "asc";
            const request = cursorRequest(url.href, address, {...filters, per_page: 10});
            const data = payload(await transport.get(request.route, {...requestOptions(signal), params: request.data}), options.id);
            if(data.page?.pagination_type !== "cursor" || !Array.isArray(data.page.data) || data.page.data.length > 10) throw new Error("La página del recurso del cliente no es válida.");
            return {...data, page: {...data.page, data: data.page.data.map(projectRow)}};
        },
        async fetchDetail(options, signal, transport = axios) {
            const data = payload(await transport.get(customerRelatedEndpoint(options, resource).href, requestOptions(signal)), options.id);
            if(String(data[detailKey]?.id) !== String(options.recordId)) throw new Error("El detalle del recurso del cliente no es válido.");
            return {...data, record: projectDetail(data[detailKey], options)};
        }
    };
}

export function customerRelatedError(error, resourceLabel, detail = false) {
    const status = error?.response?.status;
    if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") return "Tu sesión terminó. Vuelve a ingresar para continuar.";
    if(status === 403) return `Tu perfil no permite consultar ${resourceLabel}.`;
    if(status === 404) return detail ? "Este registro ya no está disponible. Vuelve al listado para continuar." : "El cliente ya no está disponible. Cierra la ficha y actualiza Clientes.";
    if(status === 422 || error?.code === "INVALID_CURSOR") return "Los filtros o la página cambiaron o vencieron. Revisa las fechas o vuelve al inicio.";
    if(error?.code === "ECONNABORTED") return "La consulta tardó demasiado. Vuelve a intentarlo.";
    return `No pudimos consultar ${resourceLabel}. Revisa tu conexión y vuelve a intentarlo.`;
}
