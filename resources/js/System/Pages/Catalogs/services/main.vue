<template>
    <FgCatalogList
        ref="catalogList"
        kind="services"
        title="Servicios"
        singular="servicio"
        plural="servicios"
        list-title="Servicios registrados"
        description="Administra los precios, la duración y los cupos de tus servicios."
        v-model:filter-by="filterByValue"
        v-model:word="filterWordValue"
        v-model:status="filterStatusValue"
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
            <CatalogRowIdentity kind="service" :cover="record.image_urls?.[0]" :name="record.name" :description="record.description"/>
            <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Detalle</span><div class="fg-record-table__value"><dl class="fg-catalog-details">
                <div><dt>Duración:</dt><dd>{{ serviceDurationLabel(record) }}</dd></div>
                <div v-if="record.capacity_control_enabled"><dt>Cupos:</dt><dd>{{ capacityLabel(record) }}</dd></div>
                <div v-if="commissionLabel(record)"><dt>Comisión:</dt><dd>{{ commissionLabel(record) }}</dd></div>
            </dl></div></td>
            <td role="cell" class="fg-align-end"><span class="fg-record-table__label" aria-hidden="true">Precio</span><div class="fg-record-table__value"><CatalogPriceCell :record="record"/></div></td>
            <td role="cell" class="fg-record-table__state fg-align-center"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
            <td role="cell" class="fg-record-table__actions fg-align-center">
                <TableActionsDropdown :label="`Acciones de ${record.name}`">
                    <li><button type="button" class="fg-menu__item" @click="openModal(record)">Editar servicio</button></li>
                </TableActionsDropdown>
            </td>
        </template>
    </FgCatalogList>

    <OfferingImportModal ref="importModal" type="service" :import-route="routeActions.import" :internal-code-prefix="internalCodePrefixes.service" :file-validation="options.import_validation ?? null" @imported="listEntity({})"/>

    <FormModal
        :modal-id="forms[entity].createUpdate.extras.modals.default.id"
        :title="MODULE.texts.modal[isUpdate ? 'update' : 'store']"
        modal-class="fg-modal--editor"
        modal-size="modal-lg"
        :close-disabled="isSaving"
        :submit-disabled="isSaving || !validationProjection.ready"
        :submit-button-text="isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar servicio'"
        @submit="saveEntity">
        <template #body>
            <div v-if="!validationProjection.ready" class="fg-notice fg-notice--danger" role="status">
                <p>{{ validationProjection.error }}</p>
                <button type="button" class="fg-button fg-button--secondary" :disabled="loadingValidation" @click="reloadValidation()">Actualizar validación</button>
            </div>
            <div class="fg-editor">
                <SectionNavigation v-model="activeFormTab" :tabs="formTabs" :has-errors="tabHasErrors" id-prefix="service" controls-prefix="service" label="Secciones del servicio"/>
                <form class="fg-editor__panel" @submit.prevent="saveEntity">
                    <section v-show="activeFormTab === 'general'" id="service-tab-general" aria-labelledby="service-tab-trigger-general" role="tabpanel" class="fg-stack">
                        <div class="fg-section-heading"><h3 class="fg-section-title">Datos del servicio</h3><span class="fg-help"><span class="fg-required">*</span> Obligatorios</span></div>
                        <div class="fg-grid">
                            <InternalCodeInput v-model="forms[entity].createUpdate.data.internal_code" v-bind="{...internalCodeInputProps(forms[entity].createUpdate.data), ...validationProjection.fields.internal_code.attrs}" title="Código interno" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.internal_code" :disabled="isSaving" data-validation-field="internal_code">
                                <template #action><button type="button" class="fg-link" :disabled="isSaving" :title="MODULE.texts.form.generateCodeTooltip" @click="generateCodeAction($event)">Generar</button></template>
                            </InternalCodeInput>
                            <InputNumber v-model="forms[entity].createUpdate.data.estimated_duration_minutes" :title="MODULE.texts.form.estimatedDuration" :decimals="0" v-bind="numericInputValidation(validationProjection.fields.estimated_duration_minutes)" :help="validationProjection.fields.estimated_duration_minutes.rule?.messages.max" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.estimated_duration_minutes" :disabled="isSaving" data-validation-field="estimated_duration_minutes">
                                <template #inputGroupAppend><span class="fg-field__prefix">min</span></template>
                            </InputNumber>
                        </div>
                        <InputText v-model="forms[entity].createUpdate.data.name" :title="MODULE.texts.form.name" :placeholder="placeholders.names.service" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.name" :disabled="isSaving || !validationProjection.ready" v-bind="validationProjection.fields.name.attrs" data-validation-field="name"/>
                        <div class="fg-grid">
                            <InputNumber v-model="forms[entity].createUpdate.data.price" :title="MODULE.texts.form.price" v-bind="numericInputValidation(validationProjection.fields.price)" :placeholder="placeholders.price" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.price" :disabled="isSaving" data-validation-field="price">
                                <template #inputGroupPrepend><span class="fg-field__prefix">{{ forms[entity].createUpdate.data.currency?.data?.sign }}</span></template>
                            </InputNumber>
                            <FgField label="Estado" :required="validationProjection.fields.status.required" :error="forms[entity].createUpdate.errors?.status" data-validation-field="status">
                                <FgSelect v-model="forms[entity].createUpdate.data.status" :options="statuses" :disabled="isSaving" :clearable="false" :searchable="false"/>
                            </FgField>
                        </div>
                        <CatalogTaxFields v-model:price-includes-tax="forms[entity].createUpdate.data.price_includes_tax" v-model:igv-exempt="forms[entity].createUpdate.data.igv_exempt" :disabled="isSaving"/>
                        <FgField label="Categorías" :error="forms[entity].createUpdate.errors?.categories" data-validation-field="categories">
                            <template #action><AddCategory :internal-code-prefix="internalCodePrefixes.category" :validation-contract="options.reference_validation?.category" :reload-validation="reloadReferenceValidation" :disabled="isSaving" @created="handleCategoryCreated"/></template>
                            <FgSelect v-model="forms[entity].createUpdate.data.categories" :options="categories" :disabled="isSaving" multiple :placeholder="placeholders.categories">
                                <template #no-options><span>No hay categorías disponibles.</span></template>
                            </FgSelect>
                        </FgField>
                        <details class="fg-disclosure" :open="Boolean(forms[entity].createUpdate.errors?.description || forms[entity].createUpdate.errors?.min_price || forms[entity].createUpdate.errors?.max_price)">
                            <summary><span>Descripción y límites de precio</span><span class="fg-chevron" aria-hidden="true"/></summary>
                            <div class="fg-stack">
                                <InputTextArea v-model="forms[entity].createUpdate.data.description" :title="MODULE.texts.form.description" :placeholder="placeholders.optional" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.description" :disabled="isSaving || !validationProjection.ready" v-bind="validationProjection.fields.description.attrs" data-validation-field="description"/>
                                <div class="fg-grid">
                                    <InputNumber v-model="forms[entity].createUpdate.data.min_price" :title="MODULE.texts.form.minPrice" v-bind="numericInputValidation(validationProjection.fields.min_price)" :placeholder="placeholders.minPrice" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.min_price" :disabled="isSaving" data-validation-field="min_price">
                                        <template #inputGroupPrepend><span class="fg-field__prefix">{{ forms[entity].createUpdate.data.currency?.data?.sign }}</span></template>
                                    </InputNumber>
                                    <InputNumber v-model="forms[entity].createUpdate.data.max_price" :title="MODULE.texts.form.maxPrice" v-bind="numericInputValidation(validationProjection.fields.max_price)" :placeholder="placeholders.maxPrice" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.max_price" :disabled="isSaving" data-validation-field="max_price">
                                        <template #inputGroupPrepend><span class="fg-field__prefix">{{ forms[entity].createUpdate.data.currency?.data?.sign }}</span></template>
                                    </InputNumber>
                                </div>
                            </div>
                        </details>
                    </section>
                    <section v-show="activeFormTab === 'images'" id="service-tab-images" aria-labelledby="service-tab-trigger-images" role="tabpanel" class="fg-stack">
                        <CatalogImageLinks :original-value="originalImageUrls" v-model="forms[entity].createUpdate.data.image_urls" :maximum="options.catalog_image_limit" :validation="options.catalog_image_validation" :disabled="isSaving" :errors="forms[entity].createUpdate.errors"/>
                    </section>
                    <section v-show="activeFormTab === 'configuration'" id="service-tab-configuration" aria-labelledby="service-tab-trigger-configuration" role="tabpanel" class="fg-stack">
                        <CatalogVisibilityFields id-prefix="service" item-label="servicio" v-model:published="forms[entity].createUpdate.data.see_my_web" v-model:show-price="forms[entity].createUpdate.data.see_my_web_price" :disabled="isSaving"/>
                        <div class="fg-section-divider"/>
                        <p>Vigencia y comisión</p>
                        <InputDate v-model="forms[entity].createUpdate.data.expires_at" :title="MODULE.texts.form.expiresAt" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.expires_at" :disabled="isSaving" data-validation-field="expires_at"/>
                        <div class="fg-grid">
                            <FgField :label="MODULE.texts.form.commissionType" :error="forms[entity].createUpdate.errors?.commission_type" help="La comisión es interna y no cambia el precio que paga el cliente." data-validation-field="commission_type">
                                <FgSelect v-model="forms[entity].createUpdate.data.commission_type" :options="commissionTypeOptions" :disabled="isSaving" :clearable="false" :searchable="false" @update:modelValue="resetCatalogCommission(forms[entity].createUpdate)"/>
                            </FgField>
                            <CommissionValueInput v-model="forms[entity].createUpdate.data.commission_value" :commission-type="forms[entity].createUpdate.data.commission_type?.code" :currency-sign="forms[entity].createUpdate.data.currency?.data?.sign" :title="MODULE.texts.form.commissionValue" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.commission_value" :disabled="isSaving" data-validation-field="commission_value"/>
                        </div>
                        <div class="fg-section-divider"/>
                        <p>Cupos</p>
                        <label class="fg-check"><input v-model="forms[entity].createUpdate.data.capacity_control_enabled" type="checkbox" :disabled="isSaving" @change="delete forms[entity].createUpdate.errors.capacity_limit"/><span>Limitar cupos</span></label>
                        <div class="fg-grid">
                            <InputNumber v-model="forms[entity].createUpdate.data.capacity_limit" :title="MODULE.texts.form.capacityLimit" v-bind="numericInputValidation(validationProjection.fields.capacity_limit)" :is-required="forms[entity].createUpdate.data.capacity_control_enabled" :disabled="isSaving || !forms[entity].createUpdate.data.capacity_control_enabled" :decimals="0" :help="forms[entity].createUpdate.data.capacity_control_enabled ? validationProjection.fields.capacity_limit.rule?.messages.max : null" has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.capacity_limit" data-validation-field="capacity_limit"/>
                        </div>
                    </section>
                </form>
            </div>
        </template>
    </FormModal>
