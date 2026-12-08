<template>
    <main class="fg-products">
        <header class="fg-page-header">
            <div><h1 class="fg-title">Productos</h1><p class="fg-help">Administra tu catálogo y consulta el stock por almacén.</p></div>
            <div v-if="productActions.create || productActions.import || productActions.export" class="fg-page-header__actions">
                <FgButton v-if="productActions.create" icon="fa-solid fa-plus" :disabled="initialLoading" @click="openModal()">Agregar producto</FgButton>
                <ActionsDropdown v-if="productActions.import || productActions.export" type="button" text="Acciones" label="Acciones de productos" :disabled="initialLoading">
                    <li v-if="productActions.import"><button type="button" class="fg-menu__item" @click="openImportModal">Importar productos</button></li>
                    <li v-if="productActions.export"><button type="button" class="fg-menu__item" :disabled="isExporting" @click="downloadRecords">Exportar productos</button></li>
                </ActionsDropdown>
            </div>
        </header>
        <InitialLoadTransition>
            <CatalogListSkeleton v-if="initialLoading" kind="products" label="productos" show-status/>
            <div v-else>
                <form class="fg-filters fg-catalog-filters fg-catalog-filters--status" role="search" aria-label="Buscar productos" @submit.prevent="handleSearch">
                    <FgField label="Filtrar por" input-id="fg-products-filter">
                        <FgSelect input-id="fg-products-filter" v-model="filterByValue" :options="filterByOptions" class="fg-select" :clearable="false" :searchable="false"/>
                    </FgField>
                    <FgField label="Búsqueda" input-id="fg-products-search">
                        <div class="fg-field__control"><input id="fg-products-search" ref="productSearch" v-model="filterWordValue" class="fg-input" :placeholder="searchPlaceholder" type="search" autocomplete="off"/></div>
                    </FgField>
                    <FgField label="Estado" input-id="fg-products-status">
                        <FgSelect input-id="fg-products-status" v-model="filterStatusValue" :options="statusFilterOptions" :clearable="false" :searchable="false" :disabled="entityList.extras.loading"/>
                    </FgField>
                    <div class="fg-filter-bar__actions"><FgFilterActions submit :loading="entityList.extras.loading" @clear="clearProductFilters"/></div>
                </form>
                <div class="fg-list-heading">
                    <h2 class="fg-section-title">{{ entityList.appliedFilters?.word?.trim() ? 'Resultados de «' + entityList.appliedFilters.word.trim() + '»' : 'Productos registrados' }}</h2>
                    <FgField class="fg-list-order" label="Ordenado por" input-id="fg-products-order"><FgSelect input-id="fg-products-order" :model-value="sortDirection" :options="sortOptions" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="entityList.extras.loading" @update:modelValue="changeSort"/></FgField>
                </div>
                <section class="fg-products-list" aria-label="Listado de productos">
                    <ResponsiveTable :aria-busy="entityList.extras.loading">
                        <table role="table" class="fg-table fg-products-table fg-record-table">
                            <colgroup><col class="fg-products-table__identity"/><col class="fg-products-table__product"/><col class="fg-products-table__price"/><col class="fg-products-table__status"/><col class="fg-products-table__actions"/></colgroup>
                            <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Identificación</th><th role="columnheader" scope="col">Producto</th><th role="columnheader" scope="col" class="fg-align-end">Precio</th><th role="columnheader" scope="col" class="fg-align-center">Estado</th><th role="columnheader" scope="col"><span class="visually-hidden">Acciones</span></th></tr></thead>
                            <tbody role="rowgroup">
                                <tr role="row" v-if="entityList.extras.loading" class="fg-table__state"><td role="cell" colspan="5"><FgListLoading label="Buscando productos…"/></td></tr>
                                <template v-else-if="entityList.records.data.length">
                                    <tr role="row" v-for="record in entityList.records.data" :key="record.id">
                                        <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Identificación</span><div class="fg-record-table__value"><div class="fg-product-codes"><span>{{ record.internal_code }}</span><small v-if="record.barcode">{{ record.barcode }}</small></div></div></td>
                                        <CatalogRowIdentity :kind="record.is_dish ? 'recipe' : 'product'" :cover="record.image_urls?.[0]" :name="record.name" :description="record.description"/>
                                        <td role="cell" class="fg-align-end"><span class="fg-record-table__label" aria-hidden="true">Precio</span><div class="fg-record-table__value"><CatalogPriceCell :record="record"/></div></td>
                                        <td role="cell" class="fg-record-table__state fg-align-center"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
                                        <td role="cell" class="fg-record-table__actions fg-align-center">
                                            <div v-if="productActions.view || productActions.update" class="fg-product-actions">
                                                <FgButton v-if="productActions.view" tone="link" class="fg-button--small" :aria-label="`Ver ficha de ${record.name}`" @click="openProductDetail(record, $event.currentTarget)">Ver ficha</FgButton>
                                                <TableActionsDropdown v-if="productActions.update || (productActions.view && record.barcode)" :label="'Acciones de ' + record.name">
                                                    <li v-if="productActions.update"><button type="button" class="fg-menu__item" @click="openModal(record)">Editar producto</button></li>
                                                    <li v-if="productActions.view && record.barcode"><BarcodeDownloadButton menu-item tooltip="Descargar código de barras" :value="record.barcode" :file-name="record.internal_code"/></li>
                                                </TableActionsDropdown>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                                <tr role="row" v-else class="fg-table__state"><td role="cell" colspan="5"><FgEmptyState :state="listFailed ? 'error' : 'empty'" :title="listStateTitle" :description="listStateDescription">
                                    <div v-if="listFailed || hasListCursor || (!hasAppliedFilters && (productActions.create || productActions.import))" class="fg-empty__actions">
                                        <FgButton v-if="listFailed" tone="secondary" @click="listEntity(listRequestLink)">Volver a intentar</FgButton>
                                        <FgButton v-if="hasListCursor" tone="secondary" @click="resetListCursor">Volver al inicio</FgButton>
                                        <template v-else-if="!listFailed"><FgButton v-if="productActions.create" icon="fa-solid fa-plus" @click="openModal()">Agregar producto</FgButton><FgButton v-if="productActions.import" tone="secondary" @click="openImportModal">Importar productos</FgButton></template>
                                    </div>
                                </FgEmptyState></td></tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                </section>
                <CursorPaginator v-if="showListPagination" singular="producto" plural="productos" aria-label="Paginación de productos"
                    :pagination="entityList.records" :loading="entityList.extras.loading" :failed="listFailed" :has-cursor="hasListCursor"
                    @navigate="listEntity" @reset="resetListCursor"/>
            </div>
        </InitialLoadTransition>
        <ProductImportModal v-if="productActions.import" ref="productImportModal" :import-route="routeActions.import" :internal-code-prefix="options.internal_code_prefixes?.product" :file-validation="options.import_validation ?? null" :warehouses="warehouses" @imported="handleProductsImported"/>
        <ProductDetailModal v-if="productActions.view" ref="productDetailModal" @fallback-focus="$refs.productSearch?.focus({preventScroll: true})"/>
        <AddProduct v-if="productActions.create || productActions.update" ref="productEditor" :show-trigger="false" :initial-options="options" @saved="listEntity({})"/>
    </main>
