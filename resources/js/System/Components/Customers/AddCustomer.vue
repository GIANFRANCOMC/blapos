<template>
    <button
        ref="trigger"
        type="button"
        @click="openModal"
        class="fg-button fg-button--link fg-quick-customer"
        :class="{'fg-quick-customer--icon': !triggerLabel}"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        title="Agregar cliente"
        aria-label="Agregar cliente">
        <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
        <span v-if="triggerLabel" v-text="triggerLabel"></span>
    </button>

    <Teleport to="body">
        <!-- Modal Create -->
        <div
            class="modal fade fg-modal fg-quick-customer-modal"
            :id="forms[entity].createUpdate.extras.modals.default.id"
            ref="modal"
            data-bs-backdrop="static"
            data-bs-keyboard="false"
            tabindex="-1"
            aria-hidden="true"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="forms[entity].createUpdate.extras.modals.default.id + '-title'">
            <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
                <div class="modal-content fg-modal__content">
                <div class="modal-header fg-modal__header">
                    <div>
                        <h2 class="modal-title fg-modal__title" :id="forms[entity].createUpdate.extras.modals.default.id + '-title'" v-text="modalTitles.createUpdate[isUpdate ? 'update' : 'store']"></h2>
                    </div>
                    <button type="button" class="fg-button fg-button--icon" :aria-label="MODULE.texts.modal.close" @click="closeModal">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body">
                    <form ref="editorForm" novalidate @submit.prevent="saveEntity">
                        <div v-if="!customerValidation.ready" class="fg-notice fg-notice--danger mb-3" role="alert">
                            <p class="mb-2">{{ validationConfigError || customerValidation.error }}</p>
                            <button type="button" class="fg-button fg-button--secondary" :disabled="isRefreshingValidation || !loadValidation" @click="refreshCustomerValidation">{{ isRefreshingValidation ? 'Actualizando…' : 'Actualizar configuración' }}</button>
                        </div>
                        <div class="row g-3">
                            <InputSlot
                                data-validation-field="identity_document_type" :is-required="customerFields.identity_document_type.required"
                                hasDiv
                                :title="MODULE.texts.form.identityDocumentType"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.identity_document_type || forms[entity].createUpdate.errors?.identity_document_type_id"
                                xl="6"
                                lg="6">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.identity_document_type"
                                        :options="identityDocumentTypes"
                                        @close="tooltips({show: true, time: 500})"
                                        :clearable="false"
                                        :searchable="false" :disabled="isSaving || !customerValidation.ready"/>
                                </template>
                            </InputSlot>
                            <InputText
                                data-validation-field="document_number" v-bind="customerFields.document_number.attrs"
                                v-model="forms[entity].createUpdate.data.document_number"
                                hasDiv
                                :title="MODULE.texts.form.documentNumber"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.document_number"
                                xl="6"
                                lg="6">
                                <template v-slot:inputGroupPrepend v-if="!isUpdate">
                                    <template v-if="isDocumentTypeSearchable">
                                        <SearchButton @click="searchDocumentNumber"/>
                                    </template>
                                </template>
                            </InputText>
                            <InputText
                                data-validation-field="name" v-bind="customerFields.name.attrs"
                                v-model="forms[entity].createUpdate.data.name"
                                hasDiv
                                :title="MODULE.texts.form.name"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.name"
                                xl="6"
                                lg="6"/>
                            <InputText
                                data-validation-field="email" v-bind="customerFields.email.attrs"
                                v-model="forms[entity].createUpdate.data.email"
                                @input="onEmailInput"
                                hasDiv
                                :title="MODULE.texts.form.email"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.email"
                                xl="6"
                                lg="6"/>
                            <InputText
                                data-validation-field="phone_number" v-bind="customerFields.phone_number.attrs"
                                v-model="forms[entity].createUpdate.data.phone_number"
                                hasDiv
                                :title="MODULE.texts.form.phoneNumber"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.phone_number"
                                xl="4"
                                lg="4"/>
                            <InputSlot
                                data-validation-field="gender" :is-required="customerFields.gender.required"
                                hasDiv
                                :title="MODULE.texts.form.gender"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.gender"
                                xl="4"
                                lg="4">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.gender"
                                        :options="genders"
                                        placeholder="Selecciona género"
                                        :clearable="true"
                                        :searchable="false" :disabled="isSaving || !customerValidation.ready"/>
                                </template>
                            </InputSlot>
                            <InputDate
                                data-validation-field="birthdate" v-bind="customerFields.birthdate.attrs"
                                v-model="forms[entity].createUpdate.data.birthdate"
                                hasDiv
                                :title="MODULE.texts.form.birthdate"
                                :help="birthdateHelp"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.birthdate"
                                xl="4"
                                lg="4"/>
                            <InputSlot
                                data-validation-field="status" :is-required="customerFields.status.required"
                                hasDiv
                                :title="MODULE.texts.form.status"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.status"
                                xl="4"
                                lg="4">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.status"
                                        :options="statuses"
                                        :clearable="false"
                                        :searchable="false" :disabled="isSaving || !customerValidation.ready"/>
                                </template>
                            </InputSlot>
                            <div class="col-12">
                                <div class="fg-quick-customer-options">
                                    <div class="fg-quick-customer-options__header">
                                        <span class="fg-quick-customer-options__icon">
                                            <i class="fa-solid fa-kit-medical" aria-hidden="true"></i>
                                        </span>
                                        <div>
                                            <strong v-text="MODULE.texts.form.emergencyBlockTitle"></strong>
                                            <small v-text="MODULE.texts.form.emergencyBlockSubtitle"></small>
                                        </div>
                                    </div>
                                    <div class="row g-3">
                                        <InputText
                                            data-validation-field="emergency_contact_name" v-bind="customerFields.emergency_contact_name.attrs"
                                            v-model="forms[entity].createUpdate.data.emergency_contact_name"
                                            hasDiv
                                            :title="MODULE.texts.form.emergencyContactName"
                                            :titleClass="[config.forms.classes.title]"
                                            hasTextBottom
                                            :textBottomInfo="forms[entity].createUpdate.errors?.emergency_contact_name"
                                            xl="6"
                                            lg="6"/>
                                        <InputText
                                            data-validation-field="emergency_contact_phone" v-bind="customerFields.emergency_contact_phone.attrs"
                                            v-model="forms[entity].createUpdate.data.emergency_contact_phone"
                                            hasDiv
                                            :title="MODULE.texts.form.emergencyContactPhone"
                                            :titleClass="[config.forms.classes.title]"
                                            hasTextBottom
                                            :textBottomInfo="forms[entity].createUpdate.errors?.emergency_contact_phone"
                                            xl="6"
                                            lg="6"/>
                                        <InputTextArea
                                            data-validation-field="medical_notes" v-bind="customerFields.medical_notes.attrs"
                                            v-model="forms[entity].createUpdate.data.medical_notes"
                                            hasDiv
                                            :title="MODULE.texts.form.medicalNotes"
                                            :titleClass="[config.forms.classes.title]"
                                            rows="3"
                                            hasTextBottom
                                            :textBottomInfo="forms[entity].createUpdate.errors?.medical_notes"
                                            xl="12"
                                            lg="12"/>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button
                        type="button"
                        class="fg-button fg-button--secondary"
                        @click="closeModal"
                        v-text="MODULE.texts.modal.close">
                    </button>
                    <button
                        type="button"
                        class="fg-button"
                        @click="saveEntity"
                        :disabled="isSaving || !customerValidation.ready || isRefreshingValidation">
                        <span v-text="isSaving ? 'Agregando' : MODULE.texts.modal.save"></span>
                    </button>
                </div>
                </div>
            </div>
        </div>
    </Teleport>

