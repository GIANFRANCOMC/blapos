<template>
    <div class="fg-customer-profile">
        <div class="fg-customer-profile__identity"><h3>{{ record.name }}</h3><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></div>
        <section aria-label="Identificación"><h3 class="fg-section-title">Identificación</h3><dl>
            <div><dt>Tipo de documento</dt><dd>{{ record.identity_document_type?.name || 'No registrado' }}</dd></div>
            <div><dt>Número</dt><dd>{{ record.document_number || 'No registrado' }}</dd></div>
        </dl></section>
        <section aria-label="Contacto"><h3 class="fg-section-title">Contacto</h3><dl>
            <div><dt>Correo</dt><dd>{{ record.email || 'No registrado' }}</dd></div>
            <div><dt>Celular</dt><dd>{{ record.phone_number || 'No registrado' }}</dd></div>
        </dl></section>
        <section aria-label="Información adicional"><h3 class="fg-section-title">Información adicional</h3><dl>
            <div><dt>Género</dt><dd>{{ record.formatted_gender || 'No registrado' }}</dd></div>
            <div><dt>Nacimiento</dt><dd>{{ birthdate || 'No registrado' }}</dd></div>
            <div><dt>Contacto de emergencia</dt><dd>{{ record.emergency_contact_name || 'No registrado' }}</dd></div>
            <div><dt>Celular de emergencia</dt><dd>{{ record.emergency_contact_phone || 'No registrado' }}</dd></div>
            <div><dt>Observaciones médicas</dt><dd class="fg-customer-profile__notes">{{ record.medical_notes || 'Sin observaciones registradas' }}</dd></div>
        </dl></section>
    </div>
</template>
<script setup>
import {computed} from "vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
const props = defineProps({record: {type: Object, required: true}});
const birthdate = computed(() => {
    const value = String(props.record.birthdate || "").slice(0, 10);
    return /^\d{4}-\d{2}-\d{2}$/.test(value) ? value.split("-").reverse().join("/") : "";
});
</script>
