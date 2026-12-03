const unsafeParts = new Set(["__proto__", "prototype", "constructor"]);

export function isSafeValidationField(field) {
    return typeof field === "string" && Boolean(field.trim()) && !field.split(".").some(part => unsafeParts.has(part));
}

function ownText(object, key) {
    return Object.prototype.hasOwnProperty.call(object ?? {}, key) && typeof object[key] === "string" ? object[key].trim() : "";
}

export function validationField(field, aliases = {}) {
    if(!isSafeValidationField(field)) return "";
    const prefix = Object.keys(aliases ?? {}).filter(key => isSafeValidationField(key) && (field === key || field.startsWith(key + ".")))
        .sort((left, right) => right.length - left.length)[0];
    const alias = prefix ? ownText(aliases, prefix) : "";
    const result = alias ? alias + field.slice(prefix.length) : field;
    return isSafeValidationField(result) ? result : "";
}

function fieldLabel(field, labels = {}) {
    const wildcard = field.replace(/\.\d+(?=\.|$)/g, ".*");
    return ownText(labels, field) || ownText(labels, wildcard) || ownText(labels, field.split(".")[0]);
}

/** Remove a known descriptive prefix, never arbitrary text before a colon (URLs, times, references). */
export function normalizeValidationMessage(message, knownLabels = []) {
    const text = typeof message === "string" ? message.trim() : typeof message === "number" ? String(message) : "";
    if(!text) return "";
    const normalizedText = text.normalize("NFC");
    const labels = typeof knownLabels === "string" ? [knownLabels] : Array.isArray(knownLabels) ? knownLabels : Object.values(knownLabels ?? {});
    for(const label of labels.filter(value => typeof value === "string" && value.trim()).sort((left, right) => right.length - left.length)) {
        const prefix = label.trim().normalize("NFC") + ":";
        if(normalizedText.toLocaleLowerCase("es").startsWith(prefix.toLocaleLowerCase("es"))) return normalizedText.slice(prefix.length).trim();
    }
    return text;
}

