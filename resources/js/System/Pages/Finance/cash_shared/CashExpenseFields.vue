<template>
    <div class="fg-stack">
        <div class="fg-cash-form-grid">
            <div class="fg-cash-form-grid__wide" data-validation-field="concept"><InputText v-model="form.concept" title="Concepto" isRequired maxlength="255" hasTextBottom :text-bottom-info="errors.concept" placeholder="Ej. Movilidad para reparto"/></div>
            <div data-validation-field="expense_date"><InputDate v-model="form.expense_date" title="Fecha del gasto" isRequired hasTextBottom :text-bottom-info="errors.expense_date"/></div>
            <div data-validation-field="amount"><InputNumber v-model="form.amount" title="Importe" isRequired :min-value="0" hasTextBottom :text-bottom-info="errors.amount"/></div>
            <FgField label="Moneda" required :error="errors.currency_id" data-validation-field="currency_id"><FgSelect v-model="form.currency_id" :options="currencyOptions" :reduce="option => option.id" :clearable="false" :searchable="false" placeholder="Selecciona una moneda"/></FgField>
            <FgField label="Categoría" :error="errors.misc_expense_category_id" data-validation-field="misc_expense_category_id"><FgSelect v-model="form.misc_expense_category_id" :options="categoryOptions" :reduce="option => option.id" placeholder="Sin categoría"/></FgField>
        </div>
        <div class="fg-cash-form-section">
            <h3 v-if="!scoped">Registro en caja</h3>
            <div class="fg-cash-form-grid">
                <FgField v-if="!scoped" label="Sucursal" :error="errors.branch_id" data-validation-field="branch_id"><FgSelect v-model="form.branch_id" :options="branchOptions" :reduce="option => option.id" placeholder="Sin sucursal"/></FgField>
                <FgField v-if="!scoped" label="Caja abierta" :error="errors.cash_session_id" data-validation-field="cash_session_id" help="Déjalo vacío si este gasto no debe descontarse de una caja."><FgSelect v-model="form.cash_session_id" :options="sessionOptions" :reduce="option => option.id" placeholder="No afectar caja"/></FgField>
                <FgField label="Método de pago" :error="errors.payment_method_id" data-validation-field="payment_method_id"><FgSelect v-model="form.payment_method_id" :options="paymentMethodOptions" :reduce="option => option.id" placeholder="Efectivo / caja"/></FgField>
                <FgField label="Responsable" :error="errors.responsible_user_id" data-validation-field="responsible_user_id"><FgSelect v-model="form.responsible_user_id" :options="userOptions" :reduce="option => option.id" placeholder="Sin responsable asignado"/></FgField>
            </div>
        </div>
        <div class="fg-cash-form-grid">
            <div data-validation-field="reference"><InputText v-model="form.reference" title="Referencia" maxlength="100" hasTextBottom :text-bottom-info="errors.reference" placeholder="Opcional"/></div>
            <div data-validation-field="observation"><InputText v-model="form.observation" title="Observación" maxlength="2000" hasTextBottom :text-bottom-info="errors.observation" placeholder="Opcional"/></div>
        </div>
    </div>
</template>
<script>
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
import InputDate from "@System/Components/InputDate.vue";
export default {
    components: {FgField, FgSelect, InputNumber, InputText, InputDate},
    props: {form: {type: Object, required: true}, errors: {type: Object, default: () => ({})}, options: {type: Object, required: true}, scoped: Boolean},
    computed: {
        branchOptions() {return (this.options.branches || []).map(row => ({...row, label: row.name}));},
        currencyOptions() {return (this.options.currencies || []).map(row => ({...row, label: row.name || row.code}));},
        categoryOptions() {return (this.options.categories || []).map(row => ({...row, label: row.name}));},
        paymentMethodOptions() {return (this.options.paymentMethods || []).map(row => ({...row, label: row.name}));},
        userOptions() {return (this.options.users || []).map(row => ({...row, label: row.name}));},
        sessionOptions() {return (this.options.cashSessions || []).filter(row => !this.form.branch_id || row.branch_id === this.form.branch_id).map(row => ({...row, label: row.register?.name || `Turno ${row.id}`}));}
    }
};
</script>
