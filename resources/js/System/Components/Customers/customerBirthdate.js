export const CUSTOMER_BIRTHDATE_HELP = "Opcional. Hoy o una fecha anterior.";

function leapYear(year) {
    return year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
}

function monthLength(year, month) {
    return [31, leapYear(year) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][month - 1] ?? 0;
}

function dateParts(value) {
    if(typeof value !== "string") return null;
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
    if(!match) return null;
    const [year, month, day] = match.slice(1).map(Number);
    return year >= 1 && month >= 1 && month <= 12 && day >= 1 && day <= monthLength(year, month)
        ? {year, month, day} : null;
}

export function isIsoCalendarDate(value) {
    return Boolean(dateParts(value));
}

function isoDate({year, month, day}) {
    return `${String(year).padStart(4, "0")}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
}

function previousDate({year, month, day}) {
    if(day > 1) return {year, month, day: day - 1};
    if(month > 1) return {year, month: month - 1, day: monthLength(year, month - 1)};
    return year > 1 ? {year: year - 1, month: 12, day: 31} : null;
}

/** Only the server's business calendar supplies today/cutoff; never infer browser UTC. */
export function customerBirthdateMaxDate(policy = {}) {
    const maximum = dateParts(policy?.maxDate);
    if(maximum) return isoDate(maximum);

    const today = dateParts(policy?.today);
    if(today) return isoDate(today);

    const exclusive = dateParts(policy?.beforeDate);
    if(!exclusive) return "";
    const lastAllowedDate = previousDate(exclusive);
    return lastAllowedDate ? isoDate(lastAllowedDate) : "";
}

export function validateCustomerBirthdate(value, policy = {}) {
    if(value === null || value === undefined || value === "") return null;
    if(!dateParts(value)) return "Ingresa una fecha válida.";

    const maximum = customerBirthdateMaxDate(policy);
    return maximum && value > maximum ? "La fecha no puede ser futura." : null;
}