</template>

<script>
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
import {downloadCatalogList} from "@System/Components/Catalogs/downloadCatalogList.js";
import {ALL_CATALOG_STATUSES} from "@System/Components/Catalogs/catalogFilterOptions.js";
import CatalogVisibilityFields from "@System/Components/Catalogs/CatalogVisibilityFields.vue";
import CatalogTaxFields from "@System/Components/Catalogs/CatalogTaxFields.vue";
import {catalogFormPlaceholders} from "@System/Components/Catalogs/catalogFormPlaceholders.js";
import CatalogPriceCell from "@System/Components/Catalogs/CatalogPriceCell.vue";
import CatalogRowIdentity from "@System/Components/Catalogs/CatalogRowIdentity.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import { initCrudModule } from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import InternalCodePrefixMixin from "@System/Mixins/InternalCodePrefixMixin.js";
import InternalCodeInput from "@System/Components/Catalogs/InternalCodeInput.vue";
import InternalCodeValue from "@System/Components/Catalogs/InternalCodeValue.vue";
import CommissionValueInput from "@System/Components/Catalogs/CommissionValueInput.vue";
import {resetCatalogCommission, validateCatalogCommission} from "@System/Components/Catalogs/catalogFormValidation.js";
import {numericInputValidation, serviceValidationProjection} from "@System/Components/Catalogs/productServiceValidation.js";
import FormModal from "@System/Components/Generics/FormModal.vue";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import AddCategory from "@System/Components/Catalogs/AddCategory.vue";
import OfferingImportModal from "@System/Components/Catalogs/Offerings/OfferingImportModal.vue";
import {capacityLabel} from "@System/Components/Catalogs/Offerings/capacityLabel.js";
import {commissionLabel} from "@System/Components/Catalogs/Offerings/commissionLabel.js";
import {upsertCatalogOption} from "@System/Helpers/CatalogReferenceOptions.js";

