<template>
    <section class="fg-cash-history__panel" aria-label="Historial de aperturas y cierres">
        <FgListLoading v-if="optionsLoading" label="Preparando filtros de aperturas y cierres…"/>
        <FgEmptyState v-else-if="!optionsReady && error" state="error" title="No se pudieron preparar los filtros" :description="error"><FgButton tone="secondary" @click="initialize">Volver a intentar</FgButton></FgEmptyState>
        <template v-else>
        <form class="fg-filter-bar fg-filter-bar--compact fg-cash-history__filters" @submit.prevent="applyFilters">
            <SearchInput v-model="draft.search" title="Búsqueda" placeholder="Responsable o referencia" :id="idPrefix + '-search'" v-bind="systemFieldAttrs('cashRegisterFilters', 'filter.search')" has-text-bottom :text-bottom-info="[filterErrors.search || filterErrors._form].filter(Boolean)"/>
            <FgField label="Estado" :input-id="idPrefix + '-status'"><FgSelect v-model="draft.status" :options="statusOptions" :reduce="option => option.id" :clearable="false" :searchable="false"/></FgField>
            <FgField label="Desde" :input-id="idPrefix + '-from'" :error="filterErrors.date_from"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.date_from" type="date" class="fg-input" :max="draft.date_to || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
            <FgField label="Hasta" :input-id="idPrefix + '-to'" :error="filterErrors.date_to"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.date_to" type="date" class="fg-input" :min="draft.date_from || undefined" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
            <FgField label="Método de pago" :input-id="idPrefix + '-payment'"><FgSelect v-model="draft.payment_method_id" :options="paymentOptions" :reduce="option => option.id" :clearable="false" :searchable="paymentOptions.length > 7"/></FgField>
            <div class="fg-filter-bar__actions"><SearchButton ref="searchButton" type="submit" :loading="loading"/><FgButton tone="secondary" :disabled="loading" @click="clearFilters">Limpiar filtros</FgButton></div>
        </form>
        <RecordListSection title="Historial de turnos" :count="page.data.length" singular="turno" plural="turnos" :loading="loading" :failed="Boolean(error)">
            <template #heading="{headingId}">
                <h2 :id="headingId" class="fg-section-title">{{ applied.search.trim() ? 'Resultados de «' + applied.search.trim() + '»' : 'Historial de turnos' }}</h2>
                <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading || !optionsReady" @update:model-value="changeSort"/>
            </template>
            <template #table>
                <ResponsiveTable class="fg-cash-table-scroll">
                    <table class="fg-table fg-cash-table fg-cash-history__table mb-0" :class="{'fg-cash-history__table--state': loading || error || !page.data.length}">
                        <thead v-if="!loading && !error && page.data.length" class="fg-table-header-surface"><tr><th scope="col">Apertura</th><th scope="col">Cierre</th><th scope="col" class="text-end">Esperado</th><th scope="col" class="text-end">Contado</th><th scope="col" class="text-end">Diferencia</th><th scope="col" class="text-center">Estado</th></tr></thead>
                        <tbody>
                            <RecordListStateRow :illustration="hasFilters ? 'search' : 'activity'" v-if="loading || error || !page.data.length" :column-count="6" :loading="loading" :failed="Boolean(error)" loading-label="Buscando aperturas y cierres…" error-title="No se pudieron consultar los turnos" :error-description="error" :empty-title="hasFilters ? 'No encontramos turnos con estos filtros' : 'Aún no hay turnos en esta caja'" :empty-description="hasFilters ? 'Prueba con otro periodo, responsable o método de pago.' : 'Las aperturas y cierres registrados aparecerán aquí.'" @retry="loadPage(lastLink)"/>
                            <template v-else><tr v-for="session in page.data" :key="session.id">
                                <td><span>{{ formatDateTime(session.opened_at) }}</span><small>{{ session.opened_by?.name || 'Sin responsable' }}</small></td>
                                <td><span>{{ session.closed_at ? formatDateTime(session.closed_at) : 'En curso' }}</span><small v-if="session.closed_at">{{ session.closed_by?.name || 'Sin responsable' }}</small></td>
                                <td class="text-end fg-money__value">S/ {{ separatorNumber(session.expected_amount) }}</td>
                                <td class="text-end fg-money__value">{{ session.status === 'closed' ? 'S/ ' + separatorNumber(session.counted_amount) : '—' }}</td>
                                <td class="text-end fg-money__value"><span v-if="session.status === 'closed'" :class="differenceClass(session.difference_amount)">S/ {{ separatorNumber(session.difference_amount) }}</span><span v-else>—</span></td>
                                <td class="text-center"><span class="fg-badge" :class="session.status === 'open' ? 'fg-status-active' : session.status === 'canceled' ? 'fg-badge--danger' : 'fg-status-inactive'">{{ sessionStatusLabel(session.status) }}</span></td>
                            </tr></template>
                        </tbody>
                    </table>
                </ResponsiveTable>
            </template>
            <template #footer><CursorPaginator v-if="showPagination" :pagination="page" :loading="loading" :has-cursor="Boolean(lastLink)" singular="turno" plural="turnos" aria-label="Paginación de aperturas y cierres" @navigate="loadPage" @reset="loadPage()"/></template>
        </RecordListSection>
        </template>
    </section>
