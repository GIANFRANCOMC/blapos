import {isSafeValidationField, validationField} from "./ValidationFeedback.js";
import {countTextLength} from "./TextLength.js";

export const FORM_VALIDATION_UNAVAILABLE = "No se pudo preparar la validación. Actualiza la configuración para continuar.";

const own = (object, key) => Object.prototype.hasOwnProperty.call(object ?? {}, key);
const record = value => value && typeof value === "object" && !Array.isArray(value);
const positiveInteger = value => ["number", "string"].includes(typeof value) && Number.isSafeInteger(Number(value)) && Number(value) > 0 ? Number(value) : null;

function dateTimeTimestamp(value) {
    if(typeof value !== "string" || !/^\d{4}-\d\d-\d\dT\d\d:\d\d(?::\d\d)?$/.test(value)) return NaN;
    // Compare civil date and time independently of the browser's time zone.
    const seconds = value.length === 16 ? `${value}:00` : value;
    const date = new Date(`${seconds}Z`);
    return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 19) === seconds ? date.getTime() : NaN;
}

function dateRule(value, definition) {
    if(typeof value !== "string" || !/^\d{4}-\d\d-\d\d(?:T\d\d:\d\d(?::\d\d)?)?$/.test(value)) return "date";
    const day = value.slice(0, 10);
    const iso = new Date(`${day}T00:00:00Z`);
    if(!Number.isFinite(iso.getTime()) || iso.toISOString().slice(0, 10) !== day || !Number.isFinite(Date.parse(value))) return "date";
    if(definition.dateTime && !Number.isFinite(dateTimeTimestamp(value))) return "date";
    if(definition.minDate && value < definition.minDate) return "minDate";
    if(definition.maxDate && value > definition.maxDate) return "maxDate";
    return null;
}

function lastDayInSpan(first, days) {
    if(typeof first !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(first) || dateRule(first, {})) return undefined;
    const last = new Date(`${first}T00:00:00Z`);
    last.setUTCDate(last.getUTCDate() + days - 1);
    return last.getUTCFullYear() > 9999 || !Number.isFinite(last.getTime()) ? "9999-12-31" : last.toISOString().slice(0, 10);
}

function selectedValue(value, definition) {
    return record(value) && own(value, "code") && (definition.type === "integer" || definition.allowedValues)
        ? value.code : value;
}

function empty(value) {
    return value === null || value === undefined || (typeof value === "string" && value.trim() === "");
}

function message(definition, key, replacements = {}) {
    const copy = definition.messages?.[key];
    if(typeof copy !== "string" || !copy.trim()) return "Revisa este dato e intenta nuevamente.";
    return copy.replace(/:(min|max|length)\b/g, (token, name) => replacements[name] === undefined ? token : String(replacements[name]));
}

function supported(definition, fields, formats) {
    if(!record(definition) || typeof definition.required !== "boolean" || typeof definition.nullable !== "boolean"
        || !["string", "integer", "number", "date", "boolean", "array"].includes(definition.type)) return false;
    if(definition.format !== undefined && !["email", "digits", "date", "url", "uuid"].includes(definition.format)) return false;
    if(definition.format === "date" && definition.type !== "date") return false;
    if(definition.maxLength !== undefined && (!Number.isSafeInteger(definition.maxLength) || definition.maxLength < 1)) return false;
    if(definition.minLength !== undefined && (!positiveInteger(definition.minLength) || definition.maxLength && definition.minLength > definition.maxLength)) return false;
    if(["minItems", "maxItems"].some(key => definition[key] !== undefined && (definition.type !== "array" || !positiveInteger(definition[key])))) return false;
    if(["min", "max"].some(key => definition[key] !== undefined && (!["integer", "number"].includes(definition.type)
        || !["number", "string"].includes(typeof definition[key]) || definition[key] === "" || !Number.isFinite(Number(definition[key]))))) return false;
    if(definition.regex !== undefined) {
        if(typeof definition.regex !== "string") return false;
        try { new RegExp(definition.regex, "u"); } catch { return false; }
    }
    if(["sameAs", "after", "afterOrEqual"].some(key => definition[key] !== undefined && (!isSafeValidationField(definition[key]) || !own(fields, definition[key])))) return false;
    if(definition.dateTime !== undefined && (definition.type !== "date" || typeof definition.dateTime !== "boolean")) return false;
    if(definition.after !== undefined && (!definition.dateTime || !fields[definition.after]?.dateTime)) return false;
    if(definition.maxSpanDays !== undefined && (definition.type !== "date" || !definition.afterOrEqual || !positiveInteger(definition.maxSpanDays))) return false;
    if(definition.lengthUnit !== undefined && !["codePoint", "utf16"].includes(definition.lengthUnit)) return false;
    if(definition.maxLength !== undefined && definition.type === "string" && definition.lengthUnit === undefined) return false;
    if(definition.allowedValues !== undefined && (!Array.isArray(definition.allowedValues) || !definition.allowedValues.length || definition.allowedValues.some(value => typeof value !== "string"))) return false;
    if(definition.requiredWith !== undefined && (!Array.isArray(definition.requiredWith) || definition.requiredWith.some(field => !isSafeValidationField(field) || !own(fields, field) || !record(fields[field])))) return false;
    if(definition.lengthSource !== undefined && typeof definition.lengthSource !== "string") return false;
    if(definition.messages !== undefined && (!record(definition.messages) || Object.values(definition.messages).some(value => typeof value !== "string"))) return false;
    if(definition.type === "date" && ["minDate", "maxDate"].some(key => definition[key] !== undefined && (formats.date ?? dateRule)(definition[key], definition))) return false;
    return true;
}

