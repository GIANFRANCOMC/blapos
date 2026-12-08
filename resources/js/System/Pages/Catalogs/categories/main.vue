<template>
    <FgCatalogList
        ref="catalogList"
        kind="categories"
        title="Categorías"
        singular="categoría"
        plural="categorías"
        list-title="Categorías registradas"
        description="Organiza los artículos de tu catálogo por categoría."
        v-model:filter-by="filterByValue"
        v-model:word="filterWordValue"
        v-model:status="entityList.filters.status"
        :filter-options="filterByOptions"
        :status-options="statusFilterOptions"
        :placeholder="searchPlaceholder"
        :applied-word="entityList.appliedFilters?.word?.trim()"
        :applied-status="entityList.appliedFilters?.status?.code"
        :sort-direction="sortDirection"
        :records="entityList.records"
        :initial-loading="initialLoading"
        :loading="entityList.extras.loading"
        :exporting="isExporting"
        :failed="listFailed"
        :error="listError"
        :has-cursor="hasListCursor"
        @search="handleSearch"
        @sort="changeSort"
        @page="listEntity"
        @retry="listEntity(listRequestLink)"
        @reset="resetListCursor"
        @add="openModal()"
        @import="openImportModal"
        @export="downloadRecords">
        <template #row="{record}">
            <td role="cell" class="fg-align-center"><span class="fg-record-table__label" aria-hidden="true">Código interno</span><div class="fg-record-table__value"><InternalCodeValue :value="record.internal_code"/></div></td>
            <CatalogRowIdentity kind="category" :cover="record.image_urls?.[0]" :name="record.name" :description="record.description"/>
            <td role="cell" class="fg-align-center"><span class="fg-record-table__label" aria-hidden="true">En uso</span><div class="fg-record-table__value"><CatalogUsageBreakdown :record="record" :enabled-types="options.usage_types"/></div></td>
            <td role="cell" class="fg-record-table__state fg-align-center"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
            <td role="cell" class="fg-record-table__actions fg-align-center">
                <TableActionsDropdown :label="`Acciones de ${record.name}`">
                    <li><button type="button" class="fg-menu__item" @click="openModal(record)">Editar categoría</button></li>
                </TableActionsDropdown>
            </td>
        </template>
    </FgCatalogList>

    <CatalogReferenceImportModal
        ref="categoryImportModal"
        modal-id="categoryImportModal"
        resource="categorías"
        template-file-name="plantilla_categorias.xlsx"
        :import-route="routeActions.import"
        :internal-code-prefix="internalCodePrefixes.category"
        :file-validation="options.import_validation"
        @imported="listEntity({})"/>

    <FormModal
        :modal-id="forms[entity].createUpdate.extras.modals.default.id"
        :title="modalTitles.createUpdate[isUpdate ? 'update' : 'store']"
        modal-class="fg-modal--editor"
        modal-size="modal-lg"
        :close-disabled="isSaving"
        :submit-disabled="formDisabled"
        :submit-button-text="isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar categoría'"
        @submit="saveEntity">
        <template #body>
            <CatalogReferenceForm v-model:tab="activeFormTab" id-prefix="category" label="Secciones de la categoría"
                :errors="forms[entity].createUpdate.errors" @submit="saveEntity">
                <template #feedback>
                    <div v-if="!referenceValidation.ready" class="fg-notice fg-notice--danger" role="alert">
                        <p>{{ referenceValidation.error }}</p>
                        <button type="button" class="fg-button fg-button--secondary" :disabled="loadingValidation" @click="retryValidationConfig">{{ loadingValidation ? 'Cargando…' : 'Reintentar' }}</button>
                    </div>
                </template>
                <div class="fg-section-heading"><h3 class="fg-section-title">Datos de la categoría</h3><span class="fg-help"><span class="fg-required">*</span> Obligatorios</span></div>
                <div class="fg-grid">
                    <InternalCodeInput v-model="forms[entity].createUpdate.data.internal_code" v-bind="{...internalCodeInputProps(forms[entity].createUpdate.data), ...referenceFields.internal_code.attrs}" title="Código interno" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.internal_code" :disabled="formDisabled" data-validation-field="internal_code">
                        <template v-if="!isUpdate" #action><button type="button" class="fg-link" :disabled="formDisabled" :title="MODULE.texts.form.generateCodeTooltip" @click="generateCodeAction($event)">Generar</button></template>
                    </InternalCodeInput>
                    <InputText v-model="forms[entity].createUpdate.data.name" v-bind="referenceFields.name.attrs" title="Nombre de la categoría" :placeholder="placeholders.names.category" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.name" :disabled="formDisabled" data-validation-field="name"/>
                </div>
                <div class="fg-grid">
                    <InputText v-model="forms[entity].createUpdate.data.description" v-bind="referenceFields.description.attrs" title="Descripción" :placeholder="placeholders.optional" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.description" :disabled="formDisabled" data-validation-field="description"/>
                    <FgField label="Estado" :required="referenceFields.status.required" :error="forms[entity].createUpdate.errors?.status" data-validation-field="status">
                        <FgSelect v-model="forms[entity].createUpdate.data.status" :options="statuses" :disabled="formDisabled" :clearable="false" :searchable="false"/>
                    </FgField>
                </div>
                <template #images>
                    <CatalogImageLinks :original-value="originalImageUrls" v-model="forms[entity].createUpdate.data.image_urls" :maximum="options.catalog_image_limit" :validation="options.catalog_image_validation" :disabled="formDisabled" :errors="forms[entity].createUpdate.errors"/>
                </template>
            </CatalogReferenceForm>
        </template>
    </FormModal>
