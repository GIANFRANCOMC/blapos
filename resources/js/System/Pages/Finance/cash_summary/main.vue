<template>
    <FgPageHeader
        title="Resumen de caja"
        description="Compara el dinero esperado con lo contado y revisa su distribución."/>
    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" view="summary"/>
        <div v-else class="fg-page-content fg-cash-page">
            <FgEmptyState
                v-if="loadErrors.init"
                state="error"
                title="No se pudo preparar el resumen de caja"
                :description="queryError || 'Revisa tu conexión y vuelve a intentar.'">
                <FgButton tone="secondary" @click="retryInitialLoad">Volver a intentar</FgButton>
            </FgEmptyState>
            <section v-else class="fg-cash">
                <CashFilters
                    v-model:filters="filters"
                    v-model:register-id="registerFilterId"
                    view="summary"
                    :registers="registerOptions"
                    :payment-methods="paymentMethodOptions"
                    :statuses="options.statuses"
                    :movement-types="options.movementTypes"
                    :loading="loading.summary"
                    @search="searchActiveView"
                    @clear="clearFilters"/>
                <p class="fg-cash__query-note" role="status">
                    {{ periodLabel }}
                    · Las fechas corresponden a la apertura del turno.
                </p>
                <RecordListSection
                    title="Resultado del periodo"
                    description="Esperado, contado y diferencia de arqueos"
                    :count="summary.session_count || 0"
                    singular="turno"
                    plural="turnos"
                    :loading="loading.summary"
                    :failed="loadErrors.summary">
                    <div
                        v-if="!loading.summary && !loadErrors.summary && summary.session_count"
                        class="fg-cash-summary">
                        <article class="fg-cash-summary__card">
                            <span>Fondo inicial</span>
                            <strong>S/ {{ separatorNumber(summary.totals.opening) }}</strong>
                            <small>Fondo registrado al abrir</small>
                        </article>
                        <article class="fg-cash-summary__card">
                            <span>Esperado</span>
                            <strong>S/ {{ separatorNumber(summary.totals.expected) }}</strong>
                            <small>Saldo de los turnos incluidos</small>
                        </article>
                        <article class="fg-cash-summary__card">
                            <span>Contado en cierres</span>
                            <strong>S/ {{ separatorNumber(summary.totals.counted) }}</strong>
                            <small>Importes confirmados al cerrar</small>
                        </article>
                        <article class="fg-cash-summary__card">
                            <span>Diferencia de arqueos</span>
                            <strong :class="differenceClass(summary.totals.difference)">
                                S/
                                {{ separatorNumber(summary.totals.difference) }}
                            </strong>
                            <small>Contado menos esperado</small>
                        </article>
                    </div>
                    <template #table>
                        <ResponsiveTable class="fg-cash-table-scroll">
                            <table class="fg-table fg-cash-table fg-cash-table--summary mb-0">
                                <caption class="visually-hidden">Distribución por método de pago</caption>
                                <thead class="fg-table-header-surface">
                                    <tr>
                                        <th scope="col">Método de pago</th>
                                        <th scope="col" class="text-end">Importe</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <RecordListStateRow
                                        v-if="loading.summary || loadErrors.summary || !summary.payments.length"
                                        :column-count="2"
                                        :loading="loading.summary"
                                        :failed="loadErrors.summary"
                                        loading-label="Consultando el resumen de caja…"
                                        error-title="No se pudo consultar el resumen"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="summary.session_count ? 'No hay importes por método de pago' : 'No hay turnos para resumir'"
                                        empty-description="Prueba con otra caja o revisa los filtros del periodo."
                                        @retry="getSummary()">
                                        <FgButton v-if="hasAppliedFilters" tone="secondary" @click="clearFilters">
                                            Limpiar filtros
                                        </FgButton>
                                    </RecordListStateRow>
                                    <template v-else>
                                        <tr
                                            v-for="payment in summary.payments"
                                            :key="payment.payment_method_id || 'opening'">
                                            <td>{{ payment.payment_method?.name || 'Efectivo / apertura' }}</td>
                                            <td class="text-end fw-medium">
                                                S/
                                                {{ separatorNumber(payment.amount) }}
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                    <template v-if="!loading.summary && !loadErrors.summary && summary.session_count" #footer>
                        <p class="fg-cash__query-note">
                            El contado y la diferencia corresponden únicamente a turnos cerrados.
                        </p>
                    </template>
                </RecordListSection>
            </section>
        </div>
    </InitialLoadTransition>
</template>
<script>
import CashPageMixin from "../cash_shared/CashPageMixin.js";
import * as Requests from "@System/Helpers/Requests.js";
export default {
    mixins: [CashPageMixin],
    cashView: "summary",
    cashMenu: "menu-cash-summary",
    data() {
        return {
            config: Requests.config({entity: "cash-summary"}),
            summaryConfig: Requests.config({entity: "cash-summary"}),
            summary: {session_count: 0, payments: [], totals: {opening: 0, expected: 0, counted: 0, difference: 0}}
        };
    },
    methods: {
        async getSummary() {
            const sequence = this.requestSequence = (this.requestSequence || 0) + 1;
            this.loading.summary = true;
            this.loadErrors.summary = false;
            this.summary = {session_count: 0, payments: [], totals: {opening: 0, expected: 0, counted: 0, difference: 0}};
            try {
                const result = await Requests.get({
                    route: this.summaryConfig.routes.data,
                    data: this.baseFilters()
                });
                if(sequence !== this.requestSequence) return;
                this.loadErrors.summary = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.loadErrors.summary) this.summary = result.data.data;
            } finally {
                if(sequence === this.requestSequence) this.loading.summary = false;
            }
        },
        refreshActiveView() { return this.getSummary(); }
    }
};
</script>
