<template>
    <div class="fg-stack">
        <div class="fg-cash-form-grid">
            <div class="fg-cash-form-grid__wide" data-validation-field="concept"><InputText data-validation-field="concept" v-model="form.concept" title="Concepto" v-bind="systemFieldAttrs('cashExpense', 'concept')" hasTextBottom :text-bottom-info="errors.concept" placeholder="Ej. Movilidad para reparto"/></div>
            <div data-validation-field="expense_date"><InputDate data-validation-field="expense_date" v-model="form.expense_date" title="Fecha del gasto" isRequired hasTextBottom :text-bottom-info="errors.expense_date"/></div>
            <div data-validation-field="amount"><InputNumber data-validation-field="amount" v-model="form.amount" title="Importe" isRequired :min-value="0" hasTextBottom :text-bottom-info="errors.amount"/></div>
            <FgField label="Moneda" required :error="errors.currency_id" data-validation-field="currency_id"><FgSelect v-model="form.currency_id" :options="currencyOptions" :reduce="option => option.id" :clearable="false" :searchable="false" placeholder="Selecciona una moneda"/></FgField>
            <FgField label="Categoría" :error="errors.misc_expense_category_id" data-validation-field="misc_expense_category_id"><FgSelect v-model="form.misc_expense_category_id" :options="categoryOptions" :reduce="option => option.id" placeholder="Sin categoría"/></FgField>
        </div>
        <div class="fg-cash-form-section">
            <h3 v-if="!scoped">Registro del gasto</h3>
            <div class="fg-cash-form-grid">
                <FgField v-if="!scoped" label="Origen del gasto" required :error="errors.cash_source" data-validation-field="cash_source"><FgSelect v-model="form.cash_source" :options="[{id: 'register', label: 'Desde caja'}, {id: 'unlinked', label: 'Sin caja'}]" :reduce="option => option.id" :searchable="false" :clearable="false" placeholder="Selecciona un origen"/></FgField>
                <FgField v-if="!scoped && form.cash_source === 'unlinked'" label="Sucursal" :error="errors.branch_id" data-validation-field="branch_id" help="Este gasto no modifica el saldo de ninguna caja."><FgSelect v-model="form.branch_id" :options="branchOptions" :reduce="option => option.id" placeholder="Sin sucursal"/></FgField>
                <FgField v-if="!scoped && form.cash_source === 'register'" label="Caja abierta" required :error="errors.cash_session_id" data-validation-field="cash_session_id"><FgSelect v-model="form.cash_session_id" :options="sessionOptions" :reduce="option => option.id" :clearable="false" placeholder="Selecciona un turno abierto"/></FgField>
                <FgField label="Método de pago" :error="errors.payment_method_id" data-validation-field="payment_method_id"><FgSelect v-model="form.payment_method_id" :options="paymentMethodOptions" :reduce="option => option.id" placeholder="Efectivo / caja"/></FgField>
                <FgField label="Responsable" :error="errors.responsible_user_id" data-validation-field="responsible_user_id"><FgSelect v-model="form.responsible_user_id" :options="userOptions" :reduce="option => option.id" placeholder="Sin responsable asignado"/></FgField>
            </div>
        </div>
        <div class="fg-cash-form-grid">
            <div data-validation-field="reference"><InputText data-validation-field="reference" v-model="form.reference" title="Referencia" v-bind="systemFieldAttrs('cashExpense', 'reference')" hasTextBottom :text-bottom-info="errors.reference" placeholder="Opcional"/></div>
            <div data-validation-field="observation"><InputText data-validation-field="observation" v-model="form.observation" title="Observación" v-bind="systemFieldAttrs('cashExpense', 'observation')" hasTextBottom :text-bottom-info="errors.observation" placeholder="Opcional"/></div>
        </div>
    </div>
</template>
<script>
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
import InputDate from "@System/Components/InputDate.vue";
import {systemFieldAttrs} from "@System/Helpers/SystemFormLimits.js";
export default {
    components: {FgField, FgSelect, InputNumber, InputText, InputDate},
    props: {form: {type: Object, required: true}, errors: {type: Object, default: () => ({})}, options: {type: Object, required: true}, scoped: Boolean},
    methods: {systemFieldAttrs},
    computed: {
        branchOptions() {return (this.options.branches || []).map(row => ({...row, label: row.name}));},
        currencyOptions() {return (this.options.currencies || []).map(row => ({...row, label: row.name || row.code}));},
        categoryOptions() {return (this.options.categories || []).map(row => ({...row, label: row.name}));},
        paymentMethodOptions() {return (this.options.paymentMethods || []).map(row => ({...row, label: row.name}));},
        userOptions() {return (this.options.users || []).map(row => ({...row, label: row.name}));},
        sessionOptions() {return (this.options.cashSessions || []).map(row => ({...row, label: `${row.register?.name || row.cash_register?.name || `Turno ${row.id}`}${row.branch?.name ? ' · ' + row.branch.name : ''}`}));}
    }
};
</script>
