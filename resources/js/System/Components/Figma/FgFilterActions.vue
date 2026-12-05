<template>
    <SearchButton :type="submit ? 'submit' : 'button'" :disabled="disabled" :loading="loading" @click="$emit('search')"/>
    <FgButton v-if="showClear" :tone="clearTone" :disabled="disabled || loading" @click="$emit('clear')">{{ clearLabel }}</FgButton>
</template>

<script setup>
import FgButton from "./FgButton.vue";
import SearchButton from "@/Shared/SearchButton.vue";

defineEmits(["search", "clear"]);
defineProps({
    disabled: Boolean,
    loading: Boolean,
    submit: Boolean,
    clearLabel: {type: String, default: "Limpiar filtros"},
    clearTone: {type: String, default: "secondary"},
    showClear: {type: Boolean, default: true}
});
</script>
