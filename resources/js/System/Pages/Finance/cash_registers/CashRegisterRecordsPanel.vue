<template>
    <section class="fg-cash-history__panel" :aria-label="isMovements ? 'Movimientos de la caja' : 'Gastos de la caja'">
        <FgListLoading v-if="optionsLoading && !optionsReady" :label="isMovements ? 'Preparando movimientos…' : 'Preparando gastos…'"/>
        <FgEmptyState v-else-if="!optionsReady && error" state="error" :title="isMovements ? 'No se pudieron preparar los movimientos' : 'No se pudieron preparar los gastos'" :description="error"><FgButton tone="secondary" @click="initialize">Volver a intentar</FgButton></FgEmptyState>
        <form v-else-if="editing" ref="editor" class="fg-cash-detail__editor" @submit.prevent="saveRecord">
            <header class="fg-cash-detail__editor-heading"><FgButton ref="backButton" tone="secondary" :disabled="saving" @click="closeEditor">Volver al listado</FgButton><h3>{{ isMovements ? 'Registrar movimiento' : 'Registrar gasto' }}</h3></header>
            <CashMovementFields v-if="isMovements" :form="form" :errors="errors" :types="movementTypes" :payment-methods="paymentMethods"/>
            <CashExpenseFields v-else :form="form" :errors="errors" :options="options" scoped/>
            <div class="fg-cash-detail__editor-actions"><FgButton type="submit" :loading="saving" :disabled="!canCreate || !openSession">{{ isMovements ? 'Registrar movimiento' : 'Registrar gasto' }}</FgButton></div>
        </form>
        <template v-else>
            <div v-if="canCreate || canExport" class="fg-cash-detail__panel-actions"><FgButton v-if="canCreate" ref="createButton" :icon="isMovements ? 'fa-solid fa-right-left' : 'fa-solid fa-plus'" :disabled="!openSession || loading || optionsLoading" @click="openEditor">{{ isMovements ? 'Registrar movimiento' : 'Registrar gasto' }}</FgButton><FgButton v-if="canExport" tone="secondary" :loading="downloading" :disabled="loading" @click="download">Descargar</FgButton></div>
            <p v-if="canCreate && !openSession" class="fg-help" role="status">Esta caja no tiene un turno abierto. Puedes consultar sus registros; abre un turno desde Cajas para registrar una operación.</p>
            <form class="fg-filter-bar fg-filter-bar--compact fg-cash-history__filters" :class="{'fg-cash-detail__filters--expenses': !isMovements}" @submit.prevent="applyFilters">
                <SearchInput v-model="draft.search" title="Búsqueda" :placeholder="isMovements ? 'Referencia o responsable' : 'Concepto o referencia'" maxlength="120"/>
                <FgField v-if="isMovements" label="Tipo" :input-id="idPrefix + '-type'"><FgSelect v-model="draft.movement_type" :options="[{id: '', label: 'Todos los tipos'}, ...movementTypes]" :reduce="option => option.id" :searchable="false" :clearable="false"/></FgField>
                <FgField v-else label="Estado" :input-id="idPrefix + '-status'"><FgSelect v-model="draft.status" :options="[{id: '', label: 'Todos los estados'}, ...statuses]" :reduce="option => option.id" :searchable="false" :clearable="false"/></FgField>
                <FgField label="Desde" :input-id="idPrefix + '-from'"><template #default="{id, describedBy}"><div class="fg-field__control"><input :id="id" v-model="draft.date_from" type="date" class="fg-input" :max="draft.date_to || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                <FgField label="Hasta" :input-id="idPrefix + '-to'" :error="filterErrors.date_to"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><input :id="id" v-model="draft.date_to" type="date" class="fg-input" :min="draft.date_from || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                <FgField v-if="isMovements" label="Método de pago" :input-id="idPrefix + '-payment'"><FgSelect v-model="draft.payment_method_id" :options="[{id: null, label: 'Todos los métodos'}, ...paymentMethods]" :reduce="option => option.id" :clearable="false" :searchable="paymentMethods.length > 6"/></FgField>
                <div class="fg-filter-bar__actions"><FgButton type="submit" :loading="loading">Buscar</FgButton><FgButton tone="secondary" :disabled="loading" @click="clearFilters">Limpiar filtros</FgButton></div>
            </form>
            <RecordListSection :title="isMovements ? 'Movimientos registrados' : 'Gastos registrados'" :count="page.data.length" :singular="isMovements ? 'movimiento' : 'gasto'" :plural="isMovements ? 'movimientos' : 'gastos'" :loading="loading" :failed="Boolean(error)">
                <template #table><ResponsiveTable class="fg-cash-table-scroll"><table class="fg-table fg-cash-table fg-cash-history__table mb-0" :class="{'fg-cash-history__table--state': loading || error || !page.data.length}">
                    <thead v-if="!loading && !error && page.data.length" class="fg-table-header-surface"><tr><th scope="col">Fecha</th><th scope="col">{{ isMovements ? 'Tipo / referencia' : 'Concepto' }}</th><th scope="col">{{ isMovements ? 'Método de pago' : 'Responsable' }}</th><th scope="col" class="text-end">Importe</th><th v-if="!isMovements" scope="col" class="text-center">Estado</th><th v-if="!isMovements && canCancel" scope="col" class="fg-cash-table__actions">Acciones</th></tr></thead>
                    <tbody>
                        <RecordListStateRow v-if="loading || error || !page.data.length" :column-count="isMovements ? 4 : canCancel ? 6 : 5" :loading="loading" :failed="Boolean(error)" :loading-label="isMovements ? 'Buscando movimientos…' : 'Buscando gastos…'" :error-title="isMovements ? 'No se pudieron consultar los movimientos' : 'No se pudieron consultar los gastos'" :error-description="error" :empty-title="hasFilters ? 'No encontramos registros con estos filtros' : isMovements ? 'Aún no hay movimientos en esta caja' : 'Aún no hay gastos en esta caja'" :empty-description="hasFilters ? 'Prueba con otro texto, estado o periodo.' : 'Los registros vinculados a esta caja aparecerán aquí.'" @retry="loadPage(lastLink)"/>
                        <template v-else><tr v-for="record in page.data" :key="record.id">
                            <td><span>{{ isMovements ? formatDateTime(record.occurred_at) : formatDate(record.expense_date) }}</span><small v-if="isMovements && record.user?.name">{{ record.user.name }}</small></td>
                            <td><span>{{ isMovements ? movementLabel(record.movement_type) : record.concept }}</span><small>{{ isMovements ? record.reference || 'Sin referencia' : record.category?.name || record.reference || 'Sin categoría' }}</small></td>
                            <td>{{ isMovements ? record.payment_method?.name || 'Efectivo / caja' : record.responsible_user?.name || 'Sin responsable' }}</td>
                            <td class="text-end fg-money__value">{{ isMovements ? 'S/ ' + separatorNumber(record.amount) : money(record) }}</td>
                            <td v-if="!isMovements" class="text-center"><span class="fg-badge" :class="record.status === 'active' ? 'fg-badge--success' : 'fg-badge--danger'">{{ record.status === 'active' ? 'Activo' : 'Anulado' }}</span></td>
                            <td v-if="!isMovements && canCancel" class="fg-cash-table__actions"><FgButton v-if="record.status === 'active'" class="fg-button--small" tone="danger" icon="fa-solid fa-ban" :loading="cancelingId === record.id" :disabled="expenseLocked(record) || Boolean(cancelingId)" :title="expenseLocked(record) ? 'El turno está cerrado. Este gasto ya forma parte de su arqueo.' : 'Anular gasto'" @click="cancelExpense(record)">Anular gasto</FgButton><small v-if="record.status === 'active' && expenseLocked(record)">Turno cerrado</small></td>
                        </tr></template>
                    </tbody>
                </table></ResponsiveTable></template>
                <template #footer><CursorPaginator v-if="showPagination" :pagination="page" :loading="loading" :has-cursor="Boolean(lastLink)" :singular="isMovements ? 'movimiento' : 'gasto'" :plural="isMovements ? 'movimientos' : 'gastos'" :aria-label="isMovements ? 'Paginación de movimientos de caja' : 'Paginación de gastos de caja'" @navigate="loadPage" @reset="loadPage()"/></template>
            </RecordListSection>
        </template>
    </section>
