/** Refund amounts come from historical payments: never round them to today's input precision. */
export function formatRefundAmount(value) {
    const match = String(value ?? "").match(/^(-?)(\d+)(?:\.(\d{1,3}))?$/);
    if(!match) return "—";
    const decimals = (match[3] || "").padEnd(2, "0").replace(/^(\d{2})0$/, "$1");
    return `${match[1]}${match[2].replace(/\B(?=(\d{3})+(?!\d))/g, ",")}.${decimals}`;
}

export function refundVariant(payment) {
    const name = String(payment?.name || '').trim().normalize('NFC');
    const variant = String(payment?.variantName || '').trim().normalize('NFC');
    return variant.toLocaleLowerCase('es') === name.toLocaleLowerCase('es') ? '' : variant;
}

export function refundForm(preview, previous = null) {
    const sessions = preview?.sessions || [];
    const original = sessions.find(session => String(session.id) === String(preview?.sale?.originalCashSessionId));
    const selected = sessions.find(session => String(session.id) === String(previous?.cash_session_id));
    return {
        cash_session_id: selected?.id ?? original?.id ?? (sessions.length === 1 ? sessions[0].id : null),
        reason: previous?.reason || "",
        confirmed: false,
        references: Object.fromEntries((preview?.payments || []).map(payment => [payment.id, previous?.references?.[payment.id] || ""]))
    };
}

export function refundErrors(form, preview) {
    const errors = {};
    if(!(preview?.sessions || []).some(session => String(session.id) === String(form.cash_session_id))) errors.cash_session_id = "Selecciona un turno abierto de esta sucursal.";
    const reason = String(form.reason || "").trim();
    if(!reason) errors.reason = "Indica por qué se devuelve el dinero.";
    else if(reason.length > 500) errors.reason = "Usa 500 caracteres o menos.";
    if(!form.confirmed) errors.confirmed = "Confirma que el dinero ya fue devuelto al cliente.";
    for(const [index, payment] of (preview?.payments || []).entries()) {
        const reference = String(form.references[payment.id] || "").trim();
        if(payment.referenceRequired && !reference) errors[`payment_references.${index}.reference`] = "Ingresa la constancia de esta devolución.";
        else if(reference.length > 100) errors[`payment_references.${index}.reference`] = "Usa 100 caracteres o menos.";
    }
    return errors;
}

export function refundPayload(form, preview) {
    return {
        cash_session_id: form.cash_session_id,
        reason: String(form.reason).trim(),
        confirmation_token: preview.confirmationToken,
        confirmed: form.confirmed === true,
        payment_references: preview.payments.map(payment => ({sale_payment_id: payment.id, reference: String(form.references[payment.id] || "").trim()}))
    };
}

export function refundLabels(preview) {
    return {
        cash_session_id: "Turno de salida", reason: "Motivo del reembolso", confirmed: "Devolución del dinero",
        ...Object.fromEntries((preview?.payments || []).map((payment, index) => [`payment_references.${index}.reference`, `Constancia de ${payment.name}${refundVariant(payment) ? ' · ' + refundVariant(payment) : ''}`]))
    };
}
