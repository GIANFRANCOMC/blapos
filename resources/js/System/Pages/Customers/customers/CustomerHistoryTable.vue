<template>
    <ResponsiveTable :aria-busy="loading">
        <table class="fg-table fg-record-table fg-customer-history__table" :class="{'fg-customer-history__table--state': loading || failed || !records.length, 'fg-customer-history__table--compact': compact}" role="table">
            <colgroup v-if="compact"><col style="width: 14%"><col style="width: 16%"><col style="width: 38%"><col style="width: 14%"><col style="width: 18%"></colgroup>
            <thead role="rowgroup"><tr role="row">
                <th scope="col" role="columnheader">{{ compact ? 'Registro' : 'Fecha de registro' }}</th>
                <th scope="col" role="columnheader">Actividad</th>
                <th scope="col" role="columnheader">Sucursal y detalle</th>
                <th scope="col" role="columnheader">Estado</th>
                <th scope="col" role="columnheader" class="fg-align-right">Importe / tiempo</th>
            </tr></thead>
            <tbody role="rowgroup">
                <RecordListStateRow illustration="activity" v-if="loading || failed || !records.length" :column-count="5" :loading="loading" :failed="failed" loading-label="Cargando historial…"
                    error-title="No se pudo consultar el historial" :error-description="error"
                    :empty-title="hasCursor ? 'No hay actividad en esta página' : 'No hay actividad en este periodo'"
                    :empty-description="hasCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar.' : 'Prueba con otro periodo o tipo de actividad.'"
                    @retry="$emit('retry')">
                    <template v-if="hasCursor" #default><FgButton tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                    <template #error-actions><FgButton v-if="hasCursor" tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                </RecordListStateRow>
                <template v-else>
                <template v-for="record in records" :key="`${record.type}:${record.id}`">
                <CustomerHistoryRow v-if="compact" :record="record" :activity-label="typeLabel(record.type)" :activity-icon="typeIcon(record.type)" :formatted-amount="amount(record)" :status-variants="statusVariants(record.type)"/>
                <tr v-else role="row">
                    <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Registro</span><time class="fg-record-table__value" :datetime="record.created_at">{{ date(record.created_at) }}</time></td>
                    <td class="fg-record-table__identity" role="cell">
                        <span class="fg-customer-history__activity"><i :class="typeIcon(record.type)" aria-hidden="true"/><span>{{ typeLabel(record.type) }}</span></span>
                        <small v-if="record.type === 'sales'" class="fg-help">{{ record.serie_sequential || 'Sin documento' }}</small>
                    </td>
                    <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Detalle</span><div class="fg-record-table__value fg-customer-history__detail">
                        <ExpandableText class="fg-customer-history__branch-name" :text="record.branch?.name || 'Sucursal no disponible'"/>
                        <ExpandableText v-if="record.branch?.address" class="fg-customer-history__branch-address" :text="record.branch.address"/>
                        <template v-if="record.type === 'sales'">
                            <small v-if="record.document_type?.name" class="fg-help">{{ record.document_type.name }}</small>
                            <small v-if="record.issue_date" class="fg-help">Emisión: {{ date(record.issue_date, 'date') }}</small>
                        </template>
                        <template v-else-if="record.type === 'subscriptions'">
                            <small class="fg-help">Inicio: {{ date(record.start_date) }}</small>
                            <small class="fg-help">Fin: {{ date(record.end_date) }}</small>
                            <small v-if="record.remaining_time_label" class="fg-help">{{ record.remaining_time_label }}</small>
                        </template>
                        <template v-else>
                            <small class="fg-help">Ingreso: {{ date(record.start_date) }}</small>
                            <small class="fg-help">Salida: {{ date(record.end_date, 'datetime', 'Pendiente') }}</small>
                        </template>
                    </div></td>
                    <td class="fg-record-table__state" role="cell"><StatusBadge :status="record.status" :formatted-status="record.formatted_status" :custom-variants="statusVariants(record.type)"/></td>
                    <td class="fg-align-right" role="cell"><span class="fg-record-table__label" aria-hidden="true">{{ record.type === 'sales' ? 'Importe' : 'Tiempo' }}</span><span class="fg-record-table__value fg-customer-history__amount">{{ amount(record) }}</span></td>
                </tr>
                </template>
                </template>
            </tbody>
        </table>
    </ResponsiveTable>
</template>
<script setup>
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import ExpandableText from "@System/Components/Generics/ExpandableText.vue";
import CustomerHistoryRow from "./CustomerHistoryRow.vue";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";
import {separatorNumber, formatCurrencyAmount} from "@/Shared/Numbers.js";
import {STATUS_BADGE_CUSTOM_SUBSCRIPTION, STATUS_BADGE_CUSTOM_ATTENDANCE_TIMELINE} from "@System/Helpers/ModuleConstants.js";
defineProps({records: {type: Array, default: () => []}, loading: Boolean, failed: Boolean, error: String, hasCursor: Boolean, compact: Boolean});
defineEmits(["retry", "reset"]);
const typeLabel = type => ({sales: "Venta", subscriptions: "Membresía", attendances: "Asistencia"}[type] || "Actividad");
const typeIcon = type => ({sales: "fa-solid fa-receipt", subscriptions: "fa-solid fa-id-card", attendances: "fa-solid fa-person-walking-arrow-right"}[type] || "fa-solid fa-clock-rotate-left");
const date = (value, type = "datetime", empty = "No registrado") => value ? legibleFormatDate({dateString: value, type}) : empty;
const statusVariants = type => type === "subscriptions" ? STATUS_BADGE_CUSTOM_SUBSCRIPTION : type === "attendances" ? STATUS_BADGE_CUSTOM_ATTENDANCE_TIMELINE : {};
function amount(record) {
    if(record.type === "sales") return record.total == null ? "—" : formatCurrencyAmount(record.total, record.currency);
    if(record.type === "subscriptions") return record.formatted_duration || "—";
    if(!record.end_date) return record.status === "active" ? "En curso" : "—";
    return record.worked_hours == null ? "—" : `${separatorNumber(record.worked_hours)} h`;
}
</script>