</template>
<script>
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import FgListLoading from '@System/Components/Figma/FgListLoading.vue';
import FgEmptyState from '@System/Components/Figma/FgEmptyState.vue';
import SearchInput from '@System/Components/Generics/SearchInput.vue';
import RecordListSection from '@System/Components/Generics/RecordListSection.vue';
import RecordListStateRow from '@System/Components/Generics/RecordListStateRow.vue';
import ResponsiveTable from '@/Shared/ResponsiveTable.vue';
import CursorPaginator from '@System/Components/CursorPaginator.vue';
import CashMovementFields from '../cash_shared/CashMovementFields.vue';
import CashExpenseFields from '../cash_shared/CashExpenseFields.vue';
import {emptyCursorPagination} from '@System/Helpers/CursorPagination.js';
import {createLatestRequest} from '@System/Helpers/LatestRequest.js';
import {separatorNumber, formatCurrencyAmount} from '@/Shared/Numbers.js';
import * as Alerts from '@System/Helpers/Alerts.js';
import {beginFormValidation} from '@System/Helpers/FormValidationDialog.js';
import {focusValidationField} from '@/Shared/ValidationFeedback.js';
import {newCashMovementForm, cashMovementPayload, newCashExpenseForm, scopedCashExpensePayload, cashMovementTypes, cashFormLabels} from '../cash_shared/cashForms.js';
import {emptyCashRecordFilters, fetchCashRecordOptions, fetchCashRecordPage, storeCashRecord, cancelCashRecord, downloadCashRecords} from './cashRegisterRecords.js';
import {cashHistoryFilterErrors, cashHistoryError} from './cashRegisterHistory.js';
let sequence = 0;
export default {
    name: 'CashRegisterRecordsPanel', inheritAttrs: false,
    components: {FgField, FgSelect, FgButton, FgListLoading, FgEmptyState, SearchInput, RecordListSection, RecordListStateRow, ResponsiveTable, CursorPaginator, CashMovementFields, CashExpenseFields},
    emits: ['financial-change', 'busy', 'return-list'],
    props: {registerId: {type: [String, Number], required: true}, register: Object, baseRoute: {type: String, default: '/cashRegisters'}, resource: {type: String, required: true, validator: value => ['movements', 'miscExpenses'].includes(value)}, active: Boolean},
    data() {return {idPrefix: `cash-records-${++sequence}`, initialized: false, dirty: false, interrupted: false, optionsReady: false, optionsLoading: false, options: {}, draft: emptyCashRecordFilters(), applied: emptyCashRecordFilters(), filterErrors: {}, page: emptyCursorPagination(), loading: false, error: '', lastLink: null, editing: false, form: {}, errors: {}, saving: false, cancelingId: null, downloading: false, readRequest: createLatestRequest(), optionsRequest: createLatestRequest(), writeRequest: createLatestRequest(), downloadRequest: createLatestRequest()};},
    computed: {
        isMovements() {return this.resource === 'movements';},
        canCreate() {return this.active && this.optionsReady && this.options.actions?.create === true;},
        canExport() {return this.isMovements && this.active && this.optionsReady && this.options.actions?.export === true;},
        canCancel() {return !this.isMovements && this.active && this.optionsReady && this.options.actions?.operate === true;},
        openSession() {return this.options.openSession?.status === 'open' ? this.options.openSession : null;},
        movementTypes() {return this.options.movementTypes || cashMovementTypes();},
        statuses() {return this.options.statuses || [{id: 'active', label: 'Activo'}, {id: 'canceled', label: 'Anulado'}];},
        paymentMethods() {return (this.options.paymentMethods || []).map(row => ({...row, label: row.name || row.label}));},
        showPagination() {return !this.error && (this.page.data.length > 0 || (this.loading && Boolean(this.lastLink)));},
        hasFilters() {return Object.values(this.applied).some(value => value !== '' && value !== null);}
    },
    watch: {registerId: {immediate: true, handler() {this.initialize();}}, baseRoute() {this.initialize();}, resource() {this.initialize();}, active(value) {if(value) this.resume(); else this.cancelRequests({preserve: true});}},
    beforeUnmount() {this.cancelRequests();},
    methods: {
        context() {return {baseRoute: this.baseRoute, id: this.registerId, resource: this.resource};},
        sameContext(context) {return this.active && String(context.id) === String(this.registerId) && context.baseRoute === this.baseRoute && context.resource === this.resource;},
        async initialize() {
            this.cancelRequests(); this.draft = emptyCashRecordFilters(); this.applied = emptyCashRecordFilters(); this.filterErrors = {}; this.lastLink = null; this.error = ''; this.options = {}; this.optionsReady = false;
            if(!this.active || !this.registerId) return;
            this.initialized = true; if(await this.loadOptions()) return this.loadPage();
        },
        async loadOptions() {
            if(!this.active) return false;
            const context = this.context(), ticket = this.optionsRequest.start(); this.optionsLoading = true;
            try {const options = await fetchCashRecordOptions(context, ticket.signal); if(!ticket.current() || !this.sameContext(context)) return false; this.options = options; this.optionsReady = true; return true;}
            catch(error) {if(ticket.current()) {this.error = cashHistoryError(error, this.isMovements ? 'los movimientos' : 'los gastos'); this.optionsReady = false; this.options = {};} return false;}
            finally {if(ticket.current()) {this.optionsLoading = false; this.optionsRequest.finish(ticket);}}
        },
        cancelRequests({preserve = false} = {}) {
            this.interrupted ||= this.loading || this.optionsLoading;
            for(const request of [this.readRequest, this.optionsRequest, this.writeRequest, this.downloadRequest]) request.cancel();
            this.loading = false; this.optionsLoading = false; this.saving = false; this.cancelingId = null; this.downloading = false; this.$emit('busy', false);
            if(!preserve) {this.page = emptyCursorPagination(); this.initialized = false; this.options = {}; this.optionsReady = false; this.editing = false; this.form = {}; this.errors = {}; this.dirty = false; this.interrupted = false;}
        },
        async resume() {if(!this.initialized || !this.optionsReady) return this.initialize(); if(this.dirty) {if(await this.loadOptions()) return this.loadPage();} else if(this.interrupted) return this.loadPage(this.lastLink);},
        markDirty() {this.dirty = true; if(this.active) return this.resume();},
        applyFilters() {if(!this.active || this.loading || !this.optionsReady) return; this.filterErrors = cashHistoryFilterErrors(this.draft); if(Object.keys(this.filterErrors).length) {this.$nextTick(() => document.getElementById(this.idPrefix + '-to')?.focus()); return;} this.applied = {...this.draft}; return this.loadPage();},
        clearFilters() {if(this.loading) return; this.draft = emptyCashRecordFilters(); return this.applyFilters();},
        async loadPage(link = null) {
            if(!this.active || !this.optionsReady) return;
            const context = this.context(), ticket = this.readRequest.start(); this.loading = true; this.page = emptyCursorPagination(); this.error = ''; this.lastLink = link; this.dirty = false; this.interrupted = false;
            try {const page = await fetchCashRecordPage({...context, filters: this.applied, link}, ticket.signal); if(ticket.current() && this.sameContext(context)) this.page = page;}
            catch(error) {if(ticket.current()) {this.error = cashHistoryError(error, this.isMovements ? 'los movimientos' : 'los gastos'); if([401,403,404,419].includes(error?.response?.status)) {this.options = {}; this.optionsReady = false; this.editing = false;}}}
            finally {if(ticket.current()) {this.loading = false; this.readRequest.finish(ticket);}}
        },
        openEditor() {
            if(!this.canCreate || !this.openSession || this.loading || this.saving || this.cancelingId) return;
            this.errors = {}; this.form = this.isMovements ? newCashMovementForm() : newCashExpenseForm(this.options, {branchId: this.register?.branch?.id, sessionId: this.openSession.id});
            this.editing = true; this.$nextTick(() => this.$refs.backButton?.$el?.focus({preventScroll: true}));
        },
        closeEditor() {if(this.saving) return; this.editing = false; this.errors = {}; this.restoreListPosition();},
        restoreListPosition({focus = true} = {}) {
            if(!this.active || this.editing) return;
            const context = this.context();
            this.$emit('return-list');
            if(focus) this.$nextTick(() => {
                if(!this.sameContext(context) || this.editing || document.querySelector('.swal2-container')) return;
                const trigger = this.$refs.createButton?.$el;
                const target = trigger && !trigger.disabled ? trigger : this.$el?.querySelector?.('input:not(:disabled), button:not(:disabled)');
                target?.focus({preventScroll: true});
            });
        },
        async saveRecord() {
            if(!this.canCreate || !this.openSession || !this.editing || this.saving || this.cancelingId) return;
            const context = this.context(), ticket = this.writeRequest.start(), sessionId = this.openSession.id;
            this.saving = true; this.$emit('busy', true); this.errors = {}; let feedback;
            try {
                feedback = await beginFormValidation({title: this.isMovements ? 'Registrando movimiento…' : 'Registrando gasto…', signal: ticket.signal});
                if(!ticket.current() || !this.sameContext(context) || !this.canCreate || this.openSession?.id !== sessionId || !feedback.active) return;
                const payload = this.isMovements ? cashMovementPayload(this.form, sessionId) : scopedCashExpensePayload(this.form, sessionId);
                const result = await storeCashRecord({...context, payload}, ticket.signal);
                if(!ticket.current() || !this.sameContext(context)) return;
                await feedback.close(); this.editing = false; this.restoreListPosition({focus: false}); this.$emit('financial-change'); Alerts.toastrs({type: 'success', subtitle: result.msg || (this.isMovements ? 'Movimiento registrado.' : 'Gasto registrado.')});
                if(await this.loadOptions()) await this.loadPage();
                if(ticket.current() && this.sameContext(context)) this.restoreListPosition();
            } catch(error) {
                if(!ticket.current()) return;
                const errors = error?.response?.data?.errors;
                if(errors && typeof errors === 'object') {this.errors = errors; const result = await feedback?.showErrors({errors, labels: cashFormLabels}); if(result?.field && ticket.current() && this.active) {await this.$nextTick(); focusValidationField(this.$refs.editor, result.field);}}
                else {await feedback?.close(); Alerts.toastrs({type: 'error', subtitle: error?.response?.data?.msg || error?.response?.data?.message || 'No pudimos confirmar el registro. Revisa el listado antes de volver a intentarlo.'});}
                if([403,404,422].includes(error?.response?.status)) await this.loadOptions();
            } finally {await feedback?.close(); if(ticket.current()) {this.saving = false; this.$emit('busy', false); this.writeRequest.finish(ticket);}}
        },
        expenseLocked(record) {return !record.cash_session || record.cash_session.status !== 'open';},
        async cancelExpense(record) {
            if(!this.canCancel || this.cancelingId || record?.status !== 'active' || this.expenseLocked(record) || !this.page.data.some(row => String(row.id) === String(record.id))) return;
            const context = this.context(), confirmed = await Alerts.confirmAction({title: "¿Anular gasto?", text: "Su salida de dinero también se anulará en esta caja.", icon: "warning", confirmButtonText: "Anular gasto"});
            if(!confirmed || !this.sameContext(context) || !this.canCancel || this.cancelingId || this.expenseLocked(record)) return;
            const ticket = this.writeRequest.start(); this.cancelingId = record.id; this.$emit('busy', true);
            try {const result = await cancelCashRecord({...context, expenseId: record.id}, ticket.signal); if(!ticket.current() || !this.sameContext(context)) return; this.$emit('financial-change'); Alerts.toastrs({type: 'success', subtitle: result.msg || 'Gasto anulado.'}); if(await this.loadOptions()) await this.loadPage();}
            catch(error) {if(ticket.current()) {Alerts.toastrs({type: 'error', subtitle: error?.response?.data?.msg || 'No pudimos confirmar la anulación. Revisa el listado antes de volver a intentarlo.'}); if(await this.loadOptions()) await this.loadPage(this.lastLink);}}
            finally {if(ticket.current()) {this.cancelingId = null; this.$emit('busy', false); this.writeRequest.finish(ticket);}}
        },
        async download() {
            if(!this.canExport || this.downloading) return;
            const context = this.context(), ticket = this.downloadRequest.start(); this.downloading = true;
            try {await downloadCashRecords({...context, filters: this.applied}, ticket.signal);}
            catch(error) {if(ticket.current()) Alerts.toastrs({type: 'error', subtitle: error.publicMessage || 'No pudimos preparar la descarga. Revisa tus permisos y vuelve a intentarlo.'});}
            finally {if(ticket.current()) {this.downloading = false; this.downloadRequest.finish(ticket);}}
        },
        separatorNumber,
        money(record) {return formatCurrencyAmount(record.amount, record.currency);},
        formatDate(value) {return value ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('es-PE') : '—';},
        formatDateTime(value) {return value ? new Date(value).toLocaleString('es-PE') : '—';},
        movementLabel(type) {return this.movementTypes.find(row => row.id === type)?.label || type;}
    }
};
</script>
