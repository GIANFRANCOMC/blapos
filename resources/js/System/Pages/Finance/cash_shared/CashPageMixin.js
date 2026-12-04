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
import CashActionsMixin from "./cashActions.js";

const emptyFilters = () => ({search: ""});

// Cajas keeps its operational references and page lifecycle; card panels own scoped requests.
export default {
    mixins: [InitialPageMixin, CashActionsMixin],
    components: {FgPageHeader, FgEmptyState, ResponsiveTable, CashFilters, CashPageSkeleton, FgButton, RecordListSection, RecordListStateRow},
    data() {
        const view = this.$options.cashView;
        return {
            options: {registers: [], branches: [], paymentMethods: []},
            filters: emptyFilters(), appliedSearch: "",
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
        hasAppliedFilters() {
            return Boolean(this.appliedSearch);
        }
    },
    async mounted() {
        navbarItem("menu-parent-operations", {addClass: "open"});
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
            this.applyCashActions();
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
                this.applyCashActions(result.data.config?.actions);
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
        clearFilters() {
            if(this.loading[this.$options.cashView]) return;
            this.filters = emptyFilters();
            this.registerFilterId = this.registerOptions[0]?.id ?? null;
            this.searchActiveView();
            return Alerts.showFiltersCleared();
        },
        separatorNumber(value) { return Utils.separatorNumber(value || 0); },
        differenceClass(value) {
            const sign = Utils.compareNumbers(value, 0);
            return sign > 0 ? "text-success" : sign < 0 ? "text-danger" : "text-muted";
        }
    }
};
