<template>
    <FgSelect v-bind="$attrs" :model-value="modelValue" @update:modelValue="$emit('update:modelValue', $event)"
        :options="options[resource].records" label="name" :filterable="false" :searchable="true"
        :loading="state.loading" @open="reloadOptions" @search="searchOptions(resource, $event)">
        <template #no-options>
            <span role="status">{{ state.loading ? 'Buscando artículos…' : state.error ? 'No pudimos cargar las opciones.' : 'No encontramos artículos para esta búsqueda.' }}</span>
        </template>
        <template #list-footer>
            <li v-if="state.error" class="px-2 py-1">
                <button type="button" class="w-100 text-start fg-button fg-button--link" @mousedown.prevent @click.stop="loadOptions(resource, state.page + 1)">Volver a intentar</button>
            </li>
            <li v-else-if="state.hasMore" class="px-2 py-1">
                <button type="button" class="w-100 text-start fg-button fg-button--link" :disabled="state.loading" @mousedown.prevent @click.stop="loadMoreOptions(resource)">{{ state.loading ? 'Buscando artículos…' : 'Cargar más artículos' }}</button>
            </li>
        </template>
    </FgSelect>
</template>

<script>
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import {createOptionSearch} from "@/Shared/Options.js";

export default {
    inheritAttrs: false,
    components: {FgSelect},
    mixins: [createOptionSearch("items", "ingredients")],
    props: {
        modelValue: {type: Object, default: null},
        resource: {type: String, default: "items", validator: value => ["items", "ingredients"].includes(value)}
    },
    emits: ["update:modelValue"],
    data() {
        return {optionOrigin: "recipes", options: {items: {records: []}, ingredients: {records: []}}};
    },
    computed: {
        state() { return this.remoteOptions[this.resource]; }
    },
    methods: {
        reloadOptions() {
            this.resetOptions(this.resource);
            return this.openOptions(this.resource);
        }
    }
};
</script>
