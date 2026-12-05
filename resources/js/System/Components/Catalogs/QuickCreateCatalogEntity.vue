<template>

<button ref="trigger" type="button" class="fg-link" :disabled="disabled || isSaving" :aria-label="resolvedTriggerTitle" @click="openModal">Agregar</button>
    <Teleport to="body"><div ref="modal" :id="resolvedModalId" class="modal fade fg-modal fg-modal--compact" data-bs-backdrop="static" tabindex="-1" role="dialog" aria-modal="true" :aria-labelledby="resolvedModalId + '-title'" @keydown.esc.prevent="closeModal">
        <div class="modal-dialog modal-dialog-centered" role="document"><div class="fg-modal__content">
            <header class="fg-modal__header"><h2 :id="resolvedModalId + '-title'" class="fg-modal__title">Agregar {{ singularLabel.toLowerCase() }}</h2><button type="button" class="fg-button fg-button--icon" :disabled="isSaving" aria-label="Cerrar" @click="closeModal"><i class="fa-solid fa-xmark" aria-hidden="true"/></button></header>
            <form :id="resolvedModalId + '-form'" class="fg-modal__body fg-stack" @submit.prevent="saveEntity">
                <div v-if="generalError" class="fg-notice fg-notice--danger" role="alert">{{ generalError }}</div>
                <InputText data-validation-field="name" ref="nameInput" v-model="form.name" title="Nombre" is-required :maxlength="nameMaxlength" :placeholder="placeholders.names[resourceKey]" show-char-counter has-text-bottom :text-bottom-info="errors.name" :disabled="isSaving" autocomplete="off"/>
                <InputTextArea data-validation-field="description" v-model="form.description" title="Descripción" :maxlength="descriptionMaxlength" :placeholder="placeholders.optional" has-text-bottom :text-bottom-info="errors.description" :disabled="isSaving"/>
                <div v-if="errors.internal_code" class="fg-stack" data-validation-field="internal_code">
                    <small class="fg-error" role="alert">{{ Array.isArray(errors.internal_code) ? errors.internal_code[0] : errors.internal_code }}</small>
                    <button type="button" class="fg-link" :disabled="isSaving" @click="regenerateInternalCode">Generar otro código</button>
                </div>
            </form>
            <footer class="fg-modal__footer"><button type="button" class="fg-button fg-button--secondary" :disabled="isSaving" @click="closeModal">Cerrar</button><button type="submit" :form="resolvedModalId + '-form'" class="fg-button" :disabled="isSaving">{{ isSaving ? 'Guardando…' : 'Guardar ' + singularLabel.toLowerCase() }}</button></footer>
        </div></div>
    </div></Teleport>


</template>
<script>
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";
import InputText from "@System/Components/InputText.vue";
import InputTextArea from "@System/Components/InputTextArea.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import InternalCodePrefixMixin from "@System/Mixins/InternalCodePrefixMixin.js";
import {catalogFormPlaceholders} from "./catalogFormPlaceholders.js";

let quickCreateSequence = 0;

const FORM_DEFAULTS = {
    internal_code: "",
    name: "",
    description: "",
    status: "active"
};

