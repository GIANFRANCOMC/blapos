<template>
    <FgPageHeader title="Gastos varios" description="Consulta los egresos operativos y su trazabilidad en caja.">
        <template v-if="hasCashAction('create')" #actions>
            <FgButton icon="fa-solid fa-plus" :disabled="initialLoading || initError" @click="openCreate">
                Registrar gasto
            </FgButton>
        </template>
    </FgPageHeader>
    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" view="expenses"/>
        <div v-else class="fg-page-content fg-cash-page">
            <FgEmptyState
                v-if="initError"
                state="error"
                title="No se pudieron preparar los gastos"
                :description="queryError || 'Revisa tu conexión y vuelve a intentar.'">
                <FgButton tone="secondary" @click="retryInitialLoad">Volver a intentar</FgButton>
            </FgEmptyState>
            <section v-else class="fg-cash fg-misc-expenses">
                <FgResponsiveFilters
                    id="cash-expense-filters"
                    class="fg-cash-filters"
                    label="Filtros de gastos varios"
                    :loading="loading"
                    @search="searchExpenses"
                    @clear="clearFilters">
                    <div class="fg-field-cell col-12 col-sm-6 col-lg-4">
                        <SearchInput
                            v-model.trim="filters.word"
                            title="Búsqueda"
                            placeholder="Concepto o referencia"/>
                    </div>
                    <FgField label="Estado" input-id="expense-filter-status">
                        <FgSelect
                            v-model="filters.status"
                            :options="statusOptions"
                            :reduce="option => option.id"
                            :searchable="false"
                            placeholder="Todos los estados"/>
                    </FgField>
                    <FgField label="Sucursal" input-id="expense-filter-branch">
                        <FgSelect
                            v-model="filters.branch_id"
                            :options="branchOptions"
                            :reduce="option => option.id"
                            :searchable="branchOptions.length > 6"
                            placeholder="Todas las sucursales"/>
                    </FgField>
                    <InputDate v-model="filters.date_from" title="Desde" :max="filters.date_to || null"/>
                    <InputDate v-model="filters.date_to" title="Hasta" :min="filters.date_from || null"/>
                </FgResponsiveFilters>
                <RecordListSection
                    title="Gastos registrados"
                    description="Concepto, responsable y salida de dinero"
                    :count="expenses.data?.length || 0"
                    singular="gasto visible"
                    plural="gastos visibles"
                    :loading="loading"
                    :failed="listError">
                    <template #table>
                        <ResponsiveTable class="fg-cash-table-scroll">
                            <table role="table" class="fg-table fg-cash-table fg-cash-table--expenses mb-0">
                                <thead role="rowgroup" class="fg-table-header-surface">
                                    <tr role="row">
                                        <th scope="col" role="columnheader">Fecha</th>
                                        <th scope="col" role="columnheader">Concepto</th>
                                        <th scope="col" role="columnheader">Sucursal / caja</th>
                                        <th scope="col" role="columnheader">Responsable</th>
                                        <th scope="col" role="columnheader" class="text-end">Importe</th>
                                        <th scope="col" role="columnheader" class="text-center">Estado</th>
                                        <th v-if="hasCashAction('operate')" scope="col" role="columnheader" class="text-center fg-cash-table__actions">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <RecordListStateRow
                                        v-if="loading || listError || !(expenses.data?.length)"
                                        :column-count="hasCashAction('operate') ? 7 : 6"
                                        :loading="loading"
                                        :failed="listError"
                                        loading-label="Buscando gastos…"
                                        error-title="No se pudieron consultar los gastos"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="expensesCursor ? 'No hay gastos en esta página' : hasAppliedFilters ? 'No encontramos gastos con estos filtros' : 'Aún no hay gastos registrados'"
                                        :empty-description="expensesCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar con estos filtros.' : hasAppliedFilters ? 'Prueba con otro concepto, periodo o sucursal, o limpia los filtros.' : hasCashAction('create') ? 'Registra un gasto para controlar los egresos de tu operación.' : 'Aquí aparecerán los gastos de las sucursales disponibles.'"
                                        @retry="loadExpenses(expensesRequestLink)">
                                        <FgButton v-if="!hasAppliedFilters && hasCashAction('create')" icon="fa-solid fa-plus" @click="openCreate">
                                            Registrar gasto
                                        </FgButton>
                                    </RecordListStateRow>
                                    <template v-else>
                                        <tr role="row" v-for="expense in expenses.data" :key="expense.id">
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ formatDate(expense.expense_date) }}
                                                </div>
                                            </td>
                                            <td role="cell" class="fg-cash-table__identity">
                                                <strong>{{ expense.concept }}</strong>
                                                <small class="d-block text-muted">
                                                    {{ expense.category?.name || expense.reference || 'Sin categoría' }}
                                                </small>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ expense.branch?.name || "Sin sucursal" }}
                                                    <small
                                                        v-if="expense.cash_session_id"
                                                        class="d-block text-muted">
                                                        {{ expense.cash_session?.register?.name || 'Vinculado a caja' }}
                                                    </small>
                                                </div>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ expense.responsible_user?.name || "Sin responsable" }}
                                                </div>
                                            </td>
                                            <td role="cell" class="text-end fg-money__value">

                                                <div class="fg-cash-table__value">{{ money(expense) }}</div>
                                            </td>
                                            <td role="cell" class="text-center fg-cash-table__state">
                                                <span
                                                    :class="['fg-badge', expense.status === 'active' ? 'fg-badge--success' : 'fg-badge--danger']">
                                                    {{ expense.status === "active" ? "Activo" : "Anulado" }}
                                                </span>
                                            </td>
                                            <td v-if="hasCashAction('operate')" role="cell" class="text-center fg-cash-table__actions">
                                                <FgButton
                                                    v-if="expense.status === 'active'"
                                                    class="fg-button--small"
                                                    tone="danger"
                                                    icon="fa-solid fa-ban"
                                                    :title="isExpenseLocked(expense) ? 'El turno está cerrado. Este gasto ya forma parte de su arqueo.' : 'Anular gasto'"
                                                    :aria-label="'Anular gasto: ' + expense.concept"
                                                    :loading="cancelingId === expense.id"
                                                    :disabled="isExpenseLocked(expense)"
                                                    @click="cancelExpense(expense)">
                                                    Anular gasto
                                                </FgButton>
                                                <small
                                                    v-if="expense.status === 'active' && isExpenseLocked(expense)"
                                                    class="fg-cash__muted d-block">
                                                    Turno cerrado
                                                </small>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                    <template #footer>
                        <CursorPaginator
                            v-if="!listError || Boolean(expensesCursor)"
                            :pagination="expenses"
                            :loading="loading"
                            :failed="listError"
                            :has-cursor="Boolean(expensesCursor)"
                            singular="gasto"
                            plural="gastos"
                            aria-label="Paginación de gastos"
                            @navigate="loadExpenses"
                            @reset="loadExpenses()"/>
                    </template>
                </RecordListSection>
            </section>
        </div>
    </InitialLoadTransition>
    <div
        class="modal fade fg-modal"
        id="miscExpenseModal"
        tabindex="-1"
        aria-labelledby="expense-modal-title"
        data-bs-backdrop="static"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div v-if="hasCashAction('create')" class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="expense-modal-title" class="modal-title fg-modal__title">Registrar gasto</h2>
                    <button
                        type="button"
                        class="fg-modal-close"
                        data-bs-dismiss="modal"
                        :disabled="saving"
                        aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"/>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack"><p class="fg-cash__muted mb-0">Registra el concepto y el importe. Si eliges una caja abierta, el gasto descontará su saldo.</p><CashExpenseFields :form="form" :errors="errors" :options="options"/></div>
                <div class="modal-footer fg-modal__footer">
                    <FgButton tone="secondary" data-bs-dismiss="modal" :disabled="saving">Cerrar</FgButton>
                    <FgButton :disabled="saving" :loading="saving" @click="submit">
                        {{ saving ? 'Registrando gasto…' : 'Registrar gasto' }}
                    </FgButton>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {emptyCursorPagination, cursorRequest} from "@System/Helpers/CursorPagination.js";
