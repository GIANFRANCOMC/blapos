<template>
    <section class="fg-cash-history__panel" aria-label="Resumen de la caja">
        <FgListLoading v-if="optionsLoading" label="Preparando filtros del resumen…"/>
        <FgEmptyState v-else-if="!optionsReady && error" state="error" title="No se pudo preparar el resumen" :description="error"><FgButton tone="secondary" @click="initialize">Volver a intentar</FgButton></FgEmptyState>
        <template v-else>
            <form class="fg-filter-bar fg-filter-bar--compact fg-cash-history__filters" @submit.prevent="applyFilters">
                <SearchInput v-model="draft.search" title="Búsqueda" placeholder="Responsable o referencia" :id="idPrefix + '-search'" v-bind="systemFieldAttrs('cashRegisterFilters', 'filter.search')" has-text-bottom :text-bottom-info="[filterErrors.search || filterErrors._form].filter(Boolean)"/>
                <FgField label="Estado" :input-id="idPrefix + '-status'"><FgSelect v-model="draft.status" :options="[{id: '', label: 'Todos los estados'}, ...options.statuses]" :reduce="option => option.id" :clearable="false" :searchable="false"/></FgField>
                <FgField label="Desde" :input-id="idPrefix + '-from'" :error="filterErrors.date_from"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.date_from" type="date" class="fg-input" :max="draft.date_to || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                <FgField label="Hasta" :input-id="idPrefix + '-to'" :error="filterErrors.date_to"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.date_to" type="date" class="fg-input" :min="draft.date_from || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                <FgField label="Método de pago" :input-id="idPrefix + '-payment'"><FgSelect v-model="draft.payment_method_id" :options="paymentOptions" :reduce="option => option.id" :clearable="false" :searchable="paymentOptions.length > 7"/></FgField>
                <div class="fg-filter-bar__actions"><SearchButton type="submit" :loading="loading"/><FgButton tone="secondary" :disabled="loading" @click="clearFilters">Limpiar filtros</FgButton></div>
            </form>
            <RecordListSection title="Resultado del periodo" :count="summary.session_count || null" singular="turno" plural="turnos" :loading="loading" :failed="Boolean(error)">
                <dl v-if="!loading && !error && summary.session_count" class="fg-cash-detail-summary" aria-label="Importes del periodo">
                    <div><dt>Fondo inicial</dt><dd>S/ {{ separatorNumber(summary.totals.opening) }}</dd></div>
                    <div><dt>Esperado</dt><dd>S/ {{ separatorNumber(summary.totals.expected) }}</dd></div>
                    <div><dt>Contado en cierres</dt><dd>S/ {{ separatorNumber(summary.totals.counted) }}</dd></div>
                    <div><dt>Diferencia</dt><dd :class="differenceClass(summary.totals.difference)">S/ {{ separatorNumber(summary.totals.difference) }}</dd></div>
                </dl>
                <div class="fg-list-heading">
                    <h3 class="fg-section-title">Distribución por método de pago</h3>
                    <ListOrderSelect v-model="sortDirection" :disabled="loading || Boolean(error)"/>
                </div>
                <template #table><ResponsiveTable class="fg-cash-table-scroll"><table class="fg-table fg-cash-table fg-cash-table--summary mb-0" :class="{'fg-cash-history__table--state': loading || error || !summary.payments.length}">
                    <caption class="fg-sr-only">Distribución por método de pago</caption>
                    <thead v-if="!loading && !error && summary.payments.length" class="fg-table-header-surface"><tr><th scope="col">Método de pago</th><th scope="col" class="text-end">Importe</th></tr></thead>
                    <tbody><RecordListStateRow :illustration="!summary.session_count && hasFilters ? 'search' : 'finance'" v-if="loading || error || !summary.payments.length" :column-count="2" :loading="loading" :failed="Boolean(error)" loading-label="Consultando el resumen de caja…" error-title="No se pudo consultar el resumen" :error-description="error" :empty-title="summary.session_count ? 'No hay importes por método de pago' : hasFilters ? 'No encontramos turnos con estos filtros' : 'Aún no hay turnos para resumir'" :empty-description="hasFilters ? 'Prueba con otro periodo, estado o búsqueda.' : 'El resumen aparecerá cuando esta caja registre su primer turno.'" @retry="loadSummary"/><template v-else><tr v-for="payment in sortedPayments" :key="payment.payment_method_id ?? 'opening'"><td>{{ paymentName(payment) }}</td><td class="text-end fg-money__value">S/ {{ separatorNumber(payment.amount) }}</td></tr></template></tbody>
                </table></ResponsiveTable></template>
                <template v-if="!loading && !error && summary.session_count" #footer><p class="fg-help">Las fechas corresponden a la apertura. El contado y la diferencia corresponden a turnos cerrados.<template v-if="applied.payment_method_id"> El filtro de método no incluye fondos de apertura.</template></p></template>
            </RecordListSection>
        </template>
    </section>
