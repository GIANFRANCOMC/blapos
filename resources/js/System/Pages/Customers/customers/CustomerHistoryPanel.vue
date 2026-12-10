<template>
    <section class="fg-customer-history" :class="{'fg-customer-history--embedded': embedded}" aria-label="Historial del cliente">
        <header v-if="!embedded" class="fg-customer-history__identity">
            <div><h3>{{ identity?.name || 'Cliente seleccionado' }}</h3><p v-if="identity?.document_number" class="fg-help">{{ identity.identity_document_type?.code?.toUpperCase() || identity.identity_document_type?.name || 'Documento' }} · {{ identity.document_number }}</p></div>
            <FgButton tone="secondary" class="fg-customer-history__refresh" icon="fa-solid fa-rotate-right" aria-label="Actualizar historial" :disabled="loading" @click="refreshHistory"><span class="fg-customer-history__refresh-label">Actualizar historial</span></FgButton>
        </header>

        <form class="fg-filter-bar fg-customer-history__filters" :class="{'fg-customer-history__filters--custom': draft.period_type === 'custom', 'fg-filter-bar--compact': embedded}" @submit.prevent="applyFilters">
            <FgField label="Periodo" :input-id="idPrefix + '-period'">
                <FgSelect :input-id="idPrefix + '-period'" :model-value="draft.period_type" :options="periods" :reduce="option => option.code" :clearable="false" :searchable="false" @update:modelValue="changePeriod"/>
            </FgField>
            <FgField label="Actividad" :input-id="idPrefix + '-type'">
                <FgSelect :input-id="idPrefix + '-type'" v-model="draft.type" :options="types" :reduce="option => option.code" :clearable="false" :searchable="false"/>
            </FgField>
            <template v-if="draft.period_type === 'custom'">
                <FgField class="fg-customer-history__date-filter" label="Desde" :input-id="idPrefix + '-from'" :error="filterErrors.start_date" required>
                    <template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.start_date" type="date" class="fg-input" aria-required="true" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template>
                </FgField>
                <FgField class="fg-customer-history__date-filter" label="Hasta" :input-id="idPrefix + '-to'" :error="filterErrors.end_date" required>
                    <template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.end_date" type="date" class="fg-input" aria-required="true" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template>
                </FgField>
            </template>
            <div class="fg-filter-bar__actions">
                <SearchButton type="submit" :loading="loading"/>
                <FgButton tone="secondary" @click="clearFilters">Limpiar filtros</FgButton>
            </div>
        </form>

        <div v-if="!embedded" class="fg-customer-history__summary-heading">
            <p class="fg-help" aria-live="polite">{{ rangeLabel }}</p>
            <FgButton tone="link" :disabled="loading || Boolean(error)" :aria-expanded="summaryVisible" :aria-controls="idPrefix + '-summary'" @click="toggleSummary">{{ summaryVisible ? 'Ocultar resumen' : 'Ver resumen del periodo' }}</FgButton>
        </div>
        <section v-if="!embedded && summaryVisible" :id="idPrefix + '-summary'" class="fg-customer-history__summary" aria-label="Resumen del periodo" :aria-busy="summaryLoading">
            <FgListLoading v-if="summaryLoading" label="Consultando el resumen del periodo…"/>
            <div v-else-if="summaryError" class="fg-notice fg-notice--danger" role="alert"><span>{{ summaryError }}</span><FgButton tone="secondary" @click="loadSummary">Volver a intentar</FgButton></div>
            <template v-else-if="summary">
                <span class="visually-hidden" role="status">Resumen del periodo disponible.</span>
                <dl class="fg-customer-history__metrics">
                    <div v-if="includesType('sales')"><dt>Ventas activas</dt><dd>{{ currencyTotals(summary.active_sales_amounts) }}</dd></div>
                    <div v-if="includesType('sales')"><dt>Ventas anuladas</dt><dd>{{ currencyTotals(summary.canceled_sales_amounts) }}</dd></div>
                    <div v-if="includesType('attendances')"><dt>Asistencias activas o finalizadas</dt><dd>{{ count(summary.attendances) }}</dd></div>
                    <div v-if="includesType('subscriptions')"><dt>Membresías activas del periodo</dt><dd>{{ count(summary.active_subscriptions) }}</dd></div>
                </dl>
                <details class="fg-disclosure fg-customer-history__summary-detail">
                    <summary><span>Detalle del resumen</span><span class="fg-chevron" aria-hidden="true"/></summary>
                    <dl class="fg-customer-history__summary-facts">
                        <template v-if="includesType('sales')">
                            <div><dt>Ventas registradas</dt><dd>{{ count(summary.sales_count) }}</dd></div>
                            <div><dt>Ventas activas</dt><dd>{{ count(summary.active_sales_count) }}</dd></div>
                            <div><dt>Sucursal con más ventas activas</dt><dd><ExpandableText class="fg-customer-history__branch-name" :text="summary.most_frequent_sales_branch?.name || 'Sin ventas activas'"/></dd></div>
                        </template>
                        <template v-if="includesType('attendances')">
                            <div><dt>Registros para horas y promedio</dt><dd>{{ count(summary.attendance_count) }}</dd></div>
                            <div><dt>Horas de asistencia</dt><dd>{{ decimal(summary.attendance_hours) }} h</dd></div>
                            <div><dt>Promedio por asistencia</dt><dd>{{ decimal(summary.attendance_average_hours) }} h</dd></div>
                        </template>
                    </dl>
                    <section v-if="includesType('subscriptions')" class="fg-customer-history__memberships" aria-label="Membresías vigentes hoy">
                        <h4 class="fg-section-title">Membresías vigentes hoy</h4>
                        <p class="fg-help">Vigencia actual por sucursal, independiente del periodo consultado.</p>
                        <ul v-if="summary.subscription_end_dates?.length"><li v-for="membership in summary.subscription_end_dates" :key="membership.branch_id"><ExpandableText class="fg-customer-history__branch-name" :text="membership.branch?.name || 'Sucursal'"/><time :datetime="membership.end_date">{{ date(membership.end_date, 'date') }}</time></li></ul>
                        <p v-else class="fg-help">Sin membresías vigentes en las sucursales disponibles.</p>
                    </section>
                </details>
                <FgButton tone="link" class="fg-customer-history__refresh-summary" @click="loadSummary">Actualizar resumen</FgButton>
            </template>
        </section>

        <div v-if="terminalError" class="fg-customer-history__terminal" role="alert">
            <FgEmptyState state="error" title="Historial no disponible" :description="error"><a v-if="sessionExpired" class="fg-button fg-button--secondary" href="/login">Volver a ingresar</a></FgEmptyState>
        </div>
        <RecordListSection v-else title="Actividad del cliente">
            <template #heading="{headingId}">
                <h2 :id="headingId" class="fg-section-title">Actividad del cliente</h2>
                <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
            </template>
            <template #table><CustomerHistoryTable :records="page.data" :loading="loading" :failed="Boolean(error)" :error="error" :has-cursor="hasCursor" :compact="embedded" @retry="loadPage(lastLink)" @reset="loadPage()"/></template>
            <template v-if="showPagination" #footer>
                <CursorPaginator aria-label="Paginación del historial del cliente" :pagination="page" :loading="loading" :failed="Boolean(error)" :has-cursor="hasCursor" singular="actividad" plural="actividades" @navigate="loadPage" @reset="loadPage()"/>
            </template>
        </RecordListSection>
    </section>