export default {
    name: "QuickCreateCatalogEntity",
    components: {InputText, InputTextArea,
    },
    mixins: [EntityFormFeedback, InternalCodePrefixMixin],
    emits: ["created", "postAction"],
    props: {
        entity: {
            type: String,
            required: true
        },
        resourceKey: {
            type: String,
            required: true
        },
        singularLabel: {
            type: String,
            required: true
        },
        eyebrow: {
            type: String,
            default: "Catálogo e inventario"
        },
        triggerMode: {
            type: String,
            default: "link"
        },
        triggerText: {
            type: String,
            default: "Agregar"
        },
        triggerTitle: {
            type: String,
            default: ""
        },
        triggerTooltip: {
            type: Boolean,
            default: true
        },
        triggerIcon: {
            type: String,
            default: "fa-solid fa-circle-plus"
        },
        triggerClass: {
            type: [String, Array, Object],
            default: ""
        },
        dialogId: {
            type: String,
            default: ""
        },
        nameMaxlength: {
            type: Number,
            default: 100
        },
        internalCodeMaxlength: {
            type: Number,
            default: 50
        },
        internalCodePrefix: {type: String, default: ""},
        descriptionMaxlength: {
            type: Number,
            default: 250
        },
        internalCodePattern: {
            type: String,
            default: ""
        },
        internalCodePatternMessage: {
            type: String,
            default: "El código interno contiene caracteres no permitidos."
        },
        disabled: {
            type: Boolean,
            default: false
        }
    },
    data() {

        quickCreateSequence += 1;

        return {
            instanceId: quickCreateSequence,
            form: Utils.cloneJson(FORM_DEFAULTS),
            errors: {},
            generalError: "",
            placeholders: catalogFormPlaceholders,
            isSaving: false
        };

    },
    computed: {
        resolvedModalId() {

            return this.dialogId || `fg-quick-create-${this.entity}-${this.instanceId}`;

        },
        resolvedTriggerTitle() {

            return this.triggerTitle || `Agregar ${this.singularLabel.toLowerCase()}`;

        },
        labelClasses() {

            return ["form-label", "colon-at-end"];

        },
        internalCodePrefixes() {
            return {[this.resourceKey]: this.internalCodePrefix};
        },
        internalCodeEntityKey() {
            return this.resourceKey;
        },
        errorLabels() {

            return {
                internal_code: "Código interno",
                name: "Nombre",
                description: "Descripción"
            };

        },
        validationRules() {

            return {
                internal_code: {
                    required: true,
                    maxLength: this.internalCodeMaxlength,
                    custom: value => {

                        if(!this.internalCodePattern || !Utils.isDefined({value})) return "";

                        return new RegExp(this.internalCodePattern).test(String(value))
                            ? ""
                            : this.internalCodePatternMessage;

                    }
                },
                name: {
                    required: true,
                    maxLength: this.nameMaxlength
                },
                description: {
                    required: false,
                    maxLength: this.descriptionMaxlength
                }
            };

        }
    },
    mounted() {

        this.$refs.modal?.addEventListener("hidden.bs.modal", this.handleClose);
        this.$refs.modal?.addEventListener("shown.bs.modal", this.handleShown);

    },
    beforeUnmount() {

        this.$refs.modal?.removeEventListener("hidden.bs.modal", this.handleClose);
        this.$refs.modal?.removeEventListener("shown.bs.modal", this.handleShown);
        Alerts.modals({type: "hide", id: this.resolvedModalId});

    },
    methods: {
        openModal() {

            if(this.disabled || this.isSaving) return;

            this.resetForm();
            const parent = document.querySelector(".modal.show");
            if(parent && parent !== this.$refs.modal) {
                Alerts.showStackedModal({id: this.resolvedModalId, parent, onHidden: () => this.$refs.trigger?.focus()});
            } else {
                Alerts.modals({type: "show", id: this.resolvedModalId});
            }

        },
        closeModal() {

            if(this.isSaving) return;

            Alerts.modals({type: "hide", id: this.resolvedModalId});

        },
        handleClose() {

            this.errors = {};
            this.generalError = "";
            if(document.querySelector(".modal.show")) {
                document.body.classList.add("modal-open");
            }

        },
        handleShown() {

            this.focusNameInput();

        },
        focusNameInput() {

            this.$nextTick(() => this.$refs.modal?.querySelector("input")?.focus());

        },
        resetForm() {

            this.form = {
                ...Utils.cloneJson(FORM_DEFAULTS),
                internal_code: this.setEditableInternalCode(Utils.generateCode({length: 7}), true)
            };
            this.errors = {};
            this.generalError = "";

        },
        regenerateInternalCode() {
            this.form.internal_code = this.setEditableInternalCode(Utils.generateCode({length: 7}), true);
            delete this.errors.internal_code;
        },
        async saveEntity() {

            if(this.isSaving) return;

            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback(`Validando ${this.singularLabel.toLowerCase()}…`);
                if(!feedback.active) return;
                this.errors = {};
                this.generalError = "";
                const payload = {...this.form, ...this.internalCodePayload(this.form.internal_code)};

                const validation = Forms.validateFormData(
                    payload,
                    this.validationRules,
                    {
                        isDescriptive: false,
                        errorLabels: this.errorLabels
                    }
                );

                if(!validation.bool) {

                    this.errors = validation.errors;
                    this.isSaving = false;
                    await this.presentEntityErrors(this.errors, {feedback});
                    return;

                }


                const data = Forms.prepareFormData(
                    payload,
                    {
                        internal_code: {trim: false},
                        name: {trim: true},
                        description: {normalize: true},
                        status: {trim: true}
                    }
                );
                const result = await Requests.post({
                    route: Requests.config({entity: this.entity, type: "store"}),
                    data
                });

                if(!feedback.active) return;

                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();

                    const record = result.data?.[this.resourceKey] ?? null;

                    this.$emit("created", {record, response: result});
                    this.$emit("postAction", {response: result});
                    Alerts.modals({type: "hide", id: this.resolvedModalId});

                    Alerts.showMessage({
                        type: "success",
                        title: `${this.singularLabel} guardada`,
                        text: "Ya está disponible para seleccionarla en el formulario.",
                        width: 430
                    });

                }else {

                    const hasValidationErrors = result?.code === 422 && getValidationIssues(result?.errors).length > 0;
                    if(!hasValidationErrors) await feedback.close();
                    Forms.handleFormResponseErrors({
                        result,
                        formErrorsObject: this.errors,
                        errorLabels: this.errorLabels,
                        showAlert: !hasValidationErrors
                    });

                    if(hasValidationErrors) {
                        this.isSaving = false;
                        await this.presentEntityErrors(this.errors, {feedback});
                    }
                    if(!Object.keys(this.errors).length) {
                        this.generalError = result?.data?.msg || "No fue posible completar el registro.";
                    }

                    this.$emit("postAction", {response: result});

                }

            }catch(error) {

                await feedback?.close();
                if(this.entityFeedbackAbort?.signal.aborted) return;
                this.generalError = error?.message || "No fue posible completar el registro.";

            }finally {
                await feedback?.close();

                this.isSaving = false;

            }

        }
    }
};
</script>
