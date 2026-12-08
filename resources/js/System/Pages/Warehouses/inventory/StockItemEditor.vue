<template>
    <FormModal
        modal-id="inventoryStockEditorModal"
        title="Editar stock"
        modal-class="fg-inventory-dialog"
        modal-size="modal-lg"
        :keyboard="false"
        :close-disabled="busy"
        :submit-disabled="busy || !changed"
        submit-button-text="Guardar cambios"
        @submit="save">
        <template #body>
            <form class="fg-stack" @submit.prevent="save">
                <div class="fg-field">
                    <ProductIdentity v-if="record" variant="expandable" :product="record"/>
                    <p class="fg-help"><i class="fa-solid fa-warehouse" aria-hidden="true"></i> {{ warehouse?.displayLabel || warehouse?.label }}</p>
                </div>
                <div class="fg-grid">
                    <InputNumber data-validation-field="quantity"
                        v-model="form.quantity"
                        has-div is-required has-text-bottom
                        title="Stock actual"
                        :min-value="Math.min(0, original.quantity)"
                        :has-negative="original.quantity < 0"
                        :disabled="busy"
                        :text-bottom-info="errors.quantity || []"
                        @enter-key-pressed="save"/>
                    <InputNumber data-validation-field="minimum_stock"
                        v-model="form.minimum_stock"
                        has-div is-required has-text-bottom
                        title="Stock mínimo"
                        :min-value="0"
                        :disabled="busy"
                        :text-bottom-info="errors.minimum_stock || []"
                        @enter-key-pressed="save"/>
                </div>
                <InputText
                    v-model="form.reason" v-bind="systemFieldAttrs('inventoryStock', 'reason')" data-validation-field="reason"
                    title="Motivo del ajuste"
                    placeholder="Opcional"
                    :disabled="busy"/>
                <p v-if="error" class="fg-notice fg-notice--danger" role="alert">{{ error }}</p>
            </form>
        </template>
    </FormModal>
</template>

<script>
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import FormModal from "@System/Components/Generics/FormModal.vue";
import ProductIdentity from "@System/Components/Generics/ProductIdentity.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";

export default {
    components: {FormModal, InputNumber, InputText, ProductIdentity},
    props: {refresh: {type: Function, required: true}},
    data() {
        return {
            record: null, warehouse: null, original: {quantity: 0, minimum_stock: 0},
            form: {quantity: 0, minimum_stock: 0, reason: ""}, errors: {}, error: "", busy: false, returnModalId: null
        };
    },
    computed: {
        changed() {
            return Number(this.form.quantity) !== this.original.quantity
                || Number(this.form.minimum_stock) !== this.original.minimum_stock;
        }
    },
    mounted() {
        document.getElementById("inventoryStockEditorModal")?.addEventListener("hidden.bs.modal", this.onHidden);
    },
    beforeUnmount() {
        this.returnModalId = null;
        document.getElementById("inventoryStockEditorModal")?.removeEventListener("hidden.bs.modal", this.onHidden);
    },
    methods: {
        systemFieldAttrs,
        async open({record, warehouse, fromAlerts = false}) {
            if(this.busy || !warehouse?.code || !record?.id) return;
            this.record = record;
            this.warehouse = warehouse;
            this.original = {quantity: Number(record.stock_quantity), minimum_stock: Number(record.minimum_stock)};
            this.form = {...this.original, reason: ""};
            this.errors = {};
            this.error = "";
            this.returnModalId = fromAlerts ? "inventoryStockAlertsModal" : null;
            if(this.returnModalId) {
                const modal = document.getElementById(this.returnModalId);
                if(modal?.classList.contains("show")) {
                    await new Promise(resolve => {
                        modal.addEventListener("hidden.bs.modal", resolve, {once: true});
                        Alerts.modals({type: "hide", id: this.returnModalId});
                    });
                }
            }
            await this.$nextTick();
            Alerts.modals({id: "inventoryStockEditorModal"});
        },
        onHidden() {
            const returnModalId = this.returnModalId;
            this.returnModalId = null;
            if(returnModalId) Alerts.modals({id: returnModalId});
        },
        presentStockErrors() {
            return presentFormErrors({errors: this.errors, modalId: "inventoryStockEditorModal", labels: {reason: "Motivo", quantity: "Stock", minimum_stock: "Stock mínimo"}});
        },
        async save() {
            if(this.busy || !this.record || !this.changed) return;
            this.errors = systemFormLimitErrors("inventoryStock", this.form);
            this.error = "";
            for(const field of ["quantity", "minimum_stock"]) {
                const preservesNegative = field === "quantity" && Number(this.form[field]) === this.original.quantity;
                if(this.form[field] === "" || this.form[field] == null || !Number.isFinite(Number(this.form[field])) || (Number(this.form[field]) < 0 && !preservesNegative)) {
                    this.errors[field] = ["Ingresa un número mayor o igual a cero."];
                }
            }
            if(Object.keys(this.errors).length) {
                await this.presentStockErrors();
                return;
            }
            this.busy = true;
            let loading = false;
            try {
                const confirmed = await Alerts.confirmAction({
                    title: "¿Actualizar stock?",
                    text: `Se actualizará el stock de ${this.record.name} en ${this.warehouse.displayLabel || this.warehouse.label}.`,
                    confirmButtonText: "Guardar cambios"
                });
                if(!confirmed) return;
                Alerts.loading({message: "Actualizando stock"});
                loading = true;
                const result = await Requests.post({
                    route: Requests.config({entity: "stocks_management", type: "stockLevels"}),
                    data: {
                        warehouse_id: this.warehouse.code, item_id: this.record.id,
                        quantity: this.form.quantity, minimum_stock: this.form.minimum_stock,
                        expected_quantity: this.original.quantity, expected_minimum_stock: this.original.minimum_stock,
                        reason: this.form.reason
                    }
                });
                if(!Requests.valid({result})) {
                    this.errors = result?.errors || result?.data?.errors || {};
                    if(Object.keys(this.errors).length) {
                        Alerts.close();
                        loading = false;
                        this.busy = false;
                        await this.presentStockErrors();
                        return;
                    }
                    this.error = result?.data?.msg || result?.data?.message || "No fue posible actualizar el stock.";
                    if(result?.code === 409 && result.data?.data) {
                        this.original = {quantity: Number(result.data.data.quantity), minimum_stock: Number(result.data.data.minimum_stock)};
                        this.form = {...this.original, reason: this.form.reason};
                    }
                    return;
                }
                this.original = {quantity: Number(result.data.data.quantity), minimum_stock: Number(result.data.data.minimum_stock)};
                try {
                    const current = await this.refresh({warehouseId: this.warehouse.code, fromAlerts: Boolean(this.returnModalId)});
                    if(current === false) this.returnModalId = null;
                } catch {
                    Alerts.toastrs({type: "warning", subtitle: "El stock se guardó. Vuelve a buscar para actualizar los listados."});
                }
                Alerts.modals({type: "hide", id: "inventoryStockEditorModal"});
                Alerts.toastrs({type: "success", subtitle: "Stock actualizado correctamente."});
            } catch {
                this.error = "No fue posible completar la actualización. Comprueba la conexión y vuelve a intentarlo.";
            } finally {
                if(loading) Alerts.close();
                this.busy = false;
            }
        }
    }
};
</script>
