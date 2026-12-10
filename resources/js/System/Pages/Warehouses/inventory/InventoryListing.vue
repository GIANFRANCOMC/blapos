<template>
    <main class="fg-products">
        <header class="fg-page-header">
            <div><h1 class="fg-title">{{ view.title }}</h1><p class="fg-help">{{ view.description }}</p></div>
            <div class="fg-page-header__actions">
                <slot name="actions"/>
                <ActionsDropdown type="button" :label="`Acciones de ${view.title.toLocaleLowerCase('es')}`" :disabled="initialLoading || searchDisabled">
                    <li><button type="button" class="fg-menu__item" :disabled="exportDisabled" @click="$emit('export')">Descargar Excel</button></li>
                </ActionsDropdown>
                <slot name="tools"/>
            </div>
        </header>
        <p v-if="initialLoading" class="fg-sr-only" role="status">Preparando {{ view.title.toLocaleLowerCase('es') }}…</p>
        <InitialLoadTransition>
            <InventorySkeleton v-if="initialLoading" :fields="fields" :view="view"/>
            <div v-else>
                <section class="fg-filters fg-filter-grid fg-inventory-filters" :class="{'fg-inventory-filters--expanded': advancedFiltersOpen}" :aria-label="`Filtros de ${view.title.toLocaleLowerCase('es')}`">
                    <div v-for="field in fields" :id="filterFieldId(field)" :key="field.key" class="fg-filter-grid__field" :class="{'fg-filter-grid__field--compact': field.compact, 'fg-inventory-filters__advanced': isAdvancedField(field)}">
                        <SearchInput v-if="field.kind === 'search'" :ref="field.key === 'productSearch' ? setProductSearch : undefined"
                            :model-value="filters[field.key]" :title="field.label" :placeholder="field.placeholder" v-bind="field.validationField ? systemFieldAttrs('inventoryTransferFilters', field.validationField) : {maxlength: field.maxlength}"
                            :disabled="fieldDisabled(field)" @update:model-value="updateFilter(field, $event)" @search="!searchDisabled && $emit('search')"/>
                        <InputDate v-else-if="field.kind === 'date'" :model-value="filters[field.key]" :title="field.label"
                            :disabled="fieldDisabled(field)" @update:model-value="updateFilter(field, $event)"/>
                        <FgField v-else :label="field.label" v-slot="{id}">
                            <WarehouseSelect v-if="field.kind === 'warehouse'" :id="id + '-select'" :input-id="id"
                                :model-value="filters[field.key]" :options="options[field.options]" :disabled="loading" @update:model-value="updateFilter(field, $event)"/>
                            <FgSelect v-else :input-id="id" :model-value="filters[field.key]" :options="options[field.options]"
                                :placeholder="field.placeholder" :disabled="fieldDisabled(field)" :searchable="field.searchable || false" :clearable="false"
                                @update:model-value="updateFilter(field, $event)"/>
                        </FgField>
                    </div>
                    <div class="fg-filter-grid__actions">
                        <FgFilterActions :disabled="!warehouseAvailable" :loading="loading" @search="$emit('search')" @clear="$emit('clear')"/>
                        <FgButton v-if="advancedFields.length" class="fg-inventory-filters__toggle" tone="link"
                            :aria-controls="advancedFilterIds" :aria-expanded="advancedFiltersOpen" @click="toggleAdvancedFilters">
                            {{ advancedFiltersOpen ? "Ocultar filtros" : "Más filtros" }}
                        </FgButton>
                    </div>
                </section>
                <div class="fg-list-heading">
                    <h2 class="fg-section-title">{{ listTitle }}</h2>
                    <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:model-value="$emit('sort', $event)"/>
                </div>
                <section :aria-label="view.listTitle">
                    <InventoryTable :columns="view.columns" :min-width="view.minWidth" :loading="loading" :loading-label="view.loading"
                        responsive-cards :error="error" :empty="!records.data?.length" :empty-title="emptyTitle"
                        :empty-description="emptyDescription" :illustration="emptyIllustration" @retry="$emit('retry')">
                        <slot/>
                    </InventoryTable>
                    <Paginator v-if="showResults" cursor :aria-label="`Paginación de ${view.title.toLocaleLowerCase('es')}`"
                        :pagination="records" :loading="loading" :failed="Boolean(error)" :has-cursor="hasCursor" @click-page="$emit('page', $event)"/>
                </section>
            </div>
        </InitialLoadTransition>
    </main>