/** Project a server DTO once for attributes, counters and validation; never add local business limits. */
export function projectFormValidationContract({contract, expectedFields = [], aliases = {}, values = {}, lengthSources = {}, formats = {}} = {}) {
    const blankFields = Object.fromEntries(expectedFields.map(field => [validationField(field, aliases), {attrs: {disabled: true, maxlength: null, showCharCounter: false}, required: false}]));
    const unavailable = () => ({ready: false, error: FORM_VALIDATION_UNAVAILABLE, fields: blankFields, rules: {}});
    if(contract?.version !== 1 || !record(contract.fields) || !expectedFields.length) return unavailable();
    const definitions = contract.fields;
    if(expectedFields.some(field => !isSafeValidationField(field) || !own(definitions, field) || !supported(definitions[field], definitions, formats))) return unavailable();
    if(Object.entries(definitions).some(([field, definition]) => !expectedFields.includes(field) && definition?.required)) return unavailable();

    const fields = {}, rules = {};
    for(const apiField of expectedFields) {
        const definition = definitions[apiField];
        const field = validationField(apiField, aliases);
        if(!field) return unavailable();
        let minLength = definition.minLength;
        let maxLength = definition.maxLength;
        if(definition.lengthSource) {
            if(!own(lengthSources, definition.lengthSource)) return unavailable();
            const source = lengthSources[definition.lengthSource];
            if(source != null) {
                minLength = positiveInteger(source.min_length);
                maxLength = positiveInteger(source.max_length);
                if(!minLength || !maxLength || minLength > maxLength) return unavailable();
            }
        }
        const read = key => selectedValue(values[validationField(key, aliases)], definitions[key]);
        const firstDay = definition.afterOrEqual ? read(definition.afterOrEqual) : undefined;
        const lastDay = definition.maxSpanDays ? lastDayInSpan(firstDay, definition.maxSpanDays) : undefined;
        const earlierTime = definition.after ? dateTimeTimestamp(read(definition.after)) : NaN;
        const nextMinute = Number.isFinite(earlierTime) ? new Date((Math.floor(earlierTime / 60_000) + 1) * 60_000) : null;
        const earliestTime = nextMinute && nextMinute.getUTCFullYear() <= 9999 ? nextMinute.toISOString().slice(0, 16) : undefined;
        const related = (definition.requiredWith ?? []).some(key => !empty(read(key)));
        const required = definition.required || related;
        const messages = {...definition.messages};
        if(related && !definition.required && messages.requiredWith) messages.required = messages.requiredWith;
        if(minLength && maxLength && definition.messages?.exactLength && minLength === maxLength) {
            messages.minLength = messages.maxLength = message(definition, "exactLength", {length: minLength});
        }else if(minLength && maxLength && definition.messages?.lengthRange) {
            messages.minLength = messages.maxLength = message(definition, "lengthRange", {min: minLength, max: maxLength});
        }else {
            if(minLength) messages.minLength = message(definition, "minLength", {min: minLength, max: maxLength});
            if(maxLength) messages.maxLength = message(definition, "maxLength", {min: minLength, max: maxLength});
        }
        for(const key of ["min", "max", "minItems", "maxItems"]) {
            if(definition[key] !== undefined) messages[key] = message(definition, key, {min: definition.min ?? definition.minItems, max: definition.max ?? definition.maxItems});
        }
        const pattern = definition.regex ? new RegExp(definition.regex, "u") : null;
        const custom = raw => {
            const value = selectedValue(raw, definition);
            if(empty(value)) {
                if(required && (raw === null || raw === undefined || raw === "")) return null;
                if(required) return message({...definition, messages}, "required");
                return definition.nullable || raw === undefined ? null : message(definition, "type");
            }
            if(definition.type === "integer" && !(typeof value === "number" && Number.isInteger(value)) && !(typeof value === "string" && /^-?\d+$/.test(value))) return message(definition, "type");
            if(definition.type === "number" && !((typeof value === "number" || typeof value === "string") && Number.isFinite(Number(value)))) return message(definition, "type");
            if(definition.type === "string" && typeof value !== "string") return message(definition, "type");
            if(definition.type === "boolean" && ![true, false, 0, 1, "0", "1"].includes(value)) return message(definition, "type");
            if(definition.type === "array") {
                if(!Array.isArray(value)) return message(definition, "type");
                if(definition.minItems && value.length < definition.minItems) return messages.minItems;
                if(definition.maxItems && value.length > definition.maxItems) return messages.maxItems;
            }
            if(definition.allowedValues && !definition.allowedValues.includes(value)) return message(definition, "allowedValues");
            if(definition.format === "digits" && !/^[0-9]+$/.test(String(value))) return message(definition, "digits");
            if(definition.format === "uuid" && !/^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i.test(value)) return message(definition, "uuid");
            if(pattern && !pattern.test(String(value))) {
                const length = countTextLength(value, definition.lengthUnit);
                if(minLength && length < minLength) return messages.minLength;
                if(maxLength && length > maxLength) return messages.maxLength;
                return message(definition, "regex");
            }
            if(definition.sameAs && value !== read(definition.sameAs)) return message(definition, "sameAs");
            if(definition.type === "date") {
                const failedRule = (formats.date ?? dateRule)(value, definition);
                if(failedRule) return message(definition, failedRule);
                if(definition.after && dateTimeTimestamp(value) <= earlierTime) return message(definition, "after");
                if(definition.afterOrEqual && !empty(firstDay) && value < firstDay) return message(definition, "afterOrEqual");
                if(lastDay && value > lastDay) return message(definition, "maxDate", {max: definition.maxSpanDays});
            }
            return null;
        };
        const rule = {contract: true, required, custom, messages, ...(definition.lengthUnit ? {lengthUnit: definition.lengthUnit} : {}),
            ...(["email", "url"].includes(definition.format) ? {[definition.format]: true} : {}),
            ...(minLength ? {minLength} : {}), ...(maxLength ? {maxLength} : {}),
            ...(definition.min !== undefined ? {min: definition.min} : {}), ...(definition.max !== undefined ? {max: definition.max} : {})};
        const attrs = {isRequired: required, maxlength: maxLength ?? null, ...(minLength ? {minlength: minLength} : {}), showCharCounter: Boolean(maxLength) && definition.showCharCounter !== false,
            ...(definition.lengthUnit ? {lengthUnit: definition.lengthUnit} : {}),
            ...(definition.type === "date" ? {min: definition.minDate ?? earliestTime ?? firstDay, max: definition.maxDate ?? lastDay} : {}),
            ...(definition.min !== undefined ? {min: definition.min, minValue: definition.min} : {}),
            ...(definition.max !== undefined ? {max: definition.max, maxValue: definition.max} : {})};
        fields[field] = {apiField, required, attrs, rule};
        rules[field] = rule;
    }
    const normalize = candidate => Object.fromEntries(Object.entries(candidate).map(([field, value]) => {
        if(!own(fields, field) || typeof value !== "string" || definitions[fields[field].apiField].trim === false) return [field, value];
        const trimmed = value.trim();
        return [field, trimmed === "" ? null : trimmed];
    }));
    return {ready: true, error: "", fields, rules, normalize};
}
