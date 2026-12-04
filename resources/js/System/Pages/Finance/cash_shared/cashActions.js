const ACTIONS = ["view", "history", "create", "operate", "export"];

/** Capabilities come from the current actor's init response, never the cached route config. */
export function projectCashActions(value) {
    const actions = value && typeof value === "object" && !Array.isArray(value) ? value : {};
    return Object.fromEntries(ACTIONS.map(action => [action, actions[action] === true]));
}

export function canUseCashAction(view, action) {
    const state = view.$data || view;
    return ACTIONS.includes(action) && state.cashActions?.[action] === true
        && !state.pageDisposed && !state.initialLoading && !state.initError && !state.loadErrors?.init;
}

export default {
    data() {return {cashActions: projectCashActions()};},
    watch: {cashActions: {deep: true, handler() {this.hideUnavailableCashModals();}}},
    beforeUnmount() {this.hideUnavailableCashModals(true);},
    methods: {
        applyCashActions(actions) {this.cashActions = projectCashActions(actions);},
        hasCashAction(action) {return canUseCashAction(this, action);},
        hasCashModal(id) {return this.hasCashAction(this.$options.cashActionModals?.[id]);},
        hideUnavailableCashModals(force = false) {
            if(typeof document === "undefined" || typeof window === "undefined") return;
            for(const [id, action] of Object.entries(this.$options.cashActionModals || {})) {
                if(force || !this.hasCashAction(action)) {
                    const element = document.getElementById(id);
                    if(element) window.bootstrap?.Modal?.getInstance(element)?.hide();
                }
            }
        }
    }
};