function escapeValidationPattern(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

/** Compact only known wrappers when the same field's label is already visible. */
export function formatValidationDetail(message, label = "") {
    const original = normalizeValidationMessage(message);
    const name = typeof label === "string" ? label.trim().normalize("NFC") : "";
    if(!original || !name) return original;
    const normalized = original.normalize("NFC");
    const text = normalizeValidationMessage(normalized, [name]);
    const target = escapeValidationPattern(name);
    const matches = pattern => new RegExp(pattern, "iu").exec(text);

    if(matches(`^Completa «${target}»\\.$`)) return "Completa este dato.";
    const required = matches(`^Ingresa (?:el|la) ${target}( o usa Generar)?\\.$`);
    if(required) return `Completa este dato${required[1] || ""}.`;
    if(matches(`^Ingresa el nombre (?:del|de la) ${target} o borra su celular\\.$`)) return "Completa el nombre o borra su celular.";
    if(matches(`^Selecciona (?:el|la) ${target}\\.$`)) return "Selecciona una opción.";
    if(matches(`^Ingresa (?:un|una) ${target} (?:válido|válida)\\.$`)) return "Ingresa un valor válido.";
    if(matches(`^Selecciona (?:un|una) ${target} disponible o deja el campo sin seleccionar\\.$`)) return "Selecciona una opción disponible o deja el campo sin seleccionar.";

    const condition = "(?:debe|deben|no debe|no deben|requiere|requieren|ya está|es|no es|son|no son)(?=\\s|[.!?]|$)";
    const subject = matches(`^(?:El campo|El|La|Los|Las) ${target}\\s+(${condition}[\\s\\S]*)$`);
    if(subject) return subject[1].charAt(0).toLocaleUpperCase("es") + subject[1].slice(1);

    // Only ValidationHelpers' fallback prompts: arbitrary actions, examples and URLs stay literal.
    const number = "[+-]?(?:\\d+(?:[.,]\\d+)?|\\.\\d+)(?:e[+-]?\\d+)?";
    const entry = `Ingresa (?:un correo electrónico válido|una dirección web válida|una dirección IP válida|un número válido|${number} o más|${number} o menos|al menos ${number} caracteres)`;
    const usage = `Usa ${number} caracteres o menos`;
    const context = matches(`^(${entry}|${usage}) en «${target}»\\.$`);
    if(context) return context[1] + ".";
    return text !== normalized ? text : original;
}

function messageList(value, depth = 0) {
    if(depth > 8) return [];
    if(Array.isArray(value)) return value.flatMap(message => messageList(message, depth + 1));
    if(value && typeof value === "object") return messageList(value.message, depth + 1);
    const message = normalizeValidationMessage(value);
    return message ? [message] : [];
}

function errorEntries(errors, prefix = "", depth = 0) {
    if(!errors || typeof errors !== "object" || depth > 8) return [];
    if(Array.isArray(errors) && errors.every(error => error && typeof error === "object" && (error.field || error.key))) {
        return errors.map(error => [String(error.field || error.key), error.message]);
    }
    return Object.entries(errors).flatMap(([key, value]) => {
        const field = prefix ? prefix + "." + key : key;
        if(!isSafeValidationField(field)) return [];
        const nestedObject = value && !Array.isArray(value) && typeof value === "object" && !Object.prototype.hasOwnProperty.call(value, "message");
        const isRow = item => item && typeof item === "object" && !Array.isArray(item) && !Object.prototype.hasOwnProperty.call(item, "message");
        const nestedRows = Array.isArray(value) && value.some(item => isRow(item) && Object.keys(item).length)
            && value.every(item => item == null || isRow(item));
        if(nestedObject || nestedRows) {
            return errorEntries(value, field, depth + 1);
        }
        return [[field, value]];
    });
}

/** One actionable message per field; canonical field keys remain internal focus targets. */
export function getValidationIssues(errors = {}, labels = {}, aliases = {}, {compact = false} = {}) {
    const seen = new Set();
    return errorEntries(errors).flatMap(([originalField, values]) => {
        const field = validationField(originalField, aliases);
        if(!field || seen.has(field)) return [];
        const ownLabels = [...new Set([fieldLabel(originalField, labels), fieldLabel(field, labels)])].filter(Boolean);
        const baseLabel = ownLabels[0] || "";
        const row = originalField.match(/\.(\d+)(?=\.|$)/)?.[1];
        const label = (baseLabel || "Otro dato") + (row === undefined ? "" : ` · fila ${Number(row) + 1}`);
        let message = messageList(values).map(value => {
            const text = normalizeValidationMessage(value, ownLabels);
            return compact ? ownLabels.reduce((detail, name) => formatValidationDetail(detail, name), text) : text;
        }).find(Boolean);
        if(!message) return [];
        if(!baseLabel && (originalField.includes("_") || originalField.includes(".")) && message.includes(originalField)) message = "Revisa este dato e intenta nuevamente.";
        seen.add(field);
        return [{field, label, message}];
    });
}

/** Keep the existing errors[field] array contract, including nested server errors and aliases. */
export function normalizeValidationErrors(errors = {}, labels = {}, aliases = {}) {
    const result = {};
    for(const [originalField, values] of errorEntries(errors)) {
        const field = validationField(originalField, aliases);
        if(!field) continue;
        const ownLabels = [fieldLabel(originalField, labels), fieldLabel(field, labels)].filter(Boolean);
        const messages = messageList(values).map(message => normalizeValidationMessage(message, ownLabels)).filter(Boolean);
        const previous = Object.prototype.hasOwnProperty.call(result, field) ? result[field] : [];
        if(messages.length) result[field] = [...new Set([...previous, ...messages])];
    }
    return result;
}

/** Call after opening the field's tab/disclosure and waiting for Vue's nextTick. */
export function focusValidationField(root, field) {
    const element = root?.$el ?? root;
    if(!element?.querySelectorAll || !isSafeValidationField(field)) return false;
    const roots = [element, ...element.querySelectorAll("[data-validation-field]")];
    const wrapper = roots.find(candidate => candidate.dataset?.validationField === field);
    if(!wrapper) return false;

    const canFocus = candidate => !candidate.disabled && candidate.type !== "hidden"
        && candidate.getAttribute?.("aria-disabled") !== "true"
        && !candidate.closest?.("[hidden], [inert], [aria-hidden='true']")
        && (typeof candidate.getClientRects !== "function" || candidate.getClientRects().length > 0);
    // Select labels can contain auxiliary buttons; prefer the actual editing control.
    const primary = "input, select, textarea";
    const fallback = "[role='combobox'][tabindex]:not([tabindex='-1']), button, [tabindex]:not([tabindex='-1'])";
    const candidates = [
        ...(wrapper.matches?.(primary) ? [wrapper] : []),
        ...wrapper.querySelectorAll(primary),
        ...(wrapper.matches?.(fallback) ? [wrapper] : []),
        ...wrapper.querySelectorAll(fallback),
        // A read-only reference can opt into error navigation without adding a Tab stop.
        ...(wrapper.hasAttribute?.("tabindex") ? [wrapper] : [])
    ];
    const control = candidates.find(canFocus);
    if(!control) return false;
    control.focus({preventScroll: true});
    control.scrollIntoView?.({block: "nearest", inline: "nearest"});
    return true;
}
