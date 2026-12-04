<template>
    <article class="fg-customer-notifications__detail" aria-label="Detalle de la notificación">
        <header class="fg-customer-notifications__detail-heading"><div><h3 class="fg-section-title">{{ record.subject || 'Sin asunto' }}</h3><p class="fg-help">{{ record.formatted_type || 'Notificación de membresía' }}</p></div><StatusBadge :status="record.status" :formatted-status="record.formatted_status" :custom-variants="{sent: 'success', failed: 'danger', pending: 'warning'}"/></header>
        <p v-if="record.status === 'failed'" class="fg-error fg-customer-notifications__failure">No se pudo enviar este correo.</p>
        <dl class="fg-customer-notifications__facts">
            <div class="fg-customer-notifications__recipient-fact"><dt>Destinatario</dt><dd>{{ record.to || 'No disponible' }}</dd></div>
            <div><dt>Fecha de registro</dt><dd>{{ date(record.created_at) }}</dd></div>
            <div><dt>Intentos de envío</dt><dd>{{ record.attempts }} de {{ record.max_attempts }}</dd></div>
        </dl>
        <section class="fg-customer-notifications__message" aria-label="Contenido del correo"><h4 class="fg-section-title">Mensaje</h4><p class="fg-customer-notifications__body">{{ record.body_text || 'No hay contenido disponible para esta notificación.' }}</p></section>
        <details v-if="record.sent_at || record.failed_at || (record.status === 'pending' && record.next_attempt_at) || record.last_error || (canRetry && record.can_retry === true)" class="fg-disclosure fg-customer-notifications__delivery"><summary><span>Detalles de envío</span><span class="fg-chevron" aria-hidden="true"/></summary>
            <dl v-if="record.sent_at || record.failed_at || (record.status === 'pending' && record.next_attempt_at)" class="fg-customer-notifications__facts">
                <div v-if="record.sent_at"><dt>Enviada el</dt><dd>{{ date(record.sent_at) }}</dd></div>
                <div v-if="record.failed_at"><dt>Último fallo</dt><dd>{{ date(record.failed_at) }}</dd></div>
                <div v-if="record.status === 'pending' && record.next_attempt_at"><dt>Próximo intento</dt><dd>{{ date(record.next_attempt_at) }}</dd></div>
            </dl>
            <div v-if="record.last_error" class="fg-customer-notifications__delivery-error"><h4 class="fg-section-title">Detalle del error</h4><p>{{ record.last_error }}</p></div>
            <FgButton v-if="canRetry && record.can_retry === true" tone="secondary" class="fg-customer-notifications__delivery-retry" :loading="String(retryingId) === String(record.id)" :disabled="Boolean(retryingId)" @click="$emit('retry-notification', record)">Reintentar</FgButton>
        </details>
    </article>
</template>
<script setup>
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";
defineProps({record: {type: Object, required: true}, canRetry: Boolean, retryingId: [Number, String]});
defineEmits(["retry-notification"]);
const date = value => value ? legibleFormatDate({dateString: value, type: "datetime"}) : "No registrado";
</script>
