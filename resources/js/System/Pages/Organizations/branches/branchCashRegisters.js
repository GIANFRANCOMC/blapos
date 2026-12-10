import axios from 'axios';

export function branchCashRegisterRoute(branchId, registerId = null) {
    if(!/^[1-9]\d{0,19}$/.test(String(branchId)) || (registerId !== null && !/^[1-9]\d{0,19}$/.test(String(registerId)))) throw new TypeError('La sucursal o la caja no son válidas.');
    return `/branches/${encodeURIComponent(branchId)}/cash-registers${registerId === null ? '' : '/' + encodeURIComponent(registerId)}`;
}
export const newBranchCashRegister = () => ({id: null, code: '', name: '', is_main: false, status: 'active', has_open_session: false});
export function branchCashRegisterPayload(form) {
    return {code: String(form.code || '').trim() || null, name: String(form.name || '').trim(), is_main: form.is_main === true, status: form.status};
}
const options = signal => ({signal, timeout: 20000, headers: {Accept: 'application/json'}});
export async function fetchBranchCashRegisters(branchId, signal, transport = axios) {
    const response = (await transport.get(branchCashRegisterRoute(branchId), options(signal))).data;
    if(response?.bool !== true || String(response.data?.branch?.id) !== String(branchId) || !Array.isArray(response.data?.records) || !response.data.actions) throw new Error('La respuesta de las cajas de la sucursal no es válida.');
    return response.data;
}
export async function saveBranchCashRegister(branchId, form, signal, transport = axios) {
    const route = branchCashRegisterRoute(branchId, form.id ?? null), payload = branchCashRegisterPayload(form);
    const response = (await (form.id == null ? transport.post(route, payload, options(signal)) : transport.patch(route, payload, options(signal)))).data;
    if(response?.bool !== true || !/^[1-9]\d{0,19}$/.test(String(response.data?.id)) || (form.id != null && String(response.data.id) !== String(form.id))) throw new Error('La respuesta al guardar la caja no es válida.');
    return response;
}
