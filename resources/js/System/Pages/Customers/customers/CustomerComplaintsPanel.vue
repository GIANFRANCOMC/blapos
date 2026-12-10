<template>
    <section class="fg-customer-related fg-customer-complaints" aria-label="Libro de reclamaciones del cliente">
        <header v-if="!embedded" class="fg-customer-related__identity"><h3>{{ identity?.name || 'Cliente seleccionado' }}</h3></header>
        <FgEmptyState v-if="terminalError" state="error" title="Reclamaciones no disponibles" :description="error"><a v-if="sessionExpired" class="fg-button fg-button--secondary" href="/login">Volver a ingresar</a></FgEmptyState>
        <template v-else>
            <div v-show="!selectedId" class="fg-customer-related">
                <CustomerRelatedFilters :id-prefix="idPrefix" :draft="draft" :errors="filterErrors" :statuses="statusOptions" :types="types" :loading="loading" @search="applyFilters" @clear="clearFilters"/>
                <RecordListSection title="Libro de reclamaciones">
                    <template #heading="{headingId}">
                        <h2 :id="headingId" class="fg-section-title">Libro de reclamaciones</h2>
                        <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                    </template>
                    <template #table><CustomerRelatedTable illustration="documents" :records="page.data" :columns="['Registro', 'Solicitud', 'Sucursal', 'Estado', '']" :loading="loading" :failed="Boolean(error)" :error="error" :has-cursor="hasCursor" :has-filters="hasFilters" loading-label="Cargando reclamaciones…" error-title="No se pudieron consultar las reclamaciones" empty-title="Aún no hay solicitudes vinculadas a este cliente" filtered-title="No encontramos solicitudes con estos filtros" empty-description="Aquí aparecerán las solicitudes del Libro de reclamaciones vinculadas a su documento." @retry="loadPage(lastLink)" @reset="loadPage()">
                        <tr v-for="record in page.data" :key="record.id" role="row">
                            <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Registro</span><time class="fg-customer-related__date fg-record-table__value" :datetime="record.created_at">{{ date(record.created_at, 'date') }}<small>{{ date(record.created_at, 'time') }}</small></time></td>
                            <td role="cell" class="fg-record-table__identity"><span class="fg-entity-table__name">{{ record.formatted_type || 'Solicitud' }}</span><small>{{ record.tracking_code }}</small></td>
                            <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Sucursal</span><span class="fg-record-table__value">{{ record.branch?.name || 'No registrada' }}</span></td>
                            <td role="cell" class="fg-record-table__state"><StatusBadge :status="record.status" :formatted-status="statusLabel(record)" :title="statusTitle(record)"/></td>
                            <td role="cell" class="fg-record-table__actions"><FgButton tone="link" class="fg-button--small" :data-customer-related-detail="record.id" :aria-label="'Ver detalle de la solicitud ' + record.tracking_code" @click="openDetail(record)">Ver detalle</FgButton></td>
                        </tr>
                    </CustomerRelatedTable></template>
                    <template v-if="showPagination" #footer><CursorPaginator aria-label="Paginación de reclamaciones del cliente" :pagination="page" :loading="loading" :failed="Boolean(error)" :has-cursor="hasCursor" singular="solicitud" plural="solicitudes" @navigate="loadPage" @reset="loadPage()"/></template>
                </RecordListSection>
            </div>
            <section v-if="selectedId" class="fg-customer-related__detail" :aria-busy="detailLoading">
                <div><FgButton ref="backButton" tone="secondary" @click="closeDetail()">Volver a reclamaciones</FgButton></div>
                <FgListLoading v-if="detailLoading" label="Cargando el detalle de la solicitud…"/>
                <FgEmptyState v-else-if="detailError" state="error" title="No se pudo consultar la solicitud" :description="detailError"><FgButton tone="secondary" @click="loadDetail">Volver a intentar</FgButton></FgEmptyState>
                <article v-else-if="detail" class="fg-customer-related__detail">
                    <header class="fg-customer-related__heading"><div><h3>{{ detail.formatted_type || 'Solicitud' }}</h3><p class="fg-help">{{ detail.tracking_code }}</p></div><StatusBadge :status="detail.status" :formatted-status="statusLabel(detail)" :title="statusTitle(detail)"/></header>
                    <dl class="fg-customer-related__facts"><div><dt>Registrada el</dt><dd>{{ date(detail.created_at) }}</dd></div><div><dt>Sucursal</dt><dd>{{ detail.branch?.name || 'No registrada' }}</dd></div><div v-if="detail.responded_at"><dt>Respondida el</dt><dd>{{ date(detail.responded_at) }}</dd></div><div v-if="detail.responded_by"><dt>Respondida por</dt><dd>{{ detail.responded_by.name }}</dd></div></dl>
                    <section class="fg-customer-related__message"><h4 class="fg-section-title">Descripción de la solicitud</h4><p class="fg-customer-related__text">{{ detail.description || 'Sin descripción registrada.' }}</p></section>
                    <section v-if="detail.request"><h4 class="fg-section-title">Pedido del cliente</h4><p class="fg-customer-related__text">{{ detail.request }}</p></section>
                    <section v-if="detail.public_response"><h4 class="fg-section-title">Respuesta para el cliente</h4><p class="fg-customer-related__text">{{ detail.public_response }}</p></section>
                    <section v-if="detail.admin_response"><h4 class="fg-section-title">Respuesta interna</h4><p class="fg-customer-related__text">{{ detail.admin_response }}</p></section>
                    <p v-if="!detail.public_response && !detail.admin_response" class="fg-help">Aún no hay una respuesta registrada.</p>
                    <section v-if="detail.attachments?.length"><h4 class="fg-section-title">Archivos adjuntos</h4><ul class="fg-customer-related__attachments"><li v-for="attachment in detail.attachments" :key="attachment.id"><a :href="attachment.download_url" :download="attachment.file_name">{{ attachment.file_name }}</a></li></ul></section>
                    <section v-if="detail.declared_identity_differs && detail.declared_customer" class="fg-customer-related__detail"><h4 class="fg-section-title">Datos declarados en la solicitud</h4><p class="fg-notice">Los datos declarados en esta solicitud difieren de la ficha actual del cliente.</p><dl class="fg-customer-related__facts"><div><dt>Nombre declarado</dt><dd>{{ detail.declared_customer.name || 'No registrado' }}</dd></div><div><dt>Documento declarado</dt><dd>{{ detail.declared_customer.identity_document_type?.name || 'Documento' }} · {{ detail.declared_customer.document_number || 'No registrado' }}</dd></div></dl></section>
                    <details v-if="detail.evidence || (detail.declared_customer && !detail.declared_identity_differs)" class="fg-disclosure"><summary><span>Datos de la solicitud original</span><span class="fg-chevron" aria-hidden="true"/></summary>
                        <dl v-if="detail.declared_customer && !detail.declared_identity_differs" class="fg-customer-related__facts"><div><dt>Nombre declarado</dt><dd>{{ detail.declared_customer.name || 'No registrado' }}</dd></div><div><dt>Documento declarado</dt><dd>{{ detail.declared_customer.identity_document_type?.name || 'Documento' }} · {{ detail.declared_customer.document_number || 'No registrado' }}</dd></div></dl>
                        <section v-if="detail.evidence"><h4 class="fg-section-title">Información adicional</h4><p class="fg-customer-related__text">{{ detail.evidence }}</p></section>
                    </details>
                </article>
            </section>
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
import {fetchCustomerComplaints, fetchCustomerComplaint, customerComplaintStatusLabel, customerComplaintStatusOptions} from "./customerComplaints.js";
import {getStatusLabel} from "@System/Helpers/ModuleConstants.js";
import "../../../../../css/System/fg/modules/customer-related.css";

export default {
    name: "CustomerComplaintsPanel",
    components: {ListOrderSelect, FgButton, FgEmptyState, FgListLoading, StatusBadge, RecordListSection, CursorPaginator, CustomerRelatedFilters, CustomerRelatedTable},
    mixins: [createCustomerReadOnlyPanel({resource: "complaints", label: "las reclamaciones", fetchPage: fetchCustomerComplaints, fetchDetail: fetchCustomerComplaint})],
    computed: {statusOptions() {return customerComplaintStatusOptions(this.statuses);}},
    methods: {
        statusLabel: customerComplaintStatusLabel,
        statusTitle(record) {return getStatusLabel(record.status, record.formatted_status);},
        date(value, type = "datetime") {return value ? legibleFormatDate({dateString: value, type}) : "No registrado";}
    }
};
</script>
