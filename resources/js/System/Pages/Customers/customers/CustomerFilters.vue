<template>
    <section class="fg-filters fg-catalog-filters fg-customer-filters" role="search" aria-label="Filtros de clientes">
        <FgField label="Buscar por" v-slot="{id}">
            <FgSelect :input-id="id" :model-value="filters.filter_by" :options="fields" :clearable="false" :searchable="false" @update:model-value="update('filter_by', $event)"/>
        </FgField>
        <SearchInput ref="search" title="Búsqueda" :model-value="filters.word" :placeholder="placeholder" v-bind="systemFieldAttrs('customerDirectoryFilters', 'word')" @update:model-value="update('word', $event)" @search="$emit('search')"/>
        <FgField label="Estado" v-slot="{id}">
            <FgSelect :input-id="id" :model-value="filters.status" :options="statuses" :clearable="false" :searchable="false" @update:model-value="update('status', $event)"/>
        </FgField>
        <div class="fg-filter-bar__actions">
            <FgFilterActions :loading="loading" clear-tone="secondary" clear-label="Limpiar filtros" @search="$emit('search')" @clear="$emit('clear')"/>
        </div>
    </section>
</template>
<script setup>
import {computed, ref} from "vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import {systemFieldAttrs} from "@System/Helpers/SystemFormLimits.js";
const props = defineProps({filters: {type: Object, required: true}, fields: Array, statuses: Array, loading: Boolean, allowContact: {type: Boolean, default: true}});
const emit = defineEmits(["update:filters", "search", "clear"]);
const search = ref(null);
const placeholder = computed(() => ({document_number: "Número de documento", name: "Nombre del cliente", email: "Correo electrónico", phone_number: "Número de celular"}[props.filters.filter_by?.code] || (props.allowContact ? "Documento, nombre, correo o celular" : "Documento o nombre")));
defineExpose({focus: () => search.value?.focus()});
function update(field, value) { emit("update:filters", {...props.filters, [field]: value}); }
</script>
