export const CATALOG_IMAGE_HARD_LIMIT = 10;
export const CATALOG_IMAGE_URL_MAX_LENGTH = 2048;

export function catalogImageLimit(value) {
    const number = Number(value);
    return Number.isInteger(number) && number >= 1 && number <= CATALOG_IMAGE_HARD_LIMIT ? number : CATALOG_IMAGE_HARD_LIMIT;
}

export function catalogImageValidation(contract, maximum) {
    if(contract?.version === 1 && Number.isSafeInteger(contract.maxLength) && contract.maxLength > 0
        && Number.isSafeInteger(contract.maxItems) && catalogImageLimit(contract.maxItems) === contract.maxItems
        && contract.lengthUnit === 'codePoint') {
        return {maxItems: contract.maxItems, maxLength: contract.maxLength, lengthUnit: contract.lengthUnit, messages: contract.messages};
    }
    return {maxItems: catalogImageLimit(maximum), maxLength: CATALOG_IMAGE_URL_MAX_LENGTH, lengthUnit: 'codePoint'};
}

export function isCatalogImageUrl(value, maxLength = CATALOG_IMAGE_URL_MAX_LENGTH) {
    if(typeof value !== 'string' || value.length > maxLength || /[^\u0021-\u007e]|\\/u.test(value)) return false;
    // Require an explicit scheme; URL() also accepts abbreviated forms that the server rejects.
    if(!/^https?:\/\//i.test(value)) return false;
    try {
        const authority = value.split('//')[1].split(/[/?#]/, 1)[0];
        if(authority.includes('@')) return false;
        const host = authority.startsWith('[') ? '' : authority.split(':')[0].replace(/\.$/, '');
        if(host && (host.length > 253 || !host.split('.').every(label => /^(?!-)[a-z0-9-]{1,63}(?<!-)$/i.test(label)))) return false;
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol) && Boolean(url.hostname) && !url.username && !url.password;
    } catch { return false; }
}

export function normalizeCatalogImageUrls(values) {
    return Array.isArray(values) ? values.map(value => typeof value === 'string' ? value.trim() : value) : [];
}

export function validateCatalogImageUrls(values, maximum = CATALOG_IMAGE_HARD_LIMIT, contract = null) {
    const {maxItems: limit, maxLength, messages} = catalogImageValidation(contract, maximum);
    const copy = (key, fallback, limit) => typeof messages?.[key] === 'string' && messages[key].trim()
        ? messages[key].replace(':max', String(limit)) : fallback;
    const errors = {};
    if(!Array.isArray(values)) return {image_urls: [copy('listType', 'Agrega las imágenes como una lista de enlaces.')]};
    if(values.length > limit) errors.image_urls = [copy('maxItems', `Puedes guardar hasta ${limit} ${limit === 1 ? 'imagen' : 'imágenes'}. Quita los enlaces adicionales.`, limit)];
    const used = new Set();
    values.forEach((value, index) => {
        const url = typeof value === 'string' ? value.trim() : value;
        const field = `image_urls.${index}`;
        if(url == null || url === '') errors[field] = [copy('required', 'Ingresa el enlace de la imagen o elimina esta fila.')];
        else if(typeof url !== 'string') errors[field] = [copy('type', 'Ingresa un enlace de imagen, no un archivo.')];
        else if(Array.from(url).length > maxLength) errors[field] = [copy('maxLength', `Usa un enlace de imagen de hasta ${maxLength} caracteres.`, maxLength)];
        else if(!isCatalogImageUrl(url, maxLength)) errors[field] = [copy('format', 'Ingresa un enlace directo de imagen con http:// o https://, sin credenciales ni espacios.')];
        else if(used.has(url)) errors[field] = [copy('distinct', 'Este enlace ya está agregado. Usa una imagen diferente.')];
        if(typeof url === 'string') used.add(url);
    });
    return errors;
}

export function catalogImagesChanged(values, original) {
    return JSON.stringify(normalizeCatalogImageUrls(values)) !== JSON.stringify(normalizeCatalogImageUrls(original));
}
