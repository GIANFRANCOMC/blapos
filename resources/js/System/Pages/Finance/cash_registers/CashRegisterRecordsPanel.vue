<template>
    <section class="fg-cash-history__panel" :aria-label="isMovements ? 'Movimientos de caja' : 'Gastos'">
        <div v-if="!detailLoading && !selectedExpense && !detailError" class="fg-cash-movements-toolbar">
                <FgField v-if="sourceOptions.length" label="Ver" :input-id="idPrefix + '-source'"><FgSelect :model-value="sourceValue" :options="sourceOptions" :reduce="option => option.id" :clearable="false" :searchable="false" :disabled="sourceBusy" @update:model-value="value => $emit('select-source', value)"/></FgField>
                <div class="fg-cash-detail__panel-actions"><FgButton v-if="canCreate" ref="createButton" :icon="isMovements ? 'fa-solid fa-right-left' : 'fa-solid fa-plus'" :disabled="(scoped && !openSession) || sourceBusy || loading || optionsLoading || (!scoped && isMovements && !sessionOptions.length)" @click="openEditor($event.currentTarget)">{{ isMovements ? 'Registrar movimiento' : 'Registrar gasto' }}</FgButton><FgButton v-if="isMovements && expenseCreateAvailable && options.actions?.createExpense === true" icon="fa-solid fa-plus" :loading="preparingExpense" :disabled="sourceBusy" @click="$emit('create-expense', $event.currentTarget)">Registrar gasto</FgButton><FgButton v-if="canExport" tone="secondary" :loading="downloading" :disabled="loading || sourceBusy" @click="download">Descargar</FgButton></div>
            </div>
        <FgListLoading v-if="optionsLoading && !optionsReady" :label="isMovements ? 'Preparando movimientos…' : 'Preparando gastos…'"/>
        <FgEmptyState v-else-if="!optionsReady && error" state="error" :title="isMovements ? 'No se pudieron preparar los movimientos' : 'No se pudieron preparar los gastos'" :description="error"><FgButton tone="secondary" @click="initialize">Volver a intentar</FgButton></FgEmptyState>
        <section v-else-if="detailLoading || selectedExpense || detailError" class="fg-cash-history__panel" aria-label="Detalle del gasto">
            <header class="fg-cash-detail__editor-heading"><FgButton tone="secondary" @click="closeDetail">Volver al listado</FgButton><h3>Detalle del gasto</h3></header>
            <FgListLoading v-if="detailLoading" label="Cargando gasto…"/>
            <FgEmptyState v-else-if="detailError" state="error" title="No se pudo consultar el gasto" :description="detailError"/>
            <template v-else><h4>{{ selectedExpense.concept }}</h4><dl class="fg-cash-expense-detail"><div><dt>Importe</dt><dd>{{ money(selectedExpense) }}</dd></div><div><dt>Fecha</dt><dd>{{ formatDate(selectedExpense.expense_date) }}</dd></div><div><dt>Estado</dt><dd>{{ selectedExpense.status === 'active' ? 'Activo' : 'Anulado' }}</dd></div><div><dt>Caja</dt><dd>{{ selectedExpense.cash_session?.register?.name || 'Sin caja' }}</dd></div><div><dt>Sucursal</dt><dd>{{ selectedExpense.branch?.name || 'Sin sucursal' }}</dd></div><div><dt>Responsable</dt><dd>{{ selectedExpense.responsible_user?.name || 'Sin responsable' }}</dd></div><div><dt>Método de pago</dt><dd>{{ selectedExpense.payment_method?.name || 'Efectivo / caja' }}</dd></div><div><dt>Categoría</dt><dd>{{ selectedExpense.category?.name || 'Sin categoría' }}</dd></div><div><dt>Referencia</dt><dd>{{ selectedExpense.reference || 'Sin referencia' }}</dd></div><div v-if="selectedExpense.description"><dt>Descripción</dt><dd>{{ selectedExpense.description }}</dd></div><div v-if="selectedExpense.observation"><dt>Observación</dt><dd>{{ selectedExpense.observation }}</dd></div></dl></template>
        </section>
        <template v-else>
            <p v-if="scoped && canCreate && !openSession" class="fg-help" role="status">Esta caja no tiene un turno abierto. Puedes consultar sus registros; abre un turno desde Cajas para registrar una operación.</p>
            <form class="fg-filter-bar fg-filter-bar--compact fg-cash-history__filters" :class="{'fg-cash-detail__filters--expenses': !isMovements, 'fg-cash-history__filters--global': !scoped}" @submit.prevent="applyFilters">
                <SearchInput v-model="draft.search" title="Búsqueda" :placeholder="isMovements ? 'Referencia o responsable' : 'Concepto o referencia'" :id="idPrefix + '-search'" v-bind="systemFieldAttrs('cashRegisterFilters', 'filter.search')" has-text-bottom :text-bottom-info="[filterErrors.search || filterErrors._form].filter(Boolean)"/>
                <FgField v-if="!scoped" label="Sucursal" :input-id="idPrefix + '-branch'"><FgSelect v-model="draft.branch_id" :options="branchOptions" :reduce="option => option.id" placeholder="Todas las sucursales"/></FgField>
                <FgField v-if="!scoped && isMovements" label="Caja" :input-id="idPrefix + '-register'"><FgSelect v-model="draft.cash_register_id" :options="registerOptions" :reduce="option => option.id" placeholder="Todas las cajas"/></FgField>
                <FgField v-if="!scoped && !isMovements" label="Origen" :input-id="idPrefix + '-origin'"><FgSelect v-model="draft.cash_source" :options="[{id: '', label: 'Todos los gastos'}, {id: 'register', label: 'Desde caja'}, {id: 'unlinked', label: 'Sin caja'}]" :reduce="option => option.id" :clearable="false" :searchable="false"/></FgField>
                <FgField v-if="isMovements" label="Tipo" :input-id="idPrefix + '-type'"><FgSelect v-model="draft.movement_type" :options="[{id: '', label: 'Todos los tipos'}, ...movementTypes]" :reduce="option => option.id" :searchable="false" :clearable="false"/></FgField>
                <FgField v-else label="Estado" :input-id="idPrefix + '-status'"><FgSelect v-model="draft.status" :options="[{id: '', label: 'Todos los estados'}, ...statuses]" :reduce="option => option.id" :searchable="false" :clearable="false"/></FgField>
                <FgField label="Desde" :input-id="idPrefix + '-from'" :error="filterErrors.date_from"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.date_from" type="date" class="fg-input" :max="draft.date_to || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                <FgField label="Hasta" :input-id="idPrefix + '-to'" :error="filterErrors.date_to"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.date_to" type="date" class="fg-input" :min="draft.date_from || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                <FgField v-if="isMovements" label="Método de pago" :input-id="idPrefix + '-payment'"><FgSelect v-model="draft.payment_method_id" :options="[{id: null, label: 'Todos los métodos'}, ...paymentMethods]" :reduce="option => option.id" :clearable="false" :searchable="paymentMethods.length > 6"/></FgField>
                <div class="fg-filter-bar__actions"><SearchButton type="submit" :loading="loading"/><FgButton tone="secondary" :disabled="loading" @click="clearFilters">Limpiar filtros</FgButton></div>
            </form>
            <RecordListSection :title="isMovements ? 'Movimientos registrados' : 'Gastos registrados'" :count="page.data.length" :singular="isMovements ? 'movimiento' : 'gasto'" :plural="isMovements ? 'movimientos' : 'gastos'" :loading="loading" :failed="Boolean(error)">
                <template #heading="{headingId}">
                    <h2 :id="headingId" class="fg-section-title">{{ applied.search.trim() ? 'Resultados de «' + applied.search.trim() + '»' : (isMovements ? 'Movimientos registrados' : 'Gastos registrados') }}</h2>
                    <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading || !optionsReady" @update:model-value="changeSort"/>
                </template>
                <template #table><ResponsiveTable class="fg-cash-table-scroll"><table class="fg-table fg-cash-table fg-cash-history__table mb-0" :class="{'fg-cash-history__table--state': loading || error || !page.data.length}">
                    <thead v-if="!loading && !error && page.data.length" class="fg-table-header-surface"><tr><th scope="col">Fecha</th><th scope="col">{{ isMovements ? 'Tipo / referencia' : 'Concepto' }}</th><th scope="col">{{ isMovements ? 'Método de pago' : 'Responsable' }}</th><th scope="col" class="text-end">Importe</th><th v-if="!isMovements" scope="col" class="text-center">Estado</th><th v-if="!isMovements && canCancel" scope="col" class="fg-cash-table__actions">Acciones</th></tr></thead>
                    <tbody>
                        <RecordListStateRow :illustration="hasFilters ? 'search' : 'finance'" v-if="loading || error || !page.data.length" :column-count="isMovements ? 4 : canCancel ? 6 : 5" :loading="loading" :failed="Boolean(error)" :loading-label="isMovements ? 'Buscando movimientos…' : 'Buscando gastos…'" :error-title="isMovements ? 'No se pudieron consultar los movimientos' : 'No se pudieron consultar los gastos'" :error-description="error" :empty-title="hasFilters ? 'No encontramos registros con estos filtros' : isMovements ? 'Aún no hay movimientos en esta caja' : 'Aún no hay gastos en esta caja'" :empty-description="hasFilters ? 'Prueba con otro texto, estado o periodo.' : 'Los registros vinculados a esta caja aparecerán aquí.'" @retry="loadPage(lastLink)"/>
                        <template v-else><tr v-for="record in page.data" :key="record.id">
                            <td><span>{{ isMovements ? formatDateTime(record.occurred_at) : formatDate(record.expense_date) }}</span><small v-if="isMovements && record.user?.name">{{ record.user.name }}</small><small v-if="!scoped">{{ record.register?.name || record.cash_session?.register?.name || (isMovements ? 'Caja' : 'Sin caja') }}<template v-if="record.branch?.name"> · {{ record.branch.name }}</template></small></td>
                            <td><button v-if="isMovements && record.origin_type === 'misc_expense' && canViewExpense" class="fg-link fg-cash-detail__record-link" type="button" :aria-label="'Ver gasto ' + (record.reference || record.origin_id)" @click="$emit('inspect-expense', record.origin_id)">Gasto</button><span v-else-if="isMovements">{{ record.movement_label || (record.origin_type === 'misc_expense' ? 'Gasto' : movementLabel(record.movement_type)) }}</span><button v-else class="fg-link fg-cash-detail__record-link" type="button" @click="inspectDetail(record.id)">{{ record.concept }}</button><small>{{ isMovements ? record.reference || 'Sin referencia' : record.category?.name || record.reference || 'Sin categoría' }}</small></td>
                            <td>{{ isMovements ? record.payment_method?.name || 'Efectivo / caja' : record.responsible_user?.name || 'Sin responsable' }}</td>
                            <td class="text-end fg-money__value">{{ isMovements ? 'S/ ' + separatorNumber(record.amount) : money(record) }}</td>
                            <td v-if="!isMovements" class="text-center"><span class="fg-badge" :class="record.status === 'active' ? 'fg-badge--success' : 'fg-badge--danger'">{{ record.status === 'active' ? 'Activo' : 'Anulado' }}</span></td>
                            <td v-if="!isMovements && canCancel" class="fg-cash-table__actions"><FgButton v-if="record.status === 'active'" class="fg-button--small" tone="danger" icon="fa-solid fa-ban" :loading="cancelingId === record.id" :disabled="expenseLocked(record) || Boolean(cancelingId)" :title="expenseLocked(record) ? 'El turno está cerrado. Este gasto ya forma parte de su arqueo.' : 'Anular gasto'" @click="cancelExpense(record)">Anular gasto</FgButton><small v-if="record.status === 'active' && expenseLocked(record)">Turno cerrado</small></td>
                        </tr></template>
                    </tbody>
                </table></ResponsiveTable></template>
                <template #footer><FgButton v-if="canResetPage" ref="resetButton" tone="secondary" @click="loadPage()">Volver al inicio</FgButton><CursorPaginator v-else-if="showPagination" :pagination="page" :loading="loading" :has-cursor="Boolean(lastLink)" :singular="isMovements ? 'movimiento' : 'gasto'" :plural="isMovements ? 'movimientos' : 'gastos'" :aria-label="isMovements ? 'Paginación de movimientos de caja' : 'Paginación de gastos de caja'" @navigate="loadPage" @reset="loadPage()"/></template>
            </RecordListSection>
        </template>
        <CashTransactionModal ref="transaction" :modal-id="idPrefix + '-transaction'" :resource="resource" :form="form" :errors="errors" :options="options" :types="movementTypes" :payment-methods="paymentMethods" :sessions="sessionOptions" :register="register" :scoped="scoped" :allowed="canCreate" :saving="saving" :submit-disabled="scoped && !openSession" @submit="saveRecord" @closed="transactionClosed"/>
    </section>
