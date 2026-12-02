<template>
    <FgPageHeader title="Gastos varios" description="Consulta los egresos operativos y su trazabilidad en caja.">
        <template #actions>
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
                                        <th scope="col" role="columnheader" class="text-center fg-cash-table__actions">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <RecordListStateRow
                                        v-if="loading || listError || !(expenses.data?.length)"
                                        :column-count="7"
                                        :loading="loading"
                                        :failed="listError"
                                        loading-label="Buscando gastos…"
                                        error-title="No se pudieron consultar los gastos"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="expensesCursor ? 'No hay gastos en esta página' : hasAppliedFilters ? 'No encontramos gastos con estos filtros' : 'Aún no hay gastos registrados'"
                                        :empty-description="expensesCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar con estos filtros.' : hasAppliedFilters ? 'Prueba con otro concepto, periodo o sucursal, o limpia los filtros.' : 'Registra un gasto para controlar los egresos de tu operación.'"
                                        @retry="loadExpenses(expensesRequestLink)">
                                        <FgButton v-if="hasAppliedFilters" tone="secondary" @click="clearFilters">
                                            Limpiar filtros
                                        </FgButton>
                                        <FgButton v-else icon="fa-solid fa-plus" @click="openCreate">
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
                                            <td role="cell" class="text-center fg-cash-table__actions">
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
            <div class="modal-content">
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
                <div class="modal-body fg-modal__body fg-stack">
                    <p class="fg-cash__muted mb-0">
                        Registra el concepto y el importe. Si eliges una caja abierta, el gasto descontará su saldo.
                    </p>
                    <div class="fg-cash-form-grid">
                        <InputText
                            class="fg-cash-form-grid__wide"
                            v-model="form.concept"
                            title="Concepto"
                            isRequired
                            maxlength="255"
                            hasTextBottom
                            :textBottomInfo="errors.concept"
                            placeholder="Ej. Movilidad para reparto"/>
                        <InputDate
                            v-model="form.expense_date"
                            title="Fecha del gasto"
                            isRequired
                            hasTextBottom
                            :textBottomInfo="errors.expense_date"/>
                        <InputNumber
                            v-model="form.amount"
                            title="Importe"
                            isRequired
                            :min-value="0"
                            hasTextBottom
                            :textBottomInfo="errors.amount"/>
                        <FgField label="Moneda" required :error="errors.currency_id">
                            <FgSelect
                                v-model="form.currency_id"
                                :options="currencyOptions"
                                :reduce="option => option.id"
                                :clearable="false"
                                :searchable="false"
                                placeholder="Selecciona una moneda"/>
                        </FgField>
                        <FgField label="Categoría" :error="errors.misc_expense_category_id">
                            <FgSelect
                                v-model="form.misc_expense_category_id"
                                :options="categoryOptions"
                                :reduce="option => option.id"
                                placeholder="Sin categoría"/>
                        </FgField>
                    </div>
                    <div class="fg-cash-form-section">
                        <h3>Registro en caja</h3>
                        <div class="fg-cash-form-grid">
                            <FgField label="Sucursal" :error="errors.branch_id">
                                <FgSelect
                                    v-model="form.branch_id"
                                    :options="branchOptions"
                                    :reduce="option => option.id"
                                    placeholder="Sin sucursal"/>
                            </FgField>
                            <FgField
                                label="Caja abierta"
                                :error="errors.cash_session_id"
                                help="Déjalo vacío si este gasto no debe descontarse de una caja.">
                                <FgSelect
                                    v-model="form.cash_session_id"
                                    :options="sessionOptions"
                                    :reduce="option => option.id"
                                    placeholder="No afectar caja"/>
                            </FgField>
                            <FgField label="Método de pago" :error="errors.payment_method_id">
                                <FgSelect
                                    v-model="form.payment_method_id"
                                    :options="paymentMethodOptions"
                                    :reduce="option => option.id"
                                    placeholder="Efectivo / caja"/>
                            </FgField>
                            <FgField label="Responsable" :error="errors.responsible_user_id">
                                <FgSelect
                                    v-model="form.responsible_user_id"
                                    :options="userOptions"
                                    :reduce="option => option.id"
                                    placeholder="Sin responsable asignado"/>
                            </FgField>
                        </div>
                    </div>
                    <div class="fg-cash-form-grid">
                        <InputText
                            v-model="form.reference"
                            title="Referencia"
                            maxlength="100"
                            hasTextBottom
                            :textBottomInfo="errors.reference"
                            placeholder="Opcional"/>
                        <InputText
                            v-model="form.observation"
                            title="Observación"
                            maxlength="2000"
                            hasTextBottom
                            :textBottomInfo="errors.observation"
                            placeholder="Opcional"/>
                    </div>
                </div>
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
import InputNumber from "@System/Components/InputNumber.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputText from "@System/Components/InputText.vue";
import InputDate from "@System/Components/InputDate.vue";
import CashPageSkeleton from "../cash_shared/CashPageSkeleton.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";

export default {
    mixins: [InitialPageMixin],
    components: {CursorPaginator, FgPageHeader, FgResponsiveFilters, FgEmptyState, ResponsiveTable, FgField, InputNumber, SearchInput, FgSelect, InputText, InputDate, CashPageSkeleton, FgButton, RecordListSection, RecordListStateRow},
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
        navbarItem("menu-parent-cash", {addClass: "open"});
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
            const params = await Requests.get({route: this.routes.initParams});
            if(this.pageDisposed || sequence !== this.initRequestSequence) return false;
            this.initError = !Requests.valid({result:params});
            if(!this.initError) this.options = {...this.options, ...(params.data.data || {})};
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
            if(this.saving) return;
            const now = new Date();
            const today = `${now.getFullYear()}-${String(now.getMonth()+1).padStart(2,"0")}-${String(now.getDate()).padStart(2,"0")}`;
            this.errors = {};
            this.form = {
                concept: "", expense_date: today, amount: "",
                currency_id: this.options.currencies[0]?.id || null,
                misc_expense_category_id: null, branch_id: this.options.branches[0]?.id || null,
                cash_session_id: null, payment_method_id: null,
                responsible_user_id: null, reference: "", observation: ""
            };
            showModalWithFocusReturn(document.getElementById("miscExpenseModal"));
        },
        async submit() {
            if(this.saving) return;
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
            if(this.cancelingId || this.isExpenseLocked(expense)) return;
            const confirmed = await Alerts.confirmAction({
                title: "¿Anular gasto?",
                text: "Si el gasto está vinculado a caja, su salida también se anulará.",
                icon: "warning",
                confirmButtonText: "Anular gasto"
            });
            if(!confirmed) return;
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
