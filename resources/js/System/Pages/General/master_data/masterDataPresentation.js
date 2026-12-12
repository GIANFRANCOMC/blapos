export const MASTER_SETTING_VALUE_TYPES = [
    {code: "string", label: "Texto"},
    {code: "boolean", label: "Booleano"},
    {code: "integer", label: "Entero"},
    {code: "decimal", label: "Decimal"},
    {code: "json", label: "JSON"}
];

const SCOPES = {sale: "Ventas", purchase: "Compras", both: "Ventas y compras"};
const PAYMENT_MODALITIES = {
    paid_now: "Pago al momento",
    cash_on_delivery: "Pago contra entrega",
    installments: "Pago en cuotas"
};
const SETTING_VALUES = {
    "customer_attendance.daily_limit_scope": {branch: "Por sucursal", company: "Por empresa"},
    "inventory.valuation_method": {weighted_average: "Promedio ponderado"},
    "subscriptions.overlap_policy": {allow: "Permitir", block: "Bloquear"},
    "sales.default_payment_modality": PAYMENT_MODALITIES,
    "purchases.default_payment_modality": PAYMENT_MODALITIES
};

function settingKey({group, key}) {
    return [group, key].filter(Boolean).join(".");
}

function humanizeKey(key) {
    const words = key?.replace(/[._-]+/g, " ").trim();
    return words ? words[0].toLocaleUpperCase("es-PE") + words.slice(1) : "Configuración";
}

export function settingValueLabel(record) {
    const {value, value_type: type} = record;
    if(value == null || value === "") return "Sin valor";

    const normalized = String(value).trim().toLowerCase();
    if(type === "boolean") {
        if(["true", "1", "yes", "on"].includes(normalized)) return "Sí";
        if(["false", "0", "no", "off"].includes(normalized)) return "No";
    }

    const labels = SETTING_VALUES[settingKey(record)];
    return labels && Object.hasOwn(labels, normalized) ? labels[normalized] : String(value);
}

export function masterDataRecordPresentation(resourceCode, record, settingLabels = {}) {
    const {name, description = "", code} = record;
    const base = {
        title: name || code || "Sin nombre",
        description: description || "",
        reference: name && code && name !== code ? code : "",
        value: "",
        details: []
    };

    switch(resourceCode) {
        case "company-settings": {
            const identifier = settingKey(record);
            const knownLabel = Object.hasOwn(settingLabels, identifier) ? settingLabels[identifier] : "";
            const type = MASTER_SETTING_VALUE_TYPES.find(({code}) => code === record.value_type)?.label;
            return {
                ...base,
                title: knownLabel || humanizeKey(record.key),
                reference: knownLabel ? "" : identifier,
                value: settingValueLabel(record),
                details: type ? [type] : []
            };
        }
        case "automatic":
            return {
                ...base,
                reference: "",
                value: settingValueLabel({...record, value_type: "boolean"}),
                details: [record.condition_label, record.source].filter(Boolean)
            };
        case "taxes": {
            const {rate, calculation_type: calculation, operation_type: operation} = record;
            return {
                ...base,
                value: rate == null ? "" : calculation === "percentage" ? `${rate}%` : `Monto fijo ${rate}`,
                details: [SCOPES[record.scope], operation === "subtraction" ? "Resta" : "Suma", record.is_required ? "Obligatorio" : "Opcional"].filter(Boolean)
            };
        }
        case "payment-methods":
            return {
                ...base,
                value: SCOPES[record.scope] || "",
                details: [record.requires_reference ? "Requiere referencia" : "Referencia opcional", record.sunat_code && `Código SUNAT ${record.sunat_code}`].filter(Boolean)
            };
        case "identity-documents": {
            const {min_length: min, max_length: max} = record;
            const length = min === max ? String(min) : `${min} a ${max}`;
            return {
                ...base,
                value: min != null && max != null ? `${length} ${length === "1" ? "carácter" : "caracteres"}` : "",
                details: [record.is_searchable ? "Permite consulta externa" : "Sin consulta externa"]
            };
        }
        case "currencies":
            return {
                ...base,
                title: record.singular_name || base.title,
                reference: record.singular_name ? code || "" : base.reference,
                value: record.sign || "",
                details: record.plural_name ? [record.plural_name] : []
            };
        case "document-types":
            return {...base, reference: "", value: code || ""};
        default:
            return base;
    }
}
