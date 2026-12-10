import axios from 'axios';
import {cursorRequest} from '../../../Helpers/CursorPagination.js';
import {validateExportFile} from '../../../Helpers/ExportFile.js';

export function cashRecordRoute(baseRoute, id, resource, suffix = '') {
    if((id != null && !/^[1-9]\d{0,19}$/.test(String(id))) || !['movements', 'miscExpenses'].includes(resource)) throw new TypeError('El recurso de caja no es válido.');
    return `${baseRoute.replace(/\/$/, '')}${id == null ? '' : '/' + encodeURIComponent(id)}/movements${resource === 'miscExpenses' ? '/expenses' : ''}${suffix}`;
}
export const emptyCashRecordFilters = () => ({search: '', status: '', movement_type: '', date_from: '', date_to: '', payment_method_id: null, branch_id: null, cash_register_id: null, cash_source: ''});
export function cashRecordFilters(filters, resource, global = false) {
    const result = {search: String(filters.search || '').trim(), date_from: filters.date_from || '', date_to: filters.date_to || ''};
    if(filters.sort_direction === "asc") result.sort_direction = "asc";
    if(global) result.branch_id = filters.branch_id || null;
    if(global && resource === 'movements') result.cash_register_id = filters.cash_register_id || null;
    if(global && resource === 'miscExpenses') result.cash_source = ['register', 'unlinked'].includes(filters.cash_source) ? filters.cash_source : '';
    return resource === 'movements' ? {...result, movement_type: filters.movement_type || '', payment_method_id: filters.payment_method_id || null} : {...result, status: filters.status || ''};
}
function json(response) {
    const payload = response?.data;
    if(typeof payload === 'string' && /<!doctype|<html/i.test(payload)) throw Object.assign(new Error('La sesión venció.'), {code: 'SESSION_EXPIRED'});
    if(!payload || typeof payload !== 'object' || payload.bool === false) throw new Error('La respuesta de los registros de caja no es válida.');
    return payload;
}
const config = signal => ({signal, timeout: 20000, headers: {Accept: 'application/json'}});
export async function fetchCashRecordOptions({baseRoute, id, resource}, signal, transport = axios) {
    const payload = json(await transport.get(cashRecordRoute(baseRoute, id, resource, '/init-params'), config(signal)));
    if(!payload.data || typeof payload.data !== 'object' || !payload.data.actions) throw new Error('Las opciones de los registros de caja no son válidas.');
    return payload.data;
}
export async function fetchCashRecordPage({baseRoute, id, resource, filters, link}, signal, transport = axios) {
    const request = cursorRequest(cashRecordRoute(baseRoute, id, resource), link, {per_page: 10, filter: cashRecordFilters(filters, resource, id == null)});
    const payload = json(await transport.get(request.route, {...config(signal), params: request.data}));
    if(payload.data?.pagination_type !== 'cursor' || !Array.isArray(payload.data?.data)) throw new Error('La página de registros de caja no es válida.');
    return payload.data;
}
export async function storeCashRecord({baseRoute, id, resource, payload}, signal, transport = axios) {
    return json(await transport.post(cashRecordRoute(baseRoute, id, resource), payload, config(signal)));
}
export async function cancelCashRecord({baseRoute, id, expenseId}, signal, transport = axios) {
    if(!/^[1-9]\d{0,19}$/.test(String(expenseId))) throw new TypeError('El gasto no es válido.');
    return json(await transport.patch(cashRecordRoute(baseRoute, id, 'miscExpenses', `/${encodeURIComponent(expenseId)}/cancel`), {}, config(signal)));
}
export async function fetchCashExpense({baseRoute, id, expenseId}, signal, transport = axios) {
    if(!/^[1-9]\d{0,19}$/.test(String(expenseId))) throw new TypeError('El gasto no es válido.');
    const payload = json(await transport.get(cashRecordRoute(baseRoute, id, 'miscExpenses', `/${encodeURIComponent(expenseId)}`), config(signal)));
    if(!payload.data || String(payload.data.id) !== String(expenseId)) throw new Error('El detalle del gasto no es válido.');
    return payload.data;
}
export async function downloadCashRecords({baseRoute, id, filters}, signal, transport = axios) {
    let response;
    try {response = await transport.get(cashRecordRoute(baseRoute, id, 'movements', '/export'), {...config(signal), params: {filter: cashRecordFilters(filters, 'movements', id == null)}, responseType: 'blob'});}
    catch(error) {
        if(error?.response?.data instanceof Blob) {
            try {const payload = JSON.parse(await error.response.data.text()); const message = payload.msg || payload.message || Object.values(payload.errors || {}).flat()[0]; if(typeof message === 'string') error.publicMessage = message;}
            catch {/* Invalid/non-JSON error bodies keep the contextual fallback. */}
        }
        throw error;
    }
    if(signal?.aborted) throw new DOMException('Request cancelled', 'AbortError');
    const file = response.data;
    await validateExportFile(file, 'CSV', response.headers?.['content-type']);
    if(signal?.aborted) throw new DOMException('Request cancelled', 'AbortError');
    const url = URL.createObjectURL(file), anchor = document.createElement('a');
    try {anchor.href = url; anchor.download = 'caja_movimientos.csv'; document.body.appendChild(anchor); anchor.click();}
    finally {anchor.remove(); URL.revokeObjectURL(url);}
}
