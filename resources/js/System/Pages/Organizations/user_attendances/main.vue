<template>
    <FgPageHeader title="Asistencia del personal" description="Registra ingresos, salidas y pausas por colaborador."/>

    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" table/>
        <div v-else class="fg-page-content fg-attendance-page fg-staff-attendance">
            <FgEmptyState v-if="!parametersReady" state="error" title="No pudimos preparar Asistencia del personal"
                description="Vuelve a cargar las sucursales y los colaboradores disponibles.">
                <FgButton tone="secondary" @click="initialize">Volver a intentar</FgButton>
            </FgEmptyState>
            <template v-else>
                <form class="fg-filters fg-filter-grid fg-staff-attendance__filters" role="search" aria-label="Filtrar jornadas"
                    @submit.prevent="searchAttendance">
                    <FgField label="Sucursal">
                        <FgSelect v-model="filters.branch" :options="branchOptions" placeholder="Todas las sucursales"/>
                    </FgField>
                    <FgField label="Colaborador">
                        <FgSelect v-model="filters.user" :options="userOptions" placeholder="Todos los colaboradores"/>
                    </FgField>
                    <FgField label="Desde" v-slot="{id}">
                        <div class="fg-field__control">
                            <LocalizedDateField :id="id" v-model="filters.weekStart" class="fg-input" type="date"/>
                        </div>
                    </FgField>
                    <div class="fg-filter-grid__actions">
                        <FgFilterActions submit clear-label="Limpiar" clear-tone="link" :loading="loading" :disabled="saving" @clear="clearFilters"/>
                    </div>
                    <p v-if="filtersPending" class="fg-help fg-staff-attendance__pending" role="status">Pulsa Buscar para aplicar los cambios.</p>
                </form>

                <div class="fg-staff-attendance__context">
                    <section class="fg-staff-attendance__card" aria-labelledby="staff-shift-title" :aria-busy="loading || undefined">
                        <div class="fg-staff-attendance__card-content">
                            <div class="fg-staff-attendance__card-heading">
                                <h2 id="staff-shift-title" class="fg-section-title">Jornada del colaborador</h2>
                                <StatusBadge v-if="activeAttendance && !listFailed && !loading"
                                    :status="activeBreak(activeAttendance) ? 'pending' : 'active'"
                                    :formatted-status="activeBreak(activeAttendance) ? 'En pausa' : 'En curso'"/>
                            </div>
                            <p v-if="appliedFilters.user" class="fg-staff-attendance__person">
                                {{ appliedFilters.user.label }}
                                <span v-if="activeAttendance?.branch?.name || appliedFilters.branch"> · {{ activeAttendance?.branch?.name || appliedFilters.branch.label }}</span>
                            </p>
                            <p v-if="loading" class="fg-help" role="status">Consultando la jornada…</p>
                            <p v-else-if="listFailed" class="fg-help">No se pudo confirmar el estado de la jornada.</p>
                            <p v-else-if="activeAttendance" class="fg-help">
                                Ingreso {{ formatDateTime(activeAttendance.checked_in_at) }}
                                <span v-if="activeBreak(activeAttendance)"> · Finaliza la pausa antes de registrar la salida.</span>
                            </p>
                            <p v-else-if="!appliedFilters.user || !appliedFilters.branch" class="fg-help">
                                Elige una sucursal y un colaborador, y pulsa Buscar.
                            </p>
                            <p v-else class="fg-help">Sin jornada abierta en la consulta.</p>
                        </div>
                        <div v-if="actions.operate && appliedFilters.user && appliedFilters.branch"
                            class="fg-staff-attendance__shift-actions">
                            <FgButton v-if="activeAttendance && activeBreak(activeAttendance)" tone="secondary"
                                icon="fa-solid fa-play" :disabled="!canOperate || saving" @click="endBreak(activeAttendance)">
                                Finalizar pausa
                            </FgButton>
                            <FgButton v-else-if="activeAttendance" icon="fa-solid fa-right-from-bracket"
                                :disabled="!canOperate || saving" @click="checkOut">Registrar salida</FgButton>
                            <FgButton v-else icon="fa-solid fa-right-to-bracket" :disabled="!canOperate || saving"
                                @click="checkIn">Registrar ingreso</FgButton>
                        </div>
                    </section>

                    <section class="fg-staff-attendance__card" aria-labelledby="staff-week-title" :aria-busy="summaryLoading || undefined">
                        <div class="fg-staff-attendance__card-content">
                            <h2 id="staff-week-title" class="fg-section-title">Horas finalizadas de la semana</h2>
                            <p v-if="summaryLoading" class="fg-help" role="status">Consultando el resumen…</p>
                            <template v-else-if="summary">
                                <p class="fg-staff-attendance__hours">{{ hoursLabel }} h</p>
                                <p class="fg-help">{{ formatDate(summary.week_start) }} – {{ formatDate(summary.week_end) }}</p>
                            </template>
                            <template v-else-if="summaryFailed">
                                <p class="fg-help">No se pudo cargar el resumen.</p>
                                <FgButton tone="secondary" @click="getSummary">Volver a intentar</FgButton>
                            </template>
                            <p v-else class="fg-help">Busca un colaborador para consultar su resumen.</p>
                        </div>
                    </section>
                </div>

                <section class="fg-staff-attendance__results" aria-labelledby="staff-attendance-results-title">
                    <div class="fg-list-heading">
                        <h2 id="staff-attendance-results-title" ref="listHeading" class="fg-section-title" tabindex="-1">Jornadas registradas</h2>
                        <div class="fg-page-header__actions">
                            <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading || saving"
                                @update:model-value="changeSort"/>
                            <FgButton v-if="actions.export" tone="secondary" icon="fa-solid fa-download"
                                :loading="exportingPayroll" :disabled="loading || saving || listFailed" @click="exportPayroll">
                                Exportar nómina
                            </FgButton>
                        </div>
                    </div>

                    <ResponsiveTable role="region" aria-labelledby="staff-attendance-results-title">
                        <table class="fg-table fg-record-table fg-staff-attendance__table" role="table"
                            aria-labelledby="staff-attendance-results-title">
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Colaborador</th>
                                    <th scope="col" role="columnheader">Ingreso y salida</th>
                                    <th scope="col" role="columnheader">Horas</th>
                                    <th scope="col" role="columnheader">Pausas y correcciones</th>
                                    <th scope="col" role="columnheader">Estado</th>
                                    <th scope="col" role="columnheader"><span class="fg-sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <tr v-if="loading" role="row" class="fg-table__state">
                                    <td role="cell" colspan="6"><FgListLoading label="Buscando jornadas…"/></td>
                                </tr>
                                <tr v-else-if="listFailed" role="row" class="fg-table__state">
                                    <td role="cell" colspan="6">
                                        <FgEmptyState state="error" title="No se pudieron cargar las jornadas"
                                            description="Vuelve a intentar con los filtros aplicados.">
                                            <FgButton tone="secondary" @click="getRecords()">{{ listHasCursor ? 'Volver al inicio' : 'Volver a intentar' }}</FgButton>
                                        </FgEmptyState>
                                    </td>
                                </tr>
                                <tr v-else-if="!records.data.length" role="row" class="fg-table__state">
                                    <td role="cell" colspan="6">
                                        <FgEmptyState illustration="activity" title="No hay jornadas de colaboradores para esta consulta"
                                            description="Prueba con otra semana, sucursal o colaborador."/>
                                    </td>
                                </tr>
                                <template v-else>
                                    <tr v-for="record in records.data" :key="record.id" role="row">
                                        <td role="cell" class="fg-record-table__identity">
                                            <div class="fg-attendance-client">
                                                <strong>{{ record.user?.name || 'Colaborador no disponible' }}</strong>
                                                <small class="fg-help">{{ record.branch?.name || 'Sucursal no disponible' }}</small>
                                            </div>
                                        </td>
                                        <td role="cell" class="fg-staff-attendance__time-cell">
                                            <div class="fg-staff-attendance__times">
                                                <span><small>Ingreso</small> {{ formatDateTime(record.checked_in_at) }}</span>
                                                <span><small>Salida</small> {{ record.checked_out_at ? formatDateTime(record.checked_out_at) : 'Pendiente' }}</span>
                                            </div>
                                        </td>
                                        <td role="cell" class="fg-staff-attendance__hours-cell">
                                            <span class="fg-record-table__label" aria-hidden="true">Horas</span>
                                            <div class="fg-record-table__value fg-attendance-client">
                                                <strong>{{ formatMinutes(record.worked_minutes) }}</strong>
                                                <small class="fg-help">Ordinarias {{ formatMinutes(record.ordinary_minutes) }} · Extra {{ formatMinutes(record.overtime_minutes) }}</small>
                                                <small v-if="record.late_minutes" class="fg-help">Tardanza {{ formatMinutes(record.late_minutes) }}</small>
                                            </div>
                                        </td>
                                        <td role="cell" class="fg-staff-attendance__notes-cell">
                                            <span class="fg-record-table__label" aria-hidden="true">Pausas y correcciones</span>
                                            <div class="fg-record-table__value fg-attendance-client">
                                                <span>Pausas {{ formatMinutes(record.break_minutes) }}</span>
                                                <small v-if="activeBreak(record)" class="fg-help">Pausa en curso</small>
                                                <small v-if="pendingCorrection(record)" class="fg-help">Corrección pendiente</small>
                                            </div>
                                        </td>
                                        <td role="cell" class="fg-record-table__state">
                                            <StatusBadge :status="record.status" :formatted-status="statusLabel(record.status)"/>
                                        </td>
                                        <td role="cell" class="fg-record-table__actions">
                                            <ActionsDropdown v-if="actions.update || (actions.operate && record.status === 'active')" type="button"
                                                :label="'Acciones de ' + (record.user?.name || 'la jornada')" :disabled="saving">
                                                <li v-if="actions.operate && record.status === 'active'">
                                                    <button v-if="activeBreak(record)" type="button" class="dropdown-item fg-menu__item"
                                                        @click="endBreak(record)">Finalizar pausa</button>
                                                    <button v-else type="button" class="dropdown-item fg-menu__item"
                                                        @click="openStaffAction('break', record, $event)">Iniciar pausa</button>
                                                </li>
                                                <li v-if="actions.update">
                                                    <button type="button" class="dropdown-item fg-menu__item"
                                                        @click="openStaffAction('request', record, $event)">Solicitar corrección</button>
                                                </li>
                                                <template v-if="actions.update && pendingCorrection(record)">
                                                    <li><button type="button" class="dropdown-item fg-menu__item"
                                                        @click="openStaffAction('approve', record, $event)">Aprobar corrección</button></li>
                                                    <li><button type="button" class="dropdown-item fg-menu__item fg-menu__item--danger"
                                                        @click="openStaffAction('reject', record, $event)">Rechazar corrección</button></li>
                                                </template>
                                            </ActionsDropdown>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                    <Paginator cursor aria-label="Paginación de jornadas" :has-cursor="listHasCursor" :failed="listFailed"
                        singular="jornada" plural="jornadas" :pagination="records" :loading="loading || saving" @click-page="getRecords"/>
                </section>

                <StaffAttendanceActionModal :modal-id="staffActionModalId" :action="staffAction.action" :record="staffAction.record"
                    :correction="staffAction.correction" :saving="saving" :errors="staffActionErrors"
                    @submit="submitStaffAction" @hidden="resetStaffAction"/>
            </template>
        </div>
    </InitialLoadTransition>
