<template>
    <FgCatalogList
        ref="catalogList"
        kind="brands"
        title="Marcas"
        singular="marca"
        plural="marcas"
        list-title="Marcas registradas"
        description="Identifica las marcas que usas en tu catálogo."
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
            <CatalogRowIdentity kind="brand" :cover="record.image_urls?.[0]" :name="record.name" :description="record.description"/>
            <td role="cell" class="fg-align-center">
                <span class="fg-record-table__label" aria-hidden="true">Sitio oficial</span>
                <div class="fg-record-table__value">
                    <a v-if="record.website_url" class="fg-link" :href="record.website_url" target="_blank" rel="noopener noreferrer" :aria-label="`Visitar el sitio oficial de ${record.name} en una nueva pestaña`">Visitar sitio</a>
                    <span v-else class="fg-help">Sin sitio oficial</span>
                </div>
            </td>
            <td role="cell" class="fg-align-center"><span class="fg-record-table__label" aria-hidden="true">En uso</span><div class="fg-record-table__value"><CatalogUsageBreakdown :record="record" :enabled-types="options.usage_types"/></div></td>
            <td role="cell" class="fg-record-table__state fg-align-center"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
            <td role="cell" class="fg-record-table__actions fg-align-center">
                <TableActionsDropdown :label="`Acciones de ${record.name}`">
                    <li><button type="button" class="fg-menu__item" @click="openModal(record)">Editar marca</button></li>
                </TableActionsDropdown>
            </td>
        </template>
    </FgCatalogList>

    <CatalogReferenceImportModal
        ref="brandImportModal"
        modal-id="brandImportModal"
        resource="marcas"
        template-file-name="plantilla_marcas.xlsx"
        :import-route="routeActions.import"
        :internal-code-prefix="internalCodePrefixes.brand"
        :file-validation="options.import_validation"
        @imported="listEntity({})"/>

    <FormModal
        :modal-id="brandForm.extras.modals.default.id"
        :title="modalTitles.createUpdate[isUpdate ? 'update' : 'store']"
        modal-class="fg-modal--editor"
        modal-size="modal-lg"
        :close-disabled="isSaving"
        :submit-disabled="formDisabled"
        :submit-button-text="isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar marca'"
        @submit="saveEntity">
        <template #body>
            <CatalogReferenceForm v-model:tab="activeFormTab" id-prefix="brand" label="Secciones de la marca"
                :errors="brandForm.errors" @submit="saveEntity">
                <template #feedback>
                    <div v-if="!referenceValidation.ready" class="fg-notice fg-notice--danger" role="alert">
                        <p>{{ referenceValidation.error }}</p>
                        <button type="button" class="fg-button fg-button--secondary" :disabled="loadingValidation" @click="retryValidationConfig">{{ loadingValidation ? 'Cargando…' : 'Reintentar' }}</button>
                    </div>
                </template>
                <div class="fg-section-heading"><h3 class="fg-section-title">Datos de la marca</h3><span class="fg-help"><span class="fg-required">*</span> Obligatorios</span></div>
                <div class="fg-grid">
                    <InternalCodeInput v-model="brandForm.data.internal_code" v-bind="{...internalCodeInputProps(brandForm.data), ...referenceFields.internal_code.attrs}" title="Código interno" has-text-bottom :text-bottom-info="brandForm.errors?.internal_code" :disabled="formDisabled" data-validation-field="internal_code">
                        <template v-if="!isUpdate" #action><button type="button" class="fg-link" :disabled="formDisabled" title="Generar un nuevo código interno para la marca" @click="generateInternalCode($event)">Generar</button></template>
                    </InternalCodeInput>
                    <InputText v-model="brandForm.data.name" v-bind="referenceFields.name.attrs" title="Nombre de la marca" :placeholder="placeholders.names.brand" has-text-bottom :text-bottom-info="brandForm.errors?.name" :disabled="formDisabled" data-validation-field="name"/>
                </div>
                <div class="fg-grid">
                    <InputText v-model="brandForm.data.description" v-bind="referenceFields.description.attrs" title="Descripción" :placeholder="placeholders.optional" has-text-bottom :text-bottom-info="brandForm.errors?.description" :disabled="formDisabled" data-validation-field="description"/>
                    <FgField label="Estado" :required="referenceFields.status.required" :error="brandForm.errors?.status" data-validation-field="status">
                        <FgSelect v-model="brandForm.data.status" :options="statuses" :disabled="formDisabled" :clearable="false" :searchable="false"/>
                    </FgField>
                </div>
                <InputText v-model="brandForm.data.website_url" v-bind="referenceFields.website_url.attrs" title="Sitio oficial" inputmode="url" has-text-bottom :text-bottom-info="brandForm.errors?.website_url" :disabled="formDisabled" placeholder="https://" data-validation-field="website_url"/>
                <template #images>
                    <CatalogImageLinks :original-value="originalImageUrls" v-model="brandForm.data.image_urls" :maximum="options.catalog_image_limit" :validation="options.catalog_image_validation" :disabled="formDisabled" :errors="brandForm.errors"/>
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