</template>
<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import SearchButton from '@/Shared/SearchButton.vue';
import FgListLoading from '@System/Components/Figma/FgListLoading.vue';
import FgEmptyState from '@System/Components/Figma/FgEmptyState.vue';
import SearchInput from '@System/Components/Generics/SearchInput.vue';
import ListOrderSelect from '@System/Components/Generics/ListOrderSelect.vue';
import RecordListSection from '@System/Components/Generics/RecordListSection.vue';
import RecordListStateRow from '@System/Components/Generics/RecordListStateRow.vue';
import ResponsiveTable from '@/Shared/ResponsiveTable.vue';
import {createLatestRequest} from '@System/Helpers/LatestRequest.js';
import {separatorNumber, compareNumbers} from '@/Shared/Numbers.js';
import {emptyCashHistoryFilters, cashHistoryFilters, cashHistoryFilterErrors, cashHistoryError} from './cashRegisterHistory.js';
import {systemFieldAttrs, systemFormLimitErrors} from '@System/Helpers/SystemFormLimits.js';
import {emptyCashSummary, fetchCashSummaryOptions, fetchCashSummary} from './cashRegisterSummary.js';
let sequence = 0;
export default {
    name: 'CashRegisterSummaryPanel', inheritAttrs: false,
    components: {LocalizedDateField, FgField, FgSelect, FgButton, SearchButton, FgListLoading, FgEmptyState, SearchInput, ListOrderSelect, RecordListSection, RecordListStateRow, ResponsiveTable},
    props: {registerId: {type: [String, Number], required: true}, baseRoute: {type: String, default: '/cash-registers'}, active: Boolean},
    data() {return {idPrefix: `cash-summary-${++sequence}`, initialized: false, dirty: false, interrupted: false, optionsReady: false, optionsLoading: false, options: {statuses: [], paymentMethods: []}, draft: emptyCashHistoryFilters(), applied: emptyCashHistoryFilters(), filterErrors: {}, summary: emptyCashSummary(), sortDirection: 'asc', loading: false, error: '', request: createLatestRequest(), optionsRequest: createLatestRequest()};},
    computed: {
        paymentOptions() {return [{id: null, label: 'Todos los métodos'}, ...this.options.paymentMethods.map(method => ({id: method.id, label: method.name}))];},
        hasFilters() {return Object.values(this.applied).some(value => value !== null && value !== '');},
        sortedPayments() {
            const direction = this.sortDirection === 'desc' ? -1 : 1;
            return [...this.summary.payments].sort((first, second) =>
                direction * this.paymentName(first).localeCompare(this.paymentName(second), 'es', {sensitivity: 'base'})
            );
        }
    },
    watch: {registerId: {immediate: true, handler() {this.initialize();}}, baseRoute() {this.initialize();}, active(value) {if(value) this.resume(); else this.cancelRequests({preserve: true});}},
    beforeUnmount() {this.cancelRequests();},
    methods: {
        systemFieldAttrs,
        context() {return {baseRoute: this.baseRoute, id: this.registerId};},
        sameContext(context) {return this.active && String(this.registerId) === String(context.id) && this.baseRoute === context.baseRoute;},
        async initialize() {
            this.cancelRequests(); this.draft = emptyCashHistoryFilters(); this.applied = emptyCashHistoryFilters(); this.filterErrors = {}; this.error = '';
            if(!this.active || !this.registerId) return;
            this.initialized = true; const context = this.context(), ticket = this.optionsRequest.start(); this.optionsLoading = true;
            try {const options = await fetchCashSummaryOptions(context, ticket.signal); if(!ticket.current() || !this.sameContext(context)) return; this.options = options; this.optionsReady = true;}
            catch(error) {if(ticket.current()) this.error = cashHistoryError(error, 'el resumen');}
            finally {if(ticket.current()) {this.optionsLoading = false; this.optionsRequest.finish(ticket);}}
            if(this.optionsReady && this.sameContext(context)) return this.loadSummary();
        },
        cancelRequests({preserve = false} = {}) {
            this.interrupted ||= this.loading || this.optionsLoading; this.request.cancel(); this.optionsRequest.cancel(); this.loading = false; this.optionsLoading = false;
            if(!preserve) {this.initialized = false; this.optionsReady = false; this.options = {statuses: [], paymentMethods: []}; this.summary = emptyCashSummary(); this.dirty = false; this.interrupted = false;}
        },
        resume() {if(!this.initialized || !this.optionsReady) return this.initialize(); if(this.dirty || this.interrupted) return this.loadSummary();},
        markDirty() {this.dirty = true; if(this.active && this.optionsReady) return this.loadSummary();},
        applyFilters() {if(!this.active || this.loading || !this.optionsReady) return; this.filterErrors = cashHistoryFilterErrors(this.draft, systemFormLimitErrors); if(Object.keys(this.filterErrors).length) {this.$nextTick(() => document.getElementById(this.idPrefix + (this.filterErrors.search ? '-search' : this.filterErrors.date_from ? '-from' : '-to'))?.focus()); return;} this.applied = cashHistoryFilters(this.draft); return this.loadSummary();},
        clearFilters() {if(this.loading) return; this.draft = emptyCashHistoryFilters(); return this.applyFilters();},
        async loadSummary() {
            if(!this.active || !this.optionsReady) return;
            const context = this.context(), ticket = this.request.start(); this.loading = true; this.error = ''; this.summary = emptyCashSummary(); this.dirty = false; this.interrupted = false;
            try {const summary = await fetchCashSummary({...context, filters: this.applied}, ticket.signal); if(ticket.current() && this.sameContext(context)) this.summary = summary;}
            catch(error) {if(ticket.current()) {this.error = cashHistoryError(error, 'el resumen'); if([401,403,404,419].includes(error?.response?.status)) {this.optionsReady = false; this.options = {statuses: [], paymentMethods: []};}}}
            finally {if(ticket.current()) {this.loading = false; this.request.finish(ticket);}}
        },
        separatorNumber,
        paymentName(payment) {return payment.payment_method?.name || 'Efectivo / apertura';},
        differenceClass(value) {const sign = compareNumbers(value, 0); return sign > 0 ? 'text-success' : sign < 0 ? 'text-danger' : 'text-muted';}
    }
};
</script>
