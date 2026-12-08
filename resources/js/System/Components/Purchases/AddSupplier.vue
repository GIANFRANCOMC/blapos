<template>
    <button
        type="button" :disabled="isSaving"
        :class="triggerClasses"
        title="Agregar proveedor"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        @click="openModal">
        <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
        <span v-if="triggerLabel" v-text="triggerLabel"></span>
    </button>

    <Teleport to="body">
        <div
            :id="modalId"
            class="modal fade fg-modal fg-quick-create-modal"
            v-on="{ 'hide.bs.modal': guardEntityFormClose }" data-bs-backdrop="static"
            data-bs-keyboard="false"
            tabindex="-1"
            aria-hidden="true"
            role="dialog"
            aria-modal="true"
            @hidden.bs.modal="handleClose"
            @shown.bs.modal="handleShown">
            <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header fg-modal__header">
                        <div>
                            <p class="fg-entity-modal__eyebrow mb-1">Compras</p>
                            <h2 class="modal-title fg-modal__title">Agregar proveedor</h2>
                        </div>
                        <button type="button" class="fg-modal-close" aria-label="Cerrar" @click="closeModal">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="modal-body fg-modal__body fg-quick-create-modal__body">
                        <form @submit.prevent="saveSupplier">
                            <div class="row g-3">
                                <InputSlot
                                    hasDiv
                                    title="Tipo de documento"
                                    :titleClass="[config.forms.classes.title]"
                                    xl="4"
                                    lg="4">
                                    <template #input>
                                        <FgSelect
                                            v-model="form.documentType"
                                            :options="documentTypes"
                                            :clearable="false"
                                            :searchable="false"/>
                                    </template>
                                </InputSlot>
                                <InputText data-validation-field="document_number"
                                    v-model="form.documentNumber"
                                    hasDiv
                                    title="Número de documento"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('supplier', 'document_number')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="errors.document_number"
                                    xl="4"
                                    lg="4"/>
                                <InputText data-validation-field="name"
                                    v-model="form.name"
                                    hasDiv
                                    title="Nombre o razón social"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    v-bind="systemFieldAttrs('supplier', 'name')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="errors.name"
                                    xl="4"
                                    lg="4"/>
                                <InputText data-validation-field="contact_name"
                                    v-model="form.contactName"
                                    hasDiv
                                    title="Contacto"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('supplier', 'contact_name')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="errors.contact_name"
                                    xl="4"
                                    lg="4"/>
                                <InputText data-validation-field="telephone"
                                    v-model="form.telephone"
                                    hasDiv
                                    title="Teléfono"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('supplier', 'telephone')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="errors.telephone"
                                    xl="4"
                                    lg="4"/>
                                <InputText data-validation-field="email"
                                    v-model="form.email"
                                    hasDiv
                                    title="Correo"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('supplier', 'email')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="errors.email"
                                    xl="4"
                                    lg="4"/>
                                <InputText data-validation-field="address"
                                    v-model="form.address"
                                    hasDiv
                                    title="Dirección"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('supplier', 'address')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="errors.address"
                                    xl="12"
                                    lg="12"/>
                            </div>
                        </form>
                    </div>

                    <div class="modal-footer fg-modal__footer">
                        <button type="button" class="fg-button fg-button--secondary" @click="closeModal">Cerrar</button>
                        <button type="button" class="fg-button" :disabled="isSaving" @click="saveSupplier">
                            <span v-text="isSaving ? 'Guardando…' : 'Guardar proveedor'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script>
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Constants from "@System/Helpers/Constants.js";
import * as Requests from "@System/Helpers/Requests.js";
import InputSlot from "@System/Components/InputSlot.vue";
import InputText from "@System/Components/InputText.vue";
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {markModalBackdrop} from "@/Shared/modal-backdrop.js";

const EMPTY_FORM = {
    documentType: {code: "ruc", label: "RUC"},
    documentNumber: "",
    name: "",
    contactName: "",
    telephone: "",
    email: "",
    address: ""
};