</template>
<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import SearchButton from '@/Shared/SearchButton.vue';
import FgListLoading from '@System/Components/Figma/FgListLoading.vue';
import FgEmptyState from '@System/Components/Figma/FgEmptyState.vue';
import SearchInput from '@System/Components/Generics/SearchInput.vue';
import RecordListSection from '@System/Components/Generics/RecordListSection.vue';
import RecordListStateRow from '@System/Components/Generics/RecordListStateRow.vue';
import ResponsiveTable from '@/Shared/ResponsiveTable.vue';
import CursorPaginator from '@System/Components/CursorPaginator.vue';
import CashTransactionModal from './CashTransactionModal.vue';
import {emptyCursorPagination} from '@System/Helpers/CursorPagination.js';
import {createLatestRequest} from '@System/Helpers/LatestRequest.js';
import {separatorNumber, formatCurrencyAmount} from '@/Shared/Numbers.js';
import * as Alerts from '@System/Helpers/Alerts.js';
import {beginFormValidation} from '@System/Helpers/FormValidationDialog.js';
import {systemFieldAttrs, systemFormLimitErrors} from '@System/Helpers/SystemFormLimits.js';
import {newCashMovementForm, cashMovementPayload, newCashExpenseForm, scopedCashExpensePayload, globalCashExpensePayload, cashMovementTypes, cashFormLabels} from '../cash_shared/cashForms.js';
import {emptyCashRecordFilters, fetchCashRecordOptions, fetchCashRecordPage, fetchCashExpense, storeCashRecord, cancelCashRecord, downloadCashRecords} from './cashRegisterRecords.js';
import {cashHistoryFilterErrors, cashHistoryError} from './cashRegisterHistory.js';
let sequence = 0;
export default {
    name: 'CashRegisterRecordsPanel', inheritAttrs: false,
    components: {LocalizedDateField, ListOrderSelect, FgField, FgSelect, FgButton, SearchButton, FgListLoading, FgEmptyState, SearchInput, RecordListSection, RecordListStateRow, ResponsiveTable, CursorPaginator, CashTransactionModal},
    emits: ['financial-change', 'busy', 'return-list', 'inspect-expense', 'select-source', 'create-expense', 'transaction-closed'],
    props: {registerId: {type: [String, Number], default: null}, register: Object, baseRoute: {type: String, default: '/cash-registers'}, resource: {type: String, required: true, validator: value => ['movements', 'miscExpenses'].includes(value)}, active: Boolean, canViewExpense: Boolean, createToken: {type: Number, default: 0}, detailExpenseId: [String, Number], sourceOptions: {type: Array, default: () => []}, sourceValue: String, sourceBusy: Boolean, expenseCreateAvailable: Boolean, preparingExpense: Boolean, transactionOpener: Object},
    data() {return {sortDirection: "desc", sortOptions: [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}], idPrefix: `cash-records-${++sequence}`, initialized: false, pageReady: false, dirty: false, dirtyLink: null, interrupted: false, optionsReady: false, optionsLoading: false, options: {}, draft: emptyCashRecordFilters(), applied: emptyCashRecordFilters(), filterErrors: {}, page: emptyCursorPagination(), loading: false, error: '', lastLink: null, editing: false, form: {}, errors: {}, saving: false, cancelingId: null, downloading: false, consumedCreateToken: 0, selectedExpense: null, detailLoading: false, detailError: '', readRequest: createLatestRequest(), optionsRequest: createLatestRequest(), writeRequest: createLatestRequest(), downloadRequest: createLatestRequest(), detailRequest: createLatestRequest()};},
    computed: {
        isMovements() {return this.resource === 'movements';},
        scoped() {return this.registerId != null;},
        canCreate() {return this.active && this.optionsReady && this.options.actions?.create === true;},
        canExport() {return this.isMovements && this.active && this.optionsReady && this.options.actions?.export === true;},
        canCancel() {return !this.isMovements && this.active && this.optionsReady && this.options.actions?.operate === true;},
        openSession() {return this.scoped && this.options.openSession?.status === 'open' ? this.options.openSession : null;},
        movementTypes() {return this.options.movementTypes || cashMovementTypes();},
        statuses() {return this.options.statuses || [{id: 'active', label: 'Activo'}, {id: 'canceled', label: 'Anulado'}];},
        paymentMethods() {return (this.options.paymentMethods || []).map(row => ({...row, label: row.name || row.label}));},
        branchOptions() {return (this.options.branches || []).map(row => ({...row, label: row.name}));},
        registerOptions() {return (this.options.cashRegisters || []).filter(row => !this.draft.branch_id || String(row.branch_id || row.branch?.id) === String(this.draft.branch_id)).map(row => ({...row, label: row.name}));},
        sessionOptions() {return (this.options.cashSessions || []).map(row => ({...row, label: `${row.register?.name || row.cash_register?.name || 'Turno ' + row.id}${row.branch?.name ? ' · ' + row.branch.name : ''}`}));},
        showPagination() {return !this.error && (this.page.data.length > 0 || (this.loading && Boolean(this.lastLink)));},
        canResetPage() {return this.active && this.optionsReady && !this.loading && Boolean(this.lastLink) && (Boolean(this.error) || !this.page.data.length);},
        hasFilters() {return Object.values(this.applied).some(value => value !== '' && value !== null);}
    },
    watch: {registerId: {immediate: true, handler() {this.initialize();}}, baseRoute() {this.initialize();}, resource() {this.initialize();}, active(value) {if(value) this.resume(); else this.cancelRequests({preserve: true});}, canCreate(value) {if(!value && this.editing) this.cancelTransaction();}, createToken() {this.fulfillIntent();}, detailExpenseId() {this.fulfillIntent();}, 'draft.branch_id'() {this.draft.cash_register_id = null;}, 'form.cash_source'() {this.form.cash_session_id = null;}},
    beforeUnmount() {this.cancelRequests();},
    methods: {
        systemFieldAttrs,
        context() {return {baseRoute: this.baseRoute, id: this.registerId, resource: this.resource};},
        sameContext(context) {return this.active && String(context.id) === String(this.registerId) && context.baseRoute === this.baseRoute && context.resource === this.resource;},
        async initialize() {
            this.cancelRequests(); this.draft = emptyCashRecordFilters(); this.applied = emptyCashRecordFilters(); this.filterErrors = {}; this.lastLink = null; this.error = ''; this.options = {}; this.optionsReady = false;
            if(!this.active) return;
            this.initialized = true;
            if(await this.loadOptions()) {if(this.fulfillIntent()) return; return this.loadPage();}
            if(this.createToken > this.consumedCreateToken) {this.consumedCreateToken = this.createToken; this.$emit('transaction-closed'); Alerts.toastrs({type: 'error', subtitle: this.error || 'No se pudo preparar el registro del gasto.'});}
        },
        async loadOptions() {
            if(!this.active) return false;
            const context = this.context(), ticket = this.optionsRequest.start(); this.optionsLoading = true;
            try {const options = await fetchCashRecordOptions(context, ticket.signal); if(!ticket.current() || !this.sameContext(context)) return false; this.options = options; this.optionsReady = true; return true;}
            catch(error) {if(ticket.current()) {this.error = cashHistoryError(error, this.isMovements ? 'los movimientos' : 'los gastos'); this.optionsReady = false; this.options = {};} return false;}
            finally {if(ticket.current()) {this.optionsLoading = false; this.optionsRequest.finish(ticket);}}
        },
        cancelRequests({preserve = false} = {}) {
            this.cancelTransaction();
            this.interrupted ||= this.loading || this.optionsLoading;
            for(const request of [this.readRequest, this.optionsRequest, this.writeRequest, this.downloadRequest, this.detailRequest]) request.cancel();
            this.loading = false; this.optionsLoading = false; this.saving = false; this.cancelingId = null; this.downloading = false; this.detailLoading = false; this.$emit('busy', false);
            if(!preserve) {this.page = emptyCursorPagination(); this.pageReady = false; this.initialized = false; this.options = {}; this.optionsReady = false; this.editing = false; this.form = {}; this.errors = {}; this.dirty = false; this.dirtyLink = null; this.interrupted = false; this.selectedExpense = null; this.detailError = ''; this.consumedCreateToken = 0;}
        },
        async resume() {if(!this.initialized || !this.optionsReady) return this.initialize(); if(this.fulfillIntent()) return; if(this.dirty) {if(await this.loadOptions()) return this.loadPage(this.dirtyLink);} else if(this.interrupted || !this.pageReady) return this.loadPage(this.lastLink);},
        markDirty({preserveCursor = false} = {}) {this.dirty = true; this.dirtyLink = preserveCursor ? this.lastLink : null; if(this.active) return this.resume();},
        applyFilters() {if(!this.active || this.loading || !this.optionsReady) return; this.filterErrors = cashHistoryFilterErrors(this.draft, systemFormLimitErrors); if(Object.keys(this.filterErrors).length) {this.$nextTick(() => document.getElementById(this.idPrefix + (this.filterErrors.search ? '-search' : this.filterErrors.date_from ? '-from' : '-to'))?.focus()); return;} this.applied = {...this.draft}; return this.loadPage();},
        clearFilters() {if(this.loading) return; this.draft = emptyCashRecordFilters(); return this.applyFilters();},
        changeSort(direction) {
            if(!this.active || this.loading || !this.optionsReady || direction === this.sortDirection || !["asc", "desc"].includes(direction)) return;
            this.sortDirection = direction;
            return this.loadPage();
        },
        async loadPage(link = null) {
            if(!this.active || !this.optionsReady) return;
            const context = this.context(), ticket = this.readRequest.start(); this.loading = true; this.page = emptyCursorPagination(); this.error = ''; this.lastLink = link; this.dirty = false; this.interrupted = false;
            try {const page = await fetchCashRecordPage({...context, filters: this.sortDirection === "asc" ? {...this.applied, sort_direction: "asc"} : this.applied, link}, ticket.signal); if(ticket.current() && this.sameContext(context)) {this.page = page; this.pageReady = true;}}
            catch(error) {if(ticket.current()) {this.error = cashHistoryError(error, this.isMovements ? 'los movimientos' : 'los gastos'); if([401,403,404,419].includes(error?.response?.status)) {this.options = {}; this.optionsReady = false; this.editing = false;}}}
            finally {if(ticket.current()) {this.loading = false; this.readRequest.finish(ticket); if(this.canResetPage) this.$nextTick(() => {if(this.sameContext(context) && this.canResetPage) this.$refs.resetButton?.$el?.focus({preventScroll: true});});}}
        },
        openEditor(opener = null) {
            if(!this.canCreate || (this.scoped && !this.openSession) || this.loading || this.saving || this.cancelingId || this.editing) return;
            this.selectedExpense = null; this.detailError = ''; this.errors = {}; this.form = this.isMovements ? {...newCashMovementForm(), cash_session_id: null} : newCashExpenseForm(this.options, {branchId: this.register?.branch?.id, sessionId: this.openSession?.id});
            this.editing = true; this.$emit('busy', true);
            const context = this.context(), parent = this.$el?.closest?.('.modal.show');
            this.$nextTick(async() => {if(!this.editing || !this.sameContext(context) || !this.canCreate) return; const opened = await this.$refs.transaction?.open({parent, opener: opener || this.$refs.createButton?.$el || document.activeElement}); if(opened === false) this.transactionClosed();});
        },
        fulfillIntent() {if(!this.active || !this.optionsReady) return false; if(this.createToken > this.consumedCreateToken) {this.consumedCreateToken = this.createToken; this.openEditor(this.transactionOpener); if(!this.editing) {this.$emit('transaction-closed'); Alerts.toastrs({type: 'warning', subtitle: this.scoped && !this.openSession ? 'Esta caja no tiene un turno abierto. Abre un turno antes de registrar un gasto.' : 'Tu permiso para registrar gastos ya no está disponible.'});} return true;} if(!this.isMovements && this.detailExpenseId && String(this.selectedExpense?.id) !== String(this.detailExpenseId)) {this.inspectDetail(this.detailExpenseId); return true;} return false;},
        async inspectDetail(id) {
            if(this.isMovements || !this.active || !this.optionsReady || this.saving || !/^[1-9]\d{0,19}$/.test(String(id))) return;
            const context = this.context(), ticket = this.detailRequest.start(); this.editing = false; this.selectedExpense = null; this.detailError = ''; this.detailLoading = true;
            try {const detail = await fetchCashExpense({...context, expenseId: id}, ticket.signal); if(ticket.current() && this.sameContext(context)) this.selectedExpense = detail;}
            catch(error) {if(ticket.current()) this.detailError = cashHistoryError(error, 'el gasto');}
            finally {if(ticket.current()) {this.detailLoading = false; this.detailRequest.finish(ticket);}}
        },
        closeDetail() {this.detailRequest.cancel(); this.selectedExpense = null; this.detailError = ''; this.detailLoading = false; if(!this.page.data.length) this.loadPage(); this.restoreListPosition();},
        async closeEditor() {if(this.saving) return; if(this.$refs.transaction) await this.$refs.transaction.close(); else this.transactionClosed();},
        transactionClosed() {if(this.saving) return; this.editing = false; this.errors = {}; this.form = {}; this.$emit('busy', false); this.$emit('transaction-closed');},
        cancelTransaction() {if(!this.editing) return; this.writeRequest.cancel(); this.saving = false; this.editing = false; this.errors = {}; this.form = {}; this.$refs.transaction?.close({force: true, restoreFocus: false}); this.$emit('busy', false); this.$emit('transaction-closed');},
        restoreListPosition({focus = true} = {}) {
            if(!this.active || this.editing) return;
            this.$emit('return-list', {reason: 'editor', registerId: this.registerId});
            if(focus) this.focusListTrigger();
        },
        focusListTrigger() {
            if(!this.active || this.editing) return;
            const context = this.context();
            this.$nextTick(() => {
                if(!this.sameContext(context) || this.editing || document.querySelector('.swal2-container')) return;
                const trigger = this.$refs.createButton?.$el;
                const target = trigger && !trigger.disabled ? trigger : this.$el?.querySelector?.('input:not(:disabled), button:not(:disabled)');
                target?.focus({preventScroll: true});
            });
        },
        async saveRecord() {
            if(!this.canCreate || (this.scoped && !this.openSession) || !this.editing || this.saving || this.cancelingId) return;
            const context = this.context(), ticket = this.writeRequest.start(), sessionId = this.scoped ? this.openSession.id : this.form.cash_session_id;
            this.saving = true; this.$emit('busy', true); this.errors = {}; let feedback;
            try {
                feedback = await beginFormValidation({title: this.isMovements ? 'Registrando movimiento…' : 'Registrando gasto…', signal: ticket.signal});
                if(!ticket.current() || !this.sameContext(context) || !this.canCreate || (this.scoped && this.openSession?.id !== sessionId) || !feedback.active) return;
                const payload = this.isMovements ? cashMovementPayload(this.form, sessionId) : this.scoped ? scopedCashExpensePayload(this.form, sessionId) : globalCashExpensePayload(this.form);
                const form = this.isMovements ? 'cashMovement' : 'cashExpense';
                const limits = systemFormLimitErrors(form, payload);
                if(Object.keys(limits).length) {
                    this.errors = limits;
                    const result = await feedback.showErrors({errors: limits, labels: cashFormLabels});
                    if(result?.field && ticket.current() && this.active) {
                        await this.$nextTick();
                        this.$refs.transaction?.focusField(result.field);
                    }
                    return;
                }
                const result = await storeCashRecord({...context, payload}, ticket.signal);
                if(!ticket.current() || !this.sameContext(context)) return;
                const change = {resource: this.resource, cashSessionId: this.isMovements || this.scoped || this.form.cash_source === 'register' ? sessionId : null, id: result.data?.id};
                await feedback.close(); await this.$refs.transaction?.close({force: true}); if(!ticket.current() || !this.sameContext(context)) return;
                this.editing = false; this.form = {}; this.errors = {}; this.dirty = true; this.$emit('busy', false); this.$emit('financial-change', change); Alerts.toastrs({type: 'success', subtitle: result.msg || (this.isMovements ? 'Movimiento registrado.' : 'Gasto registrado.')});
                await this.$nextTick(); if(!this.sameContext(context)) return;
                if(await this.loadOptions()) await this.loadPage(this.lastLink);
                if(ticket.current() && this.sameContext(context)) this.focusListTrigger();
            } catch(error) {
                if(!ticket.current()) return;
                const errors = error?.response?.data?.errors;
                if(errors && typeof errors === 'object') {this.errors = errors; const result = await feedback?.showErrors({errors, labels: cashFormLabels}); if(result?.field && ticket.current() && this.active) {await this.$nextTick(); this.$refs.transaction?.focusField(result.field);}}
                else {await feedback?.close(); Alerts.toastrs({type: 'error', subtitle: error?.response?.data?.msg || error?.response?.data?.message || 'No pudimos confirmar el registro. Revisa el listado antes de volver a intentarlo.'});}
                if([403,404,422].includes(error?.response?.status)) await this.loadOptions();
            } finally {await feedback?.close(); if(ticket.current()) {this.saving = false; this.$emit('busy', this.editing); this.writeRequest.finish(ticket);}}
        },
        expenseLocked(record) {return Boolean(record.cash_session_id || record.cash_session) && record.cash_session?.status !== 'open';},
        async cancelExpense(record) {
            if(!this.canCancel || this.cancelingId || record?.status !== 'active' || this.expenseLocked(record) || !this.page.data.some(row => String(row.id) === String(record.id))) return;
            const context = this.context(), confirmed = await Alerts.confirmAction({title: "¿Anular gasto?", text: record.cash_session ? "Su salida de dinero también se anulará en la caja vinculada." : "El gasto quedará anulado y conservará su historial.", icon: "warning", confirmButtonText: "Anular gasto"});
            if(!confirmed || !this.sameContext(context) || !this.canCancel || this.cancelingId || this.expenseLocked(record)) return;
            const ticket = this.writeRequest.start(); this.cancelingId = record.id; this.$emit('busy', true);
            try {const result = await cancelCashRecord({...context, expenseId: record.id}, ticket.signal); if(!ticket.current() || !this.sameContext(context)) return; this.$emit('financial-change', {resource: this.resource, cashSessionId: record.cash_session?.id || record.cash_session_id || null, id: record.id}); Alerts.toastrs({type: 'success', subtitle: result.msg || 'Gasto anulado.'}); if(await this.loadOptions()) await this.loadPage(this.lastLink);}
            catch(error) {if(ticket.current()) {Alerts.toastrs({type: 'error', subtitle: error?.response?.data?.msg || 'No pudimos confirmar la anulación. Revisa el listado antes de volver a intentarlo.'}); if(await this.loadOptions()) await this.loadPage(this.lastLink);}}
            finally {if(ticket.current()) {this.cancelingId = null; this.$emit('busy', false); this.writeRequest.finish(ticket);}}
        },
        async download() {
            if(!this.canExport || this.downloading) return;
            const context = this.context(), ticket = this.downloadRequest.start(); this.downloading = true;
            try {
                const filters = this.sortDirection === "asc" ? {...this.applied, sort_direction: "asc"} : this.applied;
                await downloadCashRecords({...context, filters}, ticket.signal);
                if(ticket.current() && this.sameContext(context)) await Alerts.showExportReady({format: "CSV"});
            }
            catch(error) {if(ticket.current()) Alerts.toastrs({type: 'error', subtitle: error.publicMessage || 'No pudimos preparar la descarga. Revisa tus permisos y vuelve a intentarlo.'});}
            finally {if(ticket.current()) {this.downloading = false; this.downloadRequest.finish(ticket);}}
        },
        separatorNumber,
        money(record) {return formatCurrencyAmount(record.amount, record.currency);},
        formatDate(value) {return value ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('es-PE') : '—';},
        formatDateTime(value) {return value ? new Date(value).toLocaleString('es-PE') : '—';},
        movementLabel(type) {return this.movementTypes.find(row => row.id === type)?.label || "Tipo no identificado";}
    }
};
</script>