</template>

<script setup>
import {systemFieldAttrs} from "@System/Helpers/SystemFormLimits.js";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import {computed, nextTick, ref, shallowRef} from "vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import WarehouseSelect from "@System/Components/Generics/WarehouseSelect.vue";
import InputDate from "@System/Components/InputDate.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import Paginator from "@System/Components/Paginator.vue";
import InventorySkeleton from "./InventorySkeleton.vue";
import InventoryTable from "./InventoryTable.vue";
import {inventoryFilters, inventoryViews} from "./inventoryPresentation.js";

const props = defineProps({
    page: {type: String, required: true},
    options: {type: Object, required: true},
    records: {type: Object, required: true},
    initialLoading: Boolean,
    loading: Boolean,
    hasCursor: Boolean,
    sortDirection: {type: String, required: true},
    sortOptions: Array,
    exporting: Boolean,
    appliedWarehouse: Boolean,
    appliedFilters: {type: Object, default: () => ({})},
    error: String
});
defineEmits(["search", "clear", "export", "page", "retry", "sort"]);
const filters = defineModel("filters", {type: Object, required: true});
const fields = computed(() => inventoryFilters[props.page]);
const view = computed(() => inventoryViews[props.page]);
const advancedFiltersOpen = ref(false);
const advancedFields = computed(() => fields.value.slice(2));
const advancedFilterIds = computed(() => advancedFields.value.map(filterFieldId).join(" "));
const hasAppliedContext = computed(() => props.page === "transfers" || props.appliedWarehouse);
const hasAppliedFilters = computed(() => fields.value.some(({key}) => {
    if (key === "warehouse") return false;
    const filter = props.appliedFilters[key];
    return Boolean(typeof filter === "string" ? filter.trim() : filter?.code);
}));
const emptyIllustration = computed(() => {
    if (!hasAppliedContext.value) return "locations";
    return hasAppliedFilters.value ? "search" : view.value.illustration;
});
const emptyTitle = computed(() => {
    if (!hasAppliedContext.value) return "Selecciona un almacén de trabajo";
    return hasAppliedFilters.value ? view.value.filteredTitle : view.value.emptyTitle;
});
const emptyDescription = computed(() => {
    if (!hasAppliedContext.value) return "Selecciona un almacén y pulsa Buscar.";
    return hasAppliedFilters.value ? "Ajusta los filtros y pulsa Buscar de nuevo." : view.value.emptyDescription;
});
const warehouseAvailable = computed(() => props.page === "transfers" || Boolean(filters.value.warehouse?.code));
const searchDisabled = computed(() => props.loading || !warehouseAvailable.value);
const exportDisabled = computed(() => searchDisabled.value || props.exporting || (props.page !== "transfers" && !props.appliedWarehouse));
const listTitle = computed(() => {
    const text = (props.page === "transfers" ? props.appliedFilters.transferReference || props.appliedFilters.productSearch : props.appliedFilters.productSearch)?.trim();
    return text ? "Resultados de «" + text + "»" : view.value.listTitle;
});
const showResults = computed(() => props.page !== "stock" || props.appliedWarehouse);
const productSearch = shallowRef(null);
function filterFieldId(field) {
    return "inventory-" + props.page + "-" + field.key;
}
function isAdvancedField(field) {
    return advancedFields.value.includes(field);
}
async function toggleAdvancedFilters() {
    advancedFiltersOpen.value = !advancedFiltersOpen.value;
    if (!advancedFiltersOpen.value) return;

    await nextTick();
    const field = advancedFields.value[0];
    document.getElementById(filterFieldId(field))?.querySelector("input:not(:disabled), button:not(:disabled)")?.focus();
}
function setProductSearch(input) { productSearch.value = input; }
function fieldDisabled(field) { return props.loading || (field.kind !== "warehouse" && !warehouseAvailable.value); }
function updateFilter(field, value) {
    filters.value = {...filters.value, [field.key]: typeof value === "string" && field.kind === "search" ? value.trim() : value};
}
defineExpose({focusProductSearch: () => productSearch.value?.focus()});
</script>
