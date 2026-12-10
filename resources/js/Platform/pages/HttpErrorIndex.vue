<template>
    <section class="platform-http-errors" aria-labelledby="platformErrorTitle">
        <header class="platform-heading platform-error-heading">
            <div>
                <span class="platform-eyebrow">Administración central</span>
                <h1 id="platformErrorTitle" class="platform-title">Errores HTTP</h1>
                <p class="platform-subtitle">Localiza incidentes por referencia, código o fecha.</p>
            </div>
            <div class="platform-error-origin" aria-label="Origen consultado">
                <i :class="context.type === 'tenant' ? 'fa-regular fa-building' : 'fa-solid fa-server'" aria-hidden="true"></i>
                <div><span>Origen consultado</span><strong>{{ context.label }}</strong></div>
            </div>
        </header>

        <form ref="filtersEditor" class="platform-card platform-error-filters" aria-label="Filtros de errores HTTP" novalidate @submit.prevent="search">
            <FgField class="platform-error-filters__context" label="Origen">
                <FgSelect
                    :model-value="selectedContext"
                    :options="contextOptions"
                    :filterable="false"
                    :clearable="false"
                    :loading="optionsLoading"
                    :disabled="sessionExpired"
                    label="label"
                    @update:model-value="changeContext"
                    @search="searchOptions"
                    @open="openContextOptions">
                    <template #option="option">
                        <span class="platform-error-context-option"><strong>{{ option.label }}</strong><small v-if="option.id">{{ statusLabel(option.status) }}</small></span>
                    </template>
                    <template #list-footer>
                        <li v-if="optionsError" class="platform-error-options-note" role="presentation">{{ optionsError }}</li>
                        <li v-else-if="!optionsLoading && optionsQuery && !tenantOptions.length" class="platform-error-options-note" role="presentation">No encontramos clientes con esa búsqueda.</li>
                        <li v-if="optionsCursor" class="platform-error-options-more" role="presentation"><button type="button" :disabled="optionsLoading" @mousedown.prevent @click.stop="loadMoreOptions">{{ optionsLoading ? 'Consultando…' : 'Ver más clientes' }}</button></li>
                    </template>
                </FgSelect>
            </FgField>
            <FgField class="platform-error-filters__uuid" data-validation-field="uuid" label="UUID" :error="fieldErrors.uuid">
                <template #default="field"><input :id="field.id" ref="uuidFilter" v-model="filters.uuid" class="form-control" :class="{'is-invalid': field.invalid}" type="text" :maxlength="filterValidation.fields.uuid.attrs.maxlength" autocomplete="off" spellcheck="false" placeholder="UUID completo del error" :aria-invalid="field.invalid || undefined" :aria-describedby="field.describedBy"></template>
            </FgField>
            <FgField class="platform-error-filters__code" data-validation-field="code" label="Código HTTP" :error="fieldErrors.code">
                <template #default="field"><input :id="field.id" v-model="filters.code" class="form-control" :class="{'is-invalid': field.invalid}" type="text" inputmode="numeric" :maxlength="filterValidation.fields.code.attrs.maxlength" placeholder="Todos" :aria-invalid="field.invalid || undefined" :aria-describedby="field.describedBy"></template>
            </FgField>
            <FgField data-validation-field="date_from" label="Desde" :error="fieldErrors.date_from">
                <template #default="field"><LocalizedDateField :id="field.id" v-model="filters.date_from" class="form-control" :class="{'is-invalid': field.invalid}" type="date" :aria-invalid="field.invalid || undefined" :aria-describedby="field.describedBy"/></template>
            </FgField>
            <FgField data-validation-field="date_to" label="Hasta" :error="fieldErrors.date_to">
                <template #default="field"><LocalizedDateField :id="field.id" v-model="filters.date_to" class="form-control" :class="{'is-invalid': field.invalid}" type="date" :min="filterValidation.fields.date_to.attrs.min || undefined" :aria-invalid="field.invalid || undefined" :aria-describedby="field.describedBy"/></template>
            </FgField>
            <div class="platform-error-filters__actions">
                <SearchButton class="platform-error-search-button" type="submit" :loading="loading" :disabled="sessionExpired || !filterValidation.ready"/>
                <FgButton class="platform-error-clear-button" tone="secondary" :disabled="loading || sessionExpired" @click="clearFilters">Limpiar filtros</FgButton>
            </div>
            <p class="fg-help platform-error-timezone"><i class="fa-regular fa-clock" aria-hidden="true"></i>Fechas y horas de Lima (UTC−05:00).</p>
            <p v-if="!filterValidation.ready" class="fg-error" role="alert">{{ filterValidation.error }}</p>
        </form>

        <HttpErrorExport :api-base="apiBase" :tenant-error-api="tenantErrorApi" :endpoint="endpoint" :context="context" :filters="appliedFilters" :login-url="loginUrl" :disabled="loading || sessionExpired || !filterValidation.ready || Boolean(Object.keys(fieldErrors).length)" :pending-filters="pendingFilters" :session-expired="sessionExpired" :dialog-blocked="detailOpen || profileOpen" @session-expired="expireSession"/>

        <RecordListSection :title="listTitle">
            <template #heading="{headingId}">
                <h2 :id="headingId" class="fg-section-title">{{ listTitle }}</h2>
                <FgField class="fg-list-order" label="Ordenado por" input-id="platform-http-error-order">
                    <FgSelect input-id="platform-http-error-order" :model-value="sortDirection" :options="sortOptions" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="loading || sessionExpired" @update:model-value="changeSort"/>
                </FgField>
            </template>
            <p v-if="pendingFilters" class="platform-error-pending fg-help" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>Hay filtros sin aplicar. Pulsa Buscar para actualizar el listado.</p>
            <template #table>
                <ResponsiveTable :aria-busy="loading">
                    <table class="fg-table fg-record-table platform-error-table" role="table">
                        <thead role="rowgroup"><tr role="row">
                            <th scope="col" role="columnheader" class="fg-align-center">Código</th>
                            <th scope="col" role="columnheader">Solicitud</th>
                            <th scope="col" role="columnheader">Referencia UUID</th>
                            <th scope="col" role="columnheader">Fecha y hora<span class="platform-error-table__zone">Lima · UTC−05:00</span></th>
                            <th scope="col" role="columnheader"><span class="visually-hidden">Acciones</span></th>
                        </tr></thead>
                        <tbody role="rowgroup">
                            <tr v-if="loading || queryError || !rows.length" class="fg-table__state" role="row">
                                <td colspan="5" role="cell">
                                    <FgListLoading v-if="loading" label="Buscando errores HTTP…"/>
                                    <FgEmptyState v-else :state="queryError ? 'error' : 'empty'"
                                        :illustration="hasAppliedFilters ? 'search' : 'activity'"
                                        :title="queryError ? queryErrorTitle : emptyTitle" :description="queryError || emptyDescription">
                                        <div v-if="sessionExpired || queryError || queryErrorReference" class="platform-error-state-actions">
                                            <a v-if="sessionExpired" class="fg-button" :href="loginUrl">Volver a ingresar</a>
                                            <FgButton v-else-if="queryError" tone="secondary" icon="fa-solid fa-rotate-right" @click="loadPage(cursor)">Volver a intentar</FgButton>
                                            <HttpErrorReference v-if="queryErrorReference" :uuid="queryErrorReference"/>
                                        </div>
                                    </FgEmptyState>
                                </td>
                            </tr>
                            <tr v-for="row in rows" v-else :key="row.uuid" role="row">
                                <td class="fg-record-table__state" role="cell"><HttpErrorStatus :code="row.status"/></td>
                                <td class="fg-record-table__identity platform-error-request" role="cell">
                                    <div class="platform-error-request__line"><span class="platform-error-method">{{ row.method }}</span><strong :title="row.route_name || row.route_template || undefined">{{ row.route_name || row.route_template || 'Sin ruta asignada' }}</strong></div>
                                    <small v-if="row.route_name && row.route_template" :title="row.route_template">{{ row.route_template }}</small>
                                </td>
                                <td role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Referencia UUID</span>
                                    <div class="fg-record-table__value"><HttpErrorReference :uuid="row.uuid"/></div>
                                </td>
                                <td role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Fecha y hora</span>
                                    <time class="fg-record-table__value" :datetime="row.occurred_at"><strong>{{ displayDate(row.occurred_at).date }}</strong><span class="platform-error-muted">{{ displayDate(row.occurred_at).time }}</span></time>
                                </td>
                                <td class="fg-record-table__actions" role="cell">
                                    <FgButton class="platform-error-detail-button" tone="secondary" icon="fa-regular fa-eye" :aria-label="`Ver detalle del error ${row.status}, ${row.uuid}`" @click="openDetail(row, $event)">Ver detalle</FgButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </ResponsiveTable>
            </template>
            <template #footer>
                <div class="platform-error-pagination">
                    <FgField label="Por página"><template #default="field"><select :id="field.id" :value="appliedFilters.per_page" class="form-select" :disabled="sessionExpired" @change="changePageSize($event.target.value)"><option :value="25">25 errores</option><option :value="50">50 errores</option></select></template></FgField>
                    <CursorPaginator :pagination="pagination" :loading="loading" :failed="Boolean(queryError)" :has-cursor="Boolean(cursor)" singular="error" plural="errores" aria-label="Paginación de errores HTTP" @navigate="loadPage" @reset="loadPage(null)"/>
                </div>
            </template>
        </RecordListSection>

        <div v-if="detailOpen" ref="detailDialog" class="platform-modal platform-error-modal" role="dialog" aria-modal="true" aria-labelledby="platformErrorDetailTitle" @mousedown.self="closeDetail" @keydown.esc.prevent.stop="closeDetail" @keydown.tab="trapDetailFocus">
            <section class="platform-modal__dialog platform-error-modal__dialog">
                <header class="platform-modal__head">
                    <div class="platform-error-modal__heading"><h2 id="platformErrorDetailTitle">Detalle del error</h2><p class="platform-error-modal__origin">Origen: <strong>{{ context.label }}</strong></p></div>
                    <button ref="detailClose" class="platform-icon-button" type="button" aria-label="Cerrar detalle" @click="closeDetail"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </header>
                <div class="platform-modal__body">
                    <FgListLoading v-if="detailLoading" label="Consultando el detalle del error…"/>
                    <FgEmptyState v-else-if="detailError" state="error" title="El detalle no está disponible" :description="detailError">
                        <div class="platform-error-state-actions"><a v-if="sessionExpired" class="fg-button" :href="loginUrl">Volver a ingresar</a><FgButton v-else-if="detailStatus !== 404" tone="secondary" @click="fetchDetail(selectedUuid)">Volver a intentar</FgButton><FgButton v-else tone="secondary" @click="refreshAfterMissingDetail">Actualizar listado</FgButton><HttpErrorReference v-if="detailErrorReference" :uuid="detailErrorReference"/></div>
                    </FgEmptyState>
                    <HttpErrorDetail v-else-if="detailRecord" :record="detailRecord" :timezone="meta.timezone || 'America/Lima'"/>
                </div>
                <footer class="platform-modal__footer"><div><FgButton tone="secondary" @click="closeDetail">Cerrar</FgButton></div></footer>
            </section>
        </div>
    </section>
