const limaExpiryFormatter = new Intl.DateTimeFormat("es-PE", {
    timeZone: "America/Lima",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hourCycle: "h23"
});

export function formatAttendanceExpiry(date) {
    return Number.isFinite(date.getTime()) ? limaExpiryFormatter.format(date) : "";
}