</template>
<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import SearchButton from "@/Shared/SearchButton.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import {getStatusLabel} from "@System/Helpers/ModuleConstants.js";
import {separatorNumber, compareNumbers} from "@/Shared/Numbers.js";
import {emptyCashHistoryFilters, cashHistoryFilters, cashHistoryFilterErrors, fetchCashHistoryOptions, fetchCashHistory, cashHistoryError} from "./cashRegisterHistory.js";
import {systemFieldAttrs, systemFormLimitErrors} from '@System/Helpers/SystemFormLimits.js';
const CASH_SESSION_STATUS_OPTIONS = [{id: "open", label: "Abierta"}, {id: "closed", label: "Cerrada"}, {id: "canceled", label: "Anulada"}];
let panelSequence = 0;
export default {
    name: "CashRegisterHistoryPanel",
    inheritAttrs: false,
    components: {LocalizedDateField, ListOrderSelect, FgField, FgSelect, FgButton, SearchButton, FgListLoading, FgEmptyState, SearchInput, RecordListSection, RecordListStateRow, ResponsiveTable, CursorPaginator},
    props: {registerId: {type: [String, Number], required: true}, baseRoute: {type: String, default: "/cash-registers"}, active: Boolean},
    data() {return {sortDirection: "desc", sortOptions: [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}], idPrefix: `cash-history-${++panelSequence}`, initialized: false, dirty: false, pageInterrupted: false, draft: emptyCashHistoryFilters(), applied: emptyCashHistoryFilters(), filterErrors: {}, paymentMethods: [], statuses: [], optionsReady: false, optionsLoading: false, page: emptyCursorPagination(), lastLink: null, loading: false, error: "", errorStatus: null, request: createLatestRequest(), optionsRequest: createLatestRequest()};},
    computed: {
        statusOptions() {return [{id: "", label: "Todos los estados"}, ...(this.statuses.length ? this.statuses : CASH_SESSION_STATUS_OPTIONS)];},
        paymentOptions() {return [{id: null, label: "Todos los métodos"}, ...this.paymentMethods.map(method => ({id: method.id, label: method.name || method.label}))];},
        showPagination() {return !this.error && (this.page.data.length > 0 || (this.loading && Boolean(this.lastLink)));},
        hasFilters() {return Object.values(this.applied).some(value => value !== null && value !== "");}
    },
    watch: {registerId: {immediate: true, handler() {this.initialize();}}, baseRoute() {this.initialize();}, active(value) {if(value) this.resume(); else this.cancelRequests({preserve: true});}},
    beforeUnmount() {this.cancelRequests();},
    methods: {
        systemFieldAttrs,
        sessionStatusLabel(status) {
            const provided = this.statuses.find(option => option.id === status)?.label;
            const fallback = CASH_SESSION_STATUS_OPTIONS.find(option => option.id === status)?.label;
            return getStatusLabel(status, provided || fallback);
        },
        async initialize() {
            this.cancelRequests(); this.draft = emptyCashHistoryFilters(); this.applied = emptyCashHistoryFilters(); this.filterErrors = {}; this.page = emptyCursorPagination(); this.lastLink = null; this.error = ""; this.errorStatus = null;
            this.paymentMethods = []; this.statuses = []; this.optionsReady = false;
            if(!this.active || !this.registerId) return;
            this.initialized = true;
            const id = this.registerId, route = this.baseRoute, ticket = this.optionsRequest.start();
            this.optionsLoading = true;
            try {
                const options = await fetchCashHistoryOptions({baseRoute: route, id}, ticket.signal);
                if(!ticket.current() || !this.active || String(this.registerId) !== String(id) || this.baseRoute !== route) return;
                this.paymentMethods = options.paymentMethods; this.statuses = options.statuses; this.optionsReady = true;
            } catch(error) {if(ticket.current()) {this.error = cashHistoryError(error); this.errorStatus = error?.response?.status || null;}}
            finally {if(ticket.current()) {this.optionsLoading = false; this.optionsRequest.finish(ticket);}}
            if(this.optionsReady && this.active && String(this.registerId) === String(id) && this.baseRoute === route) return this.loadPage();
        },
        cancelRequests({preserve = false} = {}) {
            this.pageInterrupted ||= this.loading;
            this.request.cancel(); this.optionsRequest.cancel(); this.optionsLoading = false; this.loading = false;
            if(!preserve) {this.page = emptyCursorPagination(); this.optionsReady = false; this.initialized = false; this.dirty = false; this.pageInterrupted = false;}
        },
        resume() {if(!this.initialized || !this.optionsReady) return this.initialize(); if(this.dirty) return this.loadPage(); if(this.pageInterrupted) return this.loadPage(this.lastLink);},
        markDirty() {this.dirty = true; if(this.active && this.optionsReady) return this.loadPage();},
        applyFilters() {
            if(this.loading || !this.active || !this.optionsReady) return;
            this.filterErrors = cashHistoryFilterErrors(this.draft, systemFormLimitErrors);
            if(Object.keys(this.filterErrors).length) {this.$nextTick(() => document.getElementById(this.idPrefix + (this.filterErrors.search ? '-search' : this.filterErrors.date_from ? '-from' : '-to'))?.focus()); return;}
            this.applied = cashHistoryFilters(this.draft); return this.loadPage();
        },
        clearFilters() {if(this.loading || !this.active) return; this.draft = emptyCashHistoryFilters(); return this.applyFilters();},
        changeSort(direction) {
            if(!this.active || this.loading || !this.optionsReady || direction === this.sortDirection || !["asc", "desc"].includes(direction)) return;
            this.sortDirection = direction;
            return this.loadPage();
        },
        async loadPage(link = null) {
            if(!this.active || !this.registerId || !this.optionsReady) return;
            const id = this.registerId, route = this.baseRoute, ticket = this.request.start();
            this.dirty = false; this.pageInterrupted = false;
            this.loading = true; this.error = ""; this.errorStatus = null; this.page = emptyCursorPagination(); this.lastLink = link;
            try {
                const page = await fetchCashHistory({baseRoute: route, id, filters: this.sortDirection === "asc" ? {...this.applied, sort_direction: "asc"} : this.applied, link}, ticket.signal);
                if(ticket.current() && this.active && String(this.registerId) === String(id) && this.baseRoute === route) this.page = page;
            } catch(error) {if(ticket.current()) {this.error = cashHistoryError(error); this.errorStatus = error?.response?.status || null;}}
            finally {if(ticket.current()) {this.loading = false; this.request.finish(ticket);}}
        },
        separatorNumber(value) {return separatorNumber(value || 0);},
        formatDateTime(value) {return value ? new Date(value).toLocaleString("es-PE", {day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit"}) : "—";},
        differenceClass(value) {const sign = compareNumbers(value, 0); return sign > 0 ? "text-success" : sign < 0 ? "text-danger" : "text-muted";}
    }
};
</script>
