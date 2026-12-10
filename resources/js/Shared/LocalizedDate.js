const DATE = /^(\d{4})-(\d{2})-(\d{2})$/;
const MONTH = /^(\d{4})-(\d{2})$/;
const TIME = /^([0-9]{1,2}):([0-9]{2})(?::([0-9]{2})(?:\.([0-9]{1,3}))?)?$/;
const EPOCH = '1970-01-01';
const DAY = 86400000;

export function twoDigits(value) {
    return String(value).padStart(2, '0');
}

export function isoDate(year, month, day) {
    const prefix = String(year).padStart(4, '0') + '-' + twoDigits(month);

    return day === undefined ? prefix : prefix + '-' + twoDigits(day);
}

export function daysInMonth(year, month) {
    return civilDate(year, month + 1, 0).getUTCDate();
}

export function civilDate(year, month, day) {
    const date = new Date(0);
    date.setUTCFullYear(year, month - 1, day);

    return date;
}

function validDate(value) {
    const match = DATE.exec(value);
    if (!match) return false;

    const [, year, month, day] = match.map(Number);

    return year >= 1 && month >= 1 && month <= 12 && day >= 1 && day <= daysInMonth(year, month);
}

export function parseTime(value) {
    const match = TIME.exec(value);
    if (!match) return null;

    const [, hour, minute, second, fraction] = match;
    if (+hour > 23 || +minute > 59 || +second > 59) return null;

    const subsecond = fraction?.replace(/0+$/, '');
    const seconds = subsecond ? ':' + second + '.' + subsecond : second && second !== '00' ? ':' + second : '';

    return twoDigits(hour) + ':' + minute + seconds;
}

export function parseDateDraft(draft, type) {
    const value = String(draft ?? '').trim();
    if (!value) return '';

    if (type === 'month') {
        const localized = /^(\d{1,2})\/(\d{4})$/.exec(value);
        const month = localized ? isoDate(localized[2], localized[1]) : value;
        const match = MONTH.exec(month);

        return match && +match[1] >= 1 && +match[2] >= 1 && +match[2] <= 12 ? month : null;
    }

    const [dateDraft, timeDraft] = value.split(/[T ]+/);
    const localized = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(dateDraft);
    const date = localized ? isoDate(localized[3], localized[2], localized[1]) : dateDraft;
    if (!validDate(date)) return null;
    if (type === 'date') return dateDraft === value ? date : null;

    const time = parseTime(timeDraft);

    return time && value.split(/[T ]+/).length === 2 ? date + 'T' + time : null;
}

export function displayDate(value, type) {
    const [date, time] = String(value ?? '').split(/[T ]+/);
    const [year, month, day] = date.split('-');
    if (type === 'month' && MONTH.test(date)) return month + '/' + year;
    if (!DATE.test(date)) return String(value ?? '');

    return day + '/' + month + '/' + year + (time ? ' ' + time : '');
}

function dateNumber(value, type) {
    const [date, time] = value.split('T');
    const [year, month] = date.split('-').map(Number);
    if (type === 'month') return year * 12 + month;

    return type === 'date' ? Date.parse(date) / DAY : Date.parse(date + 'T' + time + 'Z');
}

export function dateValidity(draft, { type, min, max, step, required }) {
    const value = parseDateDraft(draft, type);
    if (value === null) return 'Ingresa un valor válido con el formato indicado.';
    if (!value) return required ? 'Completa este campo.' : '';

    const lower = parseDateDraft(min, type);
    const upper = parseDateDraft(max, type);
    const number = dateNumber(value, type);
    if (lower && number < dateNumber(lower, type)) return 'El valor mínimo es ' + displayDate(lower, type) + '.';
    if (upper && number > dateNumber(upper, type)) return 'El valor máximo es ' + displayDate(upper, type) + '.';
    if (step === 'any') return '';

    const defaultStep = type === 'datetime-local' ? 60 : 1;
    const interval = (+step > 0 ? +step : defaultStep) * (type === 'datetime-local' ? 1000 : 1);
    const epoch = type === 'month' ? EPOCH.slice(0, 7) : type === 'date' ? EPOCH : EPOCH + 'T00:00';
    const distance = (number - dateNumber(lower || epoch, type)) / interval;

    return Math.abs(distance - Math.round(distance)) > 0.000001 ? 'Selecciona un valor dentro del intervalo permitido.' : '';
}