export default {
    mixins: [EntityFormFeedback],
    name: "AddSupplier",
    components: {FgSelect,
        InputSlot,
        InputText
    },
    emits: ["postAction"],
    props: {
        triggerLabel: {
            type: String,
            default: "Agregar"
        }
    },
    data() {
        return {
            modalId: `addSupplierModal-${Math.random().toString(36).slice(2)}`,
            form: {...EMPTY_FORM},
            errors: {},
            isSaving: false,
            modalBackdropCleanup: null,
            config: Constants.generalConfig,
            routes: Requests.config({entity: "suppliers"})
        };
    },
    computed: {
        triggerClasses() {
            return [
                "fg-link",
                "fg-quick-create-trigger",
                "fg-quick-create-trigger--link",
                "ms-1",
                "d-inline-flex",
                "align-items-center"
            ];
        },
        documentTypes() {
            return [
                {code: "ruc", label: "RUC"},
                {code: "dni", label: "DNI"},
                {code: "other", label: "Otro"}
            ];
        }
    },
    beforeUnmount() {
        this.modalBackdropCleanup?.();
    },
    methods: {
        systemFieldAttrs,
        openModal() {
            this.form = {...EMPTY_FORM};
            this.errors = {};
            Alerts.modals({type: "show", id: this.modalId});
            Alerts.tooltips({show: true, time: 300});
        },
        closeModal() {
            if(this.isSaving) return;
            Alerts.modals({type: "hide", id: this.modalId});
        },
        handleClose() {
            this.modalBackdropCleanup?.();
            this.modalBackdropCleanup = null;

            if(document.querySelector(".modal.show")) {
                document.body.classList.add("modal-open");
            }
        },
        handleShown() {
            this.modalBackdropCleanup?.();
            this.modalBackdropCleanup = markModalBackdrop(document.getElementById(this.modalId), "fg-quick-create-backdrop");
        },
        async saveSupplier() {
            if(this.isSaving) return;
            this.isSaving = true;
            let feedback;
            const labels = {document_type: "Tipo de documento", document_number: "Número de documento", name: "Razón social o nombre", contact_name: "Persona de contacto", telephone: "Teléfono", email: "Correo", address: "Dirección"};
            try {
                feedback = await this.beginEntityFeedback("Validando proveedor…");
                if(!feedback.active) return;
                const payload = {
                    document_type: this.form.documentType?.code || null,
                    document_number: this.form.documentNumber || null, name: this.form.name,
                    contact_name: this.form.contactName || null, telephone: this.form.telephone || null,
                    email: this.form.email || null, address: this.form.address || null, status: "active"
                };
                this.errors = systemFormLimitErrors("supplier", payload);
                if(Object.keys(this.errors).length) {
                    this.isSaving = false;
                    await this.presentEntityErrors(this.errors, {feedback, labels, modalId: this.modalId});
                    return;
                }
                const result = await Requests.post({route: this.routes.store, data: payload});
                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();
                    this.closeModal();
                    Alerts.generateAlert({type: "success", msgContent: result.data?.msg || "Proveedor guardado."});
                    this.$emit("postAction", {response: result});
                    return;
                }
                this.errors = result?.errors || result?.data?.errors || {};
                if(result?.code === 422 && Object.keys(this.errors).length) {
                    this.isSaving = false;
                    await this.presentEntityErrors(this.errors, {feedback, labels, modalId: this.modalId});
                } else {
                    await feedback.close();
                    Alerts.generateAlert({type: "error", msgContent: result?.data?.msg || "Consulta los proveedores antes de volver a guardar."});
                }
            } catch {
                await feedback?.close();
                if(!this.entityFeedbackAbort?.signal.aborted) Alerts.generateAlert({type: "error", msgContent: "Consulta los proveedores antes de volver a guardar."});
            } finally {
                await feedback?.close();
                this.isSaving = false;
            }
        }
    }
};
</script>
