import {projectFormValidationContract} from "../../../Shared/FormValidationContract.js";

const COMMON_FIELDS = ["internal_code", "name", "description", "price", "min_price", "max_price", "currency_id",
    "price_includes_tax", "igv_exempt", "commission_type", "commission_value", "expires_at", "status"];

const PRODUCT_FIELDS = [...COMMON_FIELDS, "barcode", "brand_id", "categories", "see_my_web", "see_my_web_price",
    "inventory", "inventory.*.warehouse_id", "inventory.*.minimum_stock"];

const SERVICE_FIELDS = [...COMMON_FIELDS, "estimated_duration_minutes", "capacity_control_enabled", "capacity_limit"];

export function productValidationProjection(contract, updating) {
    const expectedFields = updating ? PRODUCT_FIELDS : [...PRODUCT_FIELDS, "inventory.*.initial_stock"];
    return projectFormValidationContract({contract, expectedFields, aliases: {currency_id: "currency", brand_id: "brand"}});
}

export function serviceValidationProjection(contract) {
    return projectFormValidationContract({contract, expectedFields: SERVICE_FIELDS, aliases: {currency_id: "currency"}});
}

export function numericInputValidation(field) {
    const {isRequired, minValue, maxValue} = field?.attrs ?? {};
    return {isRequired, minValue, maxValue};
}