</template>
<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import SearchButton from "@/Shared/SearchButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {CUSTOMER_RECORD_ORDER_OPTIONS} from "./customerRelatedRecords.js";
import ExpandableText from "@System/Components/Generics/ExpandableText.vue";
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";
import {separatorNumber, formatCurrencyTotals} from "@/Shared/Numbers.js";
import CustomerHistoryTable from "./CustomerHistoryTable.vue";
import {CUSTOMER_HISTORY_PERIODS, CUSTOMER_HISTORY_TYPES, defaultCustomerHistoryFilters, customerHistoryIdentity, customerHistoryFilters, customerHistoryFilterErrors, customerHistoryError, fetchCustomerHistory, fetchCustomerHistorySummary} from "./customerHistory.js";
import "../../../../../css/System/fg/modules/customer-history.css";

let historySequence = 0;
export default {
    name: "CustomerHistoryPanel",
    components: {LocalizedDateField, ListOrderSelect, FgButton, SearchButton, FgField, FgSelect, FgListLoading, FgEmptyState, RecordListSection, CursorPaginator, ExpandableText, CustomerHistoryTable},
    props: {customerId: {type: [Number, String], required: true}, customer: {type: Object, default: null}, baseRoute: {type: String, default: "/customers"}, active: {type: Boolean, default: true}, initialPeriod: {type: String, default: "last_3_months"}, embedded: Boolean},
    data() {
        return {
            idPrefix: `customer-history-${++historySequence}`, identity: null, initialized: false, pageInterrupted: false, summaryInterrupted: false,
            sortDirection: "desc", sortOptions: CUSTOMER_RECORD_ORDER_OPTIONS,
            draft: defaultCustomerHistoryFilters(this.initialPeriod), applied: defaultCustomerHistoryFilters(this.initialPeriod), filterErrors: {},
            page: emptyCursorPagination(), range: null, lastLink: null, loading: false, hadPagination: false, error: "", errorStatus: null, sessionExpired: false,
            pageRequest: createLatestRequest(), summaryRequest: createLatestRequest(), summary: null, summaryVisible: false, summaryLoading: false, summaryError: ""
        };
    },
    watch: {
        customerId: {immediate: true, handler() {this.initialize();}},
        initialPeriod() {this.initialize();},
        baseRoute() {this.initialize();},
        active(value) {if(value) this.resume(); else this.cancelRequests();}
    },
    beforeUnmount() {this.cancelRequests();},
    computed: {
        periods() {return CUSTOMER_HISTORY_PERIODS;},
        types() {return CUSTOMER_HISTORY_TYPES;},
        hasCursor() {return Boolean(this.lastLink && new URL(String(this.lastLink), "https://blapos.invalid").searchParams.has("cursor"));},
        showPagination() {return !this.error && (this.loading ? this.hadPagination : Boolean(this.page.data.length));},
        terminalError() {return Boolean(this.error && (this.sessionExpired || [403, 404].includes(this.errorStatus)));},
        rangeLabel() {
            if(!this.range) return "";
            return `${this.date(String(this.range.from).slice(0, 10), "date")} – ${this.date(String(this.range.to).slice(0, 10), "date")}`;
        }
    },
    methods: {
        initialize() {
            this.cancelRequests();
            this.initialized = false; this.pageInterrupted = false; this.summaryInterrupted = false;
            this.identity = this.customer && String(this.customer.id) === String(this.customerId) ? customerHistoryIdentity(this.customer) : null;
            this.draft = defaultCustomerHistoryFilters(this.initialPeriod);
            this.applied = defaultCustomerHistoryFilters(this.initialPeriod);
            this.filterErrors = {};
            this.page = emptyCursorPagination();
            this.hadPagination = false;
            this.lastLink = null;
            this.range = null;
            this.error = "";
            this.errorStatus = null;
            this.sessionExpired = false;
            this.resetSummary();
            if(this.active && this.customerId) {this.initialized = true; return this.loadPage();}
        },
        cancelRequests() {
            this.pageInterrupted ||= this.loading;
            this.summaryInterrupted ||= this.summaryLoading;
            this.pageRequest.cancel();
            this.summaryRequest.cancel();
            this.loading = false;
            this.summaryLoading = false;
        },
        resume() {
            if(!this.initialized) return this.initialize();
            const pending = [];
            if(this.pageInterrupted) pending.push(this.loadPage(this.lastLink));
            if(!this.embedded && this.summaryInterrupted && this.summaryVisible) pending.push(this.loadSummary());
            return Promise.all(pending);
        },
        changePeriod(value) {
            this.draft.period_type = value;
            if(value !== "custom") {
                this.draft.start_date = "";
                this.draft.end_date = "";
                this.filterErrors = {};
            }
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection || this.loading) return;
            this.sortDirection = direction;
            return this.loadPage();
        },
        applyFilters() {
            this.filterErrors = customerHistoryFilterErrors(this.draft);
            if(Object.keys(this.filterErrors).length) {
                const suffix = this.filterErrors.start_date ? "from" : "to";
                this.$nextTick(() => document.getElementById(`${this.idPrefix}-${suffix}`)?.focus());
                return;
            }
            this.applied = customerHistoryFilters(this.draft);
            this.range = null;
            this.resetSummary();
            return this.loadPage();
        },
        clearFilters() {
            this.draft = defaultCustomerHistoryFilters(this.initialPeriod);
            return this.applyFilters();
        },
        refreshHistory() {
            this.resetSummary();
            return this.loadPage();
        },
        async loadPage(link = null) {
            if(!this.active || !this.customerId) return;
            const ticket = this.pageRequest.start();
            this.pageInterrupted = false;
            const id = this.customerId;
            this.hadPagination = Boolean(this.page.data?.length) || (this.loading && this.hadPagination);
            this.page = emptyCursorPagination();
            this.loading = true;
            this.error = "";
            this.errorStatus = null;
            this.sessionExpired = false;
            this.lastLink = link;
            try {
                const result = await fetchCustomerHistory({baseRoute: this.baseRoute, id, filters: this.applied, sortDirection: this.sortDirection, link}, ticket.signal);
                if(!ticket.current() || String(id) !== String(this.customerId) || !this.active) return;
                this.identity = customerHistoryIdentity(result.customer);
                this.page = result.page;
                this.range = result.range;
            } catch(error) {
                if(!ticket.current()) return;
                if(this.handleAccessError(error)) return;
                this.resetSummary();
                this.error = customerHistoryError(error);
                this.errorStatus = error?.response?.status;
                this.sessionExpired = [401, 419].includes(this.errorStatus) || error?.code === "SESSION_EXPIRED";
            } finally {
                if(ticket.current()) {this.loading = false; this.pageRequest.finish(ticket);}
            }
        },
        resetSummary() {
            this.summaryRequest.cancel();
            this.summaryInterrupted = false;
            this.summary = null;
            this.summaryVisible = false;
            this.summaryLoading = false;
            this.summaryError = "";
        },
        toggleSummary() {
            if(this.embedded) return;
            this.summaryVisible = !this.summaryVisible;
            if(this.summaryVisible && !this.summary && !this.summaryLoading) return this.loadSummary();
        },
        async loadSummary() {
            if(this.embedded || !this.active || !this.customerId) return;
            const ticket = this.summaryRequest.start();
            this.summaryInterrupted = false;
            const id = this.customerId;
            this.summaryLoading = true;
            this.summaryError = "";
            this.summary = null;
            try {
                const result = await fetchCustomerHistorySummary({baseRoute: this.baseRoute, id, filters: this.applied}, ticket.signal);
                if(ticket.current() && String(id) === String(this.customerId) && this.active) this.summary = result;
            } catch(error) {
                if(ticket.current() && !this.handleAccessError(error)) this.summaryError = customerHistoryError(error);
            } finally {
                if(ticket.current()) {this.summaryLoading = false; this.summaryRequest.finish(ticket);}
            }
        },
        handleAccessError(error) {
            const status = error?.response?.status;
            const expired = [401, 419].includes(status) || error?.code === "SESSION_EXPIRED";
            if(!expired && ![403, 404].includes(status)) return false;
            this.cancelRequests();
            this.errorStatus = status;
            this.sessionExpired = expired;
            this.error = customerHistoryError(error);
            this.page = emptyCursorPagination();
            this.resetSummary();
            this.pageInterrupted = false;
            return true;
        },
        includesType(type) {return this.applied.type === "all" || this.applied.type === type;},
        date(value, type = "datetime") {return value ? legibleFormatDate({dateString: value, type}) : "—";},
        decimal(value) {return separatorNumber(value ?? "0");},
        count(value) {return separatorNumber(value ?? "0", 0, "es-PE");},
        currencyTotals(value) {return formatCurrencyTotals(value || []);}
    }
};
</script>
