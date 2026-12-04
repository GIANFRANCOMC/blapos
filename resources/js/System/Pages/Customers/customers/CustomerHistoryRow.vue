<template>
    <tr class="fg-customer-history-row" role="row">
        <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Registro</span><time class="fg-record-table__value fg-customer-history-row__date" :datetime="record.created_at"><span>{{ date(record.created_at, 'date') }}</span><small v-if="record.created_at" class="fg-help">{{ date(record.created_at, 'time') }}</small></time></td>
        <td class="fg-record-table__identity" role="cell"><span class="fg-customer-history__activity"><i :class="activityIcon" aria-hidden="true"/><span>{{ activityLabel }}</span></span><small v-if="record.type === 'sales'" class="fg-help fg-customer-history-row__reference">{{ record.serie_sequential || 'Sin documento' }}</small></td>
        <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Sucursal y detalle</span><div class="fg-record-table__value fg-customer-history-row__content">
            <span class="fg-customer-history-row__branch" :title="branchName">{{ branchName }}</span>
            <span class="fg-help fg-customer-history-row__brief" :title="brief">{{ brief }}</span>
            <details class="fg-customer-history-row__disclosure">
                <summary class="fg-link" :aria-label="`Detalles de ${activityLabel.toLowerCase()}`"><span class="fg-customer-history-row__show">Ver detalles</span><span class="fg-customer-history-row__hide">Ocultar detalles</span><span class="fg-chevron" aria-hidden="true"/></summary>
                <dl>
                    <div><dt>Sucursal</dt><dd>{{ branchName }}</dd></div>
                    <div v-if="record.branch?.address"><dt>Dirección</dt><dd>{{ record.branch.address }}</dd></div>
                    <template v-if="record.type === 'sales'">
                        <div><dt>Comprobante</dt><dd>{{ record.serie_sequential || 'Sin documento' }}</dd></div>
                        <div v-if="record.document_type?.name"><dt>Tipo de comprobante</dt><dd>{{ record.document_type.name }}</dd></div>
                        <div><dt>Emisión</dt><dd>{{ date(record.issue_date, 'date') }}</dd></div>
                    </template>
                    <template v-else-if="record.type === 'subscriptions'">
                        <div><dt>Inicio</dt><dd>{{ date(record.start_date) }}</dd></div>
                        <div><dt>Fin</dt><dd>{{ date(record.end_date) }}</dd></div>
                        <div v-if="record.remaining_time_label"><dt>Vigencia</dt><dd>{{ record.remaining_time_label }}</dd></div>
                    </template>
                    <template v-else>
                        <div><dt>Ingreso</dt><dd>{{ date(record.start_date) }}</dd></div>
                        <div><dt>Salida</dt><dd>{{ date(record.end_date, 'datetime', 'Pendiente') }}</dd></div>
                    </template>
                </dl>
            </details>
        </div></td>
        <td class="fg-record-table__state" role="cell"><StatusBadge :status="record.status" :formatted-status="record.formatted_status" :custom-variants="statusVariants"/></td>
        <td class="fg-align-right" role="cell"><span class="fg-record-table__label" aria-hidden="true">{{ record.type === 'sales' ? 'Importe' : 'Tiempo' }}</span><span class="fg-record-table__value fg-customer-history__amount">{{ formattedAmount }}</span></td>
    </tr>
</template>
<script setup>
import {computed} from "vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import {legibleFormatDate} from "@System/Helpers/DateUtils.js";

const props = defineProps({record: {type: Object, required: true}, activityLabel: {type: String, required: true}, activityIcon: String, formattedAmount: {type: String, required: true}, statusVariants: {type: Object, default: () => ({})}});
const date = (value, type = "datetime", empty = "No registrado") => value ? legibleFormatDate({dateString: value, type}) : empty;
const branchName = computed(() => props.record.branch?.name || "Sucursal no disponible");
const brief = computed(() => {
    const record = props.record;
    if(record.type === "sales") return `${record.document_type?.name || 'Comprobante'} · ${date(record.issue_date, 'date')}`;
    if(record.type === "subscriptions") return [`Hasta ${date(record.end_date, 'date')}`, record.remaining_time_label].filter(Boolean).join(" · ");
    return `Ingreso ${date(record.start_date, 'time')} · Salida ${date(record.end_date, 'time', 'Pendiente')}`;
});
</script>