const MODULE = {
    entity: "brands",
    menuId: "menu-items-brands",
    pageTitle: "Marcas",
    pageTitleSingular: "Marca",
    internalCodeEntity: "brand",
    breadcrumbParent: "Catálogo comercial",
    perPage: 10,
    fields: {
        image_urls: [],
        internal_code: "",
        name: "",
        description: "",
        website_url: "",
        status: null
    },
    fieldConfig: {
        internal_code: {trim: false},
        name: {trim: true},
        description: {normalize: true},
        website_url: {normalize: true},
        status: {getCode: true}
    },
    errorLabels: {
        image_urls: "Imágenes",
        "image_urls.*": "Enlace de imagen",
        internal_code: "Código interno",
        name: "Nombre",
        description: "Descripción",
        website_url: "Sitio oficial",
        status: "Estado"
    },
    filters: [
        {code: "all", label: "Todos los filtros"},
        {code: "internal_code", label: "Código interno"},
        {code: "name", label: "Nombre"},
        {code: "description", label: "Descripción"}
    ]
};

export default {
    name: "BrandsMain",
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
            entity: MODULE.entity,
            menuId: MODULE.menuId,
            pageTitle: MODULE.pageTitle,
            pageTitleSingular: MODULE.pageTitleSingular
        });

        crudModule.lists[MODULE.entity].filters.filter_by = MODULE.filters[0];
        crudModule.lists[MODULE.entity].filters.status = ALL_CATALOG_STATUSES;
        crudModule.lists[MODULE.entity].records = emptyCursorPagination();
        crudModule.forms[MODULE.entity].createUpdate.data = Forms.initFormData(MODULE.fields);

        return {
            ...crudModule,
            MODULE,
            isSaving: false,
            loadingValidation: false,
            originalImageUrls: [],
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
    async mounted() {

        navbarItem("menu-parent-items", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});
        let initialized;

        try {
            initialized = await this.initParams();
        } finally {
            this.initialLoading = false;
        }

        if(initialized) await this.listEntity({});

        document.getElementById(this.brandForm.extras.modals.default.id)
            ?.addEventListener("hidden.bs.modal", this.resetForm);
    },
    beforeUnmount() {

        Alerts.tooltips({show: false});
        document.getElementById(this.brandForm.extras.modals.default.id)
            ?.removeEventListener("hidden.bs.modal", this.resetForm);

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
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listEntity({});
        },
        handleSearch() {
            this.entityList.appliedFilters = {...this.entityList.filters};
            return this.listEntity({});
        },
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
                const page = await fetchCatalogPage({route: list.extras.route, link: this.listRequestLink, filters: this.getListFilters(), perPage: MODULE.perPage}, ticket.signal);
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
        getListFilters() {
            const filters = (this.entityList.appliedFilters ??= {...this.entityList.filters});
            return {filter_by: filters.filter_by?.code, word: filters.word || "", status: filters.status?.code || null, sort_direction: this.sortDirection};
        },
        async downloadRecords() {
            if(this.isExporting) return;
            this.isExporting = true;
            try {
                await downloadCatalogList({
                    resource: "marcas",
                    route: this.routeActions.export,
                    filters: this.getListFilters(),
                    fileName: "marcas.xlsx"
                });
            } finally {
                this.isExporting = false;
            }
        },
        openImportModal() {

            Alerts.tooltips({show: false});
            this.$refs.brandImportModal?.open();

        },
        openModal(record = null) {

            Alerts.tooltips({show: false});
            this.resetForm();

            if(this.isDefined(record)) {

                Object.assign(this.brandForm.data, {
                    id: record.id,
                    internal_code: this.setEditableInternalCode(record.internal_code),
                    name: record.name,
                    description: record.description,
                    image_urls: normalizeCatalogImageUrls(record.image_urls),
                    website_url: record.website_url,
                    status: this.statuses.find(status => status.code === record.status) ?? null
                });

            }else {

                Object.assign(this.brandForm.data, {
                    internal_code: this.setEditableInternalCode(this.generateCode(), true),
                    status: this.statuses[0] ?? null
                });

            }

            this.originalImageUrls = normalizeCatalogImageUrls(this.brandForm.data.image_urls);
            Alerts.modals({type: "show", id: this.brandForm.extras.modals.default.id});
            this.$nextTick(() => Alerts.tooltips({time: 350}));

        },
        resetForm() {

            this.activeFormTab = "general";
            this.brandForm.data = Forms.initFormData(Utils.cloneJson(MODULE.fields));
            this.brandForm.errors = {};

        },
        generateInternalCode(event) {

            this.brandForm.data.internal_code = this.generateCode();
            Alerts.dismissTooltip(event?.currentTarget);

        },
        generateCode() {

            return Utils.generateCode({length: 7});

        },
        async saveEntity() {

            if(this.formDisabled) return;

            const entityForms = this.brandForm;
            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando marca…");
                if(!feedback.active) return;
                entityForms.errors = {};

                const formData = Utils.cloneJson(this.brandForm.data);
                const validationData = {...this.referenceValidation.normalize(formData), ...this.internalCodePayload(formData.internal_code)};
                const validation = Forms.validateFormData(
                    validationData,
                    this.referenceValidation.rules,
                    {isDescriptive: true, errorLabels: MODULE.errorLabels}
                );

                formData.image_urls = normalizeCatalogImageUrls(formData.image_urls);
                if(!this.isUpdate || catalogImagesChanged(formData.image_urls, this.originalImageUrls)) {
                    Object.assign(validation.errors, validateCatalogImageUrls(formData.image_urls, this.options?.catalog_image_limit, this.options?.catalog_image_validation));
                }
                if(Object.keys(validation.errors).length) validation.bool = false;
                if(!validation.bool) {
                    entityForms.errors = validation.errors;
                    this.isSaving = false;
                    await this.presentEntityErrors(entityForms.errors, {feedback});
                    return;
                }

                const data = Forms.prepareFormData(formData, MODULE.fieldConfig);
                Object.assign(data, this.internalCodePayload(data.internal_code));
                const id = data.id;
                const isUpdate = this.isDefined(id);
                if(isUpdate && !catalogImagesChanged(data.image_urls, this.originalImageUrls)) delete data.image_urls;
                const method = isUpdate ? "patch" : "post";
                const route = this.routeActions[isUpdate ? "update" : "store"];
                const result = await Requests[method]({route, data, id});

                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();

                    Alerts.modals({type: "hide", id: entityForms.extras.modals.default.id});
                    Alerts.showMessage({
                        type: "success",
                        title: isUpdate ? "Cambios guardados" : "Marca guardada",
                        text: result.data.msg
                    });

                    await this.listEntity();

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

                Alerts.generateAlert({
                    type: "error",
                    messages: [error],
                    msgContent: this.config.messages.catchError
                });

            }finally {
                await feedback?.close();

                this.isSaving = false;

            }

        },
        isDefined(value) {

            return Utils.isDefined({value});

        }
    },
    computed: {
        referenceValidation() { return referenceValidationProjection(this.options?.validation, "brand", this.brandForm.data); },
        referenceFields() { return this.referenceValidation.fields; },
        formDisabled() { return this.isSaving || !this.referenceValidation.ready; },
        hasListCursor() { return hasCatalogCursor(this.listRequestLink); },
        brandForm() {

            return this.forms[MODULE.entity].createUpdate;

        },
        entityList() {

            return this.lists[MODULE.entity];

        },
        routeActions() {

            return this.config.entity.routes;

        },
        statusFilterOptions() {
            return [ALL_CATALOG_STATUSES, ...this.statuses];
        },
        statuses() {

            return (this.options?.statuses ?? []).map(status => ({
                code: status.code,
                label: status.label
            }));

        },
        isUpdate() {

            return this.isDefined(this.brandForm.data.id);

        },
        modalTitles() {

            return {
                createUpdate: this.brandForm.extras.modals.default.titles
            };

        },
        breadcrumbTitles() {

            return [
                {title: MODULE.breadcrumbParent},
                this.config.entity.page
            ];

        },
        filterByOptions() {

            return MODULE.filters;

        },
        filterByValue: {
            get() {

                return this.entityList.filters?.filter_by ?? MODULE.filters[0];

            },
            set(value) {

                this.entityList.filters.filter_by = value;

            }
        },
        filterWordValue: {
            get() {

                return this.entityList.filters.word ?? "";

            },
            set(value) {

                this.entityList.filters.word = value;

            }
        },
        searchPlaceholder() {

            const filter = this.entityList.filters.filter_by;

            return filter
                ? `Buscar por ${(filter.label ?? "").toLowerCase()}`
                : "Buscar marca";

        }
    }
};
</script>
