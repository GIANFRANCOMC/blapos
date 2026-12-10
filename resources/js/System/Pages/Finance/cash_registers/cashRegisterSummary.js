import axios from 'axios';
import {cashHistoryFilters} from './cashRegisterHistory.js';

export const emptyCashSummary = () => ({session_count: 0, totals: {opening: '0', expected: '0', counted: '0', difference: '0'}, payments: []});

export function cashSummaryRoute(baseRoute, id, options = false) {
    if(!/^[1-9]\d{0,19}$/.test(String(id))) throw new TypeError('La caja no es válida.');
    return `${baseRoute.replace(/\/$/, '')}/${encodeURIComponent(id)}/summary${options ? '/init-params' : ''}`;
}

function payload(response) {
    const value = response?.data;
    if(typeof value === 'string' && /<html|<!doctype/i.test(value)) throw Object.assign(new Error('La sesión venció.'), {code: 'SESSION_EXPIRED'});
    if(!value || typeof value !== 'object' || value.bool === false || !value.data) throw new Error('La respuesta del resumen de caja no es válida.');
    return value.data;
}
const requestConfig = signal => ({signal, timeout: 20000, headers: {Accept: 'application/json'}});

export async function fetchCashSummaryOptions({baseRoute = '/cash-registers', id}, signal, transport = axios) {
    const data = payload(await transport.get(cashSummaryRoute(baseRoute, id, true), requestConfig(signal)));
    if(!Array.isArray(data.paymentMethods) || !Array.isArray(data.statuses)) throw new Error('Las opciones del resumen de caja no son válidas.');
    return data;
}

export async function fetchCashSummary({baseRoute = '/cash-registers', id, filters = {}}, signal, transport = axios) {
    const data = payload(await transport.get(cashSummaryRoute(baseRoute, id), {...requestConfig(signal), params: {filter: cashHistoryFilters(filters)}}));
    const amount = value => typeof value === 'string' && /^-?\d+(?:\.\d+)?$/.test(value);
    if(!Number.isInteger(data.session_count) || data.session_count < 0 || !Array.isArray(data.payments)
        || !['opening', 'expected', 'counted', 'difference'].every(key => amount(data.totals?.[key]))
        || !data.payments.every(payment => payment && amount(payment.amount))) throw new Error('Los totales del resumen de caja no son válidos.');
    return data;
}