const FORM_TABS = [
    {id: "general", label: "Servicio", description: "Datos y precios", icon: "fa-solid fa-hand-holding-heart", fields: ["internal_code", "name", "estimated_duration_minutes", "price", "min_price", "max_price", "status", "igv_exempt", "price_includes_tax", "description", "categories"]},
    {id: "images", label: "Imágenes", description: "Enlaces y portada", icon: "fa-solid fa-image", fields: ["image_urls"]},
    {id: "configuration", label: "Configuración", description: "Visibilidad y vigencia", icon: "fa-solid fa-sliders", fields: ["expires_at", "commission_type", "commission_value", "capacity_control_enabled", "capacity_limit", "see_my_web", "see_my_web_price"]}
];

const MODULE_CONFIG = {
    entity: "services",
    menuId: "menu-items-services",
    pageTitle: "Servicios",
    pageTitleSingular: "Servicio",
    internalCodeEntity: "service",
    breadcrumbParent: "Catálogo comercial",
    perPage: 10
};

const FORM_FIELDS = {
    image_urls: [],
    internal_code: "",
    name: "",
    description: "",
    price: "",
    price_includes_tax: true,
    igv_exempt: false,
    min_price: "",
    max_price: "",
    estimated_duration_minutes: "",
    capacity_control_enabled: false,
    capacity_limit: "",
    commission_type: null,
    commission_value: "",
    expires_at: "",
    currency: null,
    categories: [],
    see_my_web: false,
    see_my_web_price: false,
    status: null
};

