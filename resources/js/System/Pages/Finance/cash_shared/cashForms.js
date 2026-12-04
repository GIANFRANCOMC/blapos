export const cashMovementTypes = () => [{id: 'income', label: 'Ingreso'}, {id: 'expense', label: 'Salida'}, {id: 'adjustment', label: 'Ajuste'}];
export const newCashMovementForm = () => ({type: cashMovementTypes()[0], payment_method: null, amount: '', reference: '', note: ''});
export const cashMovementPayload = (form, sessionId) => ({cash_session_id: sessionId, movement_type: form.type?.id, payment_method_id: form.payment_method?.id ?? null, amount: form.amount, reference: form.reference, note: form.note});
export function scopedCashExpensePayload(form, sessionId) {
    const keys = ['concept', 'expense_date', 'amount', 'currency_id', 'misc_expense_category_id', 'payment_method_id', 'responsible_user_id', 'reference', 'observation'];
    return {...Object.fromEntries(keys.map(key => [key, form[key]])), cash_session_id: sessionId};
}
export function newCashExpenseForm(options = {}, scope = {}) {
    const now = new Date(), today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    return {concept: '', expense_date: today, amount: '', currency_id: options.currencies?.[0]?.id || null, misc_expense_category_id: null,
        branch_id: scope.branchId ?? options.branches?.[0]?.id ?? null, cash_session_id: scope.sessionId ?? null,
        payment_method_id: null, responsible_user_id: null, reference: '', observation: ''};
}
export const cashFormLabels = {cash_session_id: 'Turno de caja', branch_id: 'Sucursal', movement_type: 'Tipo de movimiento', payment_method_id: 'Método de pago', amount: 'Importe', reference: 'Referencia', note: 'Nota interna', concept: 'Concepto', expense_date: 'Fecha del gasto', currency_id: 'Moneda', misc_expense_category_id: 'Categoría', responsible_user_id: 'Responsable', observation: 'Observación'};
