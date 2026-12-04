const DIRECTORY_ACTIONS = ["view", "history", "notifications"];

const DETAIL_TABS = [
    {id: "profile", label: "Datos del cliente", action: "view"},
    {id: "subscriptions", label: "Membresías", action: "subscriptions"},
    {id: "history", label: "Actividad", action: "history"},
    {id: "notifications", label: "Notificaciones", action: "notifications"},
    {id: "complaints", label: "Reclamaciones", action: "complaints"},
    {id: "carnet", label: "Carnet", action: "view"}
];

/** Domain capabilities complement the existing directory grant; they never replace it. */
export function canOpenCustomerWorkspace(actions) {
    return DIRECTORY_ACTIONS.some(action => actions?.[action] === true);
}

export function customerWorkspaceTabs(actions) {
    if(!canOpenCustomerWorkspace(actions)) return [];
    return DETAIL_TABS.filter(tab => actions?.[tab.action] === true).map(tab => ({...tab}));
}
