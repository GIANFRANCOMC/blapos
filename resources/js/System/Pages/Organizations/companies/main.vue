<template>
    <FgPageHeader title="Mi empresa" description="Administra los datos generales, el contacto y la identidad visual de tu empresa."/>

    <InitialLoadTransition>
        <CompanySettingsSkeleton v-if="initialLoading"/>
        <main v-else class="fg-company-settings">
            <FgEmptyState v-if="loadError" state="error" title="No se pudo cargar Mi empresa" :description="loadError">
                <FgButton tone="secondary" @click="initialize">Volver a intentar</FgButton>
            </FgEmptyState>
            <form v-else class="fg-company-settings__panel" aria-label="Datos de la empresa" novalidate @submit.prevent="saveEntity">
                <div v-if="!canUpdate" class="fg-company-settings__access"><p class="fg-help">Tienes permiso para consultar los datos de esta empresa.</p></div>
                <div class="fg-editor fg-company-settings__editor">
                    <SectionNavigation v-model="activeTabId" :tabs="sections" :has-errors="tabHasErrors"
                        label="Secciones de Mi empresa" id-prefix="company" controls-prefix="company"/>

                    <div class="fg-company-settings__content">
                        <section v-show="activeTabId === 'general'" id="company-tab-general" role="tabpanel" aria-labelledby="company-tab-trigger-general" class="fg-grid">
                            <FgField label="Tipo de documento" required :error="entityForms.errors.identity_document_type_id" data-validation-field="identity_document_type_id" v-slot="{id}">
                                <FgSelect :input-id="id" v-model="entityForms.data.identity_document_type" :options="identityDocumentTypes"
                                    :clearable="false" :searchable="false" :disabled="!canUpdate || busy"/>
                            </FgField>
                            <InputText v-model="entityForms.data.document_number" title="Número de documento" inputmode="numeric"
                                is-required :maxlength="documentBounds.max" length-unit="codePoint" :readonly="!canUpdate" :disabled="busy"
                                has-text-bottom :text-bottom-info="entityForms.errors.document_number" data-validation-field="document_number">
                                <template v-if="canUpdate && isDocumentTypeSearchable" #default>
                                    <button class="fg-link" type="button" title="Buscar datos del documento" :disabled="busy"
                                        :aria-busy="searchingDocument || undefined" @click="searchDocumentNumber">Buscar</button>
                                </template>
                            </InputText>
                            <div v-for="field in generalFields" :key="field.name" :class="{'fg-company-settings__full': field.full}">
                                <InputText v-model="entityForms.data[field.name]" :title="field.label" v-bind="systemFieldAttrs('company', field.name)"
                                    :readonly="!canUpdate" :disabled="busy" has-text-bottom
                                    :text-bottom-info="entityForms.errors[field.name]" :data-validation-field="field.name"/>
                            </div>
                        </section>

                        <section v-show="activeTabId === 'contacts'" id="company-tab-contacts" role="tabpanel" aria-labelledby="company-tab-trigger-contacts" class="fg-grid">
                            <InputText v-for="field in contactFields" :key="field.name"
                                v-model="entityForms.data[field.name]" :title="field.label" v-bind="systemFieldAttrs('company', field.name)"
                                :readonly="!canUpdate" :disabled="busy" has-text-bottom :text-bottom-info="entityForms.errors[field.name]"
                                :data-validation-field="field.name" @input="normalizeContact(field.name, $event)">
                                <template v-if="field.link && isValidUrl(entityForms.data[field.name])" #inputGroupAppend>
                                    <a :href="entityForms.data[field.name]" target="_blank" rel="noopener noreferrer" class="fg-company-settings__visit" :aria-label="'Abrir ' + field.label">
                                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    </a>
                                </template>
                            </InputText>
                        </section>

                        <section v-show="activeTabId === 'branding'" id="company-tab-branding" role="tabpanel" aria-labelledby="company-tab-trigger-branding">
                            <p v-if="canUpdate" class="fg-help mb-3">{{ fileFormatHint }}</p>
                            <div class="fg-company-settings__brand-grid">
                                <article v-for="item in brandingItems" :key="item.name" class="fg-company-settings__brand-item">
                                    <div class="fg-company-settings__brand-preview">
                                        <img v-if="brandingPreviewUrls[item.name]" :key="brandingPreviewRevision" :src="brandingPreviewUrls[item.name]" :alt="item.label"/>
                                        <img v-else-if="entityForms.data[item.name]" :src="getAsset(entityForms.data[item.name], {type: 'storage'})" :alt="item.label"/>
                                        <img v-else :src="getAsset(config.essential.ownerApp.assets.img[item.name], {type: 'none', back: 1})" :alt="item.label + ' predeterminado'"/>
                                    </div>
                                    <div class="fg-company-settings__brand-details">
                                        <FgField v-if="canUpdate" :input-id="item.inputId" :label="item.label" :help="item.help"
                                            :error="entityForms.errors[item.name]" :data-validation-field="item.name" v-slot="{id, describedBy, invalid}">
                                            <div class="fg-company-settings__brand-upload">
                                                <input type="file" class="visually-hidden" :id="id" :accept="fileAccept" :disabled="busy"
                                                    :aria-invalid="invalid || undefined" :aria-describedby="describedBy" @change="selectImage(item.name, $event)"/>
                                                <label :for="id" class="fg-button fg-button--secondary fg-button--small" :aria-disabled="busy || undefined">
                                                    <i class="fa-solid fa-upload" aria-hidden="true"></i>Seleccionar imagen
                                                </label>
                                                <span :title="selectedImages[item.name]?.name" aria-live="polite">{{ selectedImages[item.name]?.name || 'Sin archivo nuevo' }}</span>
                                            </div>
                                        </FgField>
                                        <span v-else class="fg-field__label">{{ item.label }}</span>
                                    </div>
                                </article>
                            </div>
                        </section>
                    </div>
                </div>
                <footer v-if="canUpdate" class="fg-company-settings__footer">
                    <FgButton type="submit" :loading="isSaving" :disabled="searchingDocument">{{ isSaving ? 'Guardando…' : MODULE.texts.actions.save }}</FgButton>
                </footer>
            </form>
        </main>
    </InitialLoadTransition>
