<template>
    <tr class="fg-customer-notification-row" role="row">
        <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Registro</span><time class="fg-record-table__value fg-customer-notification-row__date" :datetime="record.created_at"><span>{{ date(record.created_at, 'date') }}</span><small v-if="record.created_at" class="fg-help">{{ date(record.created_at, 'time') }}</small></time></td>
        <td role="cell" class="fg-record-table__identity"><span class="fg-entity-table__name fg-customer-notification-row__subject" :title="record.subject || 'Sin asunto'">{{ record.subject || 'Sin asunto' }}</span><small class="fg-customer-notification-row__type" :title="record.formatted_type || 'Notificación de membresía'">{{ record.formatted_type || 'Notificación de membresía' }}</small></td>
        <td role="cell" class="fg-record-table__state"><StatusBadge :status="record.status" :formatted-status="record.formatted_status" :custom-variants="{sent: 'success', failed: 'danger', pending: 'warning'}"/></td>
        <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Intentos</span><span class="fg-record-table__value fg-customer-notification-row__attempts">{{ record.attempts }} de {{ record.max_attempts }}</span></td>
        <td role="cell" class="fg-record-table__actions"><div class="fg-customer-notifications__actions">
            <FgButton tone="link" class="fg-button--small" :aria-label="`Ver detalle de ${record.subject || 'la notificación'}`" :data-notification-detail="record.id" @click="$emit('detail', record)">Ver detalle</FgButton>
            <FgButton v-if="canRetry && record.can_retry === true" tone="link" class="fg-button--small" :aria-label="`Reintentar envío de ${record.subject || 'la notificación'}`" :loading="String(retryingId) === String(record.id)" :disabled="Boolean(retryingId)" @click="$emit('retry-notification', record)">Reintentar</FgButton>
        </div></td>
    </tr>
</template>
<script setup>
import FgButton from "@System/Components/Figma/FgButton.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";
defineProps({record: {type: Object, required: true}, canRetry: Boolean, retryingId: [Number, String]});
defineEmits(["detail", "retry-notification"]);
const date = (value, type) => value ? legibleFormatDate({dateString: value, type}) : "No registrado";
</script>
