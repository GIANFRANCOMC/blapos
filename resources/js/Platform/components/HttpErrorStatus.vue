<template>
    <span class="platform-error-status">
        <span :class="['platform-error-code', serverError ? 'is-server' : 'is-request']">{{ code }}</span>
        <small class="platform-error-status__label">{{ serverError ? 'Servidor' : 'Solicitud' }}</small>
    </span>
</template>

<script setup>
import {computed} from "vue";

const props = defineProps({code: {type: Number, required: true}});
const serverError = computed(() => props.code >= 500);
</script>