const FORM_FIELD_CONFIG = {
    internal_code: {trim: false},
    name: {trim: true},
    description: {normalize: true},
    price: {toNumber: true, minValue: 0},
    price_includes_tax: {toBoolean: true},
    igv_exempt: {toBoolean: true},
    min_price: {toNumber: true, minValue: 0},
    max_price: {toNumber: true, minValue: 0},
    estimated_duration_minutes: {toNumber: true, minValue: 1},
    capacity_control_enabled: {toBoolean: true},
    capacity_limit: {toNumber: true, minValue: 1},
    commission_type: {getCode: true},
    commission_value: {toNumber: true, minValue: 0},
    expires_at: {normalize: true},
    currency: {mapToField: "currency_id"},
    categories: {getArray: {mapTo: "category_id"}},
    see_my_web: {toBoolean: true},
    see_my_web_price: {toBoolean: true},
    status: {getCode: true}
};

const ERROR_LABELS = {
    image_urls: "Imágenes",
    "image_urls.*": "Enlace de imagen",
    internal_code: "Código interno",
    name: "Nombre",
    description: "Descripción",
    price: "Precio de venta",
    price_includes_tax: "Precio incluye IGV",
    igv_exempt: "IGV exonerado",
    min_price: "Precio mínimo",
    max_price: "Precio máximo",
    estimated_duration_minutes: "Duración estimada",
    capacity_control_enabled: "Control de cupos",
    capacity_limit: "Cupos disponibles",
    commission_type: "Tipo de comisión",
    commission_value: "Valor de comisión",
    expires_at: "Disponible hasta",
    currency: "Moneda",
    categories: "Categorías",
    see_my_web: "Visualizar en mi página",
    see_my_web_price: "Visualizar precio",
    status: "Estado"
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "internal_code", label: "Código interno"},
    {code: "name", label: "Nombre"},
    {code: "description", label: "Descripción"},
    {code: "price", label: "Precio de venta"}
];

const TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar servicio",
        edit: "Editar servicio",
        import: "Importar servicios",
        download: "Descargar listado en Excel"
    },
    form: {
        internalCode: "Código interno",
        name: "Nombre",
        description: "Descripción comercial",
        price: "Precio de venta",
        minPrice: "Precio mínimo",
        maxPrice: "Precio máximo",
        estimatedDuration: "Duración estimada",
        capacityControl: "Control de cupos",
        capacityLimit: "Cantidad de cupos",
        commissionType: "Tipo de comisión",
        commissionValue: "Valor de comisión",
        expiresAt: "Disponible hasta",
        currency: "Moneda",
        categories: "Categorías",
        status: "Estado",
        visibility: "Visibilidad web",
        seeMyWeb: "Visualizar en mi página",
        seeMyWebPrice: "Visualizar precio",
        generateCodeTooltip: "Generar aleatoriamente"
    },
    modal: {
        store: "Agregar servicio",
        update: "Editar servicio"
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
    name: "ServicesMain",
    mixins: [EntityFormFeedback, LatestListRequestMixin, InternalCodePrefixMixin],
    components: {CatalogImageLinks,
        CatalogRowIdentity,
        FgSelect,
        FgField,
        FgCatalogList,
        CatalogPriceCell,
        CatalogVisibilityFields,
        CatalogTaxFields,
        InternalCodeInput,
        CommissionValueInput,
        FormModal,
        SectionNavigation,
        TableActionsDropdown,
        AddCategory,
        OfferingImportModal,
        InternalCodeValue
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
            loadingValidation: false,
            originalImageUrls: [],
            isExporting: false,
            listFailed: false,
            listError: "",
            listRequestLink: null,
            sortDirection: "asc",
            initialLoading: true,
            activeFormTab: FORM_TABS[0].id,
            placeholders: catalogFormPlaceholders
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
        resetCatalogCommission,
        numericInputValidation,
        async reloadValidation() {
            if(this.loadingValidation) return false;
            this.loadingValidation = true;
            try {
                const result = await Requests.get({route: this.routeActions.initParams, data: {page: "main"}, showAlert: false});
                if(!Requests.valid({result}) || !result.data?.config) return false;
                const {validation, reference_validation, catalog_image_validation, catalog_image_limit} = result.data.config;
                Object.assign(this.options, {validation, reference_validation, catalog_image_validation, catalog_image_limit});
                return true;
            } finally {
                this.loadingValidation = false;
            }
        },
        async reloadReferenceValidation(resource) {
            return await this.reloadValidation() ? this.options.reference_validation?.[resource] : null;
        },
        async initParams() {

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert: true
            });

            if(response?.data?.config) {

                this.options.categories = response.data.config.categories;
                this.options.currencies = response.data.config.currencies;
                this.options.statuses   = response.data.config.statuses;
                this.options.internal_code_prefixes = response.data.config.internal_code_prefixes ?? {};
                this.options.catalog_image_limit = response.data.config.catalog_image_limit ?? 10;
                this.options.catalog_image_validation = response.data.config.catalog_image_validation;
                this.options.validation = response.data.config.validation;
                this.options.reference_validation = response.data.config.reference_validation;
                this.options.import_validation = response.data.config.import_validation;

            }

            return Requests.valid({result: response});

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

            return {filter_by: filters.filter_by?.code, word: filters.word, ...(filters.status?.code ? {status: filters.status.code} : {}), sort_direction: this.sortDirection};

        },
        async downloadRecords() {
            if(this.isExporting) return;
            this.isExporting = true;
            try {
                await downloadCatalogList({
                    resource: "servicios",
                    route: this.routeActions.export,
                    filters: this.getListFilters(),
                    fileName: "servicios.xlsx"
                });
            } finally {
                this.isExporting = false;
            }
        },
        openImportModal() {

            Alerts.tooltips({show: false});
            this.$refs.importModal?.open();

        },
        // Forms
        openModal(record = null) {

            const entityForms = this.forms[this.entity].createUpdate;

            entityForms.errors = {};
            Forms.clearFormData(entityForms.data, this.MODULE.formFields);
            this.activeFormTab = FORM_TABS[0].id;

            if(this.isDefined(record)) {

                // Map record data to form
                const currencyOption = this.currencies.find(e => e.code === record?.currency_id),
                      categoryItems  = (record?.category_items ?? []).map(e => e?.category_id),
                      statusOption   = this.statuses.find(e => e.code === record?.status);

                entityForms.data.image_urls       = normalizeCatalogImageUrls(record.image_urls);
                entityForms.data.id               = record.id;
                entityForms.data.internal_code    = this.setEditableInternalCode(record.internal_code);
                entityForms.data.name             = record.name;
                entityForms.data.description      = record.description;
                entityForms.data.price            = record.price;
                entityForms.data.price_includes_tax = Boolean(record.price_includes_tax ?? true) && !Boolean(record.igv_exempt ?? false);
                entityForms.data.igv_exempt       = Boolean(record.igv_exempt ?? false);
                entityForms.data.min_price        = record.min_price;
                entityForms.data.max_price        = record.max_price;
                entityForms.data.estimated_duration_minutes = record.estimated_duration_minutes;
                entityForms.data.capacity_control_enabled = Boolean(record.capacity_control_enabled ?? false);
                entityForms.data.capacity_limit = record.capacity_limit ?? "";
                entityForms.data.commission_type  = this.commissionTypeOptions.find(e => e.code === (record.commission_type || "none")) ?? this.commissionTypeOptions[0];
                entityForms.data.commission_value = entityForms.data.commission_type.code === "none" ? "" : record.commission_value;
                entityForms.data.expires_at       = record.expires_at ? String(record.expires_at).slice(0, 10) : "";
                entityForms.data.currency         = currencyOption;
                entityForms.data.categories       = this.categories.filter(e => categoryItems.includes(e.code));
                entityForms.data.see_my_web       = Boolean(record.see_my_web ?? false);
                entityForms.data.see_my_web_price = Boolean(record.see_my_web_price ?? false);
                entityForms.data.status           = statusOption;

            }else {

                // Set defaults for new record
                entityForms.data.internal_code = this.setEditableInternalCode(this.generateCode({length: 7}), true);
                entityForms.data.currency      = this.currencies.length > 0 ? this.currencies[0] : null;
                entityForms.data.price_includes_tax = true;
                entityForms.data.igv_exempt = false;
                entityForms.data.capacity_control_enabled = false;
                entityForms.data.capacity_limit = "";
                entityForms.data.commission_type = this.commissionTypeOptions[0];
                entityForms.data.commission_value = "";
                entityForms.data.expires_at = "";
                entityForms.data.status        = this.statuses.length > 0 ? this.statuses[0] : null;

            }

            this.originalImageUrls = normalizeCatalogImageUrls(entityForms.data.image_urls);
            Alerts.modals({type: "show", id: entityForms.extras.modals.default.id});
            this.$nextTick(() => Alerts.tooltips({}));

        },
        generateCodeAction(event) {

            this.forms[this.entity].createUpdate.data.internal_code = this.generateCode({length: 7});

            Alerts.toastrs({type: "success", subtitle: "Código interno generado correctamente."});
            Alerts.dismissTooltip(event?.currentTarget);

        },
        handleCategoryCreated({record}) {

            upsertCatalogOption(this.options, "categories", record);

        },
        async saveEntity() {

            if(this.isSaving || this.validationProjection?.ready === false) return;

            const entityForms = this.forms[this.entity].createUpdate;
            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando servicio…");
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
                if(preparedData.igv_exempt) preparedData.price_includes_tax = false;
                if(!preparedData.capacity_control_enabled) preparedData.capacity_limit = null;
                if(!preparedData.see_my_web) preparedData.see_my_web_price = false;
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
                        title: isUpdate ? "Cambios guardados" : "Servicio guardado",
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

            const values = this.validationProjection?.normalize
                ? this.validationProjection.normalize({...formData, ...this.internalCodePayload(formData.internal_code)})
                : {...formData};
            if(!values.capacity_control_enabled) values.capacity_limit = null;
            const result = Forms.validateFormData(values, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

            // Custom validation for price ranges (only if price is valid)
            if(!result.errors.price) {

                const minPrice = Utils.normalizeNumber(formData.min_price);
                const maxPrice = Utils.normalizeNumber(formData.max_price);
                const price    = Utils.normalizeNumber(formData.price);

                if(minPrice > 0 && maxPrice > 0) {

                    if(maxPrice < minPrice) {

                        if(!result.errors.max_price) result.errors.max_price = [];

                        result.errors.max_price.push(`${this.MODULE.errorLabels.max_price}: Debe ser mayor o igual al precio mínimo`);
                        result.bool = false;

                    }else if(price < minPrice || price > maxPrice) {

                        if(!result.errors.price) result.errors.price = [];

                        result.errors.price.push(`${this.MODULE.errorLabels.price}: Debe estar entre ${minPrice} y ${maxPrice}`);
                        result.bool = false;

                    }

                }else if(minPrice > 0 && price < minPrice) {

                    if(!result.errors.price) result.errors.price = [];

                    result.errors.price.push(`${this.MODULE.errorLabels.price}: Debe ser mayor o igual al precio mínimo`);
                    result.bool = false;

                }else if(maxPrice > 0 && price > maxPrice) {

                    if(!result.errors.price) result.errors.price = [];

                    result.errors.price.push(`${this.MODULE.errorLabels.price}: Debe ser menor o igual al precio máximo`);
                    result.bool = false;

                }

            }

            formData.image_urls = normalizeCatalogImageUrls(formData.image_urls);
            if(!this.isUpdate || catalogImagesChanged(formData.image_urls, this.originalImageUrls)) {
                Object.assign(result.errors, validateCatalogImageUrls(formData.image_urls, this.options?.catalog_image_limit, this.options?.catalog_image_validation));
            }
            if(Object.keys(result.errors).length) result.bool = false;
            validateCatalogCommission(result, formData);
            if(values.capacity_control_enabled && !result.errors.capacity_limit && (values.capacity_limit == null || values.capacity_limit === "")) {
                result.errors.capacity_limit = [this.validationProjection.fields.capacity_limit.rule.messages.required];
                result.bool = false;
            }

            return result;

        },
        // Others
        isDefined(value) {

            return Utils.isDefined({value});

        },
        generateCode({length}) {

            return Utils.generateCode({length});

        },
        serviceDurationLabel(record) {

            const minutes = Number(record?.estimated_duration_minutes || 0);

            if(minutes <= 0) return "No definida";
            if(minutes < 60) return `${minutes} min`;

            const hours = Math.floor(minutes / 60);
            const rest = minutes % 60;

            return rest > 0 ? `${hours} h ${rest} min` : `${hours} h`;

        },
        commissionLabel,
        capacityLabel,
        focusFirstErrorTab(errors = {}) {

            const fields = Object.keys(errors);

            const tab = FORM_TABS.find(item => item.fields.some(field =>
                fields.some(errorField => errorField === field || errorField.startsWith(`${field}.`))
            ));

            if(tab) this.activeFormTab = tab.id;

        },
        tabHasErrors(tabId) {

            const tab = FORM_TABS.find(item => item.id === tabId);
            const errors = this.forms[this.entity].createUpdate.errors ?? {};

            return tab?.fields.some(field =>
                Object.keys(errors).some(errorField => errorField === field || errorField.startsWith(`${field}.`))
            ) ?? false;

        },
    },
    computed: {
        hasListCursor() { return hasCatalogCursor(this.listRequestLink); },
        formTabs() {

            return FORM_TABS;

        },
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
        categories() {

            return (this.options?.categories?.records ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        currencies() {

            return (this.options?.currencies?.records ?? []).map(e => ({code: e.id, label: e.plural_name, data: e}));

        },
        statuses() {

            return (this.options?.statuses ?? []).map(e => ({code: e.code, label: e.label}));

        },
        statusFilterOptions() {
            return [ALL_CATALOG_STATUSES, ...this.statuses];
        },
        filterStatusValue: {
            get() { return this.entityList.filters.status || this.statusFilterOptions[0]; },
            set(value) { this.entityList.filters.status = value || this.statusFilterOptions[0]; }
        },
        commissionTypeOptions() {

            return [
                {code: "none", label: "Sin comisión"},
                {code: "percentage", label: "Porcentaje"},
                {code: "fixed", label: "Monto fijo por unidad"}
            ];

        },
        isUpdate() {

            return this.isDefined(this.forms[this.entity].createUpdate.data.id);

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

        },
        validationRules() {
            return this.validationProjection.rules;
        },
        validationProjection() {
            return serviceValidationProjection(this.options?.validation);
        }
    }
};
</script>

<style scoped>
</style>
