import axios from 'axios';
import {DEFAULT_TABLE_COLOR, FLOOR_BACKGROUND_COLORS} from '../../../../Shared/restaurantLayout.js';

const validId = value => /^[1-9]\d{0,19}$/.test(String(value));
const RECORD_ROUTES = {
    floors: {update: 'updateFloor', parameter: '{floorId}'},
    areas: {update: 'updateArea', parameter: '{areaId}'},
    tables: {update: 'updateTable', parameter: '{tableId}'}
};

export function branchRestaurantLayoutRoute(routes, branchId, kind = null, id = null, layout = false) {
    if(!validId(branchId) || (kind !== null && !Object.hasOwn(RECORD_ROUTES, kind)) || (id !== null && (!validId(id) || kind === null)) || (layout && (kind !== 'tables' || id === null))) {
        throw new TypeError('El contexto de la distribución del restaurante no es válido.');
    }

    const record = RECORD_ROUTES[kind];
    const key = id === null ? (kind ?? 'list') : (layout ? 'tableLayout' : record.update);
    const template = routes?.[key];
    if(typeof template !== 'string' || !template.includes('{branchId}') || (id !== null && !template.includes(record.parameter))) {
        throw new TypeError('La ruta de la distribución del restaurante no está disponible.');
    }

    let path = template.replace('{branchId}', String(branchId));
    if(id !== null) path = path.replace(record.parameter, String(id));
    if(!/^\/[a-z0-9-]+(?:\/[a-z0-9-]+)*$/.test(path)) throw new TypeError('La ruta de la distribución del restaurante no es válida.');
    return path;
}
export const newRestaurantFloor = (sequence = 1) => ({id: null, name: `Piso ${sequence}`, code: `P${String(sequence).padStart(2, '0')}`, level_number: sequence, sort_order: sequence, background_color: FLOOR_BACKGROUND_COLORS[0], description: '', status: 'active'});
export function newRestaurantArea(floor, sequence = 1) {
    return {id: null, service_floor_id: floor.id, name: '', code: `A${String(sequence).padStart(2, '0')}`, sort_order: sequence, description: '', status: 'active'};
}
export function newRestaurantTable(floor = null, sequence = 1, color = DEFAULT_TABLE_COLOR, area = null) {
    const suffix = String(sequence).padStart(2, '0');
    return {
        id: null,
        service_floor_id: floor?.id ?? null,
        service_floor_area_id: area?.id ?? null,
        name: `Mesa ${suffix}`,
        code: `${floor?.code || 'P'}-M${suffix}`,
        station_type: 'table',
        capacity: 2,
        position_x: 10,
        position_y: 15,
        color,
        shape: 'round',
        material: 'wood',
        description: '',
        status: 'active',
        has_active_session: false
    };
}
const text = value => String(value ?? '').trim();
const numeric = value => value === '' || value == null ? null : Number(value);
export function restaurantLayoutPayload(kind, form, layout = false) {
    if(!Object.hasOwn(RECORD_ROUTES, kind) || (layout && kind !== 'tables')) throw new TypeError('El tipo de registro de la distribución no es válido.');
    if(kind === 'floors') return {name: text(form.name), code: text(form.code), level_number: numeric(form.level_number), sort_order: numeric(form.sort_order), background_color: form.background_color, description: text(form.description) || null, status: form.status};
    if(kind === 'areas') return {service_floor_id: form.service_floor_id, name: text(form.name), code: text(form.code), sort_order: numeric(form.sort_order), description: text(form.description) || null, status: form.status};
    const position = {service_floor_id: form.service_floor_id ?? null, position_x: numeric(form.position_x), position_y: numeric(form.position_y), color: form.color, shape: form.shape};
    return layout ? position : {...position, service_floor_area_id: form.service_floor_area_id ?? null, name: text(form.name), code: text(form.code), station_type: form.station_type, capacity: numeric(form.capacity), material: form.material, description: text(form.description) || null, status: form.status};
}
const requestOptions = signal => ({signal, timeout: 20000, headers: {Accept: 'application/json'}});
export async function fetchBranchRestaurantLayout(branchId, signal, routes, transport = axios) {
    const response = (await transport.get(branchRestaurantLayoutRoute(routes, branchId), requestOptions(signal))).data;
    if(response?.bool !== true || String(response.data?.branch?.id) !== String(branchId) || !Array.isArray(response.data?.floors) || !Array.isArray(response.data?.areas) || !Array.isArray(response.data?.tables) || !response.data.actions || !response.data.options) throw new Error('La respuesta de la distribución del restaurante no es válida.');
    return response.data;
}
export async function saveBranchRestaurantLayout(branchId, kind, form, signal, layout, routes, transport = axios) {
    const id = form.id ?? null, route = branchRestaurantLayoutRoute(routes, branchId, kind, id, layout), payload = restaurantLayoutPayload(kind, form, layout);
    const response = (await (id == null ? transport.post(route, payload, requestOptions(signal)) : transport.patch(route, payload, requestOptions(signal)))).data;
    if(response?.bool !== true || !validId(response.data?.id) || (id !== null && String(response.data.id) !== String(id))) throw new Error('La respuesta al guardar la distribución del restaurante no es válida.');
    return response;
}