</template>

<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import api from "../api";
import FgButton from "@System/Components/Figma/FgButton.vue";
import SearchButton from "@/Shared/SearchButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import HttpErrorReference from "../components/HttpErrorReference.vue";
import HttpErrorExport from "../components/HttpErrorExport.vue";
import HttpErrorStatus from "../components/HttpErrorStatus.vue";
import HttpErrorDetail from "../components/HttpErrorDetail.vue";
import {platformProjection, platformServerErrors, platformValidation, platformValidationDialog} from "../formValidation.js";
import {centralErrorContext, emptyErrorFilters, normalizeErrorFilters, errorEndpoint, errorLocationState, errorLocationUrl, ensureErrorResponse, isExpiredPlatformSession, errorQueryMessage, errorReferenceFrom, formatErrorDate} from "../httpErrors.js";
import {tenantStatusLabel} from "../tenantStatus.js";

const emptyMeta = () => ({next_cursor: null, previous_cursor: null, per_page: 25, has_more: false, timezone: "America/Lima"});
const sortOptions = [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}];

export default {
    name: "HttpErrorIndex",
    components: {LocalizedDateField, FgButton, SearchButton, FgField, FgSelect, FgListLoading, FgEmptyState, RecordListSection, CursorPaginator, ResponsiveTable, HttpErrorReference, HttpErrorExport, HttpErrorStatus, HttpErrorDetail},
    props: {
        apiBase: {type: String, required: true}, tenantErrorApi: {type: String, required: true}, tenantOptionsApi: {type: String, required: true},
        pageUrl: {type: String, required: true}, loginUrl: {type: String, default: "/login"}, initialContext: {type: Object, default: null}, profileOpen: Boolean, validation: Object
    },
    emits: ["notify"],
    data() {
        const state = errorLocationState({search: window.location.search, state: window.history.state}, this.initialContext);
        return {
            filters: {...state.filters}, appliedFilters: {...state.filters}, context: state.context, selectedContext: {...state.context}, cursor: state.cursor,
            sortOptions,
            rows: [], meta: emptyMeta(), loading: true, queryError: "", queryErrorReference: null, fieldErrors: {}, sessionExpired: false,
            tenantOptions: [], optionsCursor: null, optionsQuery: "", appliedOptionsQuery: "", optionsLoading: false, optionsError: "", optionsLoaded: false, optionsTimer: null,
            detailOpen: false, detailLoading: false, detailRecord: null, detailError: "", detailErrorReference: null, detailStatus: null, selectedUuid: null,
            pageRequest: createLatestRequest(), optionsRequest: createLatestRequest(), detailRequest: createLatestRequest()
        };
    },
    computed: {
        filterValidation() { return platformProjection(this.validation?.httpFilters, "httpFilters", this.filters); },
        contextOptions() { return [centralErrorContext(), ...this.tenantOptions.map(option => ({...option, type: "tenant"}))]; },
        pagination() { return {data: this.rows, next_page_url: this.meta.next_cursor, prev_page_url: this.meta.previous_cursor}; },
        hasAppliedFilters() { return ["uuid", "code", "date_from", "date_to"].some(key => Boolean(this.appliedFilters[key])); },
        sortDirection() { return this.appliedFilters.sort_direction || "desc"; },
        listTitle() {
            const {uuid, code, date_from, date_to} = this.appliedFilters;
            if(uuid) return `Resultados de «${uuid}»`;
            if(code) return `Resultados de «HTTP ${code}»`;
            return date_from || date_to ? "Errores en el periodo consultado" : "Errores registrados";
        },
        pendingFilters() { return JSON.stringify(normalizeErrorFilters(this.filters)) !== JSON.stringify(this.appliedFilters); },
        queryErrorTitle() { return this.sessionExpired ? "Vuelve a ingresar a Platform" : "No pudimos consultar este origen"; },
        emptyTitle() { return this.cursor ? "No hay errores en esta página" : this.hasAppliedFilters ? "No encontramos errores con estos filtros" : "No hay errores registrados en este origen"; },
        emptyDescription() {
            if(this.cursor) return "Los registros pueden haber cambiado. Vuelve a la primera página para continuar.";
            if(this.appliedFilters.uuid) return "La referencia puede tardar un momento en aparecer. Revisa el origen y vuelve a buscar.";
            return this.hasAppliedFilters ? "Prueba con otro periodo o limpia los filtros." : "Los errores registrados en este origen aparecerán aquí.";
        },
        endpoint() { return errorEndpoint(this.context, this.apiBase, this.tenantErrorApi); }
    },
    mounted() { this.loadPage(this.cursor, false); },
    beforeUnmount() {
        this.pageRequest.cancel(); this.optionsRequest.cancel(); this.detailRequest.cancel();
        window.clearTimeout(this.optionsTimer);
        if(this.detailOpen) document.body.classList.remove("platform-modal-open");
    },
    methods: {
        displayDate(value) { return formatErrorDate(value, this.meta.timezone || "America/Lima"); },
        statusLabel(status) { return tenantStatusLabel(status, ""); },
        rememberLocation() {
            const url = errorLocationUrl(this.pageUrl, this.context, this.appliedFilters, this.cursor, window.location.href);
            const current = `${window.location.pathname}${window.location.search}`;
            if(url !== current) window.history.pushState({...window.history.state, httpErrorContext: {...this.context}}, "", url);
        },
        async loadPage(cursor = null, remember = true) {
            if(this.sessionExpired) return;
            const request = this.pageRequest.start();
            this.cursor = cursor || null;
            this.rows = []; this.meta = emptyMeta(); this.queryError = ""; this.queryErrorReference = null; this.fieldErrors = {}; this.loading = true;
            if(remember) this.rememberLocation();
            const expectedContext = {...this.context};
            try {
                const response = await api.get(this.endpoint, {params: {...this.appliedFilters, cursor: this.cursor || undefined}, signal: request.signal});
                if(!request.current()) return;
                const payload = ensureErrorResponse(response, "list", expectedContext);
                this.context = payload.context; this.selectedContext = {...payload.context}; this.rows = payload.data; this.meta = {...emptyMeta(), ...payload.meta};
            } catch(error) {
                if(!request.current()) return;
                if(isExpiredPlatformSession(error)) this.expireSession();
                this.queryError = errorQueryMessage(error);
                this.queryErrorReference = errorReferenceFrom(error);
                this.fieldErrors = platformServerErrors(error, "httpFilters");
            } finally { if(request.current()) this.loading = false; }
        },
        async search() {
            if(this.loading || this.sessionExpired) return;
            const checked = platformValidation(this.validation?.httpFilters, "httpFilters", this.filters);
            if(!checked.available) return;
            this.fieldErrors = checked.errors;
            if(!Object.keys(this.fieldErrors).length) {
                this.appliedFilters = normalizeErrorFilters(this.filters);
                await this.loadPage(null);
            }
            if(Object.keys(this.fieldErrors).length) {
                await this.$nextTick();
                await platformValidationDialog(this.$refs.filtersEditor, this.fieldErrors, "httpFilters");
            }
        },
        clearFilters() {
            if(this.loading || this.sessionExpired) return;
            this.appliedFilters = normalizeErrorFilters({...emptyErrorFilters(), sort_direction: this.sortDirection});
            this.filters = {...this.appliedFilters};
            this.$emit("notify", {type: "success", message: "Se limpiaron los filtros."});
            this.loadPage(null);
        },
        changeSort(direction) {
            if(this.loading || this.sessionExpired || direction === this.sortDirection || !["asc", "desc"].includes(direction)) return;
            this.appliedFilters = normalizeErrorFilters({...this.appliedFilters, sort_direction: direction});
            this.filters.sort_direction = direction;
            return this.loadPage(null);
        },
        changePageSize(value) {
            if(this.sessionExpired) return;
            const size = Number(value) === 50 ? 50 : 25;
            this.filters.per_page = size; this.appliedFilters = {...this.appliedFilters, per_page: size};
            this.loadPage(null);
        },
        changeContext(option) {
            if(!option || this.sessionExpired || option.id === this.context.id) return;
            this.closeDetail(false);
            this.context = option.id ? {...option, type: "tenant"} : centralErrorContext();
            this.selectedContext = {...this.context};
            this.loadPage(null);
        },
        expireSession() {
            this.pageRequest.cancel(); this.optionsRequest.cancel(); this.detailRequest.cancel();
            this.sessionExpired = true; this.rows = []; this.meta = emptyMeta(); this.detailRecord = null;
            this.queryError = "Tu sesión de Platform terminó. Vuelve a ingresar para consultar los errores.";
            this.loading = false; this.optionsLoading = false; this.detailLoading = false;
            if(this.detailOpen) this.detailError = this.queryError;
        },
        searchOptions(query) {
            this.optionsQuery = query;
            this.optionsRequest.cancel(); window.clearTimeout(this.optionsTimer);
            this.tenantOptions = []; this.optionsCursor = null; this.optionsError = ""; this.optionsLoading = true; this.optionsLoaded = false;
            this.optionsTimer = window.setTimeout(() => this.loadOptions(query), 280);
        },
        openContextOptions() { if(!this.optionsLoaded && !this.optionsLoading && !this.sessionExpired) this.loadOptions(this.optionsQuery); },
        loadMoreOptions() { if(this.optionsCursor && !this.optionsLoading) this.loadOptions(this.appliedOptionsQuery, this.optionsCursor); },
        async loadOptions(query = "", cursor = null) {
            if(this.sessionExpired) return;
            const checked = platformValidation(this.validation?.tenantOptions, "tenantOptions", {q: query});
            if(!checked.available || checked.errors.q?.length) {
                this.optionsError = checked.errors.q?.[0] || checked.message;
                this.optionsLoading = false;
                return;
            }
            const request = this.optionsRequest.start();
            this.optionsLoading = true; this.optionsError = "";
            if(!cursor) { this.tenantOptions = []; this.optionsCursor = null; }
            try {
                const response = await api.get(this.tenantOptionsApi, {params: {q: query.trim(), cursor: cursor || undefined}, signal: request.signal});
                if(!request.current()) return;
                const payload = ensureErrorResponse(response, "options");
                this.tenantOptions = [...new Map([...(cursor ? this.tenantOptions : []), ...payload.data].map(option => [option.id, option])).values()];
                this.optionsCursor = payload.meta.next_cursor || null; this.appliedOptionsQuery = query; this.optionsLoaded = true;
            } catch(error) {
                if(!request.current()) return;
                if(isExpiredPlatformSession(error)) this.expireSession();
                this.optionsError = errorQueryMessage(error, "No pudimos consultar los clientes. Vuelve a abrir el selector.");
            } finally { if(request.current()) this.optionsLoading = false; }
        },
        async openDetail(row, event) {
            this.detailOpener = event?.currentTarget;
            this.selectedUuid = row.uuid; this.detailOpen = true;
            document.body.classList.add("platform-modal-open");
            await this.fetchDetail(row.uuid);
        },
        async fetchDetail(uuid) {
            if(this.sessionExpired || !uuid) return;
            const request = this.detailRequest.start();
            this.detailLoading = true; this.detailRecord = null; this.detailError = ""; this.detailErrorReference = null; this.detailStatus = null;
            this.$nextTick(() => { if(this.detailOpen) this.$refs.detailClose?.focus({preventScroll: true}); });
            const expectedContext = {...this.context};
            try {
                const response = await api.get(`${this.endpoint}/${encodeURIComponent(uuid)}`, {signal: request.signal});
                if(!request.current()) return;
                const payload = ensureErrorResponse(response, "detail", expectedContext, uuid);
                this.detailRecord = payload.data;
            } catch(error) {
                if(!request.current()) return;
                if(isExpiredPlatformSession(error)) this.expireSession();
                this.detailStatus = error?.response?.status;
                this.detailError = this.detailStatus === 404 ? "Este error ya no está disponible. Puede haber vencido su periodo de conservación." : errorQueryMessage(error);
                this.detailErrorReference = errorReferenceFrom(error);
            } finally { if(request.current()) this.detailLoading = false; }
        },
        closeDetail(restoreFocus = true) {
            this.detailRequest.cancel(); this.detailOpen = false; this.detailRecord = null; this.detailError = "";
            document.body.classList.remove("platform-modal-open");
            if(restoreFocus) this.$nextTick(() => {
                const target = this.detailOpener?.isConnected ? this.detailOpener : this.$refs.uuidFilter;
                target?.focus({preventScroll: true});
            });
        },
        refreshAfterMissingDetail() { this.closeDetail(); this.loadPage(null); },
        trapDetailFocus(event) {
            const controls = [...(this.$refs.detailDialog?.querySelectorAll('button:not(:disabled), a[href], input:not(:disabled), select:not(:disabled), [tabindex="0"]') || [])].filter(control => control.getClientRects().length);
            const first = controls[0], last = controls.at(-1);
            if(event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
            else if(!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        }
    }
};
</script>
