<template>
    <FgResponsiveFilters
        id="cash-work-filters"
        class="fg-cash-filters fg-cash-filters--registers"
        label="Filtros de caja"
        :loading="loading"
        @search="$emit('search')"
        @clear="$emit('clear')">
        <div class="fg-field-cell">
            <SearchInput
                :model-value="filters.search"
                title="Búsqueda"
                placeholder="Nombre, código o sucursal"
                maxlength="120"
                @update:model-value="update('search', $event)"/>
        </div>
    </FgResponsiveFilters>
</template>

<script setup>
import FgResponsiveFilters from "@System/Components/Figma/FgResponsiveFilters.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";

const props = defineProps({filters: Object, loading: Boolean});
const emit = defineEmits(["update:filters", "search", "clear"]);
const update = (field, value) => emit("update:filters", {...props.filters, [field]: value});
</script>