</template>
<script>
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";

import {downloadCatalogList} from "@System/Components/Catalogs/downloadCatalogList.js";
import {catalogQueryError, fetchCatalogPage, hasCatalogCursor} from "@System/Components/Catalogs/catalogDirectory.js";
import {ALL_CATALOG_STATUSES} from "@System/Components/Catalogs/catalogFilterOptions.js";
import CatalogPriceCell from "@System/Components/Catalogs/CatalogPriceCell.vue";
import CatalogRowIdentity from "@System/Components/Catalogs/CatalogRowIdentity.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import CatalogListSkeleton from "@System/Components/Catalogs/CatalogListSkeleton.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {initCrudModule} from "@System/Helpers/ModuleFactory.js";
import * as Requests from "@System/Helpers/Requests.js";
import BarcodeDownloadButton from "@System/Components/BarcodeDownloadButton.vue";
import ProductImportModal from "@System/Components/Catalogs/Products/ProductImportModal.vue";
import ProductDetailModal from "@System/Components/Catalogs/Products/ProductDetailModal.vue";
import AddProduct from "@System/Components/Catalogs/Products/AddProduct.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import {PRODUCT_TEXTS} from "@System/Components/Catalogs/Products/productFormConfig.js";


const MODULE_CONFIG = {
    entity: "products",
    menuId: "menu-items-products",
    pageTitle: "Productos",
    pageTitleSingular: "Producto",
    breadcrumbParent: "Catálogo comercial",
    perPage: 10,
    hasDownloadRecords: true,
    hasImportRecords: true
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "internal_code", label: "Código interno"},
    {code: "barcode", label: "Código de barras"},
    {code: "name", label: "Nombre"},
    {code: "brand", label: "Marca"},
    {code: "description", label: "Descripción comercial"},
    {code: "price", label: "Precio de venta"}
];

