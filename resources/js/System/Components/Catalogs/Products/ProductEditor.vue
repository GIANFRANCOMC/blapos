<template>

<FormModal :modal-id="modalId" :title="isUpdate ? 'Editar producto' : 'Agregar producto'"
        :modal-class="'fg-modal--editor'" modal-size="modal-lg"
        :close-disabled="isSaving" :submit-disabled="isSaving || !validationProjection.ready || productForm.data.inventory.length === 0" :submit-button-text="submitButtonText" @submit="saveEntity">
        <template #body>
            <div v-if="!validationProjection.ready" class="fg-notice fg-notice--danger" role="status">
                <p>{{ validationProjection.error }}</p>
                <button type="button" class="fg-button fg-button--secondary" :disabled="loadingValidation" @click="reloadValidation()">Actualizar validación</button>
            </div>
            <div class="fg-editor">
                <SectionNavigation v-model="activeFormTab" :tabs="formTabs" :has-errors="tabHasErrors" :id-prefix="modalId" :controls-prefix="modalId" label="Secciones del producto"/>
                <form ref="validationForm" class="fg-editor__panel" @submit.prevent="saveEntity">
                    <section v-show="activeFormTab === 'general'" :id="modalId + '-tab-general'" :aria-labelledby="modalId + '-tab-trigger-general'" role="tabpanel" class="fg-stack">
                        <div class="fg-section-heading"><h3 class="fg-section-title">Datos del producto</h3><span class="fg-help"><span class="fg-required">*</span> Obligatorios</span></div>
                        <div class="fg-grid">
                            <InternalCodeInput data-validation-field="internal_code" v-model="productForm.data.internal_code" v-bind="{...internalCodeInputProps(productForm.data), ...validationProjection.fields.internal_code.attrs}" title="Código interno" has-text-bottom :text-bottom-info="productForm.errors?.internal_code" :disabled="isSaving || !validationProjection.ready">
                                <template #action><button class="fg-link" type="button" :disabled="isSaving" :title="MODULE.texts.form.generateInternalCodeTooltip" @click="generateInternalCode($event)">Generar</button></template>
                            </InternalCodeInput>
                            <InputText data-validation-field="barcode" v-model="productForm.data.barcode" v-bind="validationProjection.fields.barcode.attrs" title="Código de barras" no-whitespace has-text-bottom :text-bottom-info="productForm.errors?.barcode" :disabled="isSaving || !validationProjection.ready">
                                <template #default><button class="fg-link" type="button" :disabled="isSaving" :title="MODULE.texts.form.generateBarcodeTooltip" @click="generateBarcode($event)">Generar</button></template>
                            </InputText>
                        </div>
                        <InputText data-validation-field="name" v-model="productForm.data.name" v-bind="validationProjection.fields.name.attrs" title="Nombre del producto" :placeholder="placeholders.names.product" has-text-bottom :text-bottom-info="productForm.errors?.name" :disabled="isSaving || !validationProjection.ready"/>
                        <div class="fg-grid fg-grid--price">
                            <InputNumber data-validation-field="price" v-model="productForm.data.price" v-bind="numericInputValidation(validationProjection.fields.price)" title="Precio de venta" :placeholder="placeholders.price" has-text-bottom :text-bottom-info="productForm.errors?.price" :disabled="isSaving">
                                <template #inputGroupPrepend><span class="fg-field__prefix">{{ currencySign }}</span></template>
                            </InputNumber>
                            <FgField data-validation-field="currency" label="Moneda" :required="validationProjection.fields.currency.required" :input-id="modalId + '-currency'" :error="productForm.errors?.currency || productForm.errors?.currency_id">
                                <FgSelect :input-id="modalId + '-currency'" v-model="productForm.data.currency" :options="currencies" class="fg-select" :clearable="false" :searchable="false" :disabled="isSaving"/>
                            </FgField>
                            <FgField data-validation-field="status" label="Estado" :required="validationProjection.fields.status.required" :input-id="modalId + '-status'" :error="productForm.errors?.status">
                                <FgSelect :input-id="modalId + '-status'" v-model="productForm.data.status" :options="statuses" class="fg-select" :clearable="false" :searchable="false" :disabled="isSaving"/>
                            </FgField>
                        </div>
                        <CatalogTaxFields v-model:price-includes-tax="productForm.data.price_includes_tax" v-model:igv-exempt="productForm.data.igv_exempt" :disabled="isSaving" :errors="productForm.errors"/>
                        <div class="fg-grid">
                            <FgField data-validation-field="categories" label="Categorías" :input-id="modalId + '-categories'" :error="productForm.errors?.categories">
                                <template #action><AddCategory :internal-code-prefix="internalCodePrefixes.category" :validation-contract="options.reference_validation?.category" :reload-validation="reloadReferenceValidation" :disabled="isSaving" @created="handleCategoryCreated"/></template>
                                <FgSelect :input-id="modalId + '-categories'" v-model="productForm.data.categories" :options="categories" class="fg-select" multiple :disabled="isSaving" :placeholder="placeholders.categories">
                                    <template #no-options><span>No hay categorías disponibles.</span></template>
                                </FgSelect>
                            </FgField>
                            <FgField data-validation-field="brand" label="Marca" :input-id="modalId + '-brand'" :error="productForm.errors?.brand || productForm.errors?.brand_id">
                                <template #action><AddBrand :internal-code-prefix="internalCodePrefixes.brand" :validation-contract="options.reference_validation?.brand" :reload-validation="reloadReferenceValidation" :disabled="isSaving" @created="handleBrandCreated"/></template>
                                <FgSelect :input-id="modalId + '-brand'" v-model="productForm.data.brand" :options="brands" class="fg-select" :disabled="isSaving" placeholder="Selecciona una marca">
                                    <template #no-options><span>No hay marcas disponibles.</span></template>
                                </FgSelect>
                            </FgField>
                        </div>
                        <details class="fg-disclosure" :open="detailsOpen" @toggle="detailsOpen = $event.target.open">
                            <summary><span><span>Descripción y límites de precio</span><small class="fg-help">{{ productForm.data.description || productForm.data.min_price || productForm.data.max_price ? 'Configurado' : 'Opcional · Sin configurar' }}</small></span><span class="fg-chevron" aria-hidden="true"></span></summary>
                            <div class="fg-stack">
                                <InputTextArea data-validation-field="description" v-model="productForm.data.description" v-bind="validationProjection.fields.description.attrs" title="Descripción comercial" :placeholder="placeholders.optional" has-text-bottom :text-bottom-info="productForm.errors?.description" :disabled="isSaving || !validationProjection.ready"/>
                                <div class="fg-grid">
                                    <InputNumber data-validation-field="min_price" v-model="productForm.data.min_price" v-bind="numericInputValidation(validationProjection.fields.min_price)" title="Precio mínimo" :placeholder="placeholders.minPrice" has-text-bottom :text-bottom-info="productForm.errors?.min_price" :disabled="isSaving"><template #inputGroupPrepend><span class="fg-field__prefix">{{ currencySign }}</span></template></InputNumber>
                                    <InputNumber data-validation-field="max_price" v-model="productForm.data.max_price" v-bind="numericInputValidation(validationProjection.fields.max_price)" title="Precio máximo" :placeholder="placeholders.maxPrice" has-text-bottom :text-bottom-info="productForm.errors?.max_price" :disabled="isSaving"><template #inputGroupPrepend><span class="fg-field__prefix">{{ currencySign }}</span></template></InputNumber>
                                </div>
                            </div>
                        </details>
                    </section>
                    <section v-show="activeFormTab === 'images'" :id="modalId + '-tab-images'" :aria-labelledby="modalId + '-tab-trigger-images'" role="tabpanel" class="fg-stack">
                        <CatalogImageLinks :original-value="originalImageUrls" v-model="productForm.data.image_urls" :maximum="options.catalog_image_limit" :validation="options.catalog_image_validation" :disabled="isSaving" :errors="productForm.errors"/>
                    </section>
                    <section v-show="activeFormTab === 'inventory'" :id="modalId + '-tab-inventory'" :aria-labelledby="modalId + '-tab-trigger-inventory'" role="tabpanel" class="fg-stack">
                        <h3 class="fg-section-title">Stock por almacén</h3>
                        <div class="fg-product-summary"><strong class="fg-section-title">{{ productName || 'Producto sin nombre' }}</strong><span class="fg-help">{{ productForm.data.inventory.length }} almacenes</span></div>
                        <div data-validation-field="inventory" class="fg-stack" tabindex="-1">
                            <div v-if="productForm.errors?.inventory" class="fg-notice fg-notice--danger" role="alert">{{ firstError(productForm.errors.inventory) }}</div>
                            <ProductWarehouseInventory v-if="productForm.data.inventory.length" v-model:rows="productForm.data.inventory" :validation-fields="validationProjection.fields" mode="edit" :is-update="isUpdate" :disabled="isSaving" :measurement-unit="measurementUnit" :errors="productForm.errors"/>
                            <FgEmptyState illustration="locations" v-else title="No hay almacenes activos" description="Crea una sucursal con almacén antes de registrar productos."/>
                        </div>
                        <p class="fg-help">{{ isUpdate ? 'El stock actual se modifica desde Inventario. Aquí puedes ajustar el stock mínimo.' : 'Indica las existencias iniciales y el stock mínimo de cada almacén.' }}</p>
                    </section>
                    <section v-show="activeFormTab === 'configuration'" :id="modalId + '-tab-configuration'" :aria-labelledby="modalId + '-tab-trigger-configuration'" role="tabpanel" class="fg-stack">
                        <CatalogVisibilityFields :id-prefix="modalId" item-label="producto" v-model:published="productForm.data.see_my_web" v-model:show-price="productForm.data.see_my_web_price" :disabled="isSaving" :errors="productForm.errors"/>
                        <div class="fg-section-divider"/>
                        <p>Vigencia y comisión</p>
                        <InputDate data-validation-field="expires_at" v-model="productForm.data.expires_at" title="Disponible hasta" :min="validationProjection.fields.expires_at.attrs.min" :help="expiryHelp" has-text-bottom :text-bottom-info="productForm.errors?.expires_at" :disabled="isSaving"/>
                        <div class="fg-grid">
                            <FgField data-validation-field="commission_type" label="Comisión" :required="validationProjection.fields.commission_type.required" :input-id="modalId + '-commission'" :error="productForm.errors?.commission_type" help="La comisión es interna y no cambia el precio que paga el cliente.">
                                <FgSelect :input-id="modalId + '-commission'" v-model="productForm.data.commission_type" :options="commissionTypeOptions" :reduce="option => option.code" class="fg-select" :clearable="false" :searchable="false" :disabled="isSaving" @update:modelValue="resetCatalogCommission(productForm)"/>
                            </FgField>
                            <CommissionValueInput data-validation-field="commission_value" v-model="productForm.data.commission_value" :commission-type="productForm.data.commission_type" :currency-sign="currencySign" :disabled="isSaving" title="Valor de comisión" has-text-bottom :text-bottom-info="productForm.errors?.commission_value"/>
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
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {productToday} from "./productDate.js";
import {numericInputValidation, productValidationProjection} from "../productServiceValidation.js";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import {showFormValidationDialog} from "@System/Helpers/FormValidationDialog.js";
import {focusValidationField, getValidationIssues, validationField} from "@/Shared/ValidationFeedback.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import InputTextArea from "@System/Components/InputTextArea.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import {initCrudModule} from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import {validateField} from "@System/Helpers/ValidationHelpers.js";
import AddBrand from "@System/Components/Catalogs/AddBrand.vue";
import AddCategory from "@System/Components/Catalogs/AddCategory.vue";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import ProductWarehouseInventory from "./ProductWarehouseInventory.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import InputText from "@System/Components/InputText.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputDate from "@System/Components/InputDate.vue";
import InternalCodePrefixMixin from "@System/Mixins/InternalCodePrefixMixin.js";
import InternalCodeInput from "@System/Components/Catalogs/InternalCodeInput.vue";
import CatalogTaxFields from "@System/Components/Catalogs/CatalogTaxFields.vue";
import CatalogVisibilityFields from "@System/Components/Catalogs/CatalogVisibilityFields.vue";
import {catalogFormPlaceholders} from "@System/Components/Catalogs/catalogFormPlaceholders.js";
import CommissionValueInput from "@System/Components/Catalogs/CommissionValueInput.vue";
import {resetCatalogCommission, validateCatalogCommission} from "@System/Components/Catalogs/catalogFormValidation.js";
import {upsertCatalogOption} from "@System/Helpers/CatalogReferenceOptions.js";
import {FORM_TABS, FORM_FIELDS, FORM_FIELD_CONFIG, ERROR_LABELS, PRODUCT_TEXTS, generateEan13, isValidEan13} from "./productFormConfig.js";