</template>

<script>
import SearchButton from "@/Shared/SearchButton.vue";
import {beginFormValidation, showFormValidationDialog} from "@System/Helpers/FormValidationDialog.js";
import {getValidationIssues, focusValidationField} from "@/Shared/ValidationFeedback.js";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import {CUSTOMER_ERROR_ALIASES, CUSTOMER_ERROR_LABELS, customerValidationProjection} from "./customerValidation.js";
import {CUSTOMER_BIRTHDATE_HELP} from "./customerBirthdate.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import { initCrudModule } from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import InputDate from "@System/Components/InputDate.vue";
import InputSlot from "@System/Components/InputSlot.vue";
import InputText from "@System/Components/InputText.vue";
import InputTextArea from "@System/Components/InputTextArea.vue";

const MODULE_CONFIG = {
    entity: "customers",
    pageTitle: "Clientes",
    pageTitleSingular: "Cliente",
    breadcrumbParent: "Gestión de clientes"
};

const FORM_FIELDS = {
    identity_document_type: null,
    document_number: "",
    name: "",
    email: "",
    phone_number: "",
    gender: null,
    birthdate: "",
    emergency_contact_name: "",
    emergency_contact_phone: "",
    medical_notes: "",
    status: null
};

const FORM_FIELD_CONFIG = {
    identity_document_type: {mapToField: "identity_document_type_id"},
    document_number: {trim: true},
    name: {trim: true},
    email: {trim: true},
    phone_number: {trim: true, normalize: true},
    gender: {getCode: true},
    birthdate: {normalize: true},
    emergency_contact_name: {trim: true},
    emergency_contact_phone: {trim: true},
    medical_notes: {trim: true},
    status: {getCode: true}
};

