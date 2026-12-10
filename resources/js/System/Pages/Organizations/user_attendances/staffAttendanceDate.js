const timezone = "America/Lima";
const dateFormatter = new Intl.DateTimeFormat("es-PE", {
    timeZone: timezone, dateStyle: "short", timeStyle: "short", hourCycle: "h23",
});
const inputFormatter = new Intl.DateTimeFormat("es-PE", {
    timeZone: timezone, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23",
});

function attendanceInstant(value) {
    if(!value) return null;
    // Legacy values without an offset already carry the application's Lima civil time.
    const local = typeof value === "string" && /^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/.test(value);
    const date = new Date(local ? `${value.replace(" ", "T")}-05:00` : value);
    return Number.isFinite(date.getTime()) ? date : null;
}

export function formatStaffAttendanceDateTime(value) {
    const date = attendanceInstant(value);
    return date ? dateFormatter.format(date) : "—";
}

export function staffAttendanceDateTimeInputValue(value) {
    const date = attendanceInstant(value);
    if(!date) return "";
    const {year, month, day, hour, minute} = Object.fromEntries(inputFormatter.formatToParts(date).map(part => [part.type, part.value]));
    return `${year}-${month}-${day}T${hour}:${minute}`;
}
