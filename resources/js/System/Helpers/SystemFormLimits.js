import {FORM_VALIDATION_UNAVAILABLE, projectFormValidationContract} from "../../Shared/FormValidationContract.js";
import {isSafeValidationField, validationField} from "../../Shared/ValidationFeedback.js";
import {bindTextLength} from "../../Shared/TextInputLength.js";
import {validateField} from "./ValidationHelpers.js";

const own = (value, field) => Object.prototype.hasOwnProperty.call(value ?? {}, field);
const unavailableField = {attrs: {disabled: true, maxlength: null, showCharCounter: false}, required: false};
const registry = () => globalThis.window?.systemFormLimits || {};

function limits(form) {
    const contract = registry()[form];
    return contract?.version === 1 && contract.fields && typeof contract.fields === "object" && !Array.isArray(contract.fields)
        && Object.keys(contract.fields).length ? contract.fields : null;
}

function definitions(form, field) {
    const fields = limits(form);
    if(!fields || !isSafeValidationField(field)) return {};
    const pattern = field.replace(/\.\d+(?=\.|$)/g, ".*");
    const definition = (own(fields, field) && fields[field]) || (own(fields, pattern) && fields[pattern]);
    if(!definition) return {};
    const result = {[field]: definition};
    for(const related of [...(definition.requiredWith || []), definition.sameAs, definition.after, definition.afterOrEqual]) {
        if(isSafeValidationField(related) && own(fields, related)) result[related] = fields[related];
    }
    return result;
}

function projection(fields, options = {}) {
    const expectedFields = Object.keys(fields);
    return projectFormValidationContract({contract: {version: 1, fields}, expectedFields, ...options});
}

export function systemFormReady(form) {
    const fields = limits(form);
    return Boolean(fields && projection(fields).ready);
}

/** Consume with v-bind on FG controls, including fields in repeated rows. */
export function systemFieldAttrs(form, field, options = {}) {
    const resolved = validationField(field, options.aliases);
    const result = projection(definitions(form, field), options).fields[resolved] || unavailableField;
    return result.attrs;
}

export function systemFormBound(form, field, bound = "maxLength") {
    const definition = definitions(form, field)[field];
    return own(definition, bound) ? definition[bound] : null;
}

export function bindSystemTextLimit(input, form, field) {
    const {maxlength, lengthUnit} = systemFieldAttrs(form, field);
    bindTextLength(input, maxlength, lengthUnit);
}

/** Keep validations that still belong to the editor, such as relations, selection checks, and dynamic policies. */
export function systemFormRules(form, rules = {}, options = {}) {
    const fields = Object.fromEntries(Object.entries(limits(form) || {}).filter(([name]) => !name.split(".").includes("*")));
    const projected = projection(fields, options);
    if(!projected.ready) return rules;

    const merged = {...rules};
    for(const [field, definition] of Object.entries(projected.fields)) {
        const existing = rules[field] || {};
        const published = fields[definition.apiField];
        const rule = definition.rule;
        const custom = value => rule.custom?.(value) || existing.custom?.(value) || null;
        merged[field] = {...existing, ...rule, custom, required: published.reflectRequired ? definition.required : (existing.required ?? definition.required),
            messages: {...existing.messages, ...rule.messages}};
    }
    return merged;
}

function read(values, path) {
    if(own(values, path)) return values[path];
    return path.split(".").reduce((current, segment) => own(current, segment) ? current[segment] : undefined, values);
}

function resolvePaths(values, pattern) {
    const segments = pattern.split(".");
    let paths = [""];
    for(const segment of segments) {
        if(segment !== "*") {
            paths = paths.map(path => path ? path + "." + segment : segment);
            continue;
        }
        paths = paths.flatMap(path => {
            const rows = path ? read(values, path) : values;
            return Array.isArray(rows) ? rows.map((_, index) => path ? path + "." + index : String(index)) : [];
        });
    }
    return paths;
}

/** Validate a copy and retain Laravel-style row keys for the existing error dialog. */
export function systemFormLimitErrors(form, values = {}, {aliases = {}, fields: selected, formats, lengthSources} = {}) {
    const fields = limits(form);
    if(!fields) return {_form: [FORM_VALIDATION_UNAVAILABLE]};

    const expanded = {};
    const candidate = {};
    for(const [pattern, definition] of Object.entries(fields)) {
        if(selected && !selected.includes(pattern)) continue;
        const local = validationField(pattern, aliases);
        if(!local) continue;
        for(const path of resolvePaths(values, local)) {
            const canonical = pattern.includes("*") ? path : pattern;
            expanded[canonical] = definition;
            candidate[path] = read(values, path);
        }
    }
    if(!Object.keys(expanded).length) return {};
    const result = projection(expanded, {aliases, values: candidate, formats, lengthSources});
    if(!result.ready) return {_form: [result.error]};

    const payload = result.normalize(candidate);
    const errors = {};
    for(const [field, rule] of Object.entries(result.rules)) {
        const issues = validateField(payload[field], rule);
        if(issues.length) errors[field] = issues;
    }
    return errors;
}