import {showModalWithFocusReturn, clearModalFocusReturn} from "@/Shared/modal-focus.js";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import FgResponsiveFilters from "@System/Components/Figma/FgResponsiveFilters.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputDate from "@System/Components/InputDate.vue";
import CashPageSkeleton from "../cash_shared/CashPageSkeleton.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import CashActionsMixin from "../cash_shared/cashActions.js";
import CashExpenseFields from "../cash_shared/CashExpenseFields.vue";
import {newCashExpenseForm} from "../cash_shared/cashForms.js";

export default {
    mixins: [InitialPageMixin, CashActionsMixin],
    cashActionModals: {miscExpenseModal: "create"},
    components: {CursorPaginator, FgPageHeader, FgResponsiveFilters, FgEmptyState, ResponsiveTable, FgField, SearchInput, FgSelect, InputDate, CashPageSkeleton, FgButton, RecordListSection, RecordListStateRow, CashExpenseFields},
    data() {
        return {
            routes: Requests.config({entity: "misc_expenses"}).routes,
            expenses: emptyCursorPagination(),
            expensesRequestLink: null, expensesCursor: null,
            filters: {word: "", status: null, branch_id: null, date_from:"", date_to:""},
            appliedFilters: null,
            options: {branches: [], cashSessions: [], paymentMethods: [], currencies: [], categories: [], users: []},
            form: {},
            errors: {},
            loading: false,
            listError: false,
            saving: false,
            initError: false,
            queryError: "",
            cancelingId: null,
            requestSequence: 0, initRequestSequence: 0, pageDisposed: false
        };
    },
    computed: {
        statusOptions() { return [{id:"active",label:"Activo"},{id:"canceled",label:"Anulado"}]; },
        branchOptions() { return this.options.branches.map(option => ({...option,label:option.name})); },
        currencyOptions() { return this.options.currencies.map(option => ({...option,label:option.name || option.code})); },
        categoryOptions() { return this.options.categories.map(option => ({...option,label:option.name})); },
        paymentMethodOptions() { return this.options.paymentMethods.map(option => ({...option,label:option.name})); },
        userOptions() { return this.options.users.map(option => ({...option,label:option.name})); },
        sessionOptions() { return this.options.cashSessions.filter(session => !this.form.branch_id || session.branch_id === this.form.branch_id).map(session => ({...session,label:session.register?.name || `Turno ${session.id}`})); },
        hasAppliedFilters() {
            return Object.values(this.appliedFilters ?? {}).some(value => String(value || "").trim() !== "");
        }
    },
    watch: {
        "form.branch_id"() { if(!this.sessionOptions.some(session => session.id === this.form.cash_session_id)) this.form.cash_session_id = null; }
    },
    async mounted() {
        navbarItem("menu-parent-operations", {addClass: "open"});
        navbarItem("menu-misc-expenses", {addClass: "active"});
        const initialized = await this.loadInitialParams(() => this.initialize());
        if(initialized) await this.loadExpenses();
    },
    beforeUnmount() {
        clearModalFocusReturn(document.getElementById("miscExpenseModal"));
        this.pageDisposed = true;
        this.requestSequence++;
        this.initRequestSequence++;
    },
    methods: {
        clearFilters() {
            if(this.loading) return;
            this.filters = {word: "", status: null, branch_id: null, date_from:"",date_to:""};
            this.searchExpenses();
            return Alerts.showFiltersCleared();
        },
        async initialize() {
            const sequence = ++this.initRequestSequence;
            this.applyCashActions();
            const params = await Requests.get({route: this.routes.initParams});
            if(this.pageDisposed || sequence !== this.initRequestSequence) return false;
            this.initError = !Requests.valid({result:params});
            if(!this.initError) {
                this.options = {...this.options, ...(params.data.data || {})};
                this.applyCashActions(params.data.data?.actions);
            }
            else this.queryError = params.data?.msg || "Revisa tu conexión y vuelve a intentar.";
            return !this.initError;
        },
        async retryInitialLoad() {
            this.initialLoading = true;
            const initialized = await this.loadInitialParams(() => this.initialize());
            if(initialized) await this.loadExpenses();
        },
        searchExpenses() {
            if(this.loading) return;
            this.appliedFilters = {...this.filters};
            return this.loadExpenses();
        },
        async loadExpenses(url = null) {
            if(this.loading) return;
            url = typeof url === "object" ? url?.url : url;
            const sequence = this.requestSequence = (this.requestSequence || 0) + 1;
            this.listError = false;
            this.appliedFilters ??= {...this.filters};
            const request = cursorRequest(this.routes.list, url, this.appliedFilters);
            this.expensesRequestLink = url ?? null;
            this.expensesCursor = request.data.cursor || null;
            this.loading = true;

            try {
                this.expenses = emptyCursorPagination();
                const result = await Requests.get(request);
                if(this.pageDisposed || sequence !== this.requestSequence) return;
                this.listError = !result.bool;
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.listError) this.expenses = result.data;
            } finally {
                if(sequence === this.requestSequence) this.loading = false;
            }
        },
        openCreate() {
            if(!this.hasCashAction("create") || this.saving) return;
            this.errors = {};
            this.form = newCashExpenseForm(this.options);
            showModalWithFocusReturn(document.getElementById("miscExpenseModal"));
        },
        async submit() {
            if(!this.hasCashAction("create") || this.saving) return;
            this.saving = true;
            const result = await Requests.post({route: this.routes.store, data: this.form});
            this.saving = false;
            if(!result.bool) {
                this.errors = result.errors || result.data?.errors || {};
                Alerts.toastrs({type: "error", subtitle: result.data?.msg || "Revisa los campos ingresados."});
                return;
            }
            bootstrap.Modal.getInstance(document.getElementById("miscExpenseModal"))?.hide();
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.loadExpenses();
        },
        isExpenseLocked(expense) {
            return Boolean(expense.cash_session && expense.cash_session.status !== "open");
        },
        async cancelExpense(expense) {
            if(!this.hasCashAction("operate") || this.cancelingId || this.isExpenseLocked(expense)) return;
            const confirmed = await Alerts.confirmAction({
                title: "¿Anular gasto?",
                text: "Si el gasto está vinculado a caja, su salida también se anulará.",
                icon: "warning",
                confirmButtonText: "Anular gasto"
            });
            if(!confirmed || !this.hasCashAction("operate") || this.cancelingId || this.isExpenseLocked(expense)) return;
            this.cancelingId = expense.id;
            const result = await Requests.patch({route: `${this.routes.consult}/${expense.id}/cancel`});
            this.cancelingId = null;
            Alerts.toastrs({type: result.bool ? "success" : "error", subtitle: result.data.msg});
            if(result.bool) this.loadExpenses();
        },
        formatDate(value) {
            if(!value) return "-";
            return new Intl.DateTimeFormat("es-PE").format(new Date(`${String(value).slice(0, 10)}T00:00:00`));
        },
        money(expense) {
            return Utils.formatCurrencyAmount(expense.amount, expense.currency);
        }
    }
};
</script>