const TEXTS = {
    form: {
        identityDocumentType: "Tipo de documento",
        documentNumber: "Número de documento",
        name: "Nombre del cliente",
        email: "Correo electrónico",
        phoneNumber: "Celular",
        gender: "Género",
        birthdate: "Fecha de nacimiento",
        emergencyBlockTitle: "Contacto de emergencia y salud",
        emergencyBlockSubtitle: "Opcional. Úsalo si el equipo necesita actuar rápido ante una incidencia.",
        emergencyContactName: "Contacto de emergencia",
        emergencyContactPhone: "Celular de emergencia",
        medicalNotes: "Observaciones médicas",
        status: "Estado",
    },
    modal: {
        close: "Cerrar",
        save: "Agregar cliente"
    }
};

const MODULE = {
    config: MODULE_CONFIG,
    formFields: FORM_FIELDS,
    formFieldConfig: FORM_FIELD_CONFIG,
    errorLabels: CUSTOMER_ERROR_LABELS,
    errorAliases: CUSTOMER_ERROR_ALIASES,
    texts: TEXTS
};

export default {
    name: "AddCustomer",
    components: {
        SearchButton,
        FgSelect,
        InputDate,
        InputSlot,
        InputText,
        InputTextArea
    },
    emits: ["postAction"],
    props: {
        options: {
            type: Object,
            required: false,
            default: () => ({})
        },
        loadValidation: {type: Function, default: null},
        triggerLabel: {
            type: String,
            required: false,
            default: ""
        }
    },
    data() {

        const crudModule = initCrudModule({
            entity: MODULE.config.entity,
            menuId: MODULE.config.menuId,
            pageTitle: MODULE.config.pageTitle,
            pageTitleSingular: MODULE.config.pageTitleSingular
        });

        crudModule.forms[MODULE.config.entity].createUpdate.data = Forms.initFormData(MODULE.formFields);

        const {options, ...restCrudModule} = crudModule;

        return {
            ...restCrudModule,
            MODULE: MODULE,
            birthdateHelp: CUSTOMER_BIRTHDATE_HELP,
            isInitialized: false,
            isSaving: false,
            customerSaveAbort: null,
            isRefreshingValidation: false,
            validationOverride: null,
            validationConfigError: "",
            validationRefreshEpoch: 0
        };

    },
    mounted() {

        this.$refs.modal.addEventListener("hidden.bs.modal", this.restoreTriggerFocus);
        this.isInitialized = true;

    },
    beforeUnmount() {
        this.customerSaveAbort?.abort();
        this.validationRefreshEpoch++;
        this.$refs.modal?.removeEventListener("hidden.bs.modal", this.restoreTriggerFocus);
    },
    computed: {
        customerValidation() {
            return customerValidationProjection(this.validationOverride ?? this.options?.validation, this.forms[this.entity].createUpdate.data);
        },
        customerFields() {
            return this.customerValidation.fields;
        },
        birthdateMaxDate() {
            return this.customerFields.birthdate.attrs.max || "";
        },
        entity() {

            return this.MODULE.config.entity;

        },
        routeActions() {

            return this.config.entity.routes;

        },
        identityDocumentTypes() {

            return (this.options?.identityDocumentTypes ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        genders() {

            return (this.options?.genders ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        statuses() {

            return (this.options?.statuses ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        isUpdate() {

            return this.isDefined(this.forms[this.entity].createUpdate.data.id);

        },
        modalTitles() {

            return {
                createUpdate: this.forms[this.entity].createUpdate.extras.modals.default.titles
            };

        },
        // Identity document type
        isDocumentTypeSearchable() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            return documentType?.is_searchable === true || documentType?.is_searchable === 1;

        },
        documentNumberMinLength() {
            return this.customerValidation.rules.document_number?.minLength;
        },
        documentNumberMaxLength() {
            return this.customerFields.document_number.attrs.maxlength;
        },
        validationRules() {
            return this.customerValidation.rules;
        }
    },
    methods: {
        invalidateValidationOverride() {
            this.validationRefreshEpoch++;
            this.validationOverride = null;
            this.validationConfigError = "";
            this.isRefreshingValidation = false;
        },
        async refreshCustomerValidation() {
            if(this.isSaving || this.isRefreshingValidation || typeof this.loadValidation !== "function") return;
            const epoch = ++this.validationRefreshEpoch;
            this.isRefreshingValidation = true;
            this.validationConfigError = "";
            try {
                const contract = await this.loadValidation();
                if(epoch !== this.validationRefreshEpoch) return;
                const projection = customerValidationProjection(contract, this.forms[this.entity].createUpdate.data);
                if(projection.ready) this.validationOverride = contract;
                else this.validationConfigError = "No se pudo actualizar la configuración. Vuelve a intentarlo.";
            } catch {
                if(epoch === this.validationRefreshEpoch) this.validationConfigError = "No se pudo actualizar la configuración. Vuelve a intentarlo.";
            } finally {
                if(epoch === this.validationRefreshEpoch) this.isRefreshingValidation = false;
            }
        },
        onEmailInput(value) {

            this.forms[this.entity].createUpdate.data.email = (value ?? "").toString().toLowerCase();

        },
        // Forms
        openModal() {

            const entityForms = this.forms[this.entity].createUpdate;

            entityForms.errors = {};
            Forms.clearFormData(entityForms.data, this.MODULE.formFields);

            // Set defaults for new record
            entityForms.data.identity_document_type = this.identityDocumentTypes.length > 1 ? this.identityDocumentTypes[1] : null;
            entityForms.data.gender                 = null;
            entityForms.data.status                 = this.statuses.length > 0 ? this.statuses[0] : null;

            const id = entityForms.extras.modals.default.id;
            const parent = this.$refs.trigger?.closest(".modal.show");
            if(parent) Alerts.showStackedModal({id, parent});
            else Alerts.modals({type: "show", id});
            Alerts.tooltips({show: true, time: 500});

        },
        closeModal(force = false) {

            if(this.isSaving && force !== true) return;

            Alerts.modals({type: "hide", id: this.forms[this.entity].createUpdate.extras.modals.default.id});

        },
        restoreTriggerFocus() {

            this.$nextTick(() => this.$refs.trigger?.focus());

        },
        async focusCustomerValidationField(field) {

            const resolved = this.MODULE.errorAliases?.[field] || field;
            await this.$nextTick();
            focusValidationField(this.$refs.editorForm, resolved);

        },
        async revealCustomerValidationErrors(feedback = null) {

            const options = {errors: this.forms[this.entity].createUpdate.errors, labels: this.MODULE.errorLabels, aliases: this.MODULE.errorAliases};
            const {field} = await (feedback ? feedback.showErrors(options) : showFormValidationDialog(options));
            if(field && !this.customerSaveAbort?.signal.aborted) await this.focusCustomerValidationField(field);

        },
        async saveEntity() {

            if(this.isSaving || !this.customerValidation.ready || this.isRefreshingValidation) return;

            const entityForms = this.forms[this.entity].createUpdate;

            this.isSaving = true;
            const saveAbort = new AbortController();
            this.customerSaveAbort = saveAbort;
            let feedback;

            try {

                feedback = await beginFormValidation({title: "Validando cliente…", signal: saveAbort.signal});
                if(!feedback.active) return;
                entityForms.errors = {};
                const formData   = this.customerValidation.normalize(Utils.cloneJson(entityForms.data));
                const validation = this.validateFormData(formData);

                if(!validation.bool) {

                    entityForms.errors = validation.errors;
                    this.isSaving = false;
                    this.handlePostAction({response: validation});
                    await this.revealCustomerValidationErrors(feedback);
                    return;

                }

                const preparedData  = Forms.prepareFormData(formData, this.MODULE.formFieldConfig);
                const id            = preparedData.id;
                const isUpdate      = this.isDefined(id);
                const requestMethod = isUpdate ? "patch" : "post";
                const route         = this.routeActions[isUpdate ? "update" : "store"];
                const result        = await Requests[requestMethod]({route, data: preparedData, id});
                if(!feedback.active) return;

                if(Requests.valid({result})) {

                    await feedback.close();
                    this.closeModal(true);
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg});

                    Forms.clearFormData(entityForms.data, this.MODULE.formFields);
                    this.handlePostAction({response: result});

                }else {

                    const revealValidation = result?.code === 422 && getValidationIssues(result?.errors ?? result?.data?.errors, this.MODULE.errorLabels, this.MODULE.errorAliases).length > 0;
                    if(!revealValidation) await feedback.close();
                    Forms.handleFormResponseErrors({result, formErrorsObject: entityForms.errors, config: this.config,
                        errorLabels: this.MODULE.errorLabels, errorAliases: this.MODULE.errorAliases, showAlert: !revealValidation});
                    this.handlePostAction({response: result});
                    if(revealValidation) {
                        this.isSaving = false;
                        await this.revealCustomerValidationErrors(feedback);
                    }

                }

            }catch(error) {

                await feedback?.close();
                if(!saveAbort.signal.aborted) Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});

            }finally {

                await feedback?.close();
                this.isSaving = false;
                if(this.customerSaveAbort === saveAbort) this.customerSaveAbort = null;

            }

        },
        validateFormData(formData) {

            const result = Forms.validateFormData(formData, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

            return result;

        },
        // Others
        async searchDocumentNumber() {

            const entityForms          = this.forms[this.entity].createUpdate;
            const documentNumber       = entityForms.data.document_number;
            const identityDocumentType = entityForms.data.identity_document_type;

            if(!this.isDefined(documentNumber)) {

                Alerts.generateAlert({msgContent: "Debe ingresar el número de documento para realizar la búsqueda."});
                return;

            }

            if(!this.isDefined(identityDocumentType)) {

                Alerts.generateAlert({msgContent: "Debe seleccionar el tipo de documento."});
                return;

            }

            Alerts.swals({});

            const route    = Requests.config({entity: "helpers", type: "searchDocumentNumber"});
            const formJson = {document_number: documentNumber, type: identityDocumentType.data?.code};
            const response = await Requests.get({route, data: formJson});

            if(Requests.valid({result: response})) {

                const data = response.data.data;

                if(identityDocumentType.data?.code === "dni") {

                    entityForms.data.name = `${data?.first_name || ""} ${data?.last_name || ""} ${data?.second_last_name || ""}`.trim();

                }else if(identityDocumentType.data?.code === "ruc") {

                    entityForms.data.name = data?.legal_name || "";

                }

                Alerts.toastrs({type: "success", subtitle: response?.data?.msg});
                Alerts.swals({show: false});

            }else {

                Alerts.toastrs({type: "error", subtitle: response?.data?.msg});
                Alerts.swals({show: false});

            }

            Alerts.tooltips({show: false});

        },
        isDefined(value) {

            return Utils.isDefined({value});

        },
        tooltips({show = true, time = 10}) {

            Alerts.tooltips({show, time});

        },
        handlePostAction({response}) {

            this.$emit("postAction", {response});

        }
    },
    watch: {
        "options.validation"() {
            this.invalidateValidationOverride();
        },
        loadValidation() {
            this.invalidateValidationOverride();
        },
        "forms.customers.createUpdate.data.identity_document_type": {
            handler() {

                const maxLength    = this.documentNumberMaxLength;
                const currentValue = this.forms[this.entity].createUpdate.data.document_number?.toString() || "";

                if(maxLength && currentValue.length > maxLength) {

                    this.forms[this.entity].createUpdate.data.document_number = currentValue.substring(0, maxLength);

                }

            },
            immediate: false
        }
    }
};
</script>
