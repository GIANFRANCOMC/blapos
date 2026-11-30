<template>
    <div class="fg-cash-overview" aria-label="Estado de las cajas permitidas">
        <article class="fg-cash-overview__item">
            <span class="fg-status fg-status-active">En operación</span>
            <strong>{{ registers.filter(register => register.is_open).length }}</strong>
            <span>Con una apertura vigente</span>
        </article>
        <article class="fg-cash-overview__item">
            <span class="fg-field__label">Listas para abrir</span>
            <strong>
                {{ registers.filter(register => !register.is_open && register.status === 'active').length }}
            </strong>
            <span>Activas y sin turno abierto</span>
        </article>
        <article class="fg-cash-overview__item">
            <span class="fg-field__label">Inactivas</span>
            <strong>{{ registers.filter(register => register.status !== 'active').length }}</strong>
            <span>No admiten nuevas aperturas</span>
        </article>
    </div>
</template>
<script setup>
defineProps({registers: {type: Array, default: () => []}});
</script>