</template>

<script>
import CatalogRowIdentity from "@System/Components/Catalogs/CatalogRowIdentity.vue";
import CatalogImageLinks from "@System/Components/Catalogs/CatalogImageLinks.vue";
import {catalogImagesChanged, normalizeCatalogImageUrls, validateCatalogImageUrls} from "@/Shared/catalogImages.js";
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {fetchCatalogPage, catalogQueryError, hasCatalogCursor} from "@System/Components/Catalogs/catalogDirectory.js";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgCatalogList from "@System/Components/Catalogs/FgCatalogList.vue";
import {ALL_CATALOG_STATUSES} from "@System/Components/Catalogs/catalogFilterOptions.js";
import {downloadCatalogList} from "@System/Components/Catalogs/downloadCatalogList.js";
import {navbarItem} from "@System/Layout/Menu.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import {initCrudModule} from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import InternalCodePrefixMixin from "@System/Mixins/InternalCodePrefixMixin.js";
import InternalCodeInput from "@System/Components/Catalogs/InternalCodeInput.vue";
import {catalogFormPlaceholders} from "@System/Components/Catalogs/catalogFormPlaceholders.js";
import CatalogUsageBreakdown from "@System/Components/Catalogs/CatalogUsageBreakdown.vue";
import CatalogReferenceImportModal from "@System/Components/Catalogs/References/CatalogReferenceImportModal.vue";
import CatalogReferenceForm from "@System/Components/Catalogs/References/CatalogReferenceForm.vue";
import {referenceValidationProjection} from "@System/Components/Catalogs/References/referenceValidation.js";
import InternalCodeValue from "@System/Components/Catalogs/InternalCodeValue.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";

const MODULE_CONFIG = {
    entity: "categories",
    menuId: "menu-items-categories",
    pageTitle: "Categorías",
    pageTitleSingular: "Categoría",
    internalCodeEntity: "category",
    breadcrumbParent: "Catálogo comercial",
    perPage: 10
};

const FORM_FIELDS = {
    image_urls: [],
    internal_code: "",
    name: "",
    description: "",
    status: null
};

