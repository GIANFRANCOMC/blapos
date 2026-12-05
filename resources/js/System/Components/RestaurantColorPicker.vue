<template>
    <FgField :label="label" :error="error">
        <template #default="{id, describedBy}">
            <div :id="id" class="fg-service-color-options" role="group" :aria-label="label" :aria-describedby="describedBy">
                <button v-for="color in availableColors" :key="color" type="button" :class="{'is-selected': modelValue === color}" :style="{backgroundColor: color}" :aria-label="`Usar ${label.toLocaleLowerCase('es-PE')} ${color}`" :aria-pressed="modelValue === color" :disabled="disabled" @click="$emit('update:modelValue', color)"><i v-if="modelValue === color" class="fa-solid fa-check" aria-hidden="true"></i></button>
            </div>
        </template>
    </FgField>
</template>
<script>
import FgField from './Figma/FgField.vue';
export default {name: 'RestaurantColorPicker', components: {FgField}, props: {label: {type: String, required: true}, modelValue: {type: String, default: ''}, colors: {type: Array, default: () => []}, disabled: Boolean, error: [String, Array]}, emits: ['update:modelValue'], computed: {availableColors() {return [...new Set([...this.colors, this.modelValue].filter(Boolean))];}}};
</script>
