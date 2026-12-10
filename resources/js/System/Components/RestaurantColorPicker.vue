<template>
    <FgField :label="label" :error="error">
        <template #default="{id, describedBy}">
            <div :id="id" class="fg-service-color-options" role="group" :aria-label="label" :aria-describedby="describedBy">
                <button
                    v-for="color in availableColors"
                    :key="color.value"
                    type="button"
                    :class="{'is-selected': selectedValue === color.value}"
                    :style="{backgroundColor: color.value}"
                    :title="color.label"
                    :aria-label="color.label"
                    :aria-pressed="selectedValue === color.value"
                    :disabled="disabled"
                    @click="$emit('update:modelValue', color.value)">
                    <i v-if="selectedValue === color.value" class="fa-solid fa-check" aria-hidden="true"></i>
                </button>
            </div>
            <p v-if="showSelection && selectedColor" class="fg-field__message fg-help mb-0">{{ selectedColor.label }}</p>
        </template>
    </FgField>
</template>
<script>
import FgField from './Figma/FgField.vue';

const colorValue = value => typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value) ? value.toLowerCase() : '';

export default {
    name: 'RestaurantColorPicker',
    components: {FgField},
    props: {
        label: {type: String, required: true},
        modelValue: {type: String, default: ''},
        colors: {type: Array, default: () => []},
        showSelection: Boolean,
        disabled: Boolean,
        error: [String, Array]
    },
    emits: ['update:modelValue'],
    computed: {
        selectedValue() {return colorValue(this.modelValue);},
        availableColors() {
            const options = new Map();
            for(const color of this.colors) {
                const value = colorValue(typeof color === 'string' ? color : color?.value);
                if(value) options.set(value, {value, label: color?.label || value});
            }
            if(this.selectedValue && !options.has(this.selectedValue)) {
                options.set(this.selectedValue, {value: this.selectedValue, label: `Color personalizado ${this.selectedValue}`});
            }
            return [...options.values()];
        },
        selectedColor() {return this.availableColors.find(color => color.value === this.selectedValue);}
    }
};
</script>
