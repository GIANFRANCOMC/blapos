import {createCustomerRelatedResource, customerRelatedId} from "./customerRelatedRecords.js";
import {isIsoCalendarDate} from "../../../Components/Customers/customerBirthdate.js";
import {legibleFormatDate} from "../../../Helpers/DateUtils.js";

const fields = ["id", "type", "formatted_type", "status", "formatted_status", "created_at", "start_date", "end_date", "duration_type", "duration_value", "formatted_duration", "attendance_limit_per_day", "remaining_days", "remaining_time_label", "plan_name"];
export function customerSubscriptionRow(row) {
    customerRelatedId(row?.id);
    return {...Object.fromEntries(fields.map(key => [key, row[key]])), branch: row.branch ? {id: row.branch.id, name: row.branch.name} : null};
}
export function customerSubscriptionDetail(row) {
    const person = value => value ? {id: value.id, name: value.name} : null;
    return {...customerSubscriptionRow(row), observation: row.observation, motive: row.motive, renewed_from_id: row.renewed_from_id,
        sale: row.sale ? {id: row.sale.id, reference: row.sale.reference} : null, created_by: person(row.created_by), canceled_at: row.canceled_at, canceled_by: person(row.canceled_by)};
}
function futureStartDate(row, asOfDate) {
    const start = String(row.start_date || "").slice(0, 10);
    return row.status === "active" && isIsoCalendarDate(asOfDate) && isIsoCalendarDate(start) && start > asOfDate ? start : null;
}

/** The recorded state is retained; validity is presented against the tenant's server calendar. */
export function customerSubscriptionDisplayStatus(row, asOfDate) {
    if(futureStartDate(row, asOfDate)) return {status: "pending", formatted_status: "Aún no inicia"};
    const days = typeof row.remaining_days === "number" || (typeof row.remaining_days === "string" && row.remaining_days.trim() !== "") ? Number(row.remaining_days) : null;
    return row.status === "active" && Number.isInteger(days) && days < 0
        ? {status: "inactive", formatted_status: "Fecha de fin superada"}
        : {status: row.status, formatted_status: row.formatted_status};
}
export function customerSubscriptionSecondaryLabel(row, asOfDate) {
    if(row.status === "canceled") return "";
    const start = futureStartDate(row, asOfDate);
    return start ? `Inicia el ${legibleFormatDate({dateString: start, type: "date"})}` : String(row.remaining_time_label || "");
}
export const customerSubscriptionResource = createCustomerRelatedResource({resource: "subscriptions", detailKey: "subscription", projectRow: customerSubscriptionRow, projectDetail: customerSubscriptionDetail});
export const fetchCustomerSubscriptions = customerSubscriptionResource.fetchPage;
export const fetchCustomerSubscription = customerSubscriptionResource.fetchDetail;
