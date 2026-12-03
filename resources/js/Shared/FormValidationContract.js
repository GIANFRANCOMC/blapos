import {isSafeValidationField, validationField} from "./ValidationFeedback.js";

export const FORM_VALIDATION_UNAVAILABLE = "No se pudo preparar la validación. Actualiza la configuración para continuar.";

const own = (object, key) => Object.prototype.hasOwnProperty.call(object ?? {}, key);
const record = value => value && typeof value === "object" && !Array.isArray(value);
const positiveInteger = value => ["number", "string"].includes(typeof value) && Number.isSafeInteger(Number(value)) && Number(value) > 0 ? Number(value) : null;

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
        || !["string", "integer", "date"].includes(definition.type)) return false;
    if(definition.format !== undefined && !["email", "digits", "date"].includes(definition.format)) return false;
    if(definition.format === "date" && definition.type !== "date") return false;
    if(definition.maxLength !== undefined && (!Number.isSafeInteger(definition.maxLength) || definition.maxLength < 1)) return false;
    if(definition.lengthUnit !== undefined && !["codePoint", "utf16"].includes(definition.lengthUnit)) return false;
    if(definition.maxLength !== undefined && definition.type === "string" && definition.lengthUnit === undefined) return false;
    if(definition.allowedValues !== undefined && (!Array.isArray(definition.allowedValues) || !definition.allowedValues.length || definition.allowedValues.some(value => typeof value !== "string"))) return false;
    if(definition.requiredWith !== undefined && (!Array.isArray(definition.requiredWith) || definition.requiredWith.some(field => !isSafeValidationField(field) || !own(fields, field) || !record(fields[field])))) return false;
    if(definition.lengthSource !== undefined && typeof definition.lengthSource !== "string") return false;
    if(definition.messages !== undefined && (!record(definition.messages) || Object.values(definition.messages).some(value => typeof value !== "string"))) return false;
    if(definition.type === "date" && (typeof formats.date !== "function" || !definition.maxDate || formats.date(definition.maxDate, definition))) return false;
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
        let minLength;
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
        const related = (definition.requiredWith ?? []).some(key => !empty(read(key)));
        const required = definition.required || related;
        const messages = {...definition.messages};
        if(related && !definition.required) messages.required = messages.requiredWith;
        if(minLength && maxLength && definition.messages?.exactLength && minLength === maxLength) {
            messages.minLength = messages.maxLength = message(definition, "exactLength", {length: minLength});
        }else if(minLength && maxLength && definition.messages?.lengthRange) {
            messages.minLength = messages.maxLength = message(definition, "lengthRange", {min: minLength, max: maxLength});
        }else {
            if(minLength) messages.minLength = message(definition, "minLength", {min: minLength, max: maxLength});
            if(maxLength) messages.maxLength = message(definition, "maxLength", {min: minLength, max: maxLength});
        }
        const custom = raw => {
            const value = selectedValue(raw, definition);
            if(empty(value)) {
                if(required && (raw === null || raw === undefined || raw === "")) return null;
                if(required) return message({...definition, messages}, "required");
                return definition.nullable || raw === undefined ? null : message(definition, "type");
            }
            if(definition.type === "integer" && !(typeof value === "number" && Number.isInteger(value)) && !(typeof value === "string" && /^-?\d+$/.test(value))) return message(definition, "type");
            if(definition.type === "string" && typeof value !== "string") return message(definition, "type");
            if(definition.allowedValues && !definition.allowedValues.includes(value)) return message(definition, "allowedValues");
            if(definition.format === "digits" && !/^[0-9]+$/.test(String(value))) return message(definition, "digits");
            if(definition.type === "date") {
                const failedRule = formats.date(value, definition);
                if(failedRule) return message(definition, failedRule);
            }
            return null;
        };
        const rule = {required, custom, messages, ...(definition.lengthUnit ? {lengthUnit: definition.lengthUnit} : {}), ...(definition.format === "email" ? {email: true} : {}), ...(minLength ? {minLength} : {}), ...(maxLength ? {maxLength} : {})};
        const attrs = {isRequired: required, maxlength: maxLength ?? null, showCharCounter: Boolean(maxLength), ...(definition.lengthUnit ? {lengthUnit: definition.lengthUnit} : {}), ...(definition.type === "date" ? {max: definition.maxDate} : {})};
        fields[field] = {apiField, required, attrs, rule};
        rules[field] = rule;
    }
    const normalize = candidate => Object.fromEntries(Object.entries(candidate).map(([field, value]) => {
        if(!own(fields, field) || typeof value !== "string") return [field, value];
        const trimmed = value.trim();
        return [field, trimmed === "" ? null : trimmed];
    }));
    return {ready: true, error: "", fields, rules, normalize};
}
