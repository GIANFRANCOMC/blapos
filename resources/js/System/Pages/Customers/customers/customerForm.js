const MODULE_CONFIG = {
    entity: "customers",
    menuId: "menu-customers",
    pageTitle: "Clientes",
    pageTitleSingular: "Cliente",
    perPage: 10
};

const FORM_FIELDS = {
    identity_document_type: null,
    document_number: "",
    name: "",
    email: "",
    phone_number: "",
    gender: null,
    birthdate: "",
    emergency_contact_name: "",
    emergency_contact_phone: "",
    medical_notes: "",
    status: null
};

const CUSTOMER_FORM_TABS = [
    {id: "client", label: "Cliente", icon: "fa-solid fa-user", fields: ["identity_document_type", "identity_document_type_id", "document_number", "name", "email", "phone_number", "status", "gender", "birthdate"]},
    {id: "emergency", label: "Adicional", icon: "fa-solid fa-address-card", fields: ["emergency_contact_name", "emergency_contact_phone", "medical_notes"]}
];

const FORM_FIELD_CONFIG = {
    identity_document_type: {getCode: true},
    document_number: {trim: true},
    name: {trim: true},
    email: {normalize: true},
    phone_number: {normalize: true},
    gender: {getCode: true},
    birthdate: {normalize: true},
    emergency_contact_name: {trim: true},
    emergency_contact_phone: {trim: true},
    medical_notes: {trim: true},
    status: {getCode: true}
};

const VALIDATION_RULES = {
    identity_document_type: {required: true},
    document_number: {required: true},
    name: {required: true},
    email: {required: false, email: true},
    phone_number: {required: false},
    gender: {required: false},
    birthdate: {required: false},
    emergency_contact_name: {required: false},
    emergency_contact_phone: {required: false},
    medical_notes: {required: false},
    status: {required: true}
};

const ERROR_LABELS = {
    identity_document_type: "Tipo de documento",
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

const FORM_FIELDS_REGISTER_BIOMETRIC = {
    biometric_device: null,
    device_user_id: "",
    finger_index: null
};

const FORM_FIELD_CONFIG_REGISTER_BIOMETRIC = {
    biometric_device: {getCode: true},
    device_user_id: {trim: true},
    finger_index: {getCode: true}
};

const VALIDATION_RULES_REGISTER_BIOMETRIC = {
    biometric_device: {required: true},
    device_user_id: {required: false},
    finger_index: {required: true}
};

const ERROR_LABELS_REGISTER_BIOMETRIC = {
    biometric_device: "Dispositivo biométrico",
    device_user_id: "ID de usuario en el dispositivo",
    finger_index: "Índice del dedo"
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "document_number", label: "Número de documento"},
    {code: "name", label: "Nombre"},
    {code: "email", label: "Correo electrónico"},
    {code: "phone_number", label: "Celular"}
];

const TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar cliente",
        edit: "Editar cliente",
        carnet: "Visualizar carnet",
        registerBiometric: "Registrar huella"
    },
    form: {
        identityDocumentType: "Tipo de documento",
        documentNumber: "Número de documento",
        name: "Nombre del cliente",
        email: "Correo electrónico",
        phoneNumber: "Celular",
        gender: "Género",
        birthdate: "Fecha de nacimiento",
        emergencyContactName: "Contacto de emergencia",
        emergencyContactPhone: "Celular de emergencia",
        medicalNotes: "Observaciones médicas",
        status: "Estado",
        customer: "Cliente",
        biometricDevice: "Dispositivo biométrico",
        deviceUserId: "ID de usuario en el dispositivo",
        fingerIndex: "Índice del dedo"
    },
    modal: {
        registerFingerprint: "Registrar huella"
    }
};

const MODULE = {
    config: MODULE_CONFIG,
    formFields: FORM_FIELDS,
    formFieldConfig: FORM_FIELD_CONFIG,
    validationRules: VALIDATION_RULES,
    errorLabels: ERROR_LABELS,
    texts: TEXTS,
    filterOptions: FILTER_OPTIONS
};

export {MODULE, CUSTOMER_FORM_TABS, FORM_FIELDS_REGISTER_BIOMETRIC, FORM_FIELD_CONFIG_REGISTER_BIOMETRIC, VALIDATION_RULES_REGISTER_BIOMETRIC, ERROR_LABELS_REGISTER_BIOMETRIC};
