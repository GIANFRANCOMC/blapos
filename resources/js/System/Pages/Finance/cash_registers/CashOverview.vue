<template>
    <dl class="fg-cash-overview" aria-label="Estado de las cajas permitidas">
        <div class="fg-cash-overview__item">
            <dt class="fg-cash-overview__label">En operación</dt>
            <dd class="fg-cash-overview__value">{{ counts.open }}</dd>
        </div>
        <div class="fg-cash-overview__item">
            <dt class="fg-cash-overview__label">Listas para abrir</dt>
            <dd class="fg-cash-overview__value">{{ counts.available }}</dd>
        </div>
        <div class="fg-cash-overview__item">
            <dt class="fg-cash-overview__label">Inactivas</dt>
            <dd class="fg-cash-overview__value">{{ counts.inactive }}</dd>
        </div>
    </dl>
</template>
<script setup>
import {computed} from "vue";

const props = defineProps({registers: {type: Array, default: () => []}});
const counts = computed(() => props.registers.reduce((totals, register) => {
    if(register.is_open) totals.open++;
    if(!register.is_open && register.status === "active") totals.available++;
    if(register.status !== "active") totals.inactive++;
    return totals;
}, {open: 0, available: 0, inactive: 0}));
</script>
