<template>
    <FgField v-for="field in fields" :key="field.key" :data-validation-field="field.key" :label="field.label" :error="errors[field.key]"
        class="fg-filter-grid__field fg-filter-grid__field--compact" v-slot="{id, invalid, describedBy}">
        <div class="fg-field__control" :class="{'is-invalid': invalid}">
            <LocalizedDateField :id="id" v-model="field.model.value" type="date" class="fg-input"
                :min="bounds[field.key].min" :max="bounds[field.key].max" :required="bounds[field.key].isRequired"
                :aria-invalid="invalid || undefined" :aria-describedby="describedBy" :disabled="disabled"/>
        </div>
    </FgField>
</template>

<script setup>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import {computed} from "vue";
import FgField from "@System/Components/Figma/FgField.vue";
import {systemFieldAttrs} from "@System/Helpers/SystemFormLimits.js";

defineProps({errors: {type: Object, default: () => ({})}, disabled: Boolean});

const from = defineModel("from", {type: String, required: true});
const to = defineModel("to", {type: String, required: true});
const fields = [{key: "from", label: "Desde", model: from}, {key: "to", label: "Hasta", model: to}];
const bounds = computed(() => {
    const values = {from: from.value, to: to.value};
    return Object.fromEntries(fields.map(({key}) => [key, systemFieldAttrs("analyticsPeriod", key, {values})]));
});
</script>
