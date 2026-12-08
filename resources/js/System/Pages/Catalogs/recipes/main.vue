<template>
    <FgCatalogList ref="catalogList" kind="recipes" title="Recetas y platillos"
        description="Define qué consume cada platillo y cuánto rinde su preparación."
        singular="receta" plural="recetas" list-title="Recetas registradas"
        v-model:filter-by="filterBy" v-model:word="word" v-model:status="statusFilter" :filter-options="filterOptions" :status-options="statusFilterOptions"
        placeholder="Buscar platillo, código o nota"
        :applied-word="appliedFilters.word?.trim()" :applied-status="appliedFilters.status" :sort-direction="sortDirection" :sort-options="sortOptions"
        :records="records" :initial-loading="initialLoading"
        :loading="loading" :failed="listFailed" :error="listError" :has-cursor="hasListCursor" :allow-import="false" :allow-export="false"
        @search="searchRecipes" @sort="changeSort" @page="listRecipes" @retry="listRecipes(listRequestLink)" @reset="resetListCursor" @add="openModal()">
        <template #row="{record}">
            <td role="cell" class="text-center">
                <span class="fg-record-table__label" aria-hidden="true">Código interno</span>
                <div class="fg-record-table__value">
                    <InternalCodeValue :value="record.item?.internal_code"/>
                </div>
            </td>
            <CatalogRowIdentity kind="recipe" :cover="record.item?.image_urls?.[0]" :name="record.item?.name" :description="record.item?.description">
                <div v-if="record.item?.barcode" class="fg-entity-identifiers fg-entity-identifiers--plain">
                    <div class="fg-entity-identifier">
                        <span class="fg-entity-identifier__label colon-at-end">Cód. barras</span>
                        <span class="fg-entity-identifier__value" v-text="record.item.barcode"></span>
                    </div>
                </div>
            </CatalogRowIdentity>
            <td role="cell">
                <span class="fg-record-table__label" aria-hidden="true">Fórmula</span>
                <div class="fg-record-table__value">
                    <div class="fg-entity-offering-details fg-detail-tags--wrap">
                        <span><strong class="colon-at-end">Insumos</strong> <span class="fg-entity-offering-details__value">{{ record.components_count }}</span></span>
                        <span><strong class="colon-at-end">Extras</strong> <span class="fg-entity-offering-details__value">{{ record.toppings_count }}</span></span>
                        <span><strong class="colon-at-end">Sabores</strong> <span class="fg-entity-offering-details__value">{{ record.options_count }}</span></span>
                    </div>
                </div>
            </td>
            <td role="cell">
                <span class="fg-record-table__label" aria-hidden="true">Rendimiento y merma</span>
                <div class="fg-record-table__value">
                    <small class="text-muted d-block">Rendimiento</small>
                    <strong>{{ record.yield_quantity }}</strong>
                    <small class="text-muted ms-2">Merma {{ record.waste_percentage }}%</small>
                </div>
            </td>
            <td role="cell" class="fg-record-table__state text-center">
                <StatusBadge :status="record.status" :formatted-status="record.formatted_status"/>
            </td>
            <td role="cell" class="fg-record-table__actions text-center">
                <TableActionsDropdown :label="`Acciones de ${record.item?.name || 'la receta'}`">
                    <li><button type="button" class="fg-menu__item" @click="openModal(record)">Editar receta</button></li>
                </TableActionsDropdown>
            </td>
        </template>
    </FgCatalogList>

    <FormModal
        modal-id="recipeModal"
        :title="isUpdate ? 'Editar receta' : 'Agregar receta'"
        modal-class="fg-modal--editor"
        modal-size="modal-xl"
        dialog-class="modal-dialog-scrollable"
        :close-disabled="saving"
        :keyboard="!saving"
        :submit-disabled="saving || !recipeValidation.ready"
        :submit-button-text="saving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar receta'"
        @submit="saveRecipe">
        <template #body>
            <div class="fg-editor">
            <SectionNavigation
                v-model="activeTab"
                :tabs="tabs"
                :has-errors="tabHasErrors"
                id-prefix="recipe"
                controls-prefix="recipe"

                label="Secciones de receta"/>
            <form class="fg-editor__panel" @submit.prevent="saveRecipe">
                <section v-show="activeTab === 'general'" id="recipe-tab-general" class="fg-entity-form-section fg-tab-panel" role="tabpanel" aria-labelledby="recipe-tab-trigger-general">
                    <FormGroup title="Platillo y rendimiento" icon="fa-solid fa-utensils" primary>
                        <div class="row g-3">
                            <InputSlot data-validation-field="item_id"
                                input-id="recipe-catalog-item"
                                hasDiv
                                title="Producto o platillo"
                                :titleClass="formTitleClass"
                                :is-required="recipeValidation.fields.item_id?.required"
                                hasTextBottom
                                :textBottomInfo="errors.item_id"
                                xl="6"
                                lg="6">
                                <template #input>
                                    <RecipeItemSelect
                                        input-id="recipe-catalog-item"
                                        v-model="form.item"
                                        @update:modelValue="setRecipeItemImages"
                                        :clearable="false"
                                        :searchable="true"
                                        append-to-body
                                        placeholder="Selecciona el producto que venderás"/>
                                </template>
                            </InputSlot>

                            <InputSlot data-validation-field="status"
                                input-id="recipe-catalog-status"
                                hasDiv
                                title="Estado"
                                :titleClass="formTitleClass"
                                :is-required="recipeValidation.fields.status?.required"
                                hasTextBottom
                                :textBottomInfo="errors.status"
                                xl="3"
                                lg="3">
                                <template #input>
                                    <FgSelect
                                        input-id="recipe-catalog-status"
                                        v-model="form.status"
                                        :options="statuses"
                                        label="label"
                                        :clearable="false"
                                        append-to-body
                                        :searchable="false"/>
                                </template>
                            </InputSlot>

                            <InputNumber data-validation-field="yield_quantity"
                                v-model="form.yield_quantity"
                                v-bind="recipeNumber('yield_quantity')"
                                hasDiv
                                title="Rendimiento"
                                :titleClass="formTitleClass"
                                :is-required="recipeValidation.fields.yield_quantity?.required"
                                hasTextBottom
                                :textBottomInfo="errors.yield_quantity"
                                :hasNegative="false"
                                xl="3"
                                lg="3"/>

                            <InputNumber data-validation-field="waste_percentage"
                                v-model="form.waste_percentage"
                                v-bind="recipeNumber('waste_percentage')"
                                hasDiv
                                title="Merma esperada"
                                :titleClass="formTitleClass"
                                hasTextBottom
                                :textBottomInfo="errors.waste_percentage"
                                :hasNegative="false"
                                xl="3"
                                lg="3">
                                <template #inputGroupAppend><span class="input-group-text fg-input-unit-suffix">%</span></template>
                            </InputNumber>

                            <InputTextArea v-bind="recipeValidation.fields.preparation_notes?.attrs" data-validation-field="preparation_notes"
                                v-model="form.preparation_notes"
                                hasDiv
                                title="Notas operativas"
                                :titleClass="formTitleClass"
                                hasTextBottom
                                :textBottomInfo="errors.preparation_notes"
                                xl="9"
                                lg="9"/>
                        </div>
                    </FormGroup>
                </section>

                <section v-show="activeTab === 'components'" id="recipe-tab-components" class="fg-entity-form-section fg-tab-panel" role="tabpanel" aria-labelledby="recipe-tab-trigger-components">
                    <FormGroup title="Insumos base" icon="fa-solid fa-basket-shopping" stacked>
                        <template #actions>
                            <button type="button" class="fg-button fg-button--small" :disabled="!canAddRows('components', form.components)" @click="addComponent">
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                <span>Agregar insumo</span>
                            </button>
                        </template>
                        <p class="small text-muted mb-3">Indica qué insumos y cantidades se usan para preparar el platillo.</p>
                        <div class="fg-recipe-lines">
                            <div v-for="(row, index) in form.components" :key="row.uid" class="fg-recipe-line">
                                <FgField :required="recipeValidation.fields[`components.${index}.item_id`]?.required" :data-validation-field="`components.${index}.item_id`" label="Insumo" :error="errors[`components.${index}.item_id`]"><RecipeItemSelect v-model="row.item" resource="ingredients" placeholder="Buscar insumo" append-to-body/></FgField>
                                <InputNumber v-bind="recipeNumber(`components.${index}.quantity`)" v-model="row.quantity" :hasNegative="false" aria-label="Cantidad de insumo" placeholder="Cantidad" :data-validation-field="`components.${index}.quantity`" title="Cantidad de insumo" has-text-bottom :text-bottom-info="errors[`components.${index}.quantity`]"/>
                                <InputNumber v-bind="recipeNumber(`components.${index}.waste_percentage`)" v-model="row.waste_percentage" :hasNegative="false" aria-label="Merma del insumo, en porcentaje" placeholder="Merma %" :data-validation-field="`components.${index}.waste_percentage`" title="Merma del insumo (%)" has-text-bottom :text-bottom-info="errors[`components.${index}.waste_percentage`]"/>
                                <button type="button" class="fg-icon-action fg-button--danger" aria-label="Quitar insumo" title="Quitar insumo" @click="removeRow(form.components, index)">
                                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </FormGroup>
                </section>

                <section v-show="activeTab === 'toppings'" id="recipe-tab-toppings" class="fg-entity-form-section fg-tab-panel" role="tabpanel" aria-labelledby="recipe-tab-trigger-toppings">
                    <FormGroup title="Extras" icon="fa-solid fa-circle-plus" stacked>
                        <template #actions>
                            <button type="button" class="fg-button fg-button--small" :disabled="!canAddRows('toppings', form.toppings)" @click="addTopping">
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                <span>Agregar extra</span>
                            </button>
                        </template>
                        <p class="small text-muted mb-3">Define el precio de cada extra y los insumos que consume.</p>
                        <div v-for="(topping, index) in form.toppings" :key="topping.uid" class="fg-recipe-card">
                            <div class="fg-recipe-card__grid">
                                <InputText v-bind="recipeValidation.fields[`toppings.${index}.name`]?.attrs" v-model="topping.name" placeholder="Nombre del extra" :data-validation-field="`toppings.${index}.name`" title="Nombre del extra" has-text-bottom :text-bottom-info="errors[`toppings.${index}.name`]"/>
                                <InputNumber v-bind="recipeNumber(`toppings.${index}.price`)" v-model="topping.price" aria-label="Precio del extra" placeholder="Precio" :hasNegative="false" :data-validation-field="`toppings.${index}.price`" title="Precio del extra" has-text-bottom :text-bottom-info="errors[`toppings.${index}.price`]">
                                    <template #inputGroupPrepend>
                                        <span class="input-group-text fg-currency-prefix">{{ currencySign }}</span>
                                    </template>
                                </InputNumber>
                                <InputNumber v-bind="recipeNumber(`toppings.${index}.max_quantity`)" v-model="topping.max_quantity" :hasNegative="false" :decimals="0" aria-label="Cantidad máxima del extra" placeholder="Cantidad máx." :data-validation-field="`toppings.${index}.max_quantity`" title="Cantidad máxima del extra" has-text-bottom :text-bottom-info="errors[`toppings.${index}.max_quantity`]"/>
                                <button type="button" class="fg-icon-action fg-button--danger" aria-label="Quitar extra" title="Quitar extra" @click="removeRow(form.toppings, index)">
                                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                                </button>
                            </div>
                            <button type="button" class="fg-quick-create-trigger fg-quick-create-trigger--link mt-2" :disabled="!canAddRows('toppings.*.components', topping.components)" @click="addToppingComponent(topping)">
                                <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
                                <span>Agregar insumo del extra</span>
                            </button>
                            <div v-for="(component, componentIndex) in topping.components" :key="component.uid" class="fg-recipe-line mt-2">
                                <FgField :required="recipeValidation.fields[`toppings.${index}.components.${componentIndex}.item_id`]?.required" :data-validation-field="`toppings.${index}.components.${componentIndex}.item_id`" label="Insumo" :error="errors[`toppings.${index}.components.${componentIndex}.item_id`]"><RecipeItemSelect v-model="component.item" resource="ingredients" placeholder="Buscar insumo" append-to-body/></FgField>
                                <InputNumber v-bind="recipeNumber(`toppings.${index}.components.${componentIndex}.quantity`)" v-model="component.quantity" :hasNegative="false" aria-label="Cantidad de insumo" placeholder="Cantidad" :data-validation-field="`toppings.${index}.components.${componentIndex}.quantity`" title="Cantidad de insumo" has-text-bottom :text-bottom-info="errors[`toppings.${index}.components.${componentIndex}.quantity`]"/>
                                <InputNumber v-bind="recipeNumber(`toppings.${index}.components.${componentIndex}.waste_percentage`)" v-model="component.waste_percentage" :hasNegative="false" aria-label="Merma del insumo, en porcentaje" placeholder="Merma %" :data-validation-field="`toppings.${index}.components.${componentIndex}.waste_percentage`" title="Merma del insumo (%)" has-text-bottom :text-bottom-info="errors[`toppings.${index}.components.${componentIndex}.waste_percentage`]"/>
                                <button type="button" class="fg-icon-action fg-button--danger" aria-label="Quitar insumo del extra" title="Quitar insumo del extra" @click="removeRow(topping.components, componentIndex)">
                                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </FormGroup>
                </section>

                <section v-show="activeTab === 'options'" id="recipe-tab-options" class="fg-entity-form-section fg-tab-panel mb-0" role="tabpanel" aria-labelledby="recipe-tab-trigger-options">
                    <FormGroup title="Sabores y variantes" icon="fa-solid fa-layer-group" stacked>
                        <template #actions>
                            <button type="button" class="fg-button fg-button--small" :disabled="!canAddRows('options', form.options)" @click="addOption">
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                <span>Agregar sabor</span>
                            </button>
                        </template>
                        <p class="small text-muted mb-3">Configura las variantes por porción y los insumos de cada una.</p>
                        <div v-for="(option, index) in form.options" :key="option.uid" class="fg-recipe-card">
                            <div class="fg-recipe-card__grid">
                                <InputText v-bind="recipeValidation.fields[`options.${index}.name`]?.attrs" v-model="option.name" placeholder="Nombre del sabor" :data-validation-field="`options.${index}.name`" title="Nombre del sabor" has-text-bottom :text-bottom-info="errors[`options.${index}.name`]"/>
                                <InputText v-bind="recipeValidation.fields[`options.${index}.description`]?.attrs" v-model="option.description" placeholder="Descripción breve" :data-validation-field="`options.${index}.description`" title="Descripción del sabor" has-text-bottom :text-bottom-info="errors[`options.${index}.description`]"/>
                                <InputNumber v-bind="recipeNumber(`options.${index}.max_portions`)" v-model="option.max_portions" :hasNegative="false" :decimals="0" aria-label="Porciones máximas del sabor" placeholder="Porciones máx." :data-validation-field="`options.${index}.max_portions`" title="Porciones máximas del sabor" has-text-bottom :text-bottom-info="errors[`options.${index}.max_portions`]"/>
                                <button type="button" class="fg-icon-action fg-button--danger" aria-label="Quitar sabor" title="Quitar sabor" @click="removeRow(form.options, index)">
                                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                                </button>
                            </div>
                            <button type="button" class="fg-quick-create-trigger fg-quick-create-trigger--link mt-2" :disabled="!canAddRows('options.*.components', option.components)" @click="addOptionComponent(option)">
                                <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
                                <span>Agregar insumo del sabor</span>
                            </button>
                            <div v-for="(component, componentIndex) in option.components" :key="component.uid" class="fg-recipe-line mt-2">
                                <FgField :required="recipeValidation.fields[`options.${index}.components.${componentIndex}.item_id`]?.required" :data-validation-field="`options.${index}.components.${componentIndex}.item_id`" label="Insumo" :error="errors[`options.${index}.components.${componentIndex}.item_id`]"><RecipeItemSelect v-model="component.item" resource="ingredients" placeholder="Buscar insumo" append-to-body/></FgField>
                                <InputNumber v-bind="recipeNumber(`options.${index}.components.${componentIndex}.quantity`)" v-model="component.quantity" :hasNegative="false" aria-label="Cantidad de insumo" placeholder="Cantidad" :data-validation-field="`options.${index}.components.${componentIndex}.quantity`" title="Cantidad de insumo" has-text-bottom :text-bottom-info="errors[`options.${index}.components.${componentIndex}.quantity`]"/>
                                <InputNumber v-bind="recipeNumber(`options.${index}.components.${componentIndex}.waste_percentage`)" v-model="component.waste_percentage" :hasNegative="false" aria-label="Merma del insumo, en porcentaje" placeholder="Merma %" :data-validation-field="`options.${index}.components.${componentIndex}.waste_percentage`" title="Merma del insumo (%)" has-text-bottom :text-bottom-info="errors[`options.${index}.components.${componentIndex}.waste_percentage`]"/>
                                <button type="button" class="fg-icon-action fg-button--danger" aria-label="Quitar insumo del sabor" title="Quitar insumo del sabor" @click="removeRow(option.components, componentIndex)">
                                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </FormGroup>
                </section>
                <section v-show="activeTab === 'images'" id="recipe-tab-images" class="fg-stack" role="tabpanel" aria-labelledby="recipe-tab-trigger-images">
                    <CatalogImageLinks :original-value="originalImageUrls" v-model="form.image_urls" :maximum="catalogImageMaximum" :validation="catalogImageValidation" :disabled="saving" :errors="errors"/>
                </section>
            </form>
            <div v-if="!recipeValidation.ready" class="fg-notice fg-notice--danger" role="status">
                <span>{{ recipeValidation.error }}</span>
                <button type="button" class="fg-button fg-button--secondary" :disabled="validationLoading" @click="reloadRecipeValidation">Reintentar validación</button>
            </div>
            </div>
        </template>
    </FormModal>
