<template>
    <div class="fg-grid--checks">
        <div data-validation-field="price_includes_tax" class="fg-field">
            <label class="fg-check">
                <input v-model="priceIncludesTax" type="checkbox" :disabled="disabled || igvExempt" :aria-invalid="Boolean(errors.price_includes_tax) || undefined" :aria-describedby="errors.price_includes_tax ? `${errorId}-included` : undefined"/>
                <span>Precio incluye IGV</span>
            </label>
            <small v-if="errors.price_includes_tax" :id="`${errorId}-included`" class="fg-field__message fg-error" role="alert">{{ errorFor('price_includes_tax') }}</small>
        </div>
        <div data-validation-field="igv_exempt" class="fg-field">
            <label class="fg-check">
                <input v-model="igvExempt" type="checkbox" :disabled="disabled" :aria-invalid="Boolean(errors.igv_exempt) || undefined" :aria-describedby="errors.igv_exempt ? `${errorId}-exempt` : undefined" @change="clearIncludedTax"/>
                <span>Exonerado de IGV</span>
            </label>
            <small v-if="errors.igv_exempt" :id="`${errorId}-exempt`" class="fg-field__message fg-error" role="alert">{{ errorFor('igv_exempt') }}</small>
        </div>
    </div>
</template>

<script setup>
import {useId} from 'vue';
const props = defineProps({disabled: Boolean, errors: {type: Object, default: () => ({})}});
const errorId = useId();
const priceIncludesTax = defineModel("priceIncludesTax", {type: Boolean});
const igvExempt = defineModel("igvExempt", {type: Boolean});

function errorFor(field) {
    const error = props.errors[field];
    return Array.isArray(error) ? error[0] : error;
}

function clearIncludedTax(event) {
    if(event.target.checked) priceIncludesTax.value = false;
}
</script>
