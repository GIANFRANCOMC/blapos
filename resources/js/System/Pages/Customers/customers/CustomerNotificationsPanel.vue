<template>
    <section class="fg-customer-notifications" :class="{'fg-customer-notifications--embedded': embedded}" aria-label="Notificaciones del cliente">
        <header v-if="!embedded" class="fg-customer-notifications__identity"><div><h3>{{ identity?.name || 'Cliente seleccionado' }}</h3><p v-if="identity?.document_number" class="fg-help">{{ identity.identity_document_type?.code?.toUpperCase() || identity.identity_document_type?.name || 'Documento' }} · {{ identity.document_number }}</p></div>
            <FgButton v-if="!selectedId" ref="refreshButton" tone="secondary" :disabled="loading || Boolean(retryingId)" @click="loadPage(lastLink)">Actualizar</FgButton>
        </header>
        <div v-if="feedback" class="fg-notice" :class="{'fg-notice--danger': feedbackError}" :role="feedbackError ? 'alert' : 'status'">{{ feedback }}</div>
        <FgEmptyState v-if="terminalError" state="error" title="Notificaciones no disponibles" :description="error"><a v-if="sessionExpired" class="fg-button fg-button--secondary" href="/login">Volver a ingresar</a></FgEmptyState>
        <template v-else>
            <div v-show="!selectedId" class="fg-customer-notifications__list">
                <form class="fg-filter-bar fg-customer-notifications__filters" :class="{'fg-filter-bar--compact': embedded}" @submit.prevent="applyFilters">
                    <FgField label="Estado" :input-id="idPrefix + '-status'"><FgSelect :input-id="idPrefix + '-status'" v-model="draft.status" :options="statuses" :reduce="option => option.code" :clearable="false" :searchable="false"/></FgField>
                    <FgField label="Tipo de notificación" :input-id="idPrefix + '-type'"><FgSelect :input-id="idPrefix + '-type'" v-model="draft.type" :options="types" :reduce="option => option.code" :clearable="false" :searchable="false"/></FgField>
                    <FgField class="fg-customer-notifications__date-filter" label="Desde" :input-id="idPrefix + '-from'" :error="filterErrors.start_date"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.start_date" type="date" class="fg-input" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                    <FgField class="fg-customer-notifications__date-filter" label="Hasta" :input-id="idPrefix + '-to'" :error="filterErrors.end_date"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.end_date" type="date" class="fg-input" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
                    <div class="fg-filter-bar__actions"><SearchButton ref="searchButton" type="submit" :loading="loading"/><FgButton tone="secondary" @click="clearFilters">Limpiar filtros</FgButton></div>
                </form>
                <RecordListSection title="Notificaciones registradas">
                    <template #heading="{headingId}">
                        <h2 :id="headingId" class="fg-section-title">Notificaciones registradas</h2>
                        <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                    </template>
                    <template #table><CustomerNotificationsTable :records="page.data" :loading="loading" :failed="Boolean(error)" :error="error" :has-cursor="hasCursor" :has-filters="hasFilters" :can-retry="allowRetry" :retrying-id="retryingId" :compact="embedded" @retry="loadPage(lastLink)" @reset="loadPage()" @detail="openDetail" @retry-notification="retryNotification"/></template>
                    <template v-if="showPagination" #footer><CursorPaginator aria-label="Paginación de notificaciones del cliente" :pagination="page" :loading="loading" :failed="Boolean(error)" :has-cursor="hasCursor" singular="notificación" plural="notificaciones" @navigate="loadPage" @reset="loadPage()"/></template>
                </RecordListSection>
            </div>
            <section v-if="selectedId" class="fg-customer-notifications__detail-view" :aria-busy="detailLoading">
                <div class="fg-customer-notifications__actions"><FgButton ref="backButton" tone="secondary" @click="closeDetail">Volver a notificaciones</FgButton></div>
                <FgListLoading v-if="detailLoading" label="Cargando el detalle de la notificación…"/>
                <FgEmptyState v-else-if="detailError" state="error" title="No se pudo consultar la notificación" :description="detailError"><FgButton tone="secondary" @click="loadDetail">Volver a intentar</FgButton></FgEmptyState>
                <CustomerNotificationDetail v-else-if="detail" :record="detail" :can-retry="allowRetry" :retrying-id="retryingId" @retry-notification="retryNotification"/>
            </section>
        </template>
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
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import {customerHistoryIdentity} from "./customerHistory.js";
import CustomerNotificationsTable from "./CustomerNotificationsTable.vue";
import CustomerNotificationDetail from "./CustomerNotificationDetail.vue";
import {defaultCustomerNotificationFilters, customerNotificationFilters, customerNotificationFilterErrors, customerNotificationError, fetchCustomerNotifications, fetchCustomerNotification, retryCustomerNotification} from "./customerNotifications.js";
import "../../../../../css/System/fg/modules/customer-notifications.css";

