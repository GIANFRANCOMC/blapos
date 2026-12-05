export const CATALOG_IMAGE_HARD_LIMIT = 10;
export const CATALOG_IMAGE_URL_MAX_LENGTH = 2048;

export function catalogImageLimit(value) {
    const number = Number(value);
    return Number.isInteger(number) && number >= 1 && number <= CATALOG_IMAGE_HARD_LIMIT ? number : CATALOG_IMAGE_HARD_LIMIT;
}

export function isCatalogImageUrl(value) {
    if(typeof value !== 'string' || value.length > CATALOG_IMAGE_URL_MAX_LENGTH || /[^\u0021-\u007e]|\\/u.test(value)) return false;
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

export function validateCatalogImageUrls(values, maximum = CATALOG_IMAGE_HARD_LIMIT) {
    const errors = {};
    if(!Array.isArray(values)) return {image_urls: ['Agrega las imágenes como una lista de enlaces.']};
    const limit = catalogImageLimit(maximum);
    if(values.length > limit) errors.image_urls = [`Puedes guardar hasta ${limit} ${limit === 1 ? 'imagen' : 'imágenes'}. Quita los enlaces adicionales.`];
    const used = new Set();
    values.forEach((value, index) => {
        const url = typeof value === 'string' ? value.trim() : value;
        if(!isCatalogImageUrl(url)) errors[`image_urls.${index}`] = ['Ingresa un enlace directo de imagen con http:// o https://, sin credenciales ni espacios.'];
        else if(used.has(url)) errors[`image_urls.${index}`] = ['Este enlace ya está agregado. Usa una imagen diferente.'];
        if(typeof url === 'string') used.add(url);
    });
    return errors;
}

export function catalogImagesChanged(values, original) {
    return JSON.stringify(normalizeCatalogImageUrls(values)) !== JSON.stringify(normalizeCatalogImageUrls(original));
}
