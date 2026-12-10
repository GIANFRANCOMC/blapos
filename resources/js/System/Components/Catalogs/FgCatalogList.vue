<template>
    <main class="fg-products">
        <header class="fg-page-header">
            <div><h1 class="fg-title">{{ title }}</h1><p class="fg-help">{{ description }}</p></div>
            <div class="fg-page-header__actions">
                <FgButton icon="fa-solid fa-plus" :disabled="initialLoading" @click="$emit('add')">{{ addLabel }}</FgButton>
                <ActionsDropdown v-if="allowImport || allowExport" type="button" text="Acciones" :label="`Acciones de ${plural}`" :disabled="initialLoading">
                    <li v-if="allowImport"><button type="button" class="fg-menu__item" @click="$emit('import')">Importar {{ plural }}</button></li>
                    <li v-if="allowExport"><button type="button" class="fg-menu__item" :disabled="exporting" @click="$emit('export')">Exportar {{ plural }}</button></li>
                </ActionsDropdown>
            </div>
        </header>

        <InitialLoadTransition>
            <CatalogListSkeleton v-if="initialLoading" :kind="kind" :label="plural" show-order show-status/>
            <div v-else>
                <form class="fg-filters fg-catalog-filters fg-catalog-filters--status" role="search" :aria-label="`Buscar ${plural}`" @submit.prevent="$emit('search')">
                    <FgField label="Filtrar por" v-slot="{id}">
                        <FgSelect :input-id="id" v-model="filterBy" :options="filterOptions" :searchable="false" :clearable="false" :disabled="loading"/>
                    </FgField>
                    <FgField label="Búsqueda" v-slot="{id}">
                        <div class="fg-field__control"><input ref="searchInput" :id="id" v-model="word" class="fg-input" type="search" :placeholder="placeholder" :disabled="loading" autocomplete="off"/></div>
                    </FgField>
                    <FgField label="Estado" v-slot="{id}">
                        <FgSelect :input-id="id" v-model="status" :options="statusOptions" :clearable="false" :searchable="false" :disabled="loading"/>
                    </FgField>
                    <div class="fg-filter-bar__actions">
                        <FgFilterActions submit :loading="loading" @clear="clearFilters"/>
                    </div>
                </form>

                <div class="fg-list-heading">
                    <h2 class="fg-section-title">{{ appliedWord ? `Resultados de «${appliedWord}»` : listTitle }}</h2>
                    <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="$emit('sort', $event)"/>
                </div>

                <section class="fg-products-list" :aria-label="`Listado de ${plural}`">
                    <ResponsiveTable>
                        <table role="table" class="fg-table fg-table--catalog fg-record-table">
                            <colgroup><col v-for="column in columns" :key="column.title" :style="{width: column.width}"/></colgroup>
                            <thead role="rowgroup"><tr role="row"><th role="columnheader" v-for="column in columns" :key="column.title" scope="col" :class="column.align">
                                <span :class="{'visually-hidden': column.hideHeading}">{{ column.title }}</span>
                            </th></tr></thead>
                            <tbody role="rowgroup">
                                <RecordListStateRow :illustration="!hasCursor && hasAppliedFilters ? 'search' : 'catalog'" v-if="loading || failed || !records.data?.length" :column-count="columns.length"
                                    :loading="loading" :failed="failed" :loading-label="`Buscando ${plural}…`"
                                    error-title="No se pudo cargar el listado" :error-description="error || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                    :empty-title="emptyTitle" :empty-description="emptyDescription" @retry="recover('retry')">
                                    <template v-if="hasCursor || !hasAppliedFilters" #default>
                                        <FgButton v-if="hasCursor" tone="secondary" @click="recover('reset')">Volver al inicio</FgButton>
                                        <template v-else>
                                            <FgButton icon="fa-solid fa-plus" @click="$emit('add')">{{ addLabel }}</FgButton>
                                            <FgButton v-if="allowImport" tone="secondary" @click="$emit('import')">Importar {{ plural }}</FgButton>
                                        </template>
                                    </template>
                                    <template #error-actions><FgButton v-if="hasCursor" tone="secondary" @click="recover('reset')">Volver al inicio</FgButton></template>
                                </RecordListStateRow>
                                <tr role="row" v-else v-for="record in records.data" :key="record.id"><slot name="row" :record="record"/></tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                </section>
                <CursorPaginator v-if="showPagination" :singular="singular" :plural="plural" :aria-label="`Paginación de ${plural}`"
                    :pagination="records" :loading="loading" :failed="failed" :has-cursor="hasCursor" @navigate="$emit('page', $event)" @reset="recover('reset')"/>
            </div>
        </InitialLoadTransition>
    </main>