let notificationSequence = 0;
export default {
    name: "CustomerNotificationsPanel",
    components: {LocalizedDateField, ListOrderSelect, FgButton, SearchButton, FgField, FgSelect, FgListLoading, FgEmptyState, RecordListSection, CursorPaginator, CustomerNotificationsTable, CustomerNotificationDetail},
    props: {customerId: {type: [Number, String], required: true}, customer: {type: Object, default: null}, baseRoute: {type: String, default: "/customers"}, canRetry: Boolean, active: {type: Boolean, default: true}, embedded: Boolean},
    data() {return {
        idPrefix: `customer-notifications-${++notificationSequence}`, identity: null, initialized: false, pageInterrupted: false, detailInterrupted: false,
        sortDirection: "desc", sortOptions: CUSTOMER_RECORD_ORDER_OPTIONS,
        draft: defaultCustomerNotificationFilters(), applied: defaultCustomerNotificationFilters(), filterErrors: {},
        statuses: [{code: "all", label: "Todos los estados"}], types: [{code: "all", label: "Todas las notificaciones"}],
        page: emptyCursorPagination(), lastLink: null, hadPagination: false, loading: false, error: "", errorStatus: null, sessionExpired: false,
        selectedId: null, detail: null, detailLoading: false, detailError: "", detailOpener: null,
        retryingId: null, retryDenied: false, retryUnconfirmed: false, feedback: "", feedbackError: false,
        pageRequest: createLatestRequest(), detailRequest: createLatestRequest(), retryRequest: createLatestRequest()
    };},
    watch: {customerId: {immediate: true, handler() {this.initialize();}}, baseRoute() {this.initialize();}, active(value) {if(value) this.resume(); else this.cancelRequests();}},
    beforeUnmount() {this.cancelRequests();},
    computed: {
        hasCursor() {const address = typeof this.lastLink === "object" ? this.lastLink?.url : this.lastLink; return Boolean(address && new URL(String(address), "https://blapos.invalid").searchParams.has("cursor"));},
        hasFilters() {return this.applied.status !== "all" || this.applied.type !== "all" || Boolean(this.applied.start_date || this.applied.end_date);},
        showPagination() {return !this.error && (this.loading ? this.hadPagination : Boolean(this.page.data.length));},
        terminalError() {return Boolean(this.error && (this.sessionExpired || [403, 404].includes(this.errorStatus)));},
        allowRetry() {return this.canRetry && !this.retryDenied && !this.retryUnconfirmed;}
    },
    methods: {
        initialize() {
            this.cancelRequests();
            this.initialized = false; this.pageInterrupted = false; this.detailInterrupted = false;
            this.identity = String(this.customer?.id) === String(this.customerId) ? customerHistoryIdentity(this.customer) : null;
            this.draft = defaultCustomerNotificationFilters(); this.applied = defaultCustomerNotificationFilters(); this.filterErrors = {};
            this.page = emptyCursorPagination(); this.lastLink = null; this.hadPagination = false; this.error = ""; this.errorStatus = null; this.sessionExpired = false;
            this.selectedId = null; this.detail = null; this.detailError = ""; this.detailOpener = null;
            this.retryDenied = false; this.retryUnconfirmed = false; this.feedback = ""; this.feedbackError = false;
            if(this.active && this.customerId) {this.initialized = true; return this.loadPage();}
        },
        cancelRequests() {
            this.pageInterrupted ||= this.loading || Boolean(this.retryingId);
            this.detailInterrupted ||= this.detailLoading || Boolean(this.retryingId && this.selectedId);
            this.pageRequest.cancel(); this.detailRequest.cancel(); this.retryRequest.cancel();
            this.loading = false; this.detailLoading = false; this.retryingId = null;
        },
        resume() {
            if(!this.initialized) return this.initialize();
            const pending = [];
            if(this.pageInterrupted) pending.push(this.loadPage(this.lastLink));
            if(this.detailInterrupted && this.selectedId) pending.push(this.loadDetail());
            return Promise.all(pending);
        },
        handleAccessError(error, operation = "list") {
            const status = error?.response?.status, expired = [401, 419].includes(status) || error?.code === "SESSION_EXPIRED";
            if(!expired && status !== 403 && !(status === 404 && operation === "list")) return false;
            this.cancelRequests();
            this.error = customerNotificationError(error, operation); this.errorStatus = status; this.sessionExpired = expired;
            this.page = emptyCursorPagination(); this.detail = null; this.selectedId = null;
            this.pageInterrupted = false; this.detailInterrupted = false;
            return true;
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection || this.loading) return;
            this.sortDirection = direction;
            return this.loadPage();
        },
        applyFilters() {
            this.filterErrors = customerNotificationFilterErrors(this.draft);
            if(Object.keys(this.filterErrors).length) {
                this.$nextTick(() => document.getElementById(`${this.idPrefix}-${this.filterErrors.start_date ? "from" : "to"}`)?.focus());
                return;
            }
            this.applied = customerNotificationFilters(this.draft);
            return this.loadPage();
        },
        clearFilters() {this.draft = defaultCustomerNotificationFilters(); return this.applyFilters();},
        async loadPage(link = null) {
            if(!this.active || !this.customerId) return;
            const ticket = this.pageRequest.start(), id = this.customerId;
            this.pageInterrupted = false;
            this.hadPagination = Boolean(this.page.data.length) || (this.loading && this.hadPagination);
            this.page = emptyCursorPagination(); this.loading = true; this.error = ""; this.errorStatus = null; this.sessionExpired = false; this.lastLink = link;
            try {
                const result = await fetchCustomerNotifications({baseRoute: this.baseRoute, id, filters: this.applied, sortDirection: this.sortDirection, link}, ticket.signal);
                if(!ticket.current() || String(id) !== String(this.customerId) || !this.active) return;
                this.identity = customerHistoryIdentity(result.customer); this.page = result.page;
                if(Array.isArray(result.available_statuses)) this.statuses = result.available_statuses;
                if(Array.isArray(result.available_types)) this.types = result.available_types;
                this.retryUnconfirmed = false;
            } catch(error) {
                if(!ticket.current()) return;
                if(this.handleAccessError(error)) return;
                this.error = customerNotificationError(error); this.errorStatus = error?.response?.status;
            } finally {if(ticket.current()) {this.loading = false; this.pageRequest.finish(ticket);}}
        },
        openDetail(record) {
            this.detailOpener = document.activeElement; this.selectedId = record.id;
            this.$nextTick(() => this.$refs.backButton?.$el?.focus({preventScroll: true}));
            return this.loadDetail();
        },
        async loadDetail() {
            if(!this.active || !this.selectedId) return;
            const ticket = this.detailRequest.start(), id = this.customerId, notificationId = this.selectedId;
            this.detailInterrupted = false;
            this.detail = null; this.detailError = ""; this.detailLoading = true;
            try {
                const result = await fetchCustomerNotification({baseRoute: this.baseRoute, id, notificationId}, ticket.signal);
                if(ticket.current() && this.active && String(id) === String(this.customerId) && String(notificationId) === String(this.selectedId)) this.detail = result.notification;
            } catch(error) {
                if(!ticket.current()) return;
                if(this.handleAccessError(error, "detail")) return;
                this.detailError = customerNotificationError(error, "detail");
            } finally {if(ticket.current()) {this.detailLoading = false; this.detailRequest.finish(ticket);}}
        },
        closeDetail() {
            this.detailRequest.cancel(); const selectedId = this.selectedId, opener = this.detailOpener;
            this.detailInterrupted = false;
            this.selectedId = null; this.detail = null; this.detailLoading = false; this.detailError = ""; this.detailOpener = null;
            this.$nextTick(() => {
                const fallback = this.$el.querySelector(`[data-notification-detail="${selectedId}"]`) || this.$el.querySelector('button, input');
                const target = opener?.isConnected ? opener : fallback;
                target?.focus({preventScroll: true});
                target?.scrollIntoView?.({block: 'nearest', inline: 'nearest', behavior: 'auto'});
            });
        },
        restoreRetryFocus(opener, notificationId, customerId) {
            this.$nextTick(() => {
                if(!this.active || String(customerId) !== String(this.customerId)) return;
                const current = document.activeElement;
                if(current?.isConnected && current !== document.body && current !== opener) return;
                const fallback = this.selectedId ? this.$refs.backButton?.$el : this.$el.querySelector(`[data-notification-detail="${notificationId}"]`) || this.$refs.refreshButton?.$el || this.$refs.searchButton?.$el;
                const target = opener?.isConnected && !opener.disabled ? opener : fallback;
                target?.focus({preventScroll: true});
            });
        },
        async retryNotification(record) {
            if(!this.active || !this.allowRetry || record?.can_retry !== true || this.retryingId) return;
            const ticket = this.retryRequest.start(), id = this.customerId, opener = document.activeElement;
            this.retryingId = record.id; this.feedback = ""; this.feedbackError = false;
            try {
                await retryCustomerNotification({baseRoute: this.baseRoute, id, notificationId: record.id}, ticket.signal);
                if(!ticket.current() || !this.active || String(id) !== String(this.customerId)) return;
                this.feedback = "Notificación preparada para reintento.";
                await this.loadPage(this.lastLink);
                if(ticket.current() && String(this.selectedId) === String(record.id)) await this.loadDetail();
            } catch(error) {
                if(!ticket.current() || String(id) !== String(this.customerId)) return;
                this.feedback = customerNotificationError(error, "retry"); this.feedbackError = true;
                const status = error?.response?.status;
                if(status === 403) this.retryDenied = true;
                if([401, 419].includes(status) || error?.code === "SESSION_EXPIRED") this.handleAccessError(error, "retry");
                else if(status === 409 || !error?.response) {this.retryUnconfirmed = true; await this.loadPage(this.lastLink); if(ticket.current() && this.selectedId) await this.loadDetail();}
            } finally {if(ticket.current()) {this.retryingId = null; this.retryRequest.finish(ticket); this.restoreRetryFocus(opener, record.id, id);}}
        }
    }
};
</script>
