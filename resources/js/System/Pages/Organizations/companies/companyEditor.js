const OPTIONAL_FIELDS = ["address", "tagline", "telephone", "email", "facebook", "instagram", "whatsapp"];
const normalize = value => String(value ?? "").trim();

export function changedCompanyFields(data, original) {
    const payload = {
        identity_document_type_id: data.identity_document_type?.code,
        document_number: normalize(data.document_number),
        legal_name: normalize(data.legal_name),
        commercial_name: normalize(data.commercial_name),
        status: data.status
    };

    for(const field of OPTIONAL_FIELDS) {
        const value = normalize(data[field]);
        if(value !== normalize(original[field])) payload[field] = value;
    }
    return payload;
}

export function buildCompanyFormData(data, images) {
    const payload = new FormData();
    for(const [field, value] of Object.entries(data)) {
        if(value != null) payload.append(field, value);
    }
    for(const [field, file] of Object.entries(images)) {
        if(file) payload.append(field, file);
    }
    return payload;
}

export function documentNumberIssue(number, {min, max}) {
    const value = normalize(number);
    if(!value) return "Ingresa el número de documento.";
    if(!/^\d+$/.test(value)) return "El número de documento debe contener solo números.";
    if(min === max && value.length !== max) return "Ingresa " + max + " dígitos.";
    if(value.length < min) return "Ingresa al menos " + min + " dígitos.";
    if(max !== null && value.length > max) return "Ingresa " + max + " dígitos o menos.";
    return null;
}

export function brandingFileIssue(file, config) {
    if(!file) return null;
    if(!config?.extensions?.length || !config.maxSizeKb) return "Vuelve a cargar esta página para consultar los límites de imagen.";
    const separator = file.name.lastIndexOf(".");
    const extension = separator >= 0 ? file.name.slice(separator + 1).toLowerCase() : "";
    if(!config.extensions.includes(extension)) return "Selecciona una imagen en formato PNG, JPG o JPEG.";
    if(file.size > config.maxSizeKb * 1024) return "La imagen debe pesar " + config.maxSizeKb + " KB o menos.";
    return null;
}
