import {projectFormValidationContract} from "../../../../Shared/FormValidationContract.js";
import {normalizeNumber} from "../../../../Shared/Numbers.js";

const expectedFields = [
    "internal_code", "name", "description", "duration_value", "duration_type", "price", "min_price", "max_price",
    "price_includes_tax", "igv_exempt", "commission_type", "commission_value", "currency_id",
    "capacity_control_enabled", "capacity_limit", "expires_at", "attendance_limit_per_day", "benefits", "restrictions", "status"
];

export function splitSubscriptionText(value) {
    return String(value ?? "").split(",").map(part => part.trim()).filter(Boolean);
}

export function subscriptionValidationProjection(contract, draft = {}) {
    if(!contract?.fields || expectedFields.some(field => !contract.fields[field])) {
        return projectFormValidationContract({expectedFields});
    }
    const fields = {...contract.fields};
    const minimumPrice = normalizeNumber(draft.min_price) || 0;
    const maximumPrice = normalizeNumber(draft.max_price) || 0;
    if(minimumPrice > 0) {
        fields.price = {...fields.price, min: minimumPrice};
        fields.max_price = {...fields.max_price, min: minimumPrice};
    }
    if(maximumPrice > 0) {
        fields.price = {...fields.price, max: maximumPrice};
        fields.duration_value = {...fields.duration_value, max: maximumPrice};
    }
    if(draft.capacity_control_enabled) {
        fields.capacity_limit = {...fields.capacity_limit, required: true, nullable: false};
    }
    const values = {
        ...draft,
        currency_id: draft.currency?.code ?? draft.currency?.id ?? null,
        capacity_limit: draft.capacity_control_enabled ? draft.capacity_limit : null,
        commission_value: (draft.commission_type?.code ?? draft.commission_type) === "none" ? 0 : draft.commission_value,
        benefits: splitSubscriptionText(draft.benefits_text).join(", "),
        restrictions: splitSubscriptionText(draft.restrictions_text).join(", ")
    };
    const projection = projectFormValidationContract({contract: {...contract, fields}, expectedFields, values});
    return {...projection, values: projection.normalize?.(values) ?? {}};
}