const FORM_FIELD_CONFIG = {
    internal_code: {trim: false},
    name: {trim: true},
    description: {normalize: true},
    status: {getCode: true}
};

const ERROR_LABELS = {
    image_urls: "Imágenes",
    "image_urls.*": "Enlace de imagen",
    internal_code: "Código interno",
    name: "Nombre",
    description: "Descripción",
    status: "Estado"
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "internal_code", label: "Código interno"},
    {code: "name", label: "Nombre"},
    {code: "description", label: "Descripción"}
];

const TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar categoría",
        edit: "Editar categoría"
    },
    form: {
        internalCode: "Código interno",
        name: "Nombre",
        description: "Descripción",
        status: "Estado",
        generateCodeTooltip: "Generar aleatoriamente"
    },
    modal: {
        close: "Cerrar",
        save: "Guardar categoría"
    }
};

const MODULE = {
    config: MODULE_CONFIG,
    formFields: FORM_FIELDS,
    formFieldConfig: FORM_FIELD_CONFIG,
    errorLabels: ERROR_LABELS,
    texts: TEXTS,
    filterOptions: FILTER_OPTIONS
};

export default {
    name: "CategoriesMain",
    mixins: [EntityFormFeedback, LatestListRequestMixin, InternalCodePrefixMixin],
    components: {CatalogRowIdentity, CatalogImageLinks,
        CatalogReferenceForm,
        FgSelect,
        FgField,
        FgCatalogList,
        InternalCodeInput,
        CatalogReferenceImportModal,
        CatalogUsageBreakdown,
        InternalCodeValue,
        FormModal,
        TableActionsDropdown,
    },
    data() {

        const crudModule = initCrudModule({
            entity: MODULE.config.entity,
            menuId: MODULE.config.menuId,
            pageTitle: MODULE.config.pageTitle,
            pageTitleSingular: MODULE.config.pageTitleSingular
        });

        crudModule.lists[MODULE.config.entity].filters.filter_by = MODULE.filterOptions[0];
        crudModule.lists[MODULE.config.entity].filters.status = ALL_CATALOG_STATUSES;
        crudModule.lists[MODULE.config.entity].records = emptyCursorPagination();
        crudModule.forms[MODULE.config.entity].createUpdate.data = Forms.initFormData(MODULE.formFields);

        return {
            ...crudModule,
            MODULE: MODULE,
            isInitialized: false,
            isSaving: false,
            originalImageUrls: [],
            loadingValidation: false,
            activeFormTab: "general",
            placeholders: catalogFormPlaceholders,
            isExporting: false,
            listFailed: false,
            listError: "",
            listRequestLink: null,
            sortDirection: "asc",
            initialLoading: true
        };

    },
    mounted: async function() {

        navbarItem("menu-parent-items", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        let initialized;

        try {
            initialized = await this.initParams();
            this.isInitialized = true;
        } finally {
            this.initialLoading = false;
        }

        if(initialized) await this.listEntity({});
    },
    methods: {
        async initParams(showAlert = true) {

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert
            });

            if(response?.data?.config) {

                this.options.statuses = response.data.config.statuses;
                this.options.internal_code_prefixes = response.data.config.internal_code_prefixes ?? {};
                this.options.usage_types = response.data.config.usage_types ?? [];
                this.options.catalog_image_limit = response.data.config.catalog_image_limit ?? 10;
                this.options.catalog_image_validation = response.data.config.catalog_image_validation;
                this.options.import_validation = response.data.config.import_validation;
                this.options.validation = response.data.config.validation;

            }

            return Requests.valid({result: response});

        },
        async retryValidationConfig() {
            if(this.loadingValidation) return;
            this.loadingValidation = true;
            try { await this.initParams(false); }
            finally { this.loadingValidation = false; }
        },
        // List
        async listEntity(params = null) {
            const list = this.entityList;
            const ticket = this.beginEntityListRequest();
            list.appliedFilters ??= {...list.filters};
            this.listRequestLink = typeof params === "object" ? params?.url || null : params || null;
            list.extras.loading = true;
            this.listFailed = false;
            this.listError = "";
            list.records = emptyCursorPagination();
            try {
                const page = await fetchCatalogPage({route: list.extras.route, link: this.listRequestLink, filters: this.getListFilters(), perPage: this.MODULE.config.perPage}, ticket.signal);
                if(ticket.current()) list.records = page;
            }catch(error) {
                if(!ticket.current()) return;
                this.listFailed = true;
                this.listError = catalogQueryError(error);
            }finally {
                if(!ticket.current()) return;
                list.extras.loading = false;
                this.entityListRequest.finish(ticket);
            }
        },
        async resetListCursor() {
            await this.listEntity();
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listEntity({});
        },
        handleSearch() {
            this.entityList.appliedFilters = {...this.entityList.filters};
            return this.listEntity({});
        },
        getListFilters() {
            const filters = (this.entityList.appliedFilters ??= {...this.entityList.filters});
            return {filter_by: filters.filter_by?.code, word: filters.word || "", status: filters.status?.code || null, sort_direction: this.sortDirection};
        },
        async downloadRecords() {
            if(this.isExporting) return;
            this.isExporting = true;
            try {
                await downloadCatalogList({
                    resource: "categorías",
                    route: this.routeActions.export,
                    filters: this.getListFilters(),
                    fileName: "categorias.xlsx"
                });
            } finally {
                this.isExporting = false;
            }
        },
        openImportModal() {

            Alerts.tooltips({show: false});
            this.$refs.categoryImportModal?.open();

        },
        // Forms
        openModal(record = null) {

            const entityForms = this.forms[this.entity].createUpdate;

            this.activeFormTab = "general";
            entityForms.errors = {};
            Forms.clearFormData(entityForms.data, this.MODULE.formFields);

            if(this.isDefined(record)) {

                // Map record data to form
                const statusOption = this.statuses.find(e => e.code === record?.status);

                entityForms.data.id            = record.id;
                entityForms.data.internal_code = this.setEditableInternalCode(record.internal_code);
                entityForms.data.name          = record.name;
                entityForms.data.description   = record.description;
                entityForms.data.image_urls    = normalizeCatalogImageUrls(record.image_urls);
                entityForms.data.status        = statusOption;

            }else {

                // Set defaults for new record
                entityForms.data.internal_code = this.setEditableInternalCode(this.generateCode({length: 7}), true);
                entityForms.data.status         = this.statuses.length > 0 ? this.statuses[0] : null;

            }

            this.originalImageUrls = normalizeCatalogImageUrls(entityForms.data.image_urls);
            Alerts.modals({type: "show", id: entityForms.extras.modals.default.id});
            Alerts.tooltips({show: true, time: 500});

        },
        generateCodeAction(event) {

            this.forms[this.entity].createUpdate.data.internal_code = this.generateCode({length: 7});

            Alerts.dismissTooltip(event?.currentTarget);

        },
        async saveEntity() {

            if(this.formDisabled) return;

            const entityForms = this.forms[this.entity].createUpdate;
            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando categoría…");
                if(!feedback.active) return;
                entityForms.errors = {};

                const formData   = Utils.cloneJson(entityForms.data);
                const validation = this.validateFormData(formData);

                if(!validation.bool) {
                    entityForms.errors = validation.errors;
                    this.isSaving = false;
                    await this.presentEntityErrors(entityForms.errors, {feedback});
                    return;
                }

                const preparedData  = Forms.prepareFormData(formData, this.MODULE.formFieldConfig);
                Object.assign(preparedData, this.internalCodePayload(preparedData.internal_code));
                const id            = preparedData.id;
                const isUpdate      = this.isDefined(id);
                if(isUpdate && !catalogImagesChanged(preparedData.image_urls, this.originalImageUrls)) delete preparedData.image_urls;
                const requestMethod = isUpdate ? "patch" : "post";
                const route         = this.routeActions[isUpdate ? "update" : "store"];
                const result        = await Requests[requestMethod]({route, data: preparedData, id});

                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();

                    Alerts.modals({type: "hide", id: entityForms.extras.modals.default.id});
                    Alerts.showMessage({
                        type: "success",
                        title: isUpdate ? "Cambios guardados" : "Categoría guardada",
                        text: result.data.msg
                    });

                    Forms.clearFormData(entityForms.data, this.MODULE.formFields);

                    this.listEntity();

                }else {

                    const hasValidationErrors = result?.code === 422 && getValidationIssues(result?.errors).length > 0;
                    if(!hasValidationErrors) await feedback.close();
                    Forms.handleFormResponseErrors({result, formErrorsObject: entityForms.errors, config: this.config,
                        errorLabels: this.MODULE.errorLabels, showAlert: !hasValidationErrors});
                    if(hasValidationErrors) {
                        this.isSaving = false;
                        await this.presentEntityErrors(entityForms.errors, {feedback});
                    }

                }

            }catch(error) {
                await feedback?.close();
                if(this.entityFeedbackAbort?.signal.aborted) return;

                Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});

            }finally {
                await feedback?.close();

                this.isSaving = false;

            }

        },
        validateFormData(formData) {

            const validationData = {...this.referenceValidation.normalize(formData), ...this.internalCodePayload(formData.internal_code)};
            const result = Forms.validateFormData(validationData, this.referenceValidation.rules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

            formData.image_urls = normalizeCatalogImageUrls(formData.image_urls);
            if(!this.isUpdate || catalogImagesChanged(formData.image_urls, this.originalImageUrls)) {
                Object.assign(result.errors, validateCatalogImageUrls(formData.image_urls, this.options?.catalog_image_limit, this.options?.catalog_image_validation));
            }
            if(Object.keys(result.errors).length) result.bool = false;
            return result;

        },
        // Others
        isDefined(value) {

            return Utils.isDefined({value});

        },
        generateCode({length}) {

            return Utils.generateCode({length});

        },
    },
    computed: {
        referenceValidation() { return referenceValidationProjection(this.options?.validation, "category", this.forms[this.entity].createUpdate.data); },
        referenceFields() { return this.referenceValidation.fields; },
        formDisabled() { return this.isSaving || !this.referenceValidation.ready; },
        hasListCursor() { return hasCatalogCursor(this.listRequestLink); },
        entity() {

            return this.MODULE.config.entity;

        },
        routeActions() {

            return this.config.entity.routes;

        },
        entityList() {

            return this.lists[this.entity];

        },
        breadcrumbTitles() {

            return [
                {title: this.MODULE.config.breadcrumbParent},
                this.config.entity.page
            ];

        },
        statusFilterOptions() {
            return [ALL_CATALOG_STATUSES, ...this.statuses];
        },
        statuses() {

            return (this.options?.statuses ?? []).map(e => ({code: e.code, label: e.label}));

        },
        isUpdate() {

            return this.isDefined(this.forms[this.entity].createUpdate.data.id);

        },
        modalTitles() {

            return {
                createUpdate: this.forms[this.entity].createUpdate.extras.modals.default.titles
            };

        },
        filterByOptions() {

            return this.MODULE.filterOptions;

        },
        filterByValue: {
            get() {

                return this.entityList.filters?.filter_by || this.MODULE.filterOptions[0];

            },
            set(value) {

                this.entityList.filters.filter_by = value;

            }
        },
        filterWordValue: {
            get() {

                return this.entityList.filters.word || "";

            },
            set(value) {

                this.entityList.filters.word = value;

            }
        },
        searchPlaceholder() {

            const filterBy = this.entityList.filters.filter_by;

            if(!filterBy) return "Buscar...";

            return `Buscar por ${(filterBy.label || "...").toLowerCase()}`;

        }
    }
};
</script>