</template>

<script>
import RecipeItemSelect from "./RecipeItemSelect.vue";
import CatalogImageLinks from "@System/Components/Catalogs/CatalogImageLinks.vue";
import {catalogImagesChanged, normalizeCatalogImageUrls, validateCatalogImageUrls} from "@/Shared/catalogImages.js";
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {fetchCatalogPage, catalogQueryError, hasCatalogCursor} from "@System/Components/Catalogs/catalogDirectory.js";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import FgField from "@System/Components/Figma/FgField.vue";
import FormGroup from "@/Shared/FormGroup.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import FgCatalogList from "@System/Components/Catalogs/FgCatalogList.vue";
import {ALL_CATALOG_STATUSES} from "@System/Components/Catalogs/catalogFilterOptions.js";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import {validateFormData} from "@System/Helpers/Forms.js";
import {recipeValidationLabels, recipeValidationProjection} from "./recipeValidation.js";
import InternalCodeValue from "@System/Components/Catalogs/InternalCodeValue.vue";
import CatalogRowIdentity from "@System/Components/Catalogs/CatalogRowIdentity.vue";

const CONFIG = {
    entity: "recipes",
    routes: Requests.config({entity: "recipes"}).routes
};

const ALL_RECIPES_FILTER = {code: "all", label: "Todos los filtros"};

