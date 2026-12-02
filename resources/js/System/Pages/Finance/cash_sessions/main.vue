<template>
    <FgPageHeader
        title="Aperturas y cierres"
        description="Revisa cada turno, sus responsables y el resultado del arqueo."/>
    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" view="sessions"/>
        <div v-else class="fg-page-content fg-cash-page">
            <FgEmptyState
                v-if="loadErrors.init"
                state="error"
                title="No se pudo preparar Aperturas y cierres"
                :description="queryError || 'Revisa tu conexión y vuelve a intentar.'">
                <FgButton tone="secondary" @click="retryInitialLoad">Volver a intentar</FgButton>
            </FgEmptyState>
            <section v-else class="fg-cash">
                <CashFilters
                    v-model:filters="filters"
                    v-model:register-id="registerFilterId"
                    view="sessions"
                    :registers="registerOptions"
                    :payment-methods="paymentMethodOptions"
                    :statuses="options.statuses"
                    :movement-types="options.movementTypes"
                    :loading="loading.sessions"
                    @search="searchActiveView"
                    @clear="clearFilters"/>
                <p class="fg-cash__query-note" role="status">
                    {{ periodLabel }}
                    · Las fechas corresponden a la apertura del turno.
                </p>
                <RecordListSection
                    title="Historial de turnos"
                    description="Aperturas, cierres y responsables"
                    :count="sessions.data?.length || 0"
                    singular="turno visible"
                    plural="turnos visibles"
                    :loading="loading.sessions"
                    :failed="loadErrors.sessions">
                    <template #table>
                        <ResponsiveTable class="fg-cash-table-scroll">
                            <table role="table" class="fg-table fg-cash-table fg-cash-table--sessions mb-0">
                                <thead role="rowgroup" class="fg-table-header-surface">
                                    <tr role="row">
                                        <th scope="col" role="columnheader">Caja</th>
                                        <th scope="col" role="columnheader">Apertura</th>
                                        <th scope="col" role="columnheader">Cierre</th>
                                        <th scope="col" role="columnheader" class="text-end">Esperado</th>
                                        <th scope="col" role="columnheader" class="text-end">Contado</th>
                                        <th scope="col" role="columnheader" class="text-end">Diferencia</th>
                                        <th scope="col" role="columnheader" class="text-center">Estado</th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <RecordListStateRow
                                        v-if="loading.sessions || loadErrors.sessions || !(sessions.data?.length)"
                                        :column-count="7"
                                        :loading="loading.sessions"
                                        :failed="loadErrors.sessions"
                                        loading-label="Buscando aperturas y cierres…"
                                        error-title="No se pudieron consultar los turnos"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="sessionsCursor ? 'No hay turnos en esta página' : hasAppliedFilters ? 'No encontramos turnos con estos filtros' : 'Aún no hay turnos en esta caja'"
                                        :empty-description="sessionsCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar con estos filtros.' : hasAppliedFilters ? 'Prueba con otro periodo o método de pago, o limpia los filtros.' : 'Las aperturas y cierres registrados aparecerán aquí.'"
                                        @retry="getSessions(sessionsRequestLink)">
                                        <FgButton v-if="hasAppliedFilters" tone="secondary" @click="clearFilters">
                                            Limpiar filtros
                                        </FgButton>
                                    </RecordListStateRow>
                                    <template v-else>
                                        <tr role="row" v-for="session in sessions.data" :key="session.id">
                                            <td role="cell" class="fg-cash-table__identity">
                                                <strong>{{ session.register?.name }}</strong>
                                                <span class="fg-cash__muted d-block">
                                                    {{ session.branch?.name }}
                                                </span>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ formatDateTime(session.opened_at) }}
                                                    <span class="fg-cash__muted d-block">
                                                        {{ session.opened_by?.name }}
                                                    </span>
                                                </div>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ session.closed_at ? formatDateTime(session.closed_at) : 'En curso' }}
                                                    <span v-if="session.closed_at" class="fg-cash__muted d-block">
                                                        {{ session.closed_by?.name }}
                                                    </span>
                                                </div>
                                            </td>
                                            <td role="cell" class="text-end fg-money__value">

                                                <div class="fg-cash-table__value">
                                                    S/
                                                    {{ separatorNumber(session.expected_amount) }}
                                                </div>
                                            </td>
                                            <td role="cell" class="text-end fg-money__value">

                                                <div class="fg-cash-table__value">
                                                    {{ session.status === 'closed' ? 'S/ ' + separatorNumber(session.counted_amount) : 'Pendiente' }}
                                                </div>
                                            </td>
                                            <td role="cell" class="text-end fg-money__value">

                                                <div class="fg-cash-table__value">
                                                    <span
                                                        v-if="session.status === 'closed'"
                                                        :class="differenceClass(session.difference_amount)">
                                                        S/
                                                        {{ separatorNumber(session.difference_amount) }}
                                                    </span>
                                                    <span v-else>—</span>
                                                </div>
                                            </td>
                                            <td role="cell" class="text-center fg-cash-table__state">
                                                <span
                                                    :class="['fg-badge', session.status === 'open' ? 'fg-status-active' : 'fg-status-inactive']">
                                                    {{ options.statuses.find(status => status.id === session.status)?.label || session.status }}
                                                </span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                    <template #footer>
                        <CursorPaginator
                            v-if="!loadErrors.sessions || Boolean(sessionsCursor)"
                            :pagination="sessions"
                            :loading="loading.sessions"
                            :failed="loadErrors.sessions"
                            :has-cursor="Boolean(sessionsCursor)"
                            singular="turno"
                            plural="turnos"
                            aria-label="Paginación de turnos"
                            @navigate="getSessions"
                            @reset="getSessions()"/>
                    </template>
                </RecordListSection>
            </section>
        </div>
    </InitialLoadTransition>
</template>
<script>
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {emptyCursorPagination, cursorRequest} from "@System/Helpers/CursorPagination.js";
import CashPageMixin from "../cash_shared/CashPageMixin.js";
import * as Requests from "@System/Helpers/Requests.js";
export default {
    components: {CursorPaginator},
    mixins: [CashPageMixin],
    cashView: "sessions",
    cashMenu: "menu-cash-sessions",
    data() {
        return {
            config: Requests.config({entity: "cash-sessions"}),
            sessionConfig: Requests.config({entity: "cash-sessions"}),
            sessions: emptyCursorPagination(),
            sessionsRequestLink: null, sessionsCursor: null
        };
    },
    methods: {
        async getSessions(pageUrl = null) {
            pageUrl = typeof pageUrl === "object" ? pageUrl?.url : pageUrl;
            const request = cursorRequest(this.sessionConfig.routes.list, pageUrl, this.baseFilters());
            this.sessionsRequestLink = pageUrl ?? null;
            this.sessionsCursor = request.data.cursor || null;
            const sequence = this.requestSequence = (this.requestSequence || 0) + 1;
            this.loading.sessions = true;
            this.loadErrors.sessions = false;
            try {
                this.sessions = emptyCursorPagination();
                const result = await Requests.get(request);
                if(sequence !== this.requestSequence) return;
                this.loadErrors.sessions = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.loadErrors.sessions) this.sessions = result.data.data;
            } finally {
                if(sequence === this.requestSequence) this.loading.sessions = false;
            }
        },
        refreshActiveView(pageUrl = null) { return this.getSessions(pageUrl); }
    }
};
</script>