</template>

<script>
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import InputText from "@System/Components/InputText.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import {initCrudModule} from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import {getAsset, isValidUrl} from "@System/Helpers/Utils.js";
import CompanySettingsSkeleton from "./CompanySettingsSkeleton.vue";
import {documentNumberIssue, changedCompanyFields, brandingFileIssue, buildCompanyFormData} from "./companyEditor.js";

const GENERAL_FIELDS = [
    {name: "legal_name", label: "Nombre legal"},
    {name: "commercial_name", label: "Nombre comercial"},
    {name: "address", label: "Dirección", full: true},
    {name: "tagline", label: "Eslogan", full: true}
];
const CONTACT_FIELDS = [
    {name: "telephone", label: "Teléfono"},
    {name: "email", label: "Correo electrónico"},
    {name: "facebook", label: "Facebook", link: true},
    {name: "instagram", label: "Instagram", link: true},
    {name: "whatsapp", label: "WhatsApp", link: true}
];
const BRANDING_ITEMS = [
    {name: "logomark", label: "Isotipo", inputId: "logomarkFileId", help: "Símbolo de la marca."},
    {name: "logotype", label: "Logotipo", inputId: "logotypeFileId", help: "Nombre de la marca en su forma visual."},
    {name: "combinationmark", label: "Marca combinada", inputId: "combinationmarkFileId", help: "Símbolo y nombre de la marca juntos."},
    {name: "login_image", label: "Imagen de inicio de sesión", inputId: "loginImageFileId", help: "Fondo del acceso. Blapos proporciona una imagen predeterminada."}
];
const SECTIONS = [
    {id: "general", label: "Datos generales", fields: ["identity_document_type_id", "document_number", ...GENERAL_FIELDS.map(field => field.name)]},
    {id: "contacts", label: "Contacto", fields: CONTACT_FIELDS.map(field => field.name)},
    {id: "branding", label: "Identidad visual", fields: BRANDING_ITEMS.map(field => field.name)}
];
const MODULE = {
    errorLabels: Object.fromEntries([
        ["identity_document_type_id", "Tipo de documento"], ["document_number", "Número de documento"],
        ...[...GENERAL_FIELDS, ...CONTACT_FIELDS, ...BRANDING_ITEMS].map(({name, label}) => [name, label])
    ]),
    texts: {actions: {save: "Guardar información"}}
};
const initialData = {
    id: null, identity_document_type: null, document_number: "", status: null,
    ...Object.fromEntries([...GENERAL_FIELDS, ...CONTACT_FIELDS, ...BRANDING_ITEMS].map(({name}) => [name, ""]))
};

