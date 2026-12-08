<template>
    <div class="fg-stack">
        <InputText v-if="registerLabel" title="Caja" :model-value="registerLabel" readonly/>
        <FgField label="Tipo de movimiento" required :error="errors.movement_type" data-validation-field="movement_type"><FgSelect v-model="form.type" :options="types" :clearable="false" :searchable="false" placeholder="Seleccione"/></FgField>
        <FgField label="Método de pago" :error="errors.payment_method_id" data-validation-field="payment_method_id"><FgSelect v-model="form.payment_method" :options="paymentMethods" :searchable="false" placeholder="Efectivo / caja"/></FgField>
        <div data-validation-field="amount"><InputNumber data-validation-field="amount" v-model="form.amount" title="Importe" isRequired hasTextBottom :text-bottom-info="errors.amount"/></div>
        <div data-validation-field="reference"><InputText data-validation-field="reference" v-model="form.reference" title="Referencia" v-bind="systemFieldAttrs('cashMovement', 'reference')" hasTextBottom :text-bottom-info="errors.reference"/></div>
        <div data-validation-field="note"><InputText data-validation-field="note" v-model="form.note" title="Nota interna" v-bind="systemFieldAttrs('cashMovement', 'note')" hasTextBottom :text-bottom-info="errors.note"/></div>
    </div>
</template>
<script setup>
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
import {systemFieldAttrs} from "@System/Helpers/SystemFormLimits.js";
defineProps({form: {type: Object, required: true}, errors: {type: Object, default: () => ({})}, types: Array, paymentMethods: Array, registerLabel: String});
</script>
