<template>
    <ResponsiveTable :aria-busy="loading">
        <table class="fg-table fg-record-table fg-customer-notifications__table" :class="{'fg-customer-notifications__table--state': loading || failed || !records.length, 'fg-customer-notifications__table--compact': compact}" role="table">
            <colgroup v-if="compact"><col style="width: 14%"><col style="width: 37%"><col style="width: 13%"><col style="width: 10%"><col style="width: 26%"></colgroup>
            <thead role="rowgroup"><tr role="row"><th scope="col">{{ compact ? 'Registro' : 'Fecha de registro' }}</th><th scope="col">Notificación</th><th scope="col">Estado</th><th scope="col">Intentos</th><th scope="col"><span class="visually-hidden">Acciones</span></th></tr></thead>
            <tbody role="rowgroup">
                <RecordListStateRow :illustration="!hasCursor && hasFilters ? 'search' : 'documents'" v-if="loading || failed || !records.length" :column-count="5" :loading="loading" :failed="failed" loading-label="Cargando notificaciones…" error-title="No se pudieron consultar las notificaciones" :error-description="error"
                    :empty-title="hasCursor ? 'No hay notificaciones en esta página' : hasFilters ? 'No encontramos notificaciones con estos filtros' : 'Aún no hay notificaciones para este cliente'"
                    :empty-description="hasCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar.' : hasFilters ? 'Prueba con otras fechas, estado o tipo de notificación.' : 'Aquí aparecerán los correos de bienvenida y vencimiento de sus membresías.'" @retry="$emit('retry')">
                    <template v-if="hasCursor" #default><FgButton tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                    <template #error-actions><FgButton v-if="hasCursor" tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                </RecordListStateRow>
                <template v-else>
                <template v-for="record in records" :key="record.id">
                <CustomerNotificationRow v-if="compact" :record="record" :can-retry="canRetry" :retrying-id="retryingId" @detail="$emit('detail', $event)" @retry-notification="$emit('retry-notification', $event)"/>
                <tr v-else role="row">
                    <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Registro</span><time class="fg-record-table__value" :datetime="record.created_at">{{ date(record.created_at) }}</time></td>
                    <td role="cell" class="fg-record-table__identity"><span class="fg-entity-table__name">{{ record.subject || 'Sin asunto' }}</span><small>{{ record.formatted_type || 'Notificación de membresía' }}</small><span class="fg-customer-notifications__recipient">{{ record.to || 'Destinatario no disponible' }}</span></td>
                    <td role="cell" class="fg-record-table__state"><StatusBadge :status="record.status" :formatted-status="record.formatted_status" :custom-variants="{sent: 'success', failed: 'danger', pending: 'warning'}"/></td>
                    <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Intentos</span><div class="fg-record-table__value"><span>{{ record.attempts }} de {{ record.max_attempts }}</span><small v-if="record.status === 'pending' && record.next_attempt_at">Próximo: {{ date(record.next_attempt_at) }}</small></div></td>
                    <td role="cell" class="fg-record-table__actions"><div class="fg-customer-notifications__actions">
                        <FgButton tone="link" class="fg-button--small" :aria-label="`Ver detalle de ${record.subject || 'la notificación'}`" :data-notification-detail="record.id" @click="$emit('detail', record)">Ver detalle</FgButton>
                        <FgButton v-if="canRetry && record.can_retry === true" tone="secondary" class="fg-button--small" :loading="String(retryingId) === String(record.id)" :disabled="Boolean(retryingId)" @click="$emit('retry-notification', record)">Reintentar</FgButton>
                    </div></td>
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
import CustomerNotificationRow from "./CustomerNotificationRow.vue";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";
defineProps({records: {type: Array, default: () => []}, loading: Boolean, failed: Boolean, error: String, hasCursor: Boolean, hasFilters: Boolean, canRetry: Boolean, retryingId: [Number, String], compact: Boolean});
defineEmits(["retry", "reset", "detail", "retry-notification"]);
const date = value => value ? legibleFormatDate({dateString: value, type: "datetime"}) : "No registrado";
</script>
