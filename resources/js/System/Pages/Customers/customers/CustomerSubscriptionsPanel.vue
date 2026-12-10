<template>
    <section class="fg-customer-related fg-customer-subscriptions" aria-label="Membresías del cliente">
        <header v-if="!embedded" class="fg-customer-related__identity"><h3>{{ identity?.name || 'Cliente seleccionado' }}</h3></header>
        <FgEmptyState v-if="terminalError" state="error" title="Membresías no disponibles" :description="error"><a v-if="sessionExpired" class="fg-button fg-button--secondary" href="/login">Volver a ingresar</a></FgEmptyState>
        <template v-else>
            <CustomerRelatedFilters :id-prefix="idPrefix" :draft="draft" :errors="filterErrors" :statuses="statuses" :branches="branches" show-branch date-label-prefix="Registro" :loading="loading" @search="applyFilters" @clear="clearFilters"/>
            <RecordListSection title="Membresías del cliente">
                <template #heading="{headingId}">
                    <h2 :id="headingId" class="fg-section-title">Membresías del cliente</h2>
                    <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                </template>
                <template #table>
                    <CustomerRelatedTable illustration="catalog" :records="page.data" :columns="['Membresía', 'Vigencia', 'Sucursal', 'Estado', '']" :loading="loading" :failed="Boolean(error)" :error="error" :has-cursor="hasCursor" :has-filters="hasFilters" loading-label="Cargando membresías…" error-title="No se pudieron consultar las membresías" empty-title="Aún no hay membresías para este cliente" filtered-title="No encontramos membresías con estos filtros" empty-description="Aquí aparecerán sus membresías registradas en las sucursales disponibles." @retry="loadPage(lastLink)" @reset="loadPage()">
                        <template v-for="record in page.data" :key="record.id">
                            <tr role="row">
                                <td role="cell" class="fg-record-table__identity"><span class="fg-entity-table__name">{{ record.plan_name || 'Membresía' }}</span><small>{{ [record.formatted_type, record.formatted_duration].filter(Boolean).join(' · ') }}</small></td>
                                <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Vigencia</span><div class="fg-record-table__value"><time v-if="record.start_date" :datetime="record.start_date">{{ date(record.start_date) }}</time><span v-else>No registrada</span><small v-if="record.end_date">Hasta {{ date(record.end_date) }}</small></div></td>
                                <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Sucursal</span><span class="fg-record-table__value">{{ record.branch?.name || 'No registrada' }}</span></td>
                                <td role="cell" class="fg-record-table__state"><StatusBadge :status="displayStatus(record, asOfDate).status" :formatted-status="displayStatus(record, asOfDate).formatted_status" :custom-variants="{inactive: 'warning', pending: 'neutral'}"/><small v-if="secondaryLabel(record, asOfDate)">{{ secondaryLabel(record, asOfDate) }}</small></td>
                                <td role="cell" class="fg-record-table__actions"><FgButton tone="link" class="fg-button--small" :data-customer-related-detail="record.id" :aria-expanded="String(selectedId) === String(record.id)" :aria-controls="idPrefix + '-detail-' + record.id" @click="toggleDetails(record)">{{ String(selectedId) === String(record.id) ? 'Ocultar detalles' : 'Ver detalles' }}</FgButton></td>
                            </tr>
                            <tr v-if="String(selectedId) === String(record.id)" role="row" class="fg-customer-related__inline-detail"><td role="cell" colspan="5"><section :id="idPrefix + '-detail-' + record.id" class="fg-customer-related__detail" :aria-busy="detailLoading" aria-label="Detalle de la membresía">
                                <FgListLoading v-if="detailLoading" label="Cargando el detalle de la membresía…"/>
                                <FgEmptyState v-else-if="detailError" state="error" title="No se pudo consultar la membresía" :description="detailError"><FgButton tone="secondary" @click="loadDetail">Volver a intentar</FgButton></FgEmptyState>
                                <template v-else-if="detail">
                                    <dl class="fg-customer-related__facts">
                                        <div><dt>Registro</dt><dd>{{ date(detail.created_at, 'datetime') }}</dd></div>
                                        <div><dt>Origen</dt><dd>{{ detail.sale?.reference || detail.formatted_type || 'No registrado' }}</dd></div>
                                        <div><dt>Estado registrado</dt><dd>{{ detail.formatted_status || 'No registrado' }}</dd></div>
                                        <div><dt>Asistencias por día</dt><dd>{{ attendanceLimit(detail.attendance_limit_per_day) }}</dd></div>
                                        <div v-if="detail.created_by"><dt>Registrada por</dt><dd>{{ detail.created_by.name }}</dd></div>
                                        <div v-if="detail.renewed_from_id"><dt>Renovación</dt><dd>Membresía anterior #{{ detail.renewed_from_id }}</dd></div>
                                        <div v-if="detail.canceled_at"><dt>Anulada el</dt><dd>{{ date(detail.canceled_at, 'datetime') }}<template v-if="detail.canceled_by?.name"> · {{ detail.canceled_by.name }}</template></dd></div>
                                    </dl>
                                    <section v-if="detail.observation"><h4 class="fg-section-title">Observaciones</h4><p class="fg-customer-related__text">{{ detail.observation }}</p></section>
                                    <section v-if="detail.motive"><h4 class="fg-section-title">Motivo</h4><p class="fg-customer-related__text">{{ detail.motive }}</p></section>
                                </template>
                            </section></td></tr>
                        </template>
                    </CustomerRelatedTable>
                </template>
                <template v-if="showPagination" #footer><CursorPaginator aria-label="Paginación de membresías del cliente" :pagination="page" :loading="loading" :failed="Boolean(error)" :has-cursor="hasCursor" singular="membresía" plural="membresías" @navigate="loadPage" @reset="loadPage()"/></template>
            </RecordListSection>
        </template>
    </section>
</template>
<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";
import CustomerRelatedFilters from "./CustomerRelatedFilters.vue";
import CustomerRelatedTable from "./CustomerRelatedTable.vue";
import {createCustomerReadOnlyPanel} from "./customerReadOnlyPanel.js";
import {fetchCustomerSubscriptions, fetchCustomerSubscription, customerSubscriptionDisplayStatus, customerSubscriptionSecondaryLabel} from "./customerSubscriptions.js";
import "../../../../../css/System/fg/modules/customer-related.css";

export default {
    name: "CustomerSubscriptionsPanel",
    components: {ListOrderSelect, FgButton, FgEmptyState, FgListLoading, StatusBadge, RecordListSection, CursorPaginator, CustomerRelatedFilters, CustomerRelatedTable},
    mixins: [createCustomerReadOnlyPanel({resource: "subscriptions", label: "las membresías", fetchPage: fetchCustomerSubscriptions, fetchDetail: fetchCustomerSubscription})],
    methods: {
        displayStatus: customerSubscriptionDisplayStatus,
        secondaryLabel: customerSubscriptionSecondaryLabel,
        date(value, type = "date") {return value ? legibleFormatDate({dateString: value, type}) : "No registrado";},
        attendanceLimit(value) {return value === null ? "No registra asistencias" : value === undefined ? "No registrado" : String(value);},
        toggleDetails(record) {return String(this.selectedId) === String(record.id) ? this.closeDetail({restoreFocus: false}) : this.openDetail(record);}
    }
};
</script>
