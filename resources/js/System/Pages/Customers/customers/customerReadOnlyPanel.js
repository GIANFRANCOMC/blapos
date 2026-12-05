import {emptyCursorPagination} from "../../../Helpers/CursorPagination.js";
import {createLatestRequest} from "../../../Helpers/LatestRequest.js";
import {customerHistoryIdentity} from "./customerHistory.js";
import {CUSTOMER_RECORD_ORDER_OPTIONS, defaultCustomerRelatedFilters, customerRelatedFilters, customerRelatedFilterErrors, customerRelatedError} from "./customerRelatedRecords.js";

let panelSequence = 0;

/** Shared read-only lifecycle: a hidden section never reads or publishes a late response. */
export function createCustomerReadOnlyPanel({resource, label, fetchPage, fetchDetail}) {
    return {
        props: {customerId: {type: [Number, String], required: true}, customer: {type: Object, default: null}, baseRoute: {type: String, default: "/customers"}, active: {type: Boolean, default: true}, embedded: Boolean},
        data() {return {
            idPrefix: `customer-${resource}-${++panelSequence}`, identity: null, asOfDate: null, initialized: false, pageInterrupted: false, detailInterrupted: false,
            sortDirection: "desc", sortOptions: CUSTOMER_RECORD_ORDER_OPTIONS,
            draft: defaultCustomerRelatedFilters(), applied: defaultCustomerRelatedFilters(), filterErrors: {},
            statuses: [{code: "all", label: "Todos los estados"}], types: [{code: "all", label: "Todos los tipos"}], branches: [{code: "all", label: "Todas las sucursales"}],
            page: emptyCursorPagination(), lastLink: null, hadPagination: false, loading: false, error: "", errorStatus: null, sessionExpired: false,
            selectedId: null, detail: null, detailCache: {}, detailLoading: false, detailError: "", detailOpener: null,
            pageRequest: createLatestRequest(), detailRequest: createLatestRequest()
        };},
        watch: {customerId: {immediate: true, handler() {this.initialize();}}, baseRoute() {this.initialize();}, active(value) {if(value) this.resume(); else this.cancelRequests();}},
        beforeUnmount() {this.cancelRequests();},
        computed: {
            hasCursor() {try {const address = typeof this.lastLink === "object" ? this.lastLink?.url : this.lastLink; return Boolean(address && new URL(String(address), "https://blapos.invalid").searchParams.has("cursor"));} catch {return false;}},
            hasFilters() {return Object.entries(defaultCustomerRelatedFilters()).some(([key, value]) => this.applied[key] !== value);},
            showPagination() {return !this.error && (this.loading ? this.hadPagination : Boolean(this.page.data.length));},
            terminalError() {return Boolean(this.error && (this.sessionExpired || [403, 404].includes(this.errorStatus)));}
        },
        methods: {
            initialize() {
                this.cancelRequests();
                this.initialized = false; this.pageInterrupted = false; this.detailInterrupted = false;
                this.identity = String(this.customer?.id) === String(this.customerId) ? customerHistoryIdentity(this.customer) : null; this.asOfDate = null;
                this.draft = defaultCustomerRelatedFilters(); this.applied = defaultCustomerRelatedFilters(); this.filterErrors = {};
                this.page = emptyCursorPagination(); this.lastLink = null; this.hadPagination = false; this.error = ""; this.errorStatus = null; this.sessionExpired = false;
                this.selectedId = null; this.detail = null; this.detailCache = {}; this.detailError = ""; this.detailOpener = null;
                this.statuses = [{code: "all", label: "Todos los estados"}]; this.types = [{code: "all", label: "Todos los tipos"}]; this.branches = [{code: "all", label: "Todas las sucursales"}];
                if(this.active && this.customerId) {this.initialized = true; return this.loadPage();}
            },
            cancelRequests() {
                this.pageInterrupted ||= this.loading; this.detailInterrupted ||= this.detailLoading;
                this.pageRequest.cancel(); this.detailRequest.cancel(); this.loading = false; this.detailLoading = false;
            },
            resume() {
                if(!this.initialized) return this.initialize();
                if(this.pageInterrupted) return this.loadPage(this.lastLink);
                if(this.detailInterrupted && this.selectedId) return this.loadDetail();
            },
            handleAccessError(error, detail = false) {
                const status = error?.response?.status, expired = [401, 419].includes(status) || error?.code === "SESSION_EXPIRED";
                if(!expired && status !== 403 && !(status === 404 && !detail)) return false;
                this.cancelRequests(); this.error = customerRelatedError(error, label, detail); this.errorStatus = status; this.sessionExpired = expired;
                this.page = emptyCursorPagination(); this.detail = null; this.detailCache = {}; this.selectedId = null;
                this.pageInterrupted = false; this.detailInterrupted = false;
                return true;
            },
            changeSort(direction) {
                if(!["asc", "desc"].includes(direction) || direction === this.sortDirection || this.loading) return;
                this.sortDirection = direction;
                return this.loadPage();
            },
            applyFilters() {
                this.filterErrors = customerRelatedFilterErrors(this.draft);
                if(Object.keys(this.filterErrors).length) {this.$nextTick(() => document.getElementById(`${this.idPrefix}-${this.filterErrors.start_date ? "from" : "to"}`)?.focus()); return;}
                this.applied = customerRelatedFilters(this.draft); return this.loadPage();
            },
            clearFilters() {this.draft = defaultCustomerRelatedFilters(); return this.applyFilters();},
            async loadPage(link = null) {
                if(!this.active || !this.customerId) return;
                this.detailRequest.cancel(); this.selectedId = null; this.detail = null; this.detailCache = {}; this.detailLoading = false; this.detailError = ""; this.detailInterrupted = false;
                const ticket = this.pageRequest.start(), id = this.customerId;
                this.pageInterrupted = false; this.hadPagination = Boolean(this.page.data.length) || (this.loading && this.hadPagination);
                this.page = emptyCursorPagination(); this.loading = true; this.error = ""; this.errorStatus = null; this.sessionExpired = false; this.lastLink = link;
                try {
                    const result = await fetchPage({baseRoute: this.baseRoute, id, filters: this.applied, sortDirection: this.sortDirection, link}, ticket.signal);
                    if(!ticket.current() || String(id) !== String(this.customerId) || !this.active) return;
                    this.identity = customerHistoryIdentity(result.customer); this.page = result.page; this.asOfDate = result.as_of_date || null;
                    if(Array.isArray(result.available_statuses)) this.statuses = result.available_statuses;
                    if(Array.isArray(result.available_types)) this.types = result.available_types;
                    if(Array.isArray(result.available_branches)) this.branches = result.available_branches;
                } catch(error) {
                    if(!ticket.current()) return;
                    if(this.handleAccessError(error)) return;
                    this.error = customerRelatedError(error, label); this.errorStatus = error?.response?.status;
                } finally {if(ticket.current()) {this.loading = false; this.pageRequest.finish(ticket);}}
            },
            openDetail(record) {
                if(!this.active || !this.page.data.some(row => String(row.id) === String(record?.id))) return;
                this.detailOpener = document.activeElement; this.selectedId = record.id;
                this.$nextTick(() => this.$refs.backButton?.$el?.focus({preventScroll: true}));
                return this.loadDetail();
            },
            async loadDetail() {
                if(!this.active || !this.selectedId) return;
                const id = this.customerId, recordId = this.selectedId, cached = this.detailCache[recordId];
                this.detailRequest.cancel();
                this.detailInterrupted = false; this.detailError = "";
                if(cached) {this.detail = cached; this.detailLoading = false; return;}
                const ticket = this.detailRequest.start(); this.detail = null; this.detailLoading = true;
                try {
                    const result = await fetchDetail({baseRoute: this.baseRoute, id, recordId}, ticket.signal);
                    if(ticket.current() && this.active && String(id) === String(this.customerId) && String(recordId) === String(this.selectedId)) {this.detail = result.record; this.detailCache[recordId] = result.record; if(result.as_of_date) this.asOfDate = result.as_of_date;}
                } catch(error) {
                    if(!ticket.current()) return;
                    if(this.handleAccessError(error, true)) return;
                    this.detailError = customerRelatedError(error, label, true);
                } finally {if(ticket.current()) {this.detailLoading = false; this.detailRequest.finish(ticket);}}
            },
            closeDetail({restoreFocus = true} = {}) {
                this.detailRequest.cancel(); const selectedId = this.selectedId, opener = this.detailOpener;
                this.selectedId = null; this.detail = null; this.detailLoading = false; this.detailError = ""; this.detailOpener = null; this.detailInterrupted = false;
                if(restoreFocus) this.$nextTick(() => {
                    const fallback = this.$el.querySelector(`[data-customer-related-detail="${selectedId}"]`) || this.$refs.searchButton?.$el || this.$el.querySelector("button, input");
                    const target = opener?.isConnected ? opener : fallback;
                    target?.focus({preventScroll: true}); target?.scrollIntoView?.({block: "nearest", inline: "nearest", behavior: "auto"});
                });
            }
        }
    };
}
