import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {cursorRequest, emptyCursorPagination, hasListCursor} from "@System/Helpers/CursorPagination.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Utils from "@System/Helpers/Utils.js";

const emptySummary = () => ({accounts: 0, overdue_accounts: 0, amounts: []});

export default {
    mixins: [LatestListRequestMixin],
    data() {
        return {
            accounts: emptyCursorPagination(),
            summary: emptySummary(),
            cursorListLink: null,
            cursorListError: "",
            listError: false,
            appliedFilters: null,
            sortDirection: "priority",
            sortOptions: [
                {code: "priority", label: "Prioridad de pago"},
                {code: "asc", label: "Vencimiento más próximo"},
                {code: "desc", label: "Vencimiento más lejano"}
            ],
            loading: {list: false, detail: false}
        };
    },
    computed: {
        hasListCursor() { return hasListCursor(this.cursorListLink); }
    },
    methods: {
        changeSort(direction) {
            if(this.loading.list || direction === this.sortDirection || !this.sortOptions.some(option => option.code === direction)) return;
            this.sortDirection = direction;
            return this.loadAccounts();
        },
        searchAccounts() {
            if(this.loading.list) return;
            this.appliedFilters = {...this.filters};
            return this.loadAccounts();
        },
        loadAccounts(url = null) {
            const link = typeof url === "object" ? url?.url : url;
            this.appliedFilters ??= {...this.filters};
            this.cursorListLink = link || null;
            this.cursorListError = "";
            this.loading.list = true;
            this.listError = false;
            this.accounts = emptyCursorPagination();
            this.summary = emptySummary();

            return this.runLatestEntityListRequest({
                request: signal => Requests.get({...cursorRequest(this.config.routes.list, this.cursorListLink, {
                    ...this.appliedFilters, sort_direction: this.sortDirection, pagination: "cursor", per_page: 10
                }), signal}),
                onResult: result => {
                    const page = result?.data?.data;
                    if(result?.bool && result.data?.bool !== false && page?.pagination_type === "cursor" && Array.isArray(page.data)) {
                        this.accounts = page;
                        if(result.data.summary) this.summary = result.data.summary;
                        return;
                    }
                    this.listError = true;
                    this.cursorListError = result?.code === 422 ? "La página dejó de estar disponible. Vuelve al inicio para continuar." : "Vuelve a intentar con los filtros aplicados.";
                },
                onError: () => {
                    this.listError = true;
                    this.cursorListError = "Revisa tu conexión y vuelve a intentar la consulta.";
                },
                onFinish: () => {this.loading.list = false;}
            });
        },
        async retryListCursor() {
            await this.loadAccounts(this.cursorListLink);
            this.$refs.cursorQuery?.focus();
        },
        async resetListCursor() {
            await this.loadAccounts();
            this.$refs.cursorQuery?.focus();
        },
        clearFilters() {
            this.filters = {search: "", status: "", date_from: "", date_to: ""};
            return Alerts.showFiltersCleared();
        },
        summaryAmount(key) {
            return Utils.formatCurrencyTotals(this.summary.amounts, key);
        },
        money(account, value) {
            return Utils.formatCurrencyAmount(value, account.currency);
        },
        statusLabel(status) {
            return {pending: "Pendiente", partial: "Pago parcial", paid: "Pagada", overdue: "Vencida", canceled: "Anulada"}[status] || "Pendiente";
        }
    }
};
