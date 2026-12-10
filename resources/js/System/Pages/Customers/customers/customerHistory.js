import axios from "axios";
import {cursorRequest} from "../../../Helpers/CursorPagination.js";

export const CUSTOMER_HISTORY_TYPES = [
    {code: "all", label: "Toda la actividad"},
    {code: "sales", label: "Ventas"},
    {code: "subscriptions", label: "Membresías"},
    {code: "attendances", label: "Asistencias"}
];

export const CUSTOMER_HISTORY_PERIODS = [
    {code: "last_1_days", label: "Último día"},
    {code: "last_7_days", label: "Últimos 7 días"},
    {code: "last_14_days", label: "Últimos 14 días"},
    {code: "last_21_days", label: "Últimos 21 días"},
    {code: "last_30_days", label: "Últimos 30 días"},
    {code: "last_1_months", label: "Último mes"},
    {code: "last_3_months", label: "Últimos 3 meses"},
    {code: "last_6_months", label: "Últimos 6 meses"},
    {code: "last_9_months", label: "Últimos 9 meses"},
    {code: "last_12_months", label: "Últimos 12 meses"},
    {code: "this_year", label: "Este año"},
    {code: "custom", label: "Rango personalizado"}
];

export const defaultCustomerHistoryFilters = (initialPeriod = "last_3_months") => ({type: "all", period_type: initialPeriod !== "custom" && CUSTOMER_HISTORY_PERIODS.some(period => period.code === initialPeriod) ? initialPeriod : "last_3_months", start_date: "", end_date: ""});

export function customerHistoryIdentity(record) {
    if(!record?.id) return null;
    const type = record.identity_document_type;
    return {id: record.id, name: record.name || "", document_number: record.document_number || "", identity_document_type: type ? {id: type.id, name: type.name, code: type.code} : null};
}

export function customerHistoryFilters(filters = {}) {
    filters ||= {};
    const result = {
        type: CUSTOMER_HISTORY_TYPES.some(type => type.code === filters.type) ? filters.type : "all",
        period_type: CUSTOMER_HISTORY_PERIODS.some(period => period.code === filters.period_type) ? filters.period_type : "last_3_months"
    };
    if(result.period_type === "custom") {
        result.start_date = String(filters.start_date || "").trim();
        result.end_date = String(filters.end_date || "").trim();
    }
    return result;
}

function validDate(value) {
    if(!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(`${value}T00:00:00Z`);
    return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

export function customerHistoryFilterErrors(filters) {
    if(filters.period_type !== "custom") return {};
    const errors = {};
    if(!validDate(filters.start_date)) errors.start_date = "Ingresa una fecha inicial válida.";
    if(!validDate(filters.end_date)) errors.end_date = "Ingresa una fecha final válida.";
    if(!Object.keys(errors).length && filters.start_date > filters.end_date) errors.end_date = "La fecha final debe ser igual o posterior a la inicial.";
    return errors;
}

export function customerHistoryError(error) {
    const status = error?.response?.status;
    if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") return "Tu sesión terminó. Vuelve a ingresar para consultar el historial.";
    if(status === 403) return "Tu perfil no permite consultar este historial.";
    if(status === 404) return "El cliente ya no está disponible. Cierra el historial y actualiza Clientes.";
    if(status === 422) return "Los filtros o la página cambiaron o vencieron. Vuelve al inicio para consultar nuevamente.";
    if(error?.code === "ECONNABORTED") return "La consulta tardó demasiado. Vuelve a intentarlo.";
    return "No pudimos consultar el historial. Revisa tu conexión y vuelve a intentarlo.";
}

function endpoint(baseRoute, id, action) {
    if(!/^[1-9]\d{0,19}$/.test(String(id))) throw new TypeError("El cliente del historial no es válido.");
    return `${String(baseRoute).replace(/\/$/, "")}/${encodeURIComponent(id)}/${action}`;
}

function historyPayload(response, id) {
    const payload = response?.data;
    if(typeof payload === "string" && /<!doctype|<html/i.test(payload)) throw Object.assign(new Error("La sesión venció."), {code: "SESSION_EXPIRED"});
    const data = payload?.data;
    if(payload?.bool !== true || !data || typeof data !== "object" || String(data.customer?.id) !== String(id)) throw new Error("La respuesta del historial del cliente no es válida.");
    return data;
}

export async function fetchCustomerHistory({baseRoute, id, filters, sortDirection, link = null}, signal, transport = axios) {
    const applied = {...customerHistoryFilters(filters), per_page: 10};
    if(sortDirection === "asc") applied.sort_direction = "asc";
    const request = cursorRequest(endpoint(baseRoute, id, "history"), link, applied);
    const response = await transport.get(request.route, {params: request.data, signal, timeout: 20000, headers: {Accept: "application/json"}});
    const payload = historyPayload(response, id);
    const page = payload.page;
    if(page?.pagination_type !== "cursor" || !Array.isArray(page.data) || page.data.length > 10
        || page.data.some(event => !["sales", "subscriptions", "attendances"].includes(event.type))) throw new Error("La página del historial del cliente no es válida.");
    return payload;
}

export async function fetchCustomerHistorySummary({baseRoute, id, filters}, signal, transport = axios) {
    const response = await transport.get(endpoint(baseRoute, id, "history-summary"), {params: customerHistoryFilters(filters), signal, timeout: 20000, headers: {Accept: "application/json"}});
    const payload = historyPayload(response, id);
    if(!payload.summary || typeof payload.summary !== "object" || Array.isArray(payload.summary)) throw new Error("El resumen del historial del cliente no es válido.");
    return payload.summary;
}
