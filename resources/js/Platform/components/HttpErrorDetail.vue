<template>
    <div class="platform-error-detail">
        <section class="platform-error-detail-reference" :aria-labelledby="`${headingId}-reference`">
            <h3 :id="`${headingId}-reference`">Referencia UUID</h3>
            <HttpErrorReference :uuid="record.uuid"/>
        </section>

        <dl class="platform-error-detail-summary">
            <div><dt>Código HTTP</dt><dd><HttpErrorStatus :code="record.status"/></dd></div>
            <div><dt>Fecha y hora de Lima</dt><dd><time :datetime="record.occurred_at"><strong>{{ date.date }}</strong><span>{{ date.time }} · UTC−05:00</span></time></dd></div>
        </dl>

        <section class="platform-error-detail-section" :aria-labelledby="`${headingId}-request`">
            <h3 :id="`${headingId}-request`">Solicitud</h3>
            <dl class="platform-error-detail-grid">
                <div><dt>Método</dt><dd><span class="platform-error-method">{{ record.method }}</span></dd></div>
                <div><dt>Ruta registrada</dt><dd><code>{{ record.route_name || 'Sin nombre de ruta' }}</code></dd></div>
                <div><dt>Patrón de la ruta</dt><dd><code>{{ record.route_template || 'No registrado' }}</code></dd></div>
            </dl>
        </section>

        <section class="platform-error-detail-section" :aria-labelledby="`${headingId}-technical`">
            <h3 :id="`${headingId}-technical`">Información técnica</h3>
            <dl class="platform-error-detail-grid">
                <div><dt>Excepción</dt><dd><code>{{ record.exception_class || 'Sin excepción asociada' }}</code></dd></div>
                <div><dt>Archivo de origen</dt><dd><code>{{ record.source_file || 'No registrado' }}</code></dd></div>
                <div><dt>Línea</dt><dd>{{ hasSourceLine ? record.source_line : 'No registrada' }}</dd></div>
            </dl>
        </section>
    </div>
</template>

<script setup>
import {computed, useId} from "vue";
import HttpErrorReference from "./HttpErrorReference.vue";
import HttpErrorStatus from "./HttpErrorStatus.vue";
import {formatErrorDate} from "../httpErrors.js";

const props = defineProps({record: {type: Object, required: true}, timezone: {type: String, default: "America/Lima"}});
const headingId = `http-error-detail-${useId()}`;
const date = computed(() => formatErrorDate(props.record.occurred_at, props.timezone));
const hasSourceLine = computed(() => props.record.source_line !== null && props.record.source_line !== undefined);
</script>
