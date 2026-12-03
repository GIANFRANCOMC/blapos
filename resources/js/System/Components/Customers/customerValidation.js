import {projectFormValidationContract} from "../../../Shared/FormValidationContract.js";
import {isIsoCalendarDate} from "./customerBirthdate.js";

export const CUSTOMER_ERROR_ALIASES = {identity_document_type_id: "identity_document_type"};

export const CUSTOMER_ERROR_LABELS = {
    identity_document_type: "Tipo de documento",
    identity_document_type_id: "Tipo de documento",
    document_number: "Número de documento",
    name: "Nombre del cliente",
    email: "Correo electrónico",
    phone_number: "Celular",
    gender: "Género",
    birthdate: "Fecha de nacimiento",
    emergency_contact_name: "Contacto de emergencia",
    emergency_contact_phone: "Celular de emergencia",
    medical_notes: "Observaciones médicas",
    status: "Estado"
};

const CUSTOMER_API_FIELDS = Object.keys(CUSTOMER_ERROR_LABELS).filter(field => !Object.values(CUSTOMER_ERROR_ALIASES).includes(field));

export function customerValidationProjection(contract, values = {}) {
    return projectFormValidationContract({
        contract, values, aliases: CUSTOMER_ERROR_ALIASES, expectedFields: CUSTOMER_API_FIELDS,
        lengthSources: {identityDocumentType: values.identity_document_type?.data ?? null},
        formats: {
            date(value, definition) {
                if(!isIsoCalendarDate(value)) return "date";
                return definition.maxDate && value > definition.maxDate ? "maxDate" : null;
            }
        }
    });
}

/** Re-read only the parent's authorized config; never reset the sale or quotation draft. */
export async function requestCustomerValidation(requests, route, page = "main") {
    const response = await requests.get({route, data: {page}, showAlert: false});
    return requests.valid({result: response}) ? response.data?.config?.customers?.validation ?? null : null;
}
