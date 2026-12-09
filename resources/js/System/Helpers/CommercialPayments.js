export function paymentAssetUrl(record) {
    const path = record?.image_path || record?.data?.image_path;
    if(!path) return "";
    if(/^https?:\/\//i.test(path) || path.startsWith("/")) return path;

    return `/${path}`;
}

export function paymentVariantOptions(payment, useRawMethod = false) {
    const method = payment?.method?.data || (useRawMethod ? payment?.method : null);
    if(!method?.supports_variants) return [];

    return (method.variants || [])
        .filter(variant => variant.status !== "inactive")
        .map(variant => ({code: variant.id, label: variant.name, data: variant}));
}

export function syncPaymentVariant(payment, useRawMethod = false) {
    if(!payment) return;

    const options = paymentVariantOptions(payment, useRawMethod);
    const current = options.find(option => Number(option.code) === Number(payment.variant?.code));
    payment.variant = current || options.find(option => option.data?.is_default) || options[0] || null;
}

export function paymentRequiresReference(payment, useRawMethod = false) {
    return Boolean(payment?.variant?.data?.requires_reference
        ?? payment?.method?.data?.requires_reference
        ?? (useRawMethod ? payment?.method?.requires_reference : false));
}