const MODULE = {
    config: MODULE_CONFIG,
    texts: PRODUCT_TEXTS,
    filterOptions: FILTER_OPTIONS
};

export default {
    mixins: [LatestListRequestMixin],
    name: "ProductsMain",
    components: {CatalogRowIdentity, ResponsiveTable, FgListLoading, CursorPaginator, StatusBadge,FgSelect,FgButton, FgField, FgFilterActions, FgEmptyState, ActionsDropdown,
        CatalogPriceCell,
        InitialLoadTransition,
        CatalogListSkeleton,
        BarcodeDownloadButton,
        ProductImportModal,
        ProductDetailModal,
        AddProduct,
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

        return {
            ...crudModule,
            MODULE,
            isExporting: false,
            initialLoading: true,
            sortDirection: "asc",
            sortOptions: [{code: "asc", label: "Nombre A–Z"}, {code: "desc", label: "Nombre Z–A"}],
            listFailed: false,
            listError: "",
            listRequestLink: null,
            hadListPagination: false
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
        else this.listFailed = true;
    },
    beforeUnmount() {

        Alerts.tooltips({show: false});

    },
    methods: {
        async initParams() {

            this.options.actions = {};
            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert: true
            });

            const valid = Requests.valid({result: response});
            if(valid && response?.data?.config) {

                this.options.actions = response.data.config.actions ?? {};
                this.options.brands     = response.data.config.brands;
                this.options.categories = response.data.config.categories;
                this.options.currencies = response.data.config.currencies;
                this.options.statuses   = response.data.config.statuses;
                this.options.timezone = response.data.config.timezone;
                this.options.warehouses = response.data.config.warehouses;
                this.options.internal_code_prefixes = response.data.config.internal_code_prefixes ?? {};
                this.options.catalog_image_limit = response.data.config.catalog_image_limit ?? 10;
                this.options.catalog_image_validation = response.data.config.catalog_image_validation;
                this.options.validation = response.data.config.validation;
                this.options.reference_validation = response.data.config.reference_validation;
                this.options.import_validation = response.data.config.import_validation;

            }

            return valid;

        },
        async listEntity(link = null) {
            const list = this.entityList;
            const ticket = this.beginEntityListRequest();
            this.listRequestLink = typeof link === "object" ? link?.url || null : link;
            this.hadListPagination = Boolean(list.records.data.length) || (list.extras.loading && this.hadListPagination);
            list.extras.loading = true;
            list.records = emptyCursorPagination();
            this.listFailed = false;
            this.listError = "";
            try {
                const page = await fetchCatalogPage({
                    route: list.extras.route,
                    link: this.listRequestLink,
                    filters: this.getListFilters(),
                    perPage: this.MODULE.config.perPage
                }, ticket.signal);
                if(ticket.current()) list.records = page;
            } catch(error) {
                if(!ticket.current()) return;
                this.listFailed = true;
                this.listError = catalogQueryError(error);
            } finally {
                if(ticket.current()) {
                    list.extras.loading = false;
                    this.$nextTick(() => Alerts.tooltips({}));
                    this.entityListRequest.finish(ticket);
                }
            }
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listEntity({});
        },
        async clearProductFilters() {
            this.entityList.filters.filter_by = this.MODULE.filterOptions[0];
            this.entityList.filters.word = "";
            this.entityList.filters.status = this.statusFilterOptions[0];
            await this.handleSearch();
            this.$refs.productSearch?.focus({preventScroll: true});
        },
        async resetListCursor() {
            await this.listEntity();
            this.$refs.productSearch?.focus({preventScroll: true});
        },
        handleSearch() {
            this.entityList.appliedFilters = {...this.entityList.filters};
            return this.listEntity({});
        },
        getListFilters() {
            const filters = (this.entityList.appliedFilters ??= {...this.entityList.filters});
            return {
                filter_by: filters.filter_by?.code,
                word: filters.word,
                ...(filters.status?.code ? {status: filters.status.code} : {}),
                sort_direction: this.sortDirection
            };
        },
        async downloadRecords() {
            if(this.initialLoading || !this.productActions.export || this.isExporting) return;
            this.isExporting = true;
            try {
                await downloadCatalogList({
                    resource: "productos",
                    route: this.routeActions.export,
                    filters: this.getListFilters(),
                    fileName: "productos.xlsx"
                });
            } finally {
                this.isExporting = false;
            }
        },
        openImportModal() {

            if(this.initialLoading || !this.productActions.import) return;
            Alerts.tooltips({show: false});
            this.$refs.productImportModal?.open();

        },
        async handleProductsImported() {

            await this.listEntity({});

        },
        openModal(record = null) {

            if(this.initialLoading || !(record?.id ? this.productActions.update : this.productActions.create)) return;
            this.$refs.productEditor?.open(record);

        },
        openProductDetail(record, opener) {

            if(this.initialLoading || !this.productActions.view) return;
            this.$refs.productDetailModal?.open(record, opener);

        },

    },
    computed: {
        productActions() {
            const actions = this.options.actions ?? {};
            return Object.fromEntries(["view", "create", "update", "import", "export"].map(action => [action, actions[action] === true]));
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
        warehouses() {

            return this.options?.warehouses?.records ?? [];

        },
        statusFilterOptions() {
            return [ALL_CATALOG_STATUSES, ...(this.options?.statuses ?? []).map(({code, label}) => ({code, label}))];
        },
        filterStatusValue: {
            get() { return this.entityList.filters.status || this.statusFilterOptions[0]; },
            set(value) { this.entityList.filters.status = value || this.statusFilterOptions[0]; }
        },
        hasAppliedFilters() {
            const filters = this.entityList.appliedFilters ?? {};
            return Boolean(filters.word?.trim() || filters.status?.code);
        },
        hasListCursor() {
            return hasCatalogCursor(this.listRequestLink);
        },
        showListPagination() {
            return !this.listFailed && (this.entityList.extras.loading ? this.hadListPagination : Boolean(this.entityList.records.data.length));
        },
        listStateTitle() {
            if(this.listFailed) return "No se pudo cargar el listado";
            if(this.hasListCursor) return "No hay productos en esta página";
            return this.hasAppliedFilters ? "No encontramos productos con estos filtros" : "Aún no hay productos registrados";
        },
        listStateDescription() {
            if(this.listFailed) return this.listError || "Vuelve a intentar la consulta.";
            if(this.hasListCursor) return "Los registros pueden haber cambiado. Vuelve al inicio para continuar.";
            if(this.hasAppliedFilters) return "Prueba con otro estado o término, o limpia los filtros.";
            return this.productActions.create || this.productActions.import
                ? "Agrega un producto o importa un archivo para empezar."
                : "Los productos aparecerán aquí cuando estén registrados.";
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

            return filterBy ? `Buscar por ${(filterBy.label || "...").toLowerCase()}` : "Buscar productos";

        },
    }
};
</script>
