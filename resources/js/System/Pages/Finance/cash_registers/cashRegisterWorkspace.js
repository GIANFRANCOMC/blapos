export function cashRegisterTabs(value = {}) {
    return [{id: 'summary', label: 'Resumen'}, {id: 'history', label: 'Aperturas y cierres'}, {id: 'movements', label: 'Movimientos'}, {id: 'expenses', label: 'Gastos'}]
        .filter(tab => value?.[tab.id] === true);
}
