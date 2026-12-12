<template>
    <ResponsiveTable :aria-busy="loading">
        <table class="fg-table fg-entity-table fg-record-table fg-master-data__table" role="table">
            <colgroup>
                <col>
                <col class="fg-master-data__detail-column">
                <col class="fg-master-data__status-column">
                <col v-if="showActions" class="fg-master-data__action-column">
            </colgroup>
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">{{ identityHeading }}</th>
                    <th scope="col" role="columnheader">{{ detailHeading }}</th>
                    <th scope="col" role="columnheader" class="fg-align-center">Estado</th>
                    <th v-if="showActions" scope="col" role="columnheader"><span class="visually-hidden">Acciones</span></th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                <RecordListStateRow v-if="loading || failed || !rows.length"
                    :column-count="showActions ? 4 : 3" :loading="loading" :failed="failed" :loading-label="loadingLabel"
                    :error-description="errorDescription" :empty-title="emptyTitle" :empty-description="emptyDescription"
                    :illustration="!hasCursor && hasFilters ? 'search' : 'documents'" @retry="$emit('retry')">
                    <template v-if="hasCursor" #default><FgButton tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                    <template #error-actions><FgButton v-if="hasCursor" tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                </RecordListStateRow>
                <tr v-else v-for="{record, title, description, reference, value, details} in rows" :key="record.id ?? record.code" role="row">
                    <td class="fg-record-table__identity" role="cell">
                        <div class="fg-record-codes">
                            <span class="fg-entity-table__name">{{ title }}</span>
                            <small v-if="reference">{{ reference }}</small>
                            <small v-if="description">{{ description }}</small>
                        </div>
                    </td>
                    <td role="cell">
                        <span class="fg-record-table__label" aria-hidden="true">{{ detailHeading }}</span>
                        <div class="fg-record-table__value fg-record-codes">
                            <span class="fg-entity-table__name">{{ value }}</span>
                            <small v-for="detail in details" :key="detail">{{ detail }}</small>
                        </div>
                    </td>
                    <td class="fg-record-table__state" role="cell">
                        <StatusBadge :status="resourceCode === 'automatic' ? (record.value ? 'active' : 'inactive') : record.status"/>
                    </td>
                    <td v-if="showActions" class="fg-record-table__actions" role="cell">
                        <TableActionsDropdown :label="'Acciones de ' + title" :disabled="editDisabled">
                            <li><button type="button" class="dropdown-item fg-menu__item" @click="edit(record, $event)">Editar</button></li>
                        </TableActionsDropdown>
                    </td>
                </tr>
            </tbody>
        </table>
    </ResponsiveTable>
</template>

<script setup>
import {computed} from "vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import {masterDataRecordPresentation} from "./masterDataPresentation.js";

const props = defineProps({
    resourceCode: {type: String, required: true},
    records: {type: Array, default: () => []},
    settingLabels: {type: Object, default: () => ({})},
    canEdit: Boolean,
    editDisabled: Boolean,
    loading: Boolean,
    failed: Boolean,
    hasCursor: Boolean,
    hasFilters: Boolean,
    loadingLabel: {type: String, required: true},
    emptyTitle: {type: String, default: ""},
    emptyDescription: String,
    errorDescription: String
});
const emit = defineEmits(["edit", "retry", "reset"]);
const showActions = computed(() => props.canEdit && props.resourceCode !== "automatic");
const identityHeading = computed(() => ({
    automatic: "Dato automático",
    "company-settings": "Configuración",
    taxes: "Tributo",
    "payment-methods": "Método de pago",
    "identity-documents": "Documento de identidad",
    "document-types": "Tipo de comprobante",
    currencies: "Moneda"
})[props.resourceCode]);
const detailHeading = computed(() => ["automatic", "company-settings"].includes(props.resourceCode) ? "Valor" : "Detalle");
const rows = computed(() => props.records.map(record => ({
    record, ...masterDataRecordPresentation(props.resourceCode, record, props.settingLabels)
})));

function edit(record, event) {
    const opener = event.currentTarget.closest(".fg-menu")?.querySelector('[data-bs-toggle="dropdown"]');
    opener?.focus({preventScroll: true});
    emit("edit", record);
}
</script>