const emptyForm = () => ({
    id: null,
    item: null,
    image_urls: [],
    yield_quantity: "",
    waste_percentage: "",
    preparation_notes: "",
    status: {code: "active", label: "Activo"},
    components: [],
    toppings: [],
    options: []
});

const uid = () => `${Date.now()}-${Math.random().toString(16).slice(2)}`;

export default {
    mixins: [EntityFormFeedback, LatestListRequestMixin, InitialPageMixin],
    components: {RecipeItemSelect, CatalogImageLinks, FgSelect,
        CatalogRowIdentity,
        FormGroup,
        FgField,
        FormModal,
        SectionNavigation,
        FgCatalogList,
        TableActionsDropdown,
        InternalCodeValue
    },
    data() {
        return {
            filterBy: ALL_RECIPES_FILTER,
            word: "",
            statusFilter: ALL_CATALOG_STATUSES,
            appliedFilters: {filter_by: "all", word: "", status: null},
            sortDirection: "desc",
            sortOptions: [
                {code: "desc", label: "Más recientes primero"},
                {code: "asc", label: "Más antiguas primero"}
            ],
            records: emptyCursorPagination(),
            loading: false,
            listFailed: false,
            listError: "",
            listRequestLink: null,
            saving: false,
            originalImageUrls: [],
            imageItemId: null,
            isUpdate: false,
            form: emptyForm(),
            errors: {},
            configReady: false,
            currencies: [],
            statuses: [],
            catalogImageMaximum: 10,
            catalogImageValidation: null,
            recipeValidationContract: null,
            validationLoading: false,
            activeTab: "general",
            formTitleClass: ["form-label", "colon-at-end"],
            tabs: [
                {id: "general", label: "Datos", description: "Platillo y rendimiento", icon: "fa-solid fa-utensils"},
                {id: "images", label: "Imágenes", description: "Enlaces y portada", icon: "fa-solid fa-image"},
                {id: "components", label: "Insumos", description: "Fórmula base", icon: "fa-solid fa-basket-shopping"},
                {id: "toppings", label: "Extras", description: "Precio e insumos", icon: "fa-solid fa-circle-plus"},
                {id: "options", label: "Sabores", description: "Variantes del platillo", icon: "fa-solid fa-layer-group"}
            ],
            filterOptions: [
                ALL_RECIPES_FILTER,
                {code: "name", label: "Platillo"},
                {code: "internal_code", label: "Código interno"},
                {code: "barcode", label: "Código de barras"},
                {code: "preparation_notes", label: "Notas operativas"}
            ]
        };
    },
    computed: {
        hasListCursor() { return hasCatalogCursor(this.listRequestLink); },
        statusFilterOptions() {
            return [ALL_CATALOG_STATUSES, ...this.statuses];
        },
        recipeValidation() {
            return recipeValidationProjection(this.recipeValidationContract, this.buildPayload());
        },
        currencySign() {
            return this.currencies?.[0]?.sign || "S/";
        },
        errorsByTab() {
            const sections = {};
            for(const [field, message] of Object.entries(this.errors)) {
                const section = field.startsWith("image_urls") ? "images" : field.split(".")[0];
                const tab = ["images", "components", "toppings", "options"].includes(section) ? section : "general";
                (sections[tab] ??= new Set()).add(message);
            }
            return sections;
        }
    },
    async mounted() {
        await this.loadInitialParams(() => this.initParams());
        this.listRecipes();
    },
    methods: {
        async initParams({preserveDraft = false} = {}) {
            const response = await Requests.get({route: CONFIG.routes.initParams, data: {page: "main"}});
            const config = response?.bool ? response.data?.config : null;
            if(!config) {
                Alerts.toastrs({type: "error", subtitle: "No pudimos cargar la configuración de recetas. Vuelve a abrir el formulario para intentarlo."});
                return false;
            }

            this.catalogImageMaximum = config.catalog_image_limit ?? 10;
            this.catalogImageValidation = config.catalog_image_validation;
            this.recipeValidationContract = config.validation;
            this.currencies = config.currencies?.records || [];
            this.statuses = config.statuses || [];
            if(!preserveDraft) this.form.status = this.statuses.find(status => status.code === "active") || this.form.status;
            this.configReady = true;
            return true;
        },
        async reloadRecipeValidation() {
            if(this.validationLoading) return;
            this.validationLoading = true;
            try {
                await this.initParams({preserveDraft: true});
            } finally {
                this.validationLoading = false;
            }
        },
        recipeNumber(field) {
            const {isRequired, minValue, maxValue} = this.recipeValidation.fields[field]?.attrs ?? {};
            return {isRequired, minValue, maxValue};
        },
        canAddRows(field, rows) {
            const limit = this.recipeValidationContract?.fields?.[field]?.maxItems;
            return this.recipeValidation.ready && !this.saving && Number.isSafeInteger(limit) && rows.length < limit;
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listRecipes();
        },
        searchRecipes() {
            this.appliedFilters = {filter_by: this.filterBy?.code || "all", word: this.word, status: this.statusFilter?.code || null};
            return this.listRecipes();
        },
        async listRecipes(link = null) {
            const ticket = this.beginEntityListRequest();
            this.listRequestLink = typeof link === "object" ? link?.url || null : link || null;
            this.loading = true;
            this.listFailed = false;
            this.listError = "";
            this.records = emptyCursorPagination();
            try {
                const page = await fetchCatalogPage({route: CONFIG.routes.list, link: this.listRequestLink, filters: {...this.appliedFilters, sort_direction: this.sortDirection}, perPage: 10}, ticket.signal);
                if(ticket.current()) this.records = page;
            }catch(error) {
                if(!ticket.current()) return;
                this.listFailed = true;
                this.listError = catalogQueryError(error);
            }finally {
                if(!ticket.current()) return;
                this.loading = false;
                this.entityListRequest.finish(ticket);
            }
        },
        async resetListCursor() {
            await this.listRecipes();
        },
        async openModal(record = null) {
            if(!this.configReady && !await this.initParams()) return;
            this.errors = {};
            this.activeTab = "general";
            this.isUpdate = !!record;
            this.form = record ? this.mapRecordToForm(record) : emptyForm();
            this.originalImageUrls = normalizeCatalogImageUrls(this.form.image_urls);
            this.imageItemId = this.form.item?.id ?? null;
            this.form.status = this.statuses.find(status => status.code === (this.form.status?.code || this.form.status)) || this.statuses[0] || this.form.status;

            bootstrap.Modal.getOrCreateInstance(document.getElementById("recipeModal")).show();
        },
        mapRecordToForm(record) {
            return {
                id: record.id,
                item: record.item,
                image_urls: normalizeCatalogImageUrls(record.item?.image_urls),
                yield_quantity: record.yield_quantity,
                waste_percentage: record.waste_percentage,
                preparation_notes: record.preparation_notes || "",
                status: record.status,
                components: (record.components || []).map(component => ({
                    uid: uid(),
                    item: component.item,
                    quantity: component.quantity,
                    waste_percentage: component.waste_percentage
                })),
                toppings: (record.dish_toppings || []).map(link => ({
                    uid: uid(),
                    name: link.topping?.name || "",
                    description: link.topping?.description || "",
                    price: link.topping?.price || "",
                    currency_id: link.topping?.currency_id || this.currencies?.[0]?.id,
                    max_quantity: link.max_quantity || link.topping?.max_quantity || "",
                    is_default: !!link.is_default,
                    components: (link.topping?.components || []).map(component => ({
                        uid: uid(),
                        item: component.item,
                        quantity: component.quantity,
                        waste_percentage: component.waste_percentage
                    }))
                })),
                options: (record.options || []).map(option => ({
                    uid: uid(),
                    name: option.name,
                    description: option.description || "",
                    max_portions: option.max_portions || "",
                    components: (option.components || []).map(component => ({
                        uid: uid(),
                        item: component.item,
                        quantity: component.quantity,
                        waste_percentage: component.waste_percentage
                    }))
                }))
            };
        },
        addComponent() {
            this.form.components.push({uid: uid(), item: null, quantity: "", waste_percentage: ""});
        },
        setRecipeItemImages(item) {
            const itemId = item?.id ?? null;
            if(itemId === this.imageItemId) return;
            this.imageItemId = itemId;
            this.form.image_urls = normalizeCatalogImageUrls(item?.image_urls);
            this.originalImageUrls = normalizeCatalogImageUrls(item?.image_urls);
        },
        addTopping() {
            this.form.toppings.push({
                uid: uid(),
                name: "",
                description: "",
                price: "",
                currency_id: this.currencies?.[0]?.id || null,
                max_quantity: "",
                components: []
            });
        },
        addToppingComponent(topping) {
            topping.components.push({uid: uid(), item: null, quantity: "", waste_percentage: ""});
        },
        addOption() {
            this.form.options.push({uid: uid(), name: "", description: "", max_portions: "", components: []});
        },
        addOptionComponent(option) {
            option.components.push({uid: uid(), item: null, quantity: "", waste_percentage: ""});
        },
        removeRow(collection, index) {
            collection.splice(index, 1);
        },
        buildPayload() {
            const componentPayload = row => ({
                item_id: row.item?.id || row.item_id || null,
                quantity: row.quantity,
                waste_percentage: row.waste_percentage || 0
            });

            return {
                item_id: this.form.item?.id || null,
                ...(catalogImagesChanged(this.form.image_urls, this.originalImageUrls) ? {image_urls: normalizeCatalogImageUrls(this.form.image_urls)} : {}),
                yield_quantity: this.form.yield_quantity,
                waste_percentage: this.form.waste_percentage || 0,
                preparation_notes: this.form.preparation_notes,
                status: this.form.status?.code || this.form.status || "active",
                components: this.form.components.map(componentPayload),
                toppings: this.form.toppings.map(topping => ({
                    name: topping.name,
                    description: topping.description,
                    price: topping.price || 0,
                    currency_id: topping.currency_id || this.currencies?.[0]?.id,
                    max_quantity: topping.max_quantity || null,
                    is_default: !!topping.is_default,
                    components: (topping.components || []).map(componentPayload)
                })),
                options: this.form.options.map(option => ({
                    name: option.name,
                    description: option.description,
                    max_portions: option.max_portions || null,
                    components: (option.components || []).map(componentPayload)
                }))
            };
        },
        normalizeErrors(errorBag = {}) {
            return Object.keys(errorBag).reduce((carry, key) => {
                carry[key] = Array.isArray(errorBag[key]) ? errorBag[key][0] : errorBag[key];
                return carry;
            }, {});
        },
        tabHasErrors(tab) {
            return Boolean(this.errorsByTab[tab]?.size);
        },
        showRecipeErrors(feedback) {
            return this.presentEntityErrors(this.errors, {feedback, modalId: "recipeModal", labels: recipeValidationLabels,
                reveal: field => {
                    const section = field.startsWith("image_urls") ? "images" : field.split(".")[0];
                    this.activeTab = ["images", "components", "toppings", "options"].includes(section) ? section : "general";
                }});
        },
        async saveRecipe() {
            if(this.saving || !this.recipeValidation.ready) return;
            this.saving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando receta…");
                if(!feedback.active) return;
                this.errors = {};
                const payload = this.buildPayload();
                const {values, rules} = recipeValidationProjection(this.recipeValidationContract, payload);
                const {errors} = validateFormData(values, rules);
                const imageErrors = Object.hasOwn(payload, "image_urls") ? validateCatalogImageUrls(payload.image_urls, this.catalogImageMaximum, this.catalogImageValidation) : {};
                this.errors = this.normalizeErrors({...errors, ...imageErrors});
                if(Object.keys(this.errors).length) {
                    this.saving = false;
                    await this.showRecipeErrors(feedback);
                    return;
                }
                const response = this.isUpdate
                    ? await Requests.patch({route: CONFIG.routes.update, id: this.form.id, data: payload})
                    : await Requests.post({route: CONFIG.routes.store, data: payload});
                if(!feedback.active) return;
                if(!response?.bool || response.data?.bool === false) {
                    this.errors = this.normalizeErrors(response?.errors ?? response?.data?.errors ?? {});
                    if(response?.code === 422 && Object.keys(this.errors).length) {
                        this.saving = false;
                        await this.showRecipeErrors(feedback);
                    } else {
                        await feedback.close();
                        Alerts.toastrs({type: "error", title: "No pudimos confirmar el guardado",
                            subtitle: response?.data?.msg || "Consulta el listado antes de volver a guardar la receta."});
                    }
                    return;
                }
                await feedback.close();
                this.saving = false;
                await this.$nextTick();
                bootstrap.Modal.getInstance(document.getElementById("recipeModal"))?.hide();
                Alerts.toastrs({type: "success", subtitle: response.data?.msg || "Se guardó la receta."});
                this.listRecipes();
            } catch {
                await feedback?.close();
                if(!this.entityFeedbackAbort?.signal.aborted) Alerts.toastrs({type: "error", subtitle: "Consulta el listado antes de volver a guardar la receta."});
            } finally {
                await feedback?.close();
                this.saving = false;
            }
        }
    }
};
</script>
