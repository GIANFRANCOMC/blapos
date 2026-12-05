<template>
    <Breadcrumb :list="breadcrumbTitles"/>
    <FgPageHeader title="Asistencia del personal" description="Consulta y registra jornadas del equipo por sucursal."/>

    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" table/>
        <div v-else class="fg-page-content">
            <section class="fg-entity-list">
                <div class="fg-filter-bar mb-3">
                    <div class="row g-2 align-items-end w-100">
                        <div class="col-xl-3 col-md-6">
                            <label class="form-label">Sucursal</label>
                            <v-select v-model="filters.branch" :options="branchOptions" :clearable="false"/>
                        </div>
                        <div class="col-xl-4 col-md-6">
                            <label class="form-label">Colaborador</label>
                            <v-select v-model="filters.user" :options="userOptions" :clearable="false" searchable/>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label class="form-label">Semana</label>
                            <input v-model="filters.weekStart" type="date" class="form-control">
                        </div>
                        <div class="col-xl-2 col-md-6 d-flex gap-2">
                            <SearchButton @click="searchAttendance" :disabled="loading"/>
                            <button
                                type="button"
                                class="fg-button fg-button--secondary"
                                data-bs-toggle="tooltip"
                                data-bs-placement="top"
                                title="Exportar nómina"
                                @click="exportPayroll">
                                <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                                <span class="d-xl-none">Exportar</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="fg-home-section h-100 p-3">
                            <small class="text-muted">Horas de la semana</small>
                            <strong class="d-block text-secondary">{{ summary.total_hours || 0 }} h</strong>
                            <span class="text-muted">{{ summary.week_start || '-' }} al {{ summary.week_end || '-' }}</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="fg-home-section h-100 p-3">
                            <small class="text-muted">Estado actual</small>
                            <strong class="d-block" :class="activeAttendance ? 'text-success' : 'text-secondary'">
                                {{ activeAttendance ? 'Jornada en curso' : 'Sin jornada abierta' }}
                            </strong>
                            <span class="text-muted">{{ activeAttendance?.branch?.name || 'Selecciona una sede para operar' }}</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="fg-home-section h-100 p-3 d-flex align-items-center justify-content-end gap-2">
                            <button
                                type="button"
                                class="fg-button fg-button--success"
                                :disabled="loading || saving || !canOperate || Boolean(activeAttendance)"
                                @click="checkIn">
                                <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                                <span>Registrar ingreso</span>
                            </button>
                            <button
                                type="button"
                                class="fg-button fg-button--danger"
                                :disabled="loading || saving || !activeAttendance"
                                @click="checkOut">
                                <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                                <span>Registrar salida</span>
                            </button>
                        </div>
                    </div>
                </div>

                <header class="fg-list-heading">
                    <h2 class="fg-section-title">Jornadas registradas</h2>
                    <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                </header>
                <Loader v-if="loading" label="Buscando jornadas…"/>
                <template v-else>
                    <ResponsiveTable>
                        <table class="fg-table fg-entity-table mb-0">
                            <thead>
                                <tr>
                                    <th>Colaborador</th>
                                    <th>Sucursal</th>
                                    <th>Ingreso</th>
                                    <th>Salida</th>
                                    <th class="text-end">Tiempo</th>
                                    <th class="text-end">Ordinarias / Extra</th>
                                    <th>Pausas y correcciones</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="record in records.data" :key="record.id">
                                    <td><strong>{{ record.user?.name }}</strong></td>
                                    <td>{{ record.branch?.name }}</td>
                                    <td>{{ formatDateTime(record.checked_in_at) }}</td>
                                    <td>{{ formatDateTime(record.checked_out_at) }}</td>
                                    <td class="text-end fw-medium">{{ formatMinutes(record.worked_minutes) }}</td>
                                    <td class="text-end">
                                        <div class="fg-attendance-metrics">
                                            <strong>{{ formatMinutes(record.ordinary_minutes) }}</strong>
                                            <small>Extra: {{ formatMinutes(record.overtime_minutes) }}</small>
                                            <small v-if="record.late_minutes" class="text-danger">Tardanza: {{ formatMinutes(record.late_minutes) }}</small>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="fg-entity-table__meta d-block">
                                            Pausas: {{ formatMinutes(record.break_minutes) }}
                                        </span>
                                        <span v-if="activeBreak(record)" class="fg-badge fg-badge--warning">Pausa en curso</span>
                                        <span v-if="pendingCorrection(record)" class="fg-badge fg-status-inactive">Corrección pendiente</span>
                                    </td>
                                    <td class="text-center">
                                        <span class="fg-badge" :class="statusClass(record.status)">
                                            {{ statusLabel(record.status) }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="fg-table-actions">
                                            <button
                                                v-if="record.status === 'active' && !activeBreak(record)"
                                                type="button"
                                                class="fg-icon-action fg-icon-action-info"
                                                data-bs-toggle="tooltip"
                                                data-bs-placement="top"
                                                title="Iniciar pausa"
                                                @click="startBreak(record)">
                                                <i class="fa-solid fa-mug-hot" aria-hidden="true"></i>
                                            </button>
                                            <button
                                                v-if="record.status === 'active' && activeBreak(record)"
                                                type="button"
                                                class="fg-icon-action fg-icon-action-primary"
                                                data-bs-toggle="tooltip"
                                                data-bs-placement="top"
                                                title="Finalizar pausa"
                                                @click="endBreak(record)">
                                                <i class="fa-solid fa-play" aria-hidden="true"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="fg-icon-action fg-icon-action-edit"
                                                data-bs-toggle="tooltip"
                                                data-bs-placement="top"
                                                title="Solicitar corrección"
                                                @click="requestCorrection(record)">
                                                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
                                            </button>
                                            <button
                                                v-if="pendingCorrection(record)"
                                                type="button"
                                                class="fg-icon-action fg-icon-action-primary"
                                                data-bs-toggle="tooltip"
                                                data-bs-placement="top"
                                                title="Aprobar corrección"
                                                @click="reviewCorrection(record, true)">
                                                <i class="fa-solid fa-check" aria-hidden="true"></i>
                                            </button>
                                            <button
                                                v-if="pendingCorrection(record)"
                                                type="button"
                                                class="fg-icon-action fg-icon-action-danger"
                                                data-bs-toggle="tooltip"
                                                data-bs-placement="top"
                                                title="Rechazar corrección"
                                                @click="reviewCorrection(record, false)">
                                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                    <FgEmptyState v-if="!records.data.length" title="No hay jornadas en este periodo" description="Prueba con otras fechas o una sucursal diferente."/>

                </template>
                <Paginator :links="records.links" :pagination="records" :loading="loading" @clickPage="getRecords"/>
            </section>
        </div>
    </InitialLoadTransition>
</template>

<script>
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import SearchButton from "@/Shared/SearchButton.vue";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";

export default {
    components: {ListOrderSelect, ResponsiveTable, FgEmptyState, FgPageHeader, SearchButton},
    mixins: [InitialPageMixin],
    data() {
        return {
            config: Requests.config({entity: "user_attendances"}),
            options: {branches: [], users: [], statuses: []},
            filters: {branch: null, user: null, weekStart: this.currentMonday()},
            appliedFilters: {branch: null, user: null, weekStart: ""},
            sortDirection: "desc",
            sortOptions: [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguas primero"}],
            activeAttendance: null,
            records: {data: [], links: []},
            summary: {},
            loading: false,
            saving: false
        };
    },
    computed: {
        breadcrumbTitles() {
            return [{title: "Equipo y activos"}, {title: "Personal"}, {title: "Asistencia del personal", active: true}];
        },
        branchOptions() {
            return this.options.branches.map(record => ({...record, label: record.name}));
        },
        userOptions() {
            return this.options.users.map(record => ({...record, label: record.name}));
        },
        canOperate() {
            return Boolean(this.appliedFilters.branch && this.appliedFilters.user);
        }
    },
    async mounted() {
        navbarItem("menu-parent-people", {addClass: "open"});
        navbarItem("menu-user-attendances", {addClass: "active"});
        const initialized = await this.loadInitialParams(() => this.initParams());
        if(initialized) await this.searchAttendance();
    },
    methods: {
        currentMonday() {
            const date = new Date();
            const day = date.getDay() || 7;
            date.setDate(date.getDate() - day + 1);
            return date.toISOString().slice(0, 10);
        },
        async initParams() {
            this.loading = true;
            const result = await Requests.get({route: this.config.routes.initParams});
            this.loading = false;
            if(!Requests.valid({result})) return;

            this.options = result.data.config;
            this.filters.branch = this.branchOptions[0] || null;
            this.filters.user = this.userOptions[0] || null;
            return true;
        },
        async refresh() {
            await Promise.all([this.getRecords(), this.getSummary()]);
        },
        searchAttendance() {
            if(this.loading) return;
            this.appliedFilters = {...this.filters};
            this.activeAttendance = null;
            return this.refresh();
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.getRecords();
        },
        async getRecords(url = null) {
            url = typeof url === "object" ? url?.url : url;
            this.loading = true;

            try {
                this.records = Requests.emptyPagination();
                const result = await Requests.get({
                    route: url || this.config.routes.list,
                    data: {
                        branch_id: this.appliedFilters.branch?.id,
                        user_id: this.appliedFilters.user?.id,
                        date_from: this.appliedFilters.weekStart,
                        sort_direction: this.sortDirection
                    }
                });
                if(Requests.valid({result})) {
                    this.records = result.data.data;
                    this.activeAttendance = result.data.active_attendance;
                }
            } finally {
                this.loading = false;
            }
        },
        async getSummary() {
            this.summary = {};
            if(!this.appliedFilters.user) return;
            const result = await Requests.get({
                route: this.config.routes.weekly,
                data: {
                    user_id: this.appliedFilters.user.id,
                    branch_id: this.appliedFilters.branch?.id,
                    week_start: this.appliedFilters.weekStart
                }
            });
            if(Requests.valid({result})) this.summary = result.data.summary;
        },
        async checkIn() {
            if(!this.canOperate) return;
            this.saving = true;
            Alerts.loading?.({message: "Registrando ingreso"});
            const result = await Requests.post({
                route: this.config.routes.checkIn,
                data: {branch_id: this.appliedFilters.branch.id, user_id: this.appliedFilters.user.id}
            });
            this.finishAction(result);
        },
        async checkOut() {
            if(!this.activeAttendance) return;
            this.saving = true;
            Alerts.loading?.({message: "Registrando salida"});
            const result = await Requests.patch({
                route: this.config.routes.checkOut,
                data: {branch_id: this.activeAttendance.branch_id, user_id: this.appliedFilters.user.id}
            });
            this.finishAction(result);
        },
        async startBreak(record) {
            const confirmation = await Swal.fire({
                allowEscapeKey: false,
                title: "¿Iniciar pausa?",
                text: "El tiempo de pausa se registrará en la asistencia de este colaborador.",
                input: "text",
                inputLabel: "Motivo",
                inputPlaceholder: "Almuerzo, descanso, gestión interna...",
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: "Iniciar pausa",
                customClass: {
                    container: "fg-swal-layer",
                    popup: "fg-swal fg-swal--confirm",
                    confirmButton: "fg-button",
                    cancelButton: "fg-button fg-button--secondary ms-2"
                }
            });

            if(!confirmation.isConfirmed) return;

            this.saving = true;
            Alerts.swals({type: "loading", message: "Registrando pausa"});
            const result = await Requests.post({
                route: `${this.config.routes.store}/${record.id}/breaks`,
                data: {reason: confirmation.value || ""}
            });
            this.finishAction(result);
        },
        async endBreak(record) {
            this.saving = true;
            Alerts.swals({type: "loading", message: "Finalizando pausa"});
            const result = await Requests.patch({
                route: `${this.config.routes.store}/${record.id}/breaks/end`
            });
            this.finishAction(result);
        },
        async requestCorrection(record) {
            const confirmation = await Swal.fire({
                allowEscapeKey: false,
                title: "¿Solicitar corrección?",
                html: `
                    <p class="mb-2">Indica los horarios corregidos y el motivo. La corrección queda pendiente de revisión.</p>
                    <input id="brCorrectionIn" class="swal2-input" type="datetime-local" value="${this.datetimeInputValue(record.checked_in_at)}">
                    <input id="brCorrectionOut" class="swal2-input" type="datetime-local" value="${this.datetimeInputValue(record.checked_out_at)}">
                    <textarea id="brCorrectionReason" class="swal2-textarea" placeholder="Motivo de la corrección"></textarea>
                `,
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: "Solicitar corrección",
                customClass: {
                    container: "fg-swal-layer",
                    popup: "fg-swal fg-swal--confirm",
                    confirmButton: "fg-button",
                    cancelButton: "fg-button fg-button--secondary ms-2"
                },
                preConfirm: () => {
                    const reason = document.getElementById("brCorrectionReason")?.value?.trim();
                    if(!reason) {
                        Swal.showValidationMessage("Ingresa el motivo de la corrección.");
                        return false;
                    }

                    return {
                        checked_in_at: document.getElementById("brCorrectionIn")?.value || null,
                        checked_out_at: document.getElementById("brCorrectionOut")?.value || null,
                        reason
                    };
                }
            });

            if(!confirmation.isConfirmed) return;

            this.saving = true;
            Alerts.swals({type: "loading", message: "Registrando corrección"});
            const result = await Requests.post({
                route: `${this.config.routes.store}/${record.id}/corrections`,
                data: confirmation.value
            });
            this.finishAction(result);
        },
        async reviewCorrection(record, approve) {
            const correction = this.pendingCorrection(record);
            if(!correction) return;

            const confirmation = await Swal.fire({
                allowEscapeKey: false,
                title: approve ? "¿Aprobar corrección?" : "¿Rechazar corrección?",
                text: approve
                    ? "Los horarios aprobados sustituirán los registrados en la asistencia."
                    : "La solicitud no modificará la asistencia; indica el motivo del rechazo.",
                input: "textarea",
                inputLabel: "Nota de revisión",
                inputPlaceholder: approve ? "Observación opcional" : "Indica el motivo del rechazo",
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: approve ? "Aprobar corrección" : "Rechazar corrección",
                customClass: {
                    container: "fg-swal-layer",
                    popup: approve ? "fg-swal fg-swal--confirm" : "fg-swal fg-swal--confirm",
                    confirmButton: approve ? "fg-button" : "fg-button fg-button--danger",
                    cancelButton: "fg-button fg-button--secondary ms-2"
                },
                preConfirm: value => {
                    if(!approve && !value?.trim()) {
                        Swal.showValidationMessage("Indica el motivo del rechazo.");
                        return false;
                    }

                    return value || "";
                }
            });

            if(!confirmation.isConfirmed) return;

            this.saving = true;
            Alerts.swals({type: "loading", message: approve ? "Aprobando corrección" : "Rechazando corrección"});
            const result = await Requests.patch({
                route: `${this.config.routes.store}/corrections/${correction.id}`,
                data: {
                    approve,
                    note: confirmation.value || null
                }
            });
            this.finishAction(result);
        },
        exportPayroll() {
            const url = new URL(this.config.routes.export, window.location.origin);
            url.searchParams.set("branch_id", this.appliedFilters.branch?.id || "");
            url.searchParams.set("user_id", this.appliedFilters.user?.id || "");
            url.searchParams.set("date_from", this.appliedFilters.weekStart || "");
            url.searchParams.set("sort_direction", this.sortDirection);
            window.location.href = `${url.pathname}${url.search}`;
        },
        async finishAction(result) {
            this.saving = false;
            Alerts.close?.();
            window.Swal?.close?.();
            Alerts.toastrs({
                type: Requests.valid({result}) ? "success" : "error",
                subtitle: result.data?.msg || "No fue posible completar la acción."
            });
            if(Requests.valid({result})) await this.refresh();
        },
        formatDateTime(value) {
            return value ? new Intl.DateTimeFormat("es-PE", {dateStyle: "short", timeStyle: "short"}).format(new Date(value)) : "-";
        },
        formatMinutes(value) {
            const minutes = Number(value || 0);
            return `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
        },
        statusLabel(status) {
            return {active: "En curso", finalized: "Finalizada", canceled: "Cancelada"}[status] || status;
        },
        statusClass(status) {
            return {active: "fg-status-active", finalized: "fg-status-inactive", canceled: "fg-status-inactive"}[status];
        },
        activeBreak(record) {
            return (record.breaks || []).find(item => item.status === "active") || null;
        },
        pendingCorrection(record) {
            return (record.corrections || []).find(item => item.status === "pending") || null;
        },
        datetimeInputValue(value) {
            if(!value) return "";
            const date = new Date(value);
            date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
            return date.toISOString().slice(0, 16);
        }
    }
};
</script>
