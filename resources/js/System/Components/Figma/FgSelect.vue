<template>
    <VueSelect ref="select" v-bind="$attrs" :class="['fg-select', {'fg-select--invalid': field?.invalid}]" append-to-body :calculate-position="calculatePosition" :input-id="inputId" :model-value="modelValue" @update:modelValue="$emit('update:modelValue', $event)">
        <template #search="{attributes, events}">
            <input class="vs__search" v-bind="attributes" :aria-label="label" :aria-labelledby="undefined" :aria-required="field?.required || undefined" :aria-invalid="field?.invalid || undefined" :aria-describedby="field?.describedBy" v-on="events">
        </template>
        <template v-for="(_, name) in $slots" #[name]="scope"><slot :name="name" v-bind="scope || {}"/></template>
        <template v-if="!$slots['no-options']" #no-options><span>No hay opciones disponibles.</span></template>
        <template v-if="!$slots.spinner" #spinner="{loading}">
            <div v-show="loading" class="vs__spinner" role="status">Cargando opciones…</div>
        </template>
    </VueSelect>
</template>
<script setup>
import {computed, inject, ref, watchPostEffect} from 'vue';
import VueSelect from 'vue-select';
import {positionSelectDropdown} from '../../Helpers/SelectOverlay.js';
defineOptions({inheritAttrs: false});
defineEmits(['update:modelValue']);
const props = defineProps({modelValue: {default: null}, inputId: String, ariaLabel: String, calculatePosition: {type: Function, default: positionSelectDropdown}});
const field = inject('fgField', null);
const select = ref(null);
const label = computed(() => props.ariaLabel || field?.label || 'Selecciona una opción');
const inputId = computed(() => props.inputId || field?.id);
defineExpose({focus: options => select.value?.searchEl?.focus(options), isOpen: () => select.value?.open});
// Conserva los controles del selector y adapta los nombres de la biblioteca.
watchPostEffect(() => {
    const component = select.value;
    const selected = component?.selectedValue ?? [];
    const root = component?.$el;
    root?.querySelector('[role="combobox"]')?.setAttribute('aria-label', label.value);

    const clear = root?.querySelector('.vs__clear');
    clear?.setAttribute('aria-label', 'Limpiar selección');
    clear?.setAttribute('title', 'Limpiar selección');

    root?.querySelectorAll('.vs__deselect').forEach((button, index) => {
        const optionLabel = selected[index] == null ? '' : component.getOptionLabel(selected[index]);
        const removeLabel = optionLabel ? `Quitar ${optionLabel}` : 'Quitar opción';
        button.setAttribute('aria-label', removeLabel);
        button.setAttribute('title', removeLabel);
    });
});
</script>
