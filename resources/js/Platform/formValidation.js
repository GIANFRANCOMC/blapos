import {projectFormValidationContract} from "../Shared/FormValidationContract.js";
import {focusValidationField, normalizeValidationErrors} from "../Shared/ValidationFeedback.js";
import {validateForm} from "../System/Helpers/ValidationHelpers.js";

export const platformLabels = {
    login: {email: "Correo", password: "Contraseña"},
    profile: {name: "Nombre", email: "Correo", current_password: "Contraseña actual", password: "Nueva contraseña", password_confirmation: "Confirmar nueva contraseña"},
    provision: {slug: "Subdominio", document_number: "Documento", commercial_name: "Nombre comercial", legal_name: "Razón social",
        admin_name: "Nombre", admin_email: "Correo", admin_password: "Contraseña temporal", admin_password_confirmation: "Confirmar contraseña"},
    tenantFilters: {search: "Búsqueda", status: "Estado", page: "Página", per_page: "Por página", sort_direction: "Ordenado por"},
    tenantStatus: {status: "Nuevo estado", reason: "Motivo"},
    modules: {modules: "Módulos", "modules.*": "Módulos"},
    announcement: {title: "Título", message: "Mensaje", severity: "Tipo", dismissible: "Descartable", starts_at: "Desde", ends_at: "Hasta"},
    announcementStatus: {status: "Estado del aviso"},
    httpFilters: {uuid: "UUID", code: "Código HTTP", date_from: "Desde", date_to: "Hasta", sort_direction: "Ordenado por"},
    tenantOptions: {q: "Origen"}
};

export function platformProjection(contract, name, values = {}) {
    return projectFormValidationContract({
        contract, expectedFields: Object.keys(platformLabels[name]).filter(field => !field.endsWith(".*")), values
    });
}

export function platformFieldProps(projection, form, name, errors) {
    return {name, label: platformLabels[form][name], field: projection.fields[name], error: errors?.[name]};
}

export function platformValidation(contract, name, values) {
    const projection = platformProjection(contract, name, values);
    if(!projection.ready) return {available: false, errors: {}, message: projection.error};
    const payload = projection.normalize(values);
    const normalized = platformProjection(contract, name, payload);
    const errors = validateForm(payload, normalized.rules).errors;
    return {available: true, errors, payload};
}

export function platformServerErrors(error, name) {
    if(error?.response?.status !== 422) return {};
    const fields = normalizeValidationErrors(error.response.data?.errors, platformLabels[name]);
    if(name !== "modules") return fields;
    const message = Object.entries(fields).find(([field]) => field.startsWith("modules."))?.[1];
    return fields.modules || !message ? fields : {modules: message};
}

export async function platformValidationDialog(root, errors, name) {
    if(!root?.isConnected || !Object.keys(errors).length) return;
    const {showFormValidationDialog} = await import("../System/Helpers/FormValidationDialog.js");
    if(!root.isConnected) return;
    const {field} = await showFormValidationDialog({errors, labels: platformLabels[name],
        ...(name === "login" ? {description: "Corrige los campos indicados para ingresar."} : {})});
    if(root.isConnected && field) focusValidationField(root, field);
}

export function passwordHelp(field) {
    const min = field?.attrs.minlength;
    return min ? "Mínimo "+min+" caracteres, con mayúscula, minúscula, número y símbolo." : "";
}
