import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import CashFilters from "./CashFilters.vue";
import CashPageSkeleton from "./CashPageSkeleton.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Utils from "@System/Helpers/Utils.js";

const emptyFilters = () => ({search: "", date_from: "", date_to: "", payment_method_id: null, status: null, movement_type: null});

// Only reference data, filter state and presentation are shared. Each page owns its queries and operations.
export default {
    mixins: [InitialPageMixin],
    components: {FgPageHeader, FgEmptyState, ResponsiveTable, CashFilters, CashPageSkeleton, FgButton, RecordListSection, RecordListStateRow},
    data() {
        const view = this.$options.cashView;
        return {
            options: {registers: [], branches: [], paymentMethods: [], statuses: [], movementTypes: []},
            filters: emptyFilters(), appliedFilters: {}, appliedSearch: "",
            selectedRegisterId: null, registerFilterId: null, queryError: "", requestSequence: 0,
            initRequestSequence: 0, pageDisposed: false,
            loading: {init: false, [view]: false}, loadErrors: {init: false, [view]: false}
        };
    },
    computed: {
        registerOptions() {
            return this.options.registers.map(register => ({...register, label: `${register.name} · ${register.branch?.name || "Sin sucursal"}`}));
        },
        selectedRegister() {
            return this.registerOptions.find(register => register.id === this.selectedRegisterId) || null;
        },
        currentSession() { return this.selectedRegister?.open_session ?? null; },
        paymentMethodOptions() { return this.options.paymentMethods.map(method => ({...method, label: method.name})); },
        hasAppliedFilters() {
            return Boolean(this.appliedSearch || Object.values(this.appliedFilters).some(value => value !== null && value !== ""));
        },
        periodLabel() {
            const format = date => date ? new Date(`${date}T00:00:00`).toLocaleDateString("es-PE") : null;
            const from = format(this.appliedFilters.date_from), to = format(this.appliedFilters.date_to);
            return from || to ? `Periodo: ${from || "sin inicio"} al ${to || "sin fin"}` : "Historial completo de la caja seleccionada";
        }
    },
    async mounted() {
        navbarItem("menu-parent-cash", {addClass: "open"});
        navbarItem(this.$options.cashMenu, {addClass: "active"});
        const initialized = await this.loadInitialParams(() => this.initParams());
        if(initialized) await this.refreshActiveView();
    },
    beforeUnmount() {
        this.pageDisposed = true;
        this.initRequestSequence++;
        this.requestSequence++;
    },
    methods: {
        async initParams() {
            const sequence = ++this.initRequestSequence;
            this.loading.init = true;
            try {
                const result = await Requests.get({route: this.config.routes.initParams});
                if(this.pageDisposed || sequence !== this.initRequestSequence) return false;
                this.loadErrors.init = !Requests.valid({result});
                if(this.loadErrors.init) {
                    this.queryError = result.data?.msg || "Revisa tu conexión y vuelve a intentar.";
                    return false;
                }
                this.options = {...this.options, ...result.data.config};
                if(!this.selectedRegister) {
                    this.selectedRegisterId = this.registerOptions[0]?.id ?? null;
                    this.registerFilterId = this.selectedRegisterId;
                }
                return true;
            } finally {
                if(sequence === this.initRequestSequence) this.loading.init = false;
            }
        },
        async retryInitialLoad() {
            this.initialLoading = true;
            const initialized = await this.loadInitialParams(() => this.initParams());
            if(initialized) await this.refreshActiveView();
        },
        searchActiveView() {
            if(this.loading[this.$options.cashView]) return;
            this.selectedRegisterId = this.registerFilterId;
            this.appliedSearch = this.filters.search;
            const {search, ...filters} = this.filters;
            this.appliedFilters = {...filters};
            return this.refreshActiveView();
        },
        clearFilters() {
            if(this.loading[this.$options.cashView]) return;
            this.filters = emptyFilters();
            this.registerFilterId = this.registerOptions[0]?.id ?? null;
            this.searchActiveView();
            return Alerts.showFiltersCleared();
        },
        baseFilters() {
            return {filter: {...this.appliedFilters, cash_register_id: this.selectedRegister?.id || null, search: this.appliedSearch || null}};
        },
        separatorNumber(value) { return Utils.separatorNumber(value || 0); },
        formatDateTime(value) { return value ? new Date(value).toLocaleString("es-PE") : "—"; },
        differenceClass(value) {
            const sign = Utils.compareNumbers(value, 0);
            return sign > 0 ? "text-success" : sign < 0 ? "text-danger" : "text-muted";
        },
        movementTypeLabel(type) { return this.options.movementTypes.find(item => item.id === type)?.label || type || "—"; }
    }
};
