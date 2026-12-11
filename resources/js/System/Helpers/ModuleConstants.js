/**
 * Etiquetas y variantes visuales de los estados de System.
 */

// Estados comunes
const STATUS = {
    ACTIVE: "active",
    INACTIVE: "inactive",
    PENDING: "pending",
    CANCELED: "canceled",
    SENT: "sent",
    FAILED: "failed",
    MAINTENANCE: "maintenance",
    RETIRED: "retired"
};

const STATUS_LABELS = Object.freeze({
    [STATUS.ACTIVE]: "Activo",
    [STATUS.INACTIVE]: "Inactivo",
    [STATUS.PENDING]: "Pendiente",
    [STATUS.CANCELED]: "Anulado",
    [STATUS.SENT]: "Enviado",
    [STATUS.FAILED]: "Fallido",
    [STATUS.MAINTENANCE]: "En mantenimiento",
    [STATUS.RETIRED]: "Retirado",
    approved: "Aprobado",
    closed: "Cerrado",
    completed: "Completado",
    confirmed: "Confirmado",
    draft: "Borrador",
    expired: "Vencido",
    finalized: "Finalizado",
    in_progress: "En curso",
    open: "Abierto",
    paid: "Pagado",
    rejected: "Rechazado",
    resolved: "Resuelto",
    suspended: "Suspendido"
});

export function getStatusLabel(status, formattedStatus) {
    const code = typeof status === "string" ? status.trim().toLowerCase() : "";
    const label = typeof formattedStatus === "string" ? formattedStatus.trim() : "";
    if(label && label.toLowerCase() !== code) return label;
    if(!code) return "Sin estado";

    return Object.hasOwn(STATUS_LABELS, code) ? STATUS_LABELS[code] : "Estado desconocido";
}

/**
 * Modificador visual para .fg-badge--{valor} (estándar de plataforma).
 * Valores: success | info | warning | danger | primary | secondary | neutral | dark
 */
const STATUS_BADGE_VARIANTS = {
    [STATUS.ACTIVE]: "success",
    [STATUS.INACTIVE]: "warning",
    [STATUS.PENDING]: "warning",
    [STATUS.CANCELED]: "danger",
    [STATUS.SENT]: "success",
    [STATUS.FAILED]: "danger",
    [STATUS.MAINTENANCE]: "warning",
    [STATUS.RETIRED]: "danger"
};

/** Membresías en tracking: inactive como primary (no danger). */
export const STATUS_BADGE_CUSTOM_SUBSCRIPTION = {
    inactive: "primary"
};

/** Asistencias en timeline de cliente. */
export const STATUS_BADGE_CUSTOM_ATTENDANCE_TIMELINE = {
    active: "success",
    finalized: "primary",
    canceled: "danger",
    inactive: "warning"
};

/** Libro de reclamos (códigos de estado). */
export const STATUS_BADGE_CUSTOM_BOOK_COMPLAINTS = {
    in_progress: "primary",
    resolved: "success",
    pending: "danger"
};

/** Activos en mantenimiento — variante primary (detalle). */
export const STATUS_BADGE_CUSTOM_ASSET_MAINTENANCE_PRIMARY = {
    maintenance: "primary"
};

const BADGE_MODIFIERS_ALLOWED = new Set([
    "success",
    "info",
    "warning",
    "danger",
    "primary",
    "secondary",
    "neutral",
    "dark"
]);

/**
 * Variante visual del indicador de estado.
 * @param {string} status — clave de estado (p. ej. STATUS.ACTIVE)
 * @param {Record<string, string>} customVariants — mapa estado → modificador permitido
 * @returns {string}
 */
function getStatusBadgeVariant(status, customVariants) {
    const variants = {...STATUS_BADGE_VARIANTS, ...customVariants};
    const raw = variants[status];

    return typeof raw === "string" && BADGE_MODIFIERS_ALLOWED.has(raw) ? raw : "secondary";
}

export function getStatusLabelClasses(status, customVariants = {}) {
    const variant = getStatusBadgeVariant(status, customVariants);
    const statusClass = String(status ?? "unknown")
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9_-]+/g, "-")
        .replace(/^-+|-+$/g, "") || "unknown";

    return [
        "fg-badge",
        `fg-status-${statusClass}`,
        `fg-badge--${variant}`
    ];
}

