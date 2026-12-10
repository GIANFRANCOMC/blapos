export const tenantStatusLabels = Object.freeze({
    active: "Activo",
    inactive: "Inactivo",
    suspended: "Suspendido",
    maintenance: "Mantenimiento",
    provisioning: "En preparación",
    provisioning_failed: "Preparación fallida"
});

export function tenantStatusLabel(status, fallback = "Estado desconocido") {
    return Object.hasOwn(tenantStatusLabels, status) ? tenantStatusLabels[status] : fallback;
}
