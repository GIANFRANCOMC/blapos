import axios from "axios";

export const inventoryCountKey = row => `${row.warehouse_id}:${row.item_id}`;
export const hasCountedQuantity = value => value !== null && value !== undefined && value !== "";

export function inventoryCountEntry(row) {
    return {
        warehouse_id: row.warehouse_id,
        item_id: row.item_id,
        system_quantity: row.system_quantity,
        counted_quantity: row.counted_quantity,
        observation: row.observation || null
    };
}

export function inventoryCountDrafts(rows, drafts) {
    return Object.fromEntries(rows.flatMap(row => {
        const key = inventoryCountKey(row);
        const draft = drafts[key];
        return draft && draft.system_quantity === row.system_quantity ? [[key, draft]] : [];
    }));
}

export async function requestInventoryCount({routes, action, sessionId, cursor = null, pendingOnly = false, data, signal}, transport = axios) {
    const path = routes?.[action];
    if(typeof path !== "string" || !path.includes("__SESSION__") || !/^[1-9]\d*$/.test(String(sessionId))) {
        throw new Error("La ruta del conteo de inventario no está disponible.");
    }

    const response = await transport({
        method: {page: "GET", save: "PUT", fill: "POST"}[action],
        url: path.replace("__SESSION__", encodeURIComponent(sessionId)),
        ...(action === "page" ? {params: {pending_only: pendingOnly ? 1 : 0, ...(cursor ? {cursor} : {})}, timeout: 20000} : {data}),
        headers: {Accept: "application/json"},
        signal
    });
    const result = response.data?.data;
    const isProgress = Number.isSafeInteger(result?.total) && Number.isSafeInteger(result?.counted)
        && result.total >= result.counted && result.counted >= 0;
    if(response.data?.bool !== true || !isProgress || (action === "page" && !Array.isArray(result.data))) {
        throw new Error("La respuesta del conteo de inventario no es válida.");
    }
    return result;
}
