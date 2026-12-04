<template>
    <div class="fg-customer-profile" :class="{'fg-customer-profile--embedded': embedded}">
        <div v-if="!embedded" class="fg-customer-profile__identity"><h3>{{ record.name }}</h3><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></div>
        <section aria-label="Datos personales"><h3 class="fg-section-title">Datos personales</h3><dl>
            <div><dt>Tipo de documento</dt><dd>{{ record.identity_document_type?.name || 'No registrado' }}</dd></div>
            <div><dt>Número de documento</dt><dd>{{ record.document_number || 'No registrado' }}</dd></div>
            <div><dt>Género</dt><dd>{{ record.formatted_gender || 'No registrado' }}</dd></div>
            <div><dt>Fecha de nacimiento</dt><dd>{{ birthdate || 'No registrada' }}</dd></div>
        </dl></section>
        <section aria-label="Contacto"><h3 class="fg-section-title">Contacto</h3><dl>
            <div><dt>Correo electrónico</dt><dd>{{ record.email || 'No registrado' }}</dd></div>
            <div><dt>Celular</dt><dd>{{ record.phone_number || 'No registrado' }}</dd></div>
        </dl></section>
        <section aria-label="En caso de emergencia"><h3 class="fg-section-title">En caso de emergencia</h3><dl>
            <div><dt>Nombre del contacto</dt><dd>{{ record.emergency_contact_name || 'No registrado' }}</dd></div>
            <div><dt>Celular del contacto</dt><dd>{{ record.emergency_contact_phone || 'No registrado' }}</dd></div>
        </dl></section>
        <section aria-label="Observaciones médicas"><h3 class="fg-section-title">Observaciones médicas</h3>
            <p class="fg-customer-profile__notes">{{ record.medical_notes || 'Sin observaciones registradas.' }}</p>
        </section>
    </div>
</template>
<script setup>
import {computed} from "vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
const props = defineProps({record: {type: Object, required: true}, embedded: Boolean});
const birthdate = computed(() => {
    const value = String(props.record.birthdate || "").slice(0, 10);
    return /^\d{4}-\d{2}-\d{2}$/.test(value) ? value.split("-").reverse().join("/") : "";
});
</script>