const MODULE = {
    config: {entity: "products", internalCodeEntity: "product"},
    formFields: FORM_FIELDS,
    formFieldConfig: FORM_FIELD_CONFIG,
    errorLabels: ERROR_LABELS,
    texts: PRODUCT_TEXTS
};

let productEditorInstance = 0;

export default {
    name: "ProductEditor",
    mixins: [EntityFormFeedback, InternalCodePrefixMixin],
    components: {CatalogImageLinks,FgSelect,FgField, FgEmptyState, InputTextArea,
        InternalCodeInput,
        CatalogTaxFields,
        CatalogVisibilityFields,
        CommissionValueInput,
        AddBrand,
        AddCategory,
        SectionNavigation,
        ProductWarehouseInventory,
        FormModal,
        InputText,
        InputNumber,
        InputDate
    },
    emits: ["saved"],
    props: {
        initialOptions: {
            type: Object,
            default: () => ({})
        }
    },
    data() {

        const state = initCrudModule({
            entity: "products",
            pageTitle: "Productos",
            pageTitleSingular: "Producto"
        });

        state.forms.products.createUpdate.data = Forms.initFormData(Utils.cloneJson(FORM_FIELDS));
        state.forms.products.createUpdate.extras.modals.default.id += `-${++productEditorInstance}`;

        return {
            ...state,
            MODULE,
            placeholders: catalogFormPlaceholders,
            activeFormTab: FORM_TABS[0].id,
            loadingValidation: false,
            isSaving: false,
            originalImageUrls: [],
            detailsOpen: false,
            originalInventoryRows: [],
            measurementUnit: null,
            optionsLoaded: false
        };

    },
    mounted() {

        document.getElementById(this.productForm.extras.modals.default.id)?.addEventListener("hidden.bs.modal", this.resetProductForm);

    },
    beforeUnmount() {

        document.getElementById(this.productForm.extras.modals.default.id)?.removeEventListener("hidden.bs.modal", this.resetProductForm);
        Alerts.tooltips({show: false});

    },
    methods: {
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
        async ensureOptions() {

            if(this.optionsLoaded) {

                return true;

            }

            const available = this.initialOptions;

            if(available?.brands && available?.categories && available?.currencies && available?.warehouses && available?.statuses) {

                this.options = Utils.cloneJson(available);
                this.optionsLoaded = true;

                return true;

            }

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert: true
            });

            if(!Requests.valid({result: response})) {

                return false;

            }

            this.options = response.data?.config ?? {};
            this.optionsLoaded = true;

            return true;

        },
        getSelectOptionLabel(option) {

            return option?.label ?? option?.name ?? option?.value ?? "";

        },
        upsertReferenceOption(reference, record) {

            return upsertCatalogOption(this.options, reference, record);

        },
        handleBrandCreated({record}) {

            this.upsertReferenceOption("brands", record);

        },
        handleCategoryCreated({record}) {

            this.upsertReferenceOption("categories", record);

        },
        async openModal(record = null) {

            if(!await this.ensureOptions()) {

                return;

            }

            Alerts.tooltips({show: false});
            this.resetProductForm();
            const expiryMinimum = this.options.validation?.store?.fields?.expires_at?.minDate;
            if(!this.isDefined(record) && expiryMinimum && expiryMinimum !== productToday(this.options.timezone || "America/Lima")) {
                const updated = await this.reloadValidation();
                if(!updated) this.options.validation = {...this.options.validation, store: null};
            }

            if(this.isDefined(record)) {

                this.measurementUnit = record.measurement_unit ?? null;

                const categoryIds = (record.category_items ?? []).map(category => category.category_id);

                Object.assign(this.productForm.data, {
                    id: record.id,
                    internal_code: this.setEditableInternalCode(record.internal_code),
                    barcode: record.barcode,
                    name: record.name,
                    description: record.description,
                    image_urls: normalizeCatalogImageUrls(record.image_urls),
                    price: record.price,
                    price_includes_tax: Boolean(record.price_includes_tax ?? true) && !Boolean(record.igv_exempt ?? false),
                    igv_exempt: Boolean(record.igv_exempt ?? false),
                    expires_at: record.expires_at ? String(record.expires_at).slice(0, 10) : "",
                    commission_type: record.commission_type ?? (Number(record.commission_rate || 0) > 0 ? "percentage" : "none"),
                    commission_value: Number(record.commission_value ?? record.commission_rate ?? 0),
                    min_price: record.min_price,
                    max_price: record.max_price,
                    currency: this.currencies.find(currency => currency.code === record.currency_id) ?? null,
                    categories: this.categories.filter(category => categoryIds.includes(category.code)),
                    brand: this.resolveBrandOption(record),
                    see_my_web: Boolean(record.see_my_web),
                    see_my_web_price: Boolean(record.see_my_web && record.see_my_web_price),
                    status: this.statuses.find(status => status.code === record.status) ?? null
                });

            }else {

                Object.assign(this.productForm.data, {
                    internal_code: this.setEditableInternalCode(this.generateRandomCode(7), true),
                    barcode: generateEan13(),
                    currency: this.currencies[0] ?? null,
                    categories: [],
                    brand: null,
                    price_includes_tax: true,
                    igv_exempt: false,
                    expires_at: "",
                    commission_type: "none",
                    commission_value: "",
                    see_my_web: true,
                    see_my_web_price: false,
                    status: this.statuses[0] ?? null
                });

            }

            this.originalImageUrls = normalizeCatalogImageUrls(this.productForm.data.image_urls);
            this.originalInventoryRows = this.buildInventory(record);
            this.productForm.data.inventory = [...this.originalInventoryRows];

            if(this.productForm.data.commission_type === "none") {

                this.productForm.data.commission_value = "";

            }

            Alerts.modals({type: "show", id: this.productForm.extras.modals.default.id});
            this.$nextTick(() => Alerts.tooltips({}));

        },
        resetProductForm() {

            const form = this.forms[this.entity].createUpdate;

            form.data = Forms.initFormData(Utils.cloneJson(this.MODULE.formFields));
            form.errors = {};
            this.originalInventoryRows = [];
            this.measurementUnit = null;
            this.activeFormTab = FORM_TABS[0].id;
            this.detailsOpen = false;

        },
        buildInventory(record = null) {

            const warehouseItems = record?.warehouse_items ?? [];

            return this.warehouses.map(warehouse => {

                const warehouseItem = warehouseItems.find(item => Number(item.warehouse_id) === Number(warehouse.id));

                return {
                    warehouse_id: Number(warehouse.id),
                    branch_name: warehouse.branch?.name ?? "Sucursal",
                    warehouse_name: warehouse.name,
                    initial_stock: record ? Number(warehouseItem?.quantity ?? 0) : "",
                    minimum_stock: record && warehouseItem?.minimum_stock != null
                        ? Number(warehouseItem.minimum_stock)
                        : ""
                };

            });

        },
        resolveBrandOption(record) {

            const activeBrand = this.brands.find(brand => Number(brand.code) === Number(record?.brand_id));

            if(activeBrand) {

                return activeBrand;

            }

            if(!record?.brand) {

                return null;

            }

            return {
                code: record.brand.id,
                label: `${record.brand.name}${record.brand.status === "inactive" ? " (Inactiva)" : ""}`,
                data: record.brand
            };

        },
        generateInternalCode(event) {

            this.productForm.data.internal_code = this.generateRandomCode(7);
            Alerts.dismissTooltip(event?.currentTarget);

        },
        generateBarcode(event) {

            this.productForm.data.barcode = generateEan13();
            Alerts.dismissTooltip(event?.currentTarget);

        },
        resetCatalogCommission,
        async saveEntity() {

            if(this.isSaving || this.validationProjection?.ready === false) {

                return;

            }

            this.isSaving = true;
            let feedback;

            try {
                feedback = await this.beginEntityFeedback("Validando producto…");
                if(!feedback.active) return;
                this.productForm.errors = {};

                const formData = Utils.cloneJson(this.productForm.data);
                const validation = this.validateFormData(formData);

                if(!validation.bool) {

                    this.productForm.errors = validation.errors;
                    this.isSaving = false;
                    await this.focusFirstFieldWithErrors(feedback);
                    return;

                }

                const preparedData = Forms.prepareFormData(formData, this.MODULE.formFieldConfig);
                Object.assign(preparedData, this.internalCodePayload(preparedData.internal_code));
                if(preparedData.igv_exempt) {

                    preparedData.price_includes_tax = false;

                }

                if(!preparedData.see_my_web) {

                    preparedData.see_my_web_price = false;

                }

                if(preparedData.commission_type === "none") {

                    preparedData.commission_value = 0;

                }

                const id = preparedData.id;
                const isUpdate = this.isDefined(id);
                if(isUpdate && !catalogImagesChanged(preparedData.image_urls, this.originalImageUrls)) delete preparedData.image_urls;
                preparedData.inventory = preparedData.inventory.map(inventory => ({
                    warehouse_id: Number(inventory.warehouse_id),
                    ...(isUpdate ? {} : {
                        initial_stock: Number(inventory.initial_stock ?? 0)
                    }),
                    minimum_stock: Number(inventory.minimum_stock ?? 0)
                }));
                const requestMethod = isUpdate ? "patch" : "post";
                const route = this.routeActions[isUpdate ? "update" : "store"];

                const result = await Requests[requestMethod]({route, data: preparedData, id});

                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();

                    Alerts.modals({type: "hide", id: this.modalId});
                    Alerts.showMessage({
                        type: "success",
                        title: isUpdate ? "Cambios guardados" : "Producto guardado",
                        text: result.data.msg
                    });

                    this.$emit("saved", result.data?.item);

                }else {

                    const validationErrors = result?.errors ?? result?.data?.errors;
                    const hasValidationErrors = result?.code === 422 && getValidationIssues(validationErrors).length > 0;
                    if(!hasValidationErrors) await feedback.close();
                    Forms.handleFormResponseErrors({
                        result: hasValidationErrors ? {...result, errors: validationErrors} : result,
                        formErrorsObject: this.productForm.errors,
                        config: this.config,
                        errorLabels: this.validationLabels,
                        errorAliases: this.getValidationAliases(validationErrors),
                        showAlert: !hasValidationErrors
                    });

                    if(hasValidationErrors) {

                        this.isSaving = false;
                        this.isSaving = false;
                    await this.focusFirstFieldWithErrors(feedback);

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
                : formData;
            const result = Forms.validateFormData(values, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

            formData.image_urls = normalizeCatalogImageUrls(formData.image_urls);
            if(!this.isUpdate || catalogImagesChanged(formData.image_urls, this.originalImageUrls)) {
                Object.assign(result.errors, validateCatalogImageUrls(formData.image_urls, this.options?.catalog_image_limit, this.options?.catalog_image_validation));
            }
            if(Object.keys(result.errors).length) result.bool = false;
            validateCatalogCommission(result, formData);
            if(!result.errors.barcode && !isValidEan13(formData.barcode)) {
                result.errors.barcode = [this.validationProjection.fields.barcode.rule.messages.checksum];
                result.bool = false;
            }

            if(!result.errors.inventory && Array.isArray(formData.inventory)) {
                formData.inventory.forEach((inventory, index) => {
                    const inventoryFields = this.isUpdate ? ["warehouse_id", "minimum_stock"] : ["warehouse_id", "initial_stock", "minimum_stock"];
                    for(const field of inventoryFields) {
                        const rule = this.validationProjection?.rules["inventory.*." + field];
                        const errors = rule ? validateField(inventory[field], rule) : [];
                        if(errors.length) {
                            result.errors["inventory." + index + "." + field] = errors;
                            result.bool = false;
                        }
                    }
                });
            }

            if(!result.errors.price) {

                const minPrice = Utils.normalizeNumber(formData.min_price);
                const maxPrice = Utils.normalizeNumber(formData.max_price);
                const price    = Utils.normalizeNumber(formData.price);

                if(minPrice > 0 && maxPrice > 0 && maxPrice < minPrice) {

                    result.errors.max_price = ["Debe ser mayor o igual al precio mínimo."];
                    result.bool = false;

                }else if(minPrice > 0 && price < minPrice) {

                    result.errors.price = ["Debe ser mayor o igual al precio mínimo."];
                    result.bool = false;

                }else if(maxPrice > 0 && price > maxPrice) {

                    result.errors.price = ["Debe ser menor o igual al precio máximo."];
                    result.bool = false;

                }

            }

            return result;

        },
        tabHasErrors(tabId) {

            const tab = FORM_TABS.find(item => item.id === tabId);
            const errorFields = Object.keys(this.productForm.errors ?? {});

            return tab?.fields.some(field => errorFields.some(errorField => errorField === field || errorField.startsWith(`${field}.`))) ?? false;

        },
        async focusFirstFieldWithErrors(feedback) {

            const {field} = await (feedback ? feedback.showErrors({errors: this.productForm.errors, labels: this.validationLabels, aliases: this.validationAliases}) : showFormValidationDialog({errors: this.productForm.errors, labels: this.validationLabels, aliases: this.validationAliases}));
            if(field) await this.focusInvalidField(field);

        },
        revealInvalidField(errorField) {

            const field = validationField(errorField, this.validationAliases);
            const tab = FORM_TABS.find(item => item.fields.some(key => field === key || field.startsWith(`${key}.`)));

            this.activeFormTab = tab?.id ?? FORM_TABS[0].id;
            if(["description", "min_price", "max_price"].includes(field)) this.detailsOpen = true;
            return field;

        },
        async focusInvalidField(errorField) {

            const field = this.revealInvalidField(errorField);
            await this.$nextTick();
            focusValidationField(this.$refs.validationForm, field);

        },
        getValidationAliases(errors = {}) {

            const aliases = {currency_id: "currency", brand_id: "brand"};
            for(const field of Object.keys(errors ?? {})) {

                if(field.startsWith("categories.")) aliases[field] = "categories";

            }
            return aliases;

        },
        firstError(error) {

            return Array.isArray(error) ? error[0] : error ?? "";

        },
        isDefined(value) {

            return Utils.isDefined({value});

        },
        generateRandomCode(length) {

            return Utils.generateCode({length});

        }
    },
    computed: {
        entity() {

            return this.MODULE.config.entity;

        },
        productForm() {

            return this.forms[this.entity].createUpdate;

        },
        productName() {

            return this.productForm.data.name?.trim() || "";

        },
        modalId() {

            return this.productForm.extras.modals.default.id;

        },
        formTabs() {

            return FORM_TABS.map(tab => ({...tab, label: {general: "Producto", images: "Imágenes", inventory: "Inventario", configuration: "Configuración"}[tab.id]}));

        },
        routeActions() {

            return this.config.entity.routes;

        },
        categories() {

            return (this.options?.categories?.records ?? []).map(category => ({
                code: category.id,
                label: category.name,
                data: category
            }));

        },
        brands() {

            return (this.options?.brands?.records ?? []).map(brand => ({
                code: brand.id,
                label: brand.name,
                data: brand
            }));

        },
        currencies() {

            return (this.options?.currencies?.records ?? []).map(currency => ({
                code: currency.id,
                label: currency.plural_name,
                data: currency
            }));

        },
        statuses() {

            return (this.options?.statuses ?? []).map(status => ({
                code: status.code,
                label: status.label
            }));

        },
        commissionTypeOptions() {

            return [
                {code: "none", label: "Sin comisión"},
                {code: "percentage", label: "Porcentaje"},
                {code: "fixed", label: "Monto fijo por unidad"}
            ];

        },
        submitButtonText() {

            return this.isSaving ? "Guardando…" : this.isUpdate ? "Guardar cambios" : this.MODULE.texts.modal.save;

        },
        warehouses() {

            return this.options?.warehouses?.records ?? [];

        },
        currencySign() {

            return this.productForm.data.currency?.data?.sign ?? "";

        },
        isUpdate() {

            return this.isDefined(this.productForm.data.id);

        },
        modalTitles() {

            return {
                createUpdate: this.productForm.extras.modals.default.titles
            };

        },
        validationRules() {
            return Object.fromEntries(Object.entries(this.validationProjection.rules).filter(([field]) => !field.includes(".*.")));
        },
        validationProjection() {
            return productValidationProjection(this.options?.validation?.[this.isUpdate ? "update" : "store"], this.isUpdate);
        },
        expiryHelp() {
            const dateCopy = this.validationProjection.fields.expires_at.rule?.messages.minDate;
            return ["Sin fecha, el producto no tiene límite de venta.", dateCopy].filter(Boolean).join(" ");
        },
        validationAliases() {

            return this.getValidationAliases(this.productForm.errors);

        },
        validationLabels() {

            return {
                ...this.MODULE.errorLabels,
                currency_id: "Moneda",
                brand_id: "Marca",
                "inventory.*.warehouse_id": "Almacén",
                "inventory.*.initial_stock": "Stock inicial",
                "inventory.*.minimum_stock": "Stock mínimo"
            };

        }
    }
};
</script>
