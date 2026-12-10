import axios from 'axios';
import {FLOOR_BACKGROUND_COLORS, TABLE_COLORS} from '../../../../Shared/restaurantLayout.js';

const validId = value => /^[1-9]\d{0,19}$/.test(String(value));
export function branchRestaurantLayoutRoute(branchId, kind = null, id = null, layout = false) {
    if(!validId(branchId) || (kind !== null && !['floors', 'tables'].includes(kind)) || (id !== null && !validId(id)) || (id !== null && kind === null) || (layout && (kind !== 'tables' || id === null))) throw new TypeError('El contexto de la distribución del restaurante no es válido.');
    return `/branches/${encodeURIComponent(branchId)}/restaurant-layout${kind ? '/' + kind : ''}${id == null ? '' : '/' + encodeURIComponent(id)}${layout ? '/layout' : ''}`;
}
export const newRestaurantFloor = (sequence = 1) => ({id: null, name: `Piso ${sequence}`, code: `P${String(sequence).padStart(2, '0')}`, level_number: sequence, sort_order: sequence, background_color: FLOOR_BACKGROUND_COLORS[0], description: '', status: 'active'});
export const newRestaurantTable = (floor = null, sequence = 1) => ({id: null, service_floor_id: floor?.id ?? null, name: `Mesa ${String(sequence).padStart(2, '0')}`, code: `${floor?.code || 'P'}-M${String(sequence).padStart(2, '0')}`, station_type: 'table', capacity: 2, position_x: 10, position_y: 15, color: TABLE_COLORS[0], shape: 'round', description: '', status: 'active', has_active_session: false});
const text = value => String(value ?? '').trim();
const numeric = value => value === '' || value == null ? null : Number(value);
export function restaurantLayoutPayload(kind, form, layout = false) {
    if(!['floors', 'tables'].includes(kind) || (layout && kind !== 'tables')) throw new TypeError('El tipo de registro de la distribución no es válido.');
    if(kind === 'floors') return {name: text(form.name), code: text(form.code), level_number: numeric(form.level_number), sort_order: numeric(form.sort_order), background_color: form.background_color, description: text(form.description) || null, status: form.status};
    const position = {service_floor_id: form.service_floor_id ?? null, position_x: numeric(form.position_x), position_y: numeric(form.position_y), color: form.color, shape: form.shape};
    return layout ? position : {...position, name: text(form.name), code: text(form.code), station_type: form.station_type, capacity: numeric(form.capacity), description: text(form.description) || null, status: form.status};
}
const requestOptions = signal => ({signal, timeout: 20000, headers: {Accept: 'application/json'}});
export async function fetchBranchRestaurantLayout(branchId, signal, transport = axios) {
    const response = (await transport.get(branchRestaurantLayoutRoute(branchId), requestOptions(signal))).data;
    if(response?.bool !== true || String(response.data?.branch?.id) !== String(branchId) || !Array.isArray(response.data?.floors) || !Array.isArray(response.data?.tables) || !response.data.actions || !response.data.options) throw new Error('La respuesta de la distribución del restaurante no es válida.');
    return response.data;
}
export async function saveBranchRestaurantLayout(branchId, kind, form, signal, layout = false, transport = axios) {
    const id = form.id ?? null, route = branchRestaurantLayoutRoute(branchId, kind, id, layout), payload = restaurantLayoutPayload(kind, form, layout);
    const response = (await (id == null ? transport.post(route, payload, requestOptions(signal)) : transport.patch(route, payload, requestOptions(signal)))).data;
    if(response?.bool !== true || !validId(response.data?.id) || (id !== null && String(response.data.id) !== String(id))) throw new Error('La respuesta al guardar la distribución del restaurante no es válida.');
    return response;
}
