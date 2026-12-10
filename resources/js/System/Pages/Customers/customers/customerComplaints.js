import {getStatusLabel} from "../../../Helpers/ModuleConstants.js";
import {createCustomerRelatedResource, customerRelatedId, customerRelatedEndpoint} from "./customerRelatedRecords.js";

const fields = ["id", "tracking_code", "type", "formatted_type", "status", "formatted_status", "created_at", "responded_at"];
const statusLabels = Object.freeze({pending: "Pendiente", in_progress: "En atención", resolved: "Cerrada"});
export function customerComplaintStatusLabel(row) {
    return getStatusLabel(row.status, Object.hasOwn(statusLabels, row.status) ? statusLabels[row.status] : row.formatted_status);
}
export function customerComplaintStatusOptions(options) {return (options || []).map(option => ({...option, label: customerComplaintStatusLabel({status: option.code, formatted_status: option.label})}));}
export function customerComplaintRow(row) {
    customerRelatedId(row?.id);
    return {...Object.fromEntries(fields.map(key => [key, row[key]])), branch: row.branch ? {id: row.branch.id, name: row.branch.name} : null};
}
export function customerComplaintDetail(row, options) {
    const endpoint = customerRelatedEndpoint(options, "complaints");
    const attachments = (Array.isArray(row.attachments) ? row.attachments : []).map(attachment => {
        const url = new URL(String(attachment.download_url), endpoint);
        if(url.origin !== endpoint.origin || url.username || url.password || url.search || url.hash || url.pathname !== `${endpoint.pathname}/attachments/${customerRelatedId(attachment.id)}/download`) throw new Error("El origen del adjunto de la reclamación no es válido.");
        return {id: attachment.id, file_name: String(attachment.file_name || "Archivo adjunto"), mime_type: attachment.mime_type, file_size: attachment.file_size, download_url: url.href};
    });
    const declared = row.declared_customer;
    return {...customerComplaintRow(row), description: row.description, request: row.request, admin_response: row.admin_response, public_response: row.public_response, evidence: row.evidence,
        responded_by: row.responded_by ? {id: row.responded_by.id, name: row.responded_by.name} : null,
        declared_customer: declared ? {name: declared.name, document_number: declared.document_number, identity_document_type: declared.identity_document_type ? {id: declared.identity_document_type.id, name: declared.identity_document_type.name, code: declared.identity_document_type.code} : null} : null,
        declared_identity_differs: row.declared_identity_differs === true, attachments};
}
export const customerComplaintResource = createCustomerRelatedResource({resource: "complaints", detailKey: "complaint", projectRow: customerComplaintRow, projectDetail: customerComplaintDetail});
export const fetchCustomerComplaints = customerComplaintResource.fetchPage;
export const fetchCustomerComplaint = customerComplaintResource.fetchDetail;