export default {
    name: "CompaniesMain",
    mixins: [EntityFormFeedback],
    components: {InputText, FgSelect, FgField, FgButton, FgEmptyState, FgPageHeader, SectionNavigation, InitialLoadTransition, CompanySettingsSkeleton},
    props: {brandingPreviewUrls: {type: Object, required: true}},
    data() {
        const crudModule = initCrudModule({entity: "companies", menuId: "menu-configuration-my-company", pageTitle: "Mi empresa", pageTitleSingular: "Mi empresa"});
        crudModule.forms.companies.createUpdate.data = Forms.initFormData(initialData);

        return {
            ...crudModule,
            MODULE,
            initialLoading: true,
            loadError: "",
            canUpdate: false,
            isSaving: false,
            searchingDocument: false,
            activeTabId: "general",
            generalFields: GENERAL_FIELDS,
            contactFields: CONTACT_FIELDS,
            sections: SECTIONS,
            brandingItems: BRANDING_ITEMS,
            brandingUpload: null,
            selectedImages: {},
            brandingPreviewRevision: 0,
            loadedData: {}
        };
    },
    mounted() {
        navbarItem("menu-parent-configuration", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});
        this.initialize();
    },
    methods: {
        systemFieldAttrs,
        getAsset,
        isValidUrl,
        async initialize() {
            this.initialLoading = true;
            this.loadError = "";
            try {
                const response = await Requests.get({route: this.routeActions.initParams, data: {page: "main"}});
                const config = response?.data?.config;
                const company = config?.company?.records?.[0];
                if(!Requests.valid({result: response}) || !company?.id) {
                    this.loadError = "Revisa tu conexión y vuelve a intentarlo.";
                    return;
                }

                this.options.identityDocumentTypes = config.identityDocumentTypes;
                this.canUpdate = config.actions?.update === true;
                this.brandingUpload = config.brandingUpload;
                const identityDocumentType = this.identityDocumentTypes.find(option => String(option.code) === String(company.identity_document_type_id));
                this.entityForms.data = Object.fromEntries(Object.keys(initialData).map(field => [field, company[field] ?? initialData[field]]));
                this.entityForms.data.identity_document_type = identityDocumentType ?? null;
                this.loadedData = {...this.entityForms.data};
            } catch {
                this.loadError = "Revisa tu conexión y vuelve a intentarlo.";
            } finally {
                this.initialLoading = false;
            }
        },
        normalizeContact(field, value) {
            if(field === "email") this.entityForms.data.email = String(value ?? "").toLowerCase();
        },
        tabHasErrors(tab) {
            return this.sections.find(section => section.id === tab)?.fields.some(field => this.entityForms.errors[field]?.length) ?? false;
        },
        focusFirstErrorTab(errors) {
            const section = this.sections.find(tab => tab.fields.some(field => Object.hasOwn(errors, field)));
            if(section) this.activeTabId = section.id;
        },
        selectImage(field, event) {
            this.selectedImages[field] = event.target.files?.[0];
        },
        clearSelectedImages() {
            this.selectedImages = {};
            for(const {inputId} of this.brandingItems) {
                const input = document.getElementById(inputId);
                if(input) input.value = "";
            }
        },
        documentErrors() {
            const number = documentNumberIssue(this.entityForms.data.document_number, this.documentBounds);
            if(!this.documentType) return {identity_document_type_id: ["Selecciona el tipo de documento."]};
            return number ? {document_number: [number]} : {};
        },
        validateFormData(payload) {
            const errors = {...systemFormLimitErrors("company", payload), ...this.documentErrors()};
            for(const [field, file] of Object.entries(this.selectedImages)) {
                const error = brandingFileIssue(file, this.brandingUpload);
                if(error) errors[field] = [error];
            }
            return errors;
        },
        async saveEntity() {
            if(!this.canUpdate || this.busy || !this.entityForms.data.id) return;

            const entityForms = this.entityForms;
            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando empresa…");
                if(!feedback.active) return;

                const {data} = entityForms;
                const {id} = data;
                const payload = changedCompanyFields(data, this.loadedData);
                entityForms.errors = this.validateFormData(payload);
                if(Object.keys(entityForms.errors).length) {
                    this.isSaving = false;
                    await this.presentEntityErrors(entityForms.errors, {feedback});
                    return;
                }

                const result = await Requests.patch({route: this.routeActions.update, id, formData: buildCompanyFormData(payload, this.selectedImages)});
                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    for(const {name} of this.brandingItems) {
                        data[name] = result.data.company?.[name] ?? data[name];
                    }
                    if(this.brandingItems.some(({name}) => this.selectedImages[name])) this.brandingPreviewRevision++;
                    this.loadedData = {...data};
                    this.clearSelectedImages();
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg});
                } else {
                    const hasValidationErrors = result?.code === 422 && getValidationIssues(result?.errors).length > 0;
                    if(!hasValidationErrors) await feedback.close();
                    Forms.handleFormResponseErrors({result, formErrorsObject: entityForms.errors, config: this.config, showAlert: !hasValidationErrors});
                    if(hasValidationErrors) {
                        this.isSaving = false;
                        await this.presentEntityErrors(entityForms.errors, {feedback});
                    }
                }
            } catch(error) {
                await feedback?.close();
                if(this.entityFeedbackAbort?.signal.aborted) return;
                Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});
            } finally {
                await feedback?.close();
                this.isSaving = false;
            }
        },
        async searchDocumentNumber() {
            if(!this.canUpdate || this.busy || !this.isDocumentTypeSearchable) return;
            const entityForms = this.entityForms;
            const errors = this.documentErrors();
            if(Object.keys(errors).length) {
                entityForms.errors = {...entityForms.errors, ...errors};
                await this.presentEntityErrors(errors);
                return;
            }

            this.searchingDocument = true;
            try {
                const route = Requests.config({entity: "helpers", type: "searchDocumentNumber"});
                const response = await Requests.get({route, data: {document_number: String(entityForms.data.document_number).trim(), type: this.documentType.code}});
                if(!Requests.valid({result: response})) {
                    Alerts.toastrs({type: "error", subtitle: response?.data?.msg || "No se pudo consultar el documento."});
                    return;
                }

                const result = response.data.data;
                for(const field of ["legal_name", "commercial_name", "address"]) {
                    if(result?.[field]) entityForms.data[field] = result[field];
                    delete entityForms.errors[field];
                }
                delete entityForms.errors.document_number;
                Alerts.toastrs({type: "success", subtitle: response.data.msg});
            } catch {
                Alerts.toastrs({type: "error", subtitle: "No se pudo consultar el documento."});
            } finally {
                this.searchingDocument = false;
            }
        }
    },
    computed: {
        entity() {return "companies";},
        entityForms() {return this.forms[this.entity].createUpdate;},
        routeActions() {return this.config.entity.routes;},
        busy() {return this.isSaving || this.searchingDocument;},
        identityDocumentTypes() {
            return (this.options.identityDocumentTypes?.records ?? []).map(entry => ({code: entry.id, label: entry.name, data: entry}));
        },
        documentType() {return this.entityForms.data.identity_document_type?.data;},
        documentBounds() {
            return {min: Number(this.documentType?.min_length ?? 1), max: this.documentType ? Number(this.documentType.max_length ?? 1) : null};
        },
        isDocumentTypeSearchable() {return this.documentType?.is_searchable === true || this.documentType?.is_searchable === 1;},
        fileFormatHint() {
            const {extensions = [], maxSizeKb} = this.brandingUpload || {};
            return extensions.length ? "Formatos " + extensions.join(", ").toUpperCase() + " · Hasta " + maxSizeKb + " KB por imagen." : "";
        },
        fileAccept() {return this.brandingUpload?.extensions?.map(extension => "." + extension).join(",");}
    }
};
</script>
