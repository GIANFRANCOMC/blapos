<template>
    <FgField class="fg-list-order" label="Ordenado por" :input-id="inputId">
        <FgSelect
            :input-id="inputId"
            :model-value="modelValue"
            :options="options"
            :reduce="option => option.code"
            :clearable="false"
            :searchable="false"
            :disabled="disabled"
            @update:modelValue="$emit('update:modelValue', $event)"/>
    </FgField>
</template>

<script setup>
import {useId} from "vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";

defineProps({
    modelValue: {type: String, required: true},
    options: {type: Array, default: () => [
        {code: "asc", label: "Nombre A–Z"},
        {code: "desc", label: "Nombre Z–A"}
    ]},
    disabled: Boolean
});
defineEmits(["update:modelValue"]);

const inputId = `fg-list-order-${useId()}`;
</script>