</template>

<script setup>
import {computed, nextTick, ref, watch} from "vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import {showFiltersCleared} from "@System/Helpers/Alerts.js";
import CatalogListSkeleton from "./CatalogListSkeleton.vue";
import {catalogColumns} from "./catalogColumns.js";
import {ALL_CATALOG_STATUSES} from "./catalogFilterOptions.js";

const props = defineProps({
    kind: {type: String, required: true},
    title: {type: String, required: true},
    description: {type: String, required: true},
    singular: {type: String, required: true},
    plural: {type: String, required: true},
    listTitle: {type: String, required: true},
    filterOptions: {type: Array, required: true},
    statusOptions: {type: Array, required: true},
    records: {type: Object, required: true},
    placeholder: String,
    appliedWord: String,
    appliedStatus: String,
    sortDirection: {type: String, default: "asc"},
    sortOptions: Array,
    initialLoading: Boolean,
    loading: Boolean,
    exporting: Boolean,
    failed: Boolean,
    error: String,
    hasCursor: Boolean,
    allowImport: {type: Boolean, default: true},
    allowExport: {type: Boolean, default: true}
});
const emit = defineEmits(["add", "import", "export", "search", "page", "retry", "reset", "sort"]);
const filterBy = defineModel("filterBy", {type: Object});
const word = defineModel("word", {type: String});
const status = defineModel("status", {type: Object});
const columns = computed(() => catalogColumns[props.kind]);
const addLabel = computed(() => `Agregar ${props.singular}`);
const searchInput = ref(null);
const hadPagination = ref(Boolean(props.records.data?.length));
let recoveryPending = false;
const showPagination = computed(() => !props.failed && (props.loading ? hadPagination.value : Boolean(props.records.data?.length)));
watch(() => [props.loading, props.records.data?.length || 0], ([loading, count], [wasLoading, previousCount]) => {
    hadPagination.value = loading ? Boolean(previousCount) || (wasLoading && hadPagination.value) : Boolean(count);
    if(!loading && recoveryPending) {
        recoveryPending = false;
        nextTick(focusSearch);
    }
});
const hasAppliedFilters = computed(() => Boolean(props.appliedWord || props.appliedStatus));
const emptyGuidance = {
    brands: "Las marcas registradas podrán asignarse a los productos del catálogo.",
    categories: "Las categorías organizan los artículos del catálogo y del punto de venta.",
    recipes: "Registra un platillo para definir sus ingredientes y disponibilidad.",
    services: "Registra un servicio para ofrecerlo a tus clientes.",
    subscriptions: "Registra un plan para ofrecer membresías a tus clientes."
};
const emptyTitle = computed(() => {
    if (props.hasCursor) return `No hay ${props.plural} en esta página`;
    return hasAppliedFilters.value ? `No encontramos ${props.plural} con estos filtros` : `Aún no hay ${props.plural}`;
});
const emptyDescription = computed(() => {
    if (props.hasCursor) return "Los registros pueden haber cambiado. Vuelve al inicio para continuar.";
    return hasAppliedFilters.value ? "Prueba con otro término o cambia el estado." : emptyGuidance[props.kind];
});

function focusSearch() { searchInput.value?.focus({preventScroll: true}); }
function recover(action) { recoveryPending = true; emit(action); }
defineExpose({focusSearch});

function clearFilters() {
    filterBy.value = props.filterOptions[0] ?? null;
    word.value = "";
    status.value = props.statusOptions[0] ?? ALL_CATALOG_STATUSES;
    recoveryPending = true;
    emit("search");
    showFiltersCleared();
}
</script>