</template>

<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import Paginator from "@System/Components/Paginator.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import {createLatestRequest, LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {cursorRequest, emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import {uuid} from "@System/Helpers/Utils.js";
import StaffAttendanceActionModal from "./StaffAttendanceActionModal.vue";
import {formatStaffAttendanceDateTime} from "./staffAttendanceDate.js";

const dayFormatter = new Intl.DateTimeFormat("es-PE", {dateStyle: "short", timeZone: "UTC"});
const limaCalendar = new Intl.DateTimeFormat("es-PE", {year: "numeric", month: "numeric", day: "numeric", timeZone: "America/Lima"});
const hoursFormatter = new Intl.NumberFormat("es-PE", {maximumFractionDigits: 2});

export default {
    components: {
        LocalizedDateField,
        ActionsDropdown, FgButton, FgEmptyState, FgField, FgFilterActions, FgListLoading, FgPageHeader, FgSelect,
        ListOrderSelect, Paginator, ResponsiveTable, StaffAttendanceActionModal, StatusBadge
    },
    mixins: [LatestListRequestMixin, InitialPageMixin],
    data() {
        return {
            config: Requests.config({entity: "user_attendances"}),
            options: {branches: [], users: [], actions: {}},
            parametersReady: false,
            filters: {branch: null, user: null, weekStart: this.currentMonday()},
            appliedFilters: {branch: null, user: null, weekStart: ""},
            sortDirection: "desc",
            sortOptions: [{code: "desc", label: "Ingreso más reciente"}, {code: "asc", label: "Ingreso más antiguo"}],
            activeAttendance: null,
            records: emptyCursorPagination(),
            summary: null,
            summaryLoading: false,
            summaryFailed: false,
            loading: false,
            listHasCursor: false,
            listFailed: false,
            saving: false,
            exportingPayroll: false,
            staffActionModalId: uuid(),
            staffAction: {action: "", record: null, correction: null},
            staffActionErrors: {}
        };
    },
    computed: {
        branchOptions() {
            return (this.options.branches || []).map(record => ({...record, label: record.name}));
        },
        userOptions() {
            return (this.options.users || []).map(record => ({...record, label: record.name}));
        },
        actions() {
            return this.options.actions || {};
        },
        filtersPending() {
            return this.filters.branch?.id !== this.appliedFilters.branch?.id
                || this.filters.user?.id !== this.appliedFilters.user?.id
                || this.filters.weekStart !== this.appliedFilters.weekStart;
        },
        canOperate() {
            return Boolean(this.actions.operate && this.appliedFilters.branch && this.appliedFilters.user
                && !this.filtersPending && !this.loading && !this.listFailed);
        },
        hoursLabel() {
            return hoursFormatter.format(this.summary?.total_hours || 0);
        }
    },
    mounted() {
        navbarItem("menu-parent-people", {addClass: "open"});
        navbarItem("menu-user-attendances", {addClass: "active"});
        this.initialize();
    },
    beforeUnmount() {
        this.summaryRequest?.cancel();
    },
    methods: {
        currentMonday() {
            const parts = Object.fromEntries(limaCalendar.formatToParts(new Date()).map(part => [part.type, part.value]));
            const date = new Date(Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day)));
            date.setUTCDate(date.getUTCDate() - (date.getUTCDay() || 7) + 1);
            return date.toISOString().slice(0, 10);
        },
        async initialize() {
            this.initialLoading = true;
            this.parametersReady = await this.loadInitialParams(() => this.initParams());
            if(this.parametersReady) await this.searchAttendance();
        },
        async initParams() {
            const result = await Requests.get({route: this.config.routes.initParams});
            if(!Requests.valid({result})) return false;

            this.options = result.data.config;
            this.filters.branch = this.branchOptions[0] || null;
            this.filters.user = this.userOptions[0] || null;
            return true;
        },
        refresh() {
            return Promise.all([this.getRecords(), this.getSummary()]);
        },
        searchAttendance() {
            if(this.loading || this.saving) return;
            this.appliedFilters = {...this.filters};
            this.activeAttendance = null;
            return this.refresh();
        },
        clearFilters() {
            if(this.loading || this.saving) return;
            this.filters = {branch: null, user: null, weekStart: ""};
            return this.searchAttendance();
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.getRecords();
        },
        listFilters() {
            return {
                branch_id: this.appliedFilters.branch?.id,
                user_id: this.appliedFilters.user?.id,
                date_from: this.appliedFilters.weekStart || undefined,
                sort_direction: this.sortDirection
            };
        },
        async getRecords(url = null) {
            const ticket = this.beginEntityListRequest();
            const request = cursorRequest(this.config.routes.list, url, {
                ...this.listFilters(), pagination: "cursor", per_page: 10
            });
            this.listHasCursor = Boolean(request.data.cursor);
            this.loading = true;
            this.listFailed = false;
            try {
                this.records = emptyCursorPagination();
                const result = await Requests.get({...request, signal: ticket.signal});
                if(!ticket.current()) return;
                this.listFailed = !Requests.valid({result});
                if(!this.listFailed) {
                    this.records = result.data.data || emptyCursorPagination();
                    this.activeAttendance = result.data.active_attendance ?? null;
                }
            } catch {
                if(ticket.current()) this.listFailed = true;
            } finally {
                if(ticket.current()) {
                    this.loading = false;
                    this.entityListRequest.finish(ticket);
                }
            }
        },
        async getSummary() {
            this.summaryRequest ??= createLatestRequest();
            const ticket = this.summaryRequest.start();
            this.summary = null;
            this.summaryFailed = false;
            this.summaryLoading = Boolean(this.appliedFilters.user);
            try {
                if(!this.summaryLoading) return;

                const result = await Requests.get({
                    route: this.config.routes.weekly,
                    data: {
                        user_id: this.appliedFilters.user.id,
                        branch_id: this.appliedFilters.branch?.id,
                        week_start: this.appliedFilters.weekStart || undefined
                    },
                    signal: ticket.signal
                });
                if(!ticket.current()) return;

                this.summaryFailed = !Requests.valid({result}) || !result.data.summary;
                if(!this.summaryFailed) this.summary = result.data.summary;
            } catch {
                if(ticket.current()) this.summaryFailed = true;
            } finally {
                if(ticket.current()) {
                    this.summaryLoading = false;
                    this.summaryRequest.finish(ticket);
                }
            }
        },
        checkIn() {
            if(!this.canOperate || this.activeAttendance) return;
            return this.runAttendanceAction(() => Requests.post({
                route: this.config.routes.checkIn,
                data: {branch_id: this.appliedFilters.branch.id, user_id: this.appliedFilters.user.id}
            }));
        },
        checkOut() {
            if(!this.canOperate || !this.activeAttendance || this.activeBreak(this.activeAttendance)) return;
            return this.runAttendanceAction(() => Requests.patch({
                route: this.config.routes.checkOut,
                data: {branch_id: this.activeAttendance.branch_id, user_id: this.appliedFilters.user.id}
            }));
        },
        endBreak(record) {
            if(!this.actions.operate || !this.activeBreak(record)) return;
            return this.runAttendanceAction(() => Requests.patch({
                route: this.config.routes.store + "/" + record.id + "/breaks/end"
            }));
        },
        openStaffAction(action, record, event) {
            if(this.saving || (action === "break" ? !this.actions.operate : !this.actions.update)) return;
            this.staffActionTrigger = event?.currentTarget?.closest(".fg-menu")?.querySelector("button");
            this.staffActionErrors = {};
            this.staffAction = {action, record, correction: this.pendingCorrection(record)};
            this.$nextTick(() => Alerts.modals({type: "show", id: this.staffActionModalId}));
        },
        resetStaffAction() {
            this.staffAction = {action: "", record: null, correction: null};
            this.staffActionErrors = {};
            const target = this.staffActionTrigger?.isConnected ? this.staffActionTrigger : this.$refs.listHeading;
            target?.focus();
            this.staffActionTrigger = null;
        },
        submitStaffAction({action, record, correction, data}) {
            if(action === "break" && this.actions.operate) {
                return this.runAttendanceAction(() => Requests.post({
                    route: this.config.routes.store + "/" + record.id + "/breaks", data
                }), true);
            }
            if(!this.actions.update) return;
            if(action === "request") {
                return this.runAttendanceAction(() => Requests.post({
                    route: this.config.routes.store + "/" + record.id + "/corrections", data
                }), true);
            }
            if(correction && ["approve", "reject"].includes(action)) {
                return this.runAttendanceAction(() => Requests.patch({
                    route: this.config.routes.store + "/corrections/" + correction.id, data
                }), true);
            }
        },
        async runAttendanceAction(request, fromModal = false) {
            if(this.saving) return;
            this.saving = true;
            if(fromModal) this.staffActionErrors = {};
            let result;
            try {
                result = await request();
            } catch {
                result = {};
            } finally {
                this.saving = false;
            }
            if(Requests.valid({result})) {
                if(fromModal) {
                    await this.$nextTick();
                    Alerts.modals({type: "hide", id: this.staffActionModalId});
                }
                Alerts.toastrs({type: "success", subtitle: result.data.msg || "La jornada se actualizó."});
                return this.refresh();
            }
            if(fromModal && result.data?.errors && Object.keys(result.data.errors).length) {
                this.staffActionErrors = result.data.errors;
                return;
            }
            Alerts.toastrs({type: "error", subtitle: result.data?.msg || "No fue posible completar la acción. Intenta nuevamente."});
        },
        async exportPayroll() {
            if(!this.actions.export || this.exportingPayroll || this.loading || this.listFailed) return;
            this.exportingPayroll = true;
            try {
                await Requests.downloadExport({
                    route: this.config.routes.export,
                    data: this.listFilters(),
                    fileName: "nomina.csv",
                    format: "CSV",
                    loadingTitle: "Preparando la nómina"
                });
            } finally {
                this.exportingPayroll = false;
            }
        },
        formatDate(value) {
            const date = new Date(value || NaN);
            return Number.isFinite(date.getTime()) ? dayFormatter.format(date) : "—";
        },
        formatDateTime: formatStaffAttendanceDateTime,
        formatMinutes(value) {
            const minutes = Number(value || 0);
            return Math.floor(minutes / 60) + " h " + (minutes % 60) + " min";
        },
        statusLabel(status) {
            return {active: "En curso", finalized: "Finalizada", canceled: "Cancelada"}[status] || "Estado no identificado";
        },
        activeBreak(record) {
            return (record?.breaks || []).find(item => item.status === "active") || null;
        },
        pendingCorrection(record) {
            return (record?.corrections || []).find(item => item.status === "pending") || null;
        }
    }
};
</script>
