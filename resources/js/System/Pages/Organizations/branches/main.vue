<template>
    <FgPageHeader title="Sucursales" description="Administra las sedes de tu empresa y consulta sus datos de operación.">
        <template #actions>
            <button v-if="branchActions.create" type="button" class="fg-button" :disabled="initialLoading" @click="openModal()"><i class="fa-solid fa-plus" aria-hidden="true"/><span>Agregar sucursal</span></button>

        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <CatalogListSkeleton v-if="initialLoading" kind="branches" label="sucursales"/>
        <main v-else class="fg-entity">
            <!-- Filters -->
            <FiltersSection
                :filter-by-value="filterByValue"
                @update:filterByValue="filterByValue = $event"
                :filter-word-value="filterWordValue"
                @update:filterWordValue="filterWordValue = $event"
                :filter-by-options="filterByOptions"
                :search-placeholder="searchPlaceholder"
                :loading="entityList.extras.loading"
                :filter-by-title="MODULE.texts.filters.filterBy"
                :search-title="MODULE.texts.filters.search"
                :add-button-text="MODULE.texts.actions.add"
                :show-add-button="false" show-clear-button
                :title-class="[config.forms.classes.title]"
                :select-class="config.forms.classes.select2"
                @search="handleSearch"
                @add="openModal()">
                <template #secondaryActions>
                    <div class="dropdown">
                        <ActionsDropdown :disabled="entityList.extras.loading">
                            <li>
                                <button type="button" class="dropdown-item" @click="toggleSeriesAudit">
                                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                                    <span>{{ seriesAudit.visible ? 'Ocultar auditoría de series' : 'Auditoría de series' }}</span>
                                </button>
                            </li>
                            <li v-if="seriesAudit.visible">
                                <button type="button" class="dropdown-item" :disabled="seriesAudit.loading || seriesAudit.exporting" @click="downloadSeriesAudit">
                                    <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                                    <span>Descargar auditoría</span>
                                </button>
                            </li>
                        </ActionsDropdown>
                    </div>
                </template>
            </FiltersSection>

            <section v-if="seriesAudit.visible" class="fg-entity-list fg-branch-series-audit">
                <header class="fg-list-heading px-3">
                    <h2 class="fg-section-title">Auditoría de series</h2>
                    <ListOrderSelect :model-value="seriesAudit.sortDirection" :options="seriesAudit.sortOptions" :disabled="seriesAudit.loading" @update:modelValue="changeSeriesAuditSort"/>
                </header>
                <div class="fg-branch-series-audit__summary">
                    <span>
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        Bitácora de emisiones, anulaciones y saltos de correlativo.
                    </span>
                    <strong v-if="!seriesAudit.loading && !seriesAudit.failed" :class="seriesAudit.gaps.length ? 'text-warning' : 'text-success'">
                        {{ seriesAudit.gaps.length ? `${seriesAudit.gaps.length} saltos detectados` : 'Sin saltos detectados' }}
                    </strong>
                </div>
                <Loader v-if="seriesAudit.loading"/>
                <FgEmptyState v-else-if="seriesAudit.failed" state="error" title="No se pudo cargar la auditoría" description="Vuelve a intentar la consulta."><button type="button" class="fg-button fg-button--secondary" @click="loadSeriesAudit()">Volver a intentar</button></FgEmptyState>
                <ResponsiveTable v-else-if="seriesAudit.records.data?.length > 0">
                    <table class="fg-table fg-entity-table mb-0">
                        <thead class="fg-table-header-surface">
                            <tr>
                                <th>Fecha</th>
                                <th>Sucursal</th>
                                <th>Serie</th>
                                <th class="text-end">Correlativo</th>
                                <th>Acción</th>
                                <th>Origen</th>
                                <th>Responsable</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="record in seriesAudit.records.data" :key="record.id">
                                <td>{{ formatDateTime(record.occurred_at) }}</td>
                                <td>{{ record.branch_name || '-' }}</td>
                                <td>
                                    <strong class="fg-entity-primary">{{ record.serie_code }}{{ record.serie_number }}</strong>
                                </td>
                                <td class="text-end fw-medium">{{ record.sequential }}</td>
                                <td>
                                    <span :class="['fg-badge', record.action === 'issued' ? 'fg-status-active' : 'fg-status-inactive']">
                                        {{ seriesActionLabel(record.action) }}
                                    </span>
                                </td>
                                <td>{{ record.source || '-' }}</td>
                                <td>{{ record.user_name || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>

                </ResponsiveTable>
                <WithoutData v-else type="image" text="Sin movimientos de series" description="No se registran emisiones ni anulaciones con los filtros actuales."/>
                <Paginator cursor :has-cursor="seriesAudit.hasCursor" :failed="seriesAudit.failed" :links="seriesAudit.records.links" :pagination="seriesAudit.records" :loading="seriesAudit.loading" @clickPage="loadSeriesAudit"/>
            </section>

            <!-- Records -->
            <header class="fg-list-heading">
                <h2 class="fg-section-title">{{ listTitle }}</h2>
                <ListOrderSelect :model-value="sortDirection" :disabled="entityList.extras.loading" @update:modelValue="changeSort"/>
            </header>
            <section class="fg-entity-list fg-branches-list" aria-label="Listado de sucursales">
                <ResponsiveTable>
                    <table class="fg-table fg-entity-table fg-entity-table--directory mb-0 fg-record-table" role="table">
                        <colgroup>
                            <col style="width: 20%;">
                            <col style="width: 18%;">
                            <col style="width: 19%;">
                            <col style="width: 19%;">
                            <col style="width: 10%;">
                            <col style="width: 8%;">
                            <col style="width: 6%;">
                        </colgroup>
                        <thead class="fg-table-header-surface" role="rowgroup">
                            <tr role="row">
                                <th role="columnheader" scope="col">Identificación</th>
                                <th role="columnheader" scope="col">Sucursal</th>
                                <th role="columnheader" scope="col">Ubicación</th>
                                <th role="columnheader" scope="col">Contacto</th>
                                <th class="text-center" role="columnheader" scope="col">Aforo</th>
                                <th class="text-center" role="columnheader" scope="col">Estado</th>
                                <th class="text-center" role="columnheader" scope="col"><span class="visually-hidden">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            <tr class="fg-table__state" v-if="entityList.extras.loading" role="row">
                                <td colspan="7" class="py-4" role="cell"><FgListLoading label="Buscando sucursales…"/></td>
                            </tr>
                            <tr v-else-if="entityList.extras.loadFailed" class="fg-table__state" role="row"><td colspan="7" role="cell"><FgEmptyState state="error" title="No se pudieron cargar las sucursales" description="Vuelve a intentar con los filtros aplicados."><button type="button" class="fg-button fg-button--secondary" @click="listEntity({})">Volver a intentar</button></FgEmptyState></td></tr>
                        <template v-else-if="entityList.records.data?.length > 0">
                                <tr v-for="record in entityList.records.data" :key="record.id" role="row">
                                    <td class="fg-entity-table__identification-cell" role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Código interno</span>
                                        <div class="fg-record-table__value">
                                            <span class="fg-copy-value">
                                                <span class="fg-entity-code" v-text="record.internal_code || '—'"></span>
                                                <CopyButton v-if="record.internal_code" :value="record.internal_code" label="Código interno"/>
                                            </span>
                                        </div>
                                    </td>
                                    <td role="cell" class="fg-record-table__identity">
                                        <span class="fg-entity-table__name" v-text="record.name"></span>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Ubicación</span>
                                        <div class="fg-record-table__value">
                                            <span class="fg-branches-list__primary" v-text="record.address || 'Sin dirección'"></span>
                                            <span v-if="record.reference" class="fg-entity-table__meta" v-text="record.reference"></span>
                                        </div>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Contacto</span>
                                        <div class="fg-record-table__value">
                                            <span class="fg-branches-list__primary" v-text="record.telephone || 'Sin teléfono'"></span>
                                            <span v-if="record.email" class="fg-entity-table__meta" v-text="record.email"></span>
                                        </div>
                                    </td>
                                    <td class="text-center" role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Aforo</span>
                                        <span class="fg-record-table__value" v-text="record.capacity ?? '—'"></span>
                                    </td>
                                    <td class="text-center fg-record-table__state" role="cell"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
                                    <td class="text-center fg-record-table__actions" role="cell">
                                        <TableActionsDropdown :label="`Acciones de ${record.name}`">
                                            <li v-if="cashRegisterActions.view"><button type="button" class="dropdown-item" @click="$refs.cashRegisters.open(record, $event.currentTarget)">Gestionar cajas</button></li>
                                            <li v-if="restaurantLayoutActions.view"><button type="button" class="dropdown-item" @click="$refs.restaurantLayout.open(record, $event.currentTarget)">Pisos y mesas</button></li>
                                            <li v-if="branchActions.update">
                                                <button type="button" class="dropdown-item" @click="openModal(record)">
                                                    <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                                    <span>Editar sucursal</span>
                                                </button>
                                            </li>
                                            <li v-if="isDefined(record.map_url)">
                                                <a :href="record.map_url" class="dropdown-item" target="_blank" rel="noopener noreferrer">
                                                    <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i>
                                                    <span>Ver mapa</span>
                                                </a>
                                            </li>
                                        </TableActionsDropdown>
                                    </td>
                                </tr>
                            </template>
                            <tr class="fg-table__state" v-else role="row">
                                <td colspan="7" role="cell"><FgEmptyState :title="entityList.appliedFilters?.word ? 'No hay coincidencias' : 'Aún no hay sucursales registradas'" :description="entityList.appliedFilters?.word ? 'Prueba con otros filtros.' : undefined"/></td>
                            </tr>
                        </tbody>
                    </table>
                </ResponsiveTable>
            </section>

            <!-- Pagination -->
            <Paginator cursor :has-cursor="entityList.extras.hasCursor" :failed="entityList.extras.loadFailed" :links="entityList.records.links" :pagination="entityList.records" :loading="entityList.extras.loading" @clickPage="listEntity"/>
        </main>
    </InitialLoadTransition>

    <BranchCashRegistersModal ref="cashRegisters"/>
    <BranchRestaurantLayoutModal ref="restaurantLayout" :allowed="restaurantLayoutActions.view"/>
    <!-- Modal: Create/Update -->
    <FormModal
        :modal-id="forms[entity].createUpdate.extras.modals.default.id"
        :title="isUpdate ? 'Editar sucursal' : 'Agregar sucursal'"
        modal-class="fg-modal--editor"
        modal-size="modal-lg"
        @submit="saveEntity" :close-disabled="isSaving" :submit-disabled="isSaving" :submit-button-text="isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar sucursal'">
        <template #body>
            <div class="fg-editor">
            <SectionNavigation
                v-model="activeFormTab"
                :tabs="formTabs"
                :has-errors="tabHasErrors"
                id-prefix="branch"
                shared-controls-id="branch-form-panel"

                label="Secciones de la sucursal"/>
            <form class="fg-editor__panel" @submit.prevent="saveEntity">
                <div id="branch-form-panel" class="row g-3" role="tabpanel" :aria-labelledby="`branch-tab-trigger-${activeFormTab}`">
                            <InternalCodeInput
                                v-show="activeFormTab === 'general'"
                                v-model="forms[entity].createUpdate.data.internal_code"
                                v-bind="{...internalCodeInputProps(forms[entity].createUpdate.data), ...systemFieldAttrs('branches', 'internal_code')}"
                                hasDiv
                                :title="MODULE.texts.form.internalCode"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                :showCharCounter="false"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.internal_code"
                                xl="4"
                                lg="4" data-validation-field="internal_code">
                                <template #action v-if="!isUpdate"><button type="button" class="fg-link" :disabled="isSaving" @click="generateCodeAction">Generar</button></template>
                            </InternalCodeInput>
                            <InputText
                                v-show="activeFormTab === 'general'"
                                v-model="forms[entity].createUpdate.data.name"
                                hasDiv
                                :title="MODULE.texts.form.name"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                v-bind="systemFieldAttrs('branches', 'name')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.name"
                                xl="8"
                                lg="8" data-validation-field="name"/>
                            <InputText
                                v-show="activeFormTab === 'location'"
                                v-model="forms[entity].createUpdate.data.address"
                                hasDiv
                                :title="MODULE.texts.form.address"
                                :titleClass="[config.forms.classes.title]"
                                v-bind="systemFieldAttrs('branches', 'address')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.address"
                                xl="6"
                                lg="6" data-validation-field="address"/>
                            <InputText
                                v-show="activeFormTab === 'location'"
                                v-model="forms[entity].createUpdate.data.reference"
                                hasDiv
                                :title="MODULE.texts.form.reference"
                                :titleClass="[config.forms.classes.title]"
                                v-bind="systemFieldAttrs('branches', 'reference')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.reference"
                                xl="6"
                                lg="6" data-validation-field="reference"/>
                            <InputText
                                v-show="activeFormTab === 'contact'"
                                v-model="forms[entity].createUpdate.data.telephone"
                                hasDiv
                                :title="MODULE.texts.form.telephone"
                                :titleClass="[config.forms.classes.title]"
                                v-bind="systemFieldAttrs('branches', 'telephone')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.telephone"
                                xl="4"
                                lg="4" data-validation-field="telephone"/>
                            <InputText
                                v-show="activeFormTab === 'contact'"
                                v-model="forms[entity].createUpdate.data.email"
                                hasDiv
                                :title="MODULE.texts.form.email"
                                :titleClass="[config.forms.classes.title]"
                                v-bind="systemFieldAttrs('branches', 'email')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.email"
                                xl="8"
                                lg="8" data-validation-field="email"/>
                            <InputNumber
                                v-show="activeFormTab === 'general'"
                                v-model="forms[entity].createUpdate.data.capacity"
                                hasDiv
                                :title="MODULE.texts.form.capacity"
                                :titleClass="[config.forms.classes.title]"
                                :decimals="0"
                                v-bind="systemFieldAttrs('branches', 'capacity')"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.capacity"
                                xl="4"
                                lg="4" data-validation-field="capacity">
                                <template v-slot:default>
                                    <i class="fa fa-info-circle cursor-pointer text-i-help me-1" data-bs-toggle="tooltip" data-bs-placement="top" :title="MODULE.texts.form.capacityTooltip"></i>
                                </template>
                            </InputNumber>
                            <InputText
                                v-show="activeFormTab === 'location'"
                                v-model="forms[entity].createUpdate.data.map_url"
                                hasDiv
                                :title="MODULE.texts.form.mapUrl"
                                :titleClass="[config.forms.classes.title]"
                                v-bind="systemFieldAttrs('branches', 'map_url')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.map_url"
                                xl="12"
                                lg="12" data-validation-field="map_url"/>
                            <InputSlot
                                v-show="activeFormTab === 'general'"
                                hasDiv
                                :title="MODULE.texts.form.status"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.status"
                                xl="4"
                                lg="4" data-validation-field="status">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.status"
                                        :options="statuses"
                                        :class="config.forms.classes.select2"
                                        :clearable="false"
                                        :searchable="false"/>
                                </template>
                            </InputSlot>
                </div>
            </form>
            </div>
        </template>
    </FormModal>
</template>

<script>
import {systemFieldAttrs, systemFormRules} from "@System/Helpers/SystemFormLimits.js";
import {cursorRequest, emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import {createLatestRequest, LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import { initCrudModule } from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import InternalCodePrefixMixin from "@System/Mixins/InternalCodePrefixMixin.js";
import InternalCodeInput from "@System/Components/Catalogs/InternalCodeInput.vue";
import CatalogListSkeleton from "@System/Components/Catalogs/CatalogListSkeleton.vue";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import BranchCashRegistersModal from "./BranchCashRegistersModal.vue";
import BranchRestaurantLayoutModal from "./BranchRestaurantLayoutModal.vue";

const FORM_TABS = [
    {id: "general", label: "SUCURSAL", description: "Identidad y aforo", icon: "fa-solid fa-building", fields: ["internal_code", "name", "capacity", "status"]},
    {id: "location", label: "UBICACIÓN", description: "Dirección y mapa", icon: "fa-solid fa-location-dot", fields: ["address", "reference", "map_url"]},
    {id: "contact", label: "CONTACTO", description: "Teléfono y correo", icon: "fa-solid fa-address-book", fields: ["telephone", "email"]}
];

const MODULE_CONFIG = {
    entity: "branches",
    menuId: "menu-configuration-branches",
    pageTitle: "Sucursales",
    pageTitleSingular: "Sucursal",
    internalCodeEntity: "branch",
    perPage: 10
};

const FORM_FIELDS = {
    internal_code: "",
    name: "",
    address: "",
    reference: "",
    telephone: "",
    email: "",
    capacity: "",
    map_url: "",
    status: null
};

const FORM_FIELD_CONFIG = {
    internal_code: {trim: false},
    name: {trim: true},
    address: {normalize: true},
    reference: {normalize: true},
    telephone: {normalize: true},
    email: {normalize: true},
    capacity: {toNumber: true},
    map_url: {normalize: true},
    status: {getCode: true}
};

const VALIDATION_RULES = {
    internal_code: {required: true},
    name: {required: true},
    address: {required: false},
    reference: {required: false},
    telephone: {required: false},
    email: {required: false, email: true},
    capacity: {required: false, number: true},
    map_url: {required: false, url: true},
    status: {required: true}
};

const ERROR_LABELS = {
    internal_code: "Código interno",
    name: "Nombre",
    address: "Dirección",
    reference: "Referencia",
    telephone: "Teléfono",
    email: "Correo electrónico",
    capacity: "Aforo",
    map_url: "URL del mapa",
    status: "Estado"
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "internal_code", label: "Código interno"},
    {code: "name", label: "Nombre"},
    {code: "address", label: "Dirección"},
    {code: "reference", label: "Referencia"},
    {code: "telephone", label: "Teléfono"},
    {code: "email", label: "Correo electrónico"}
];

const TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar sucursal"
    },
    form: {
        internalCode: "Código interno",
        name: "Nombre",
        address: "Dirección",
        reference: "Referencia",
        telephone: "Teléfono",
        email: "Correo electrónico",
        capacity: "Aforo",
        capacityTooltip: "Número máximo de personas que admite la sucursal",
        mapUrl: "URL del mapa",
        status: "Estado",
        generateCodeTooltip: "Generar aleatoriamente"
    },
    modal: {
        close: "Cerrar",
        save: "Guardar sucursal"
    }
};

const MODULE = {
    config: MODULE_CONFIG,
    formFields: FORM_FIELDS,
    formFieldConfig: FORM_FIELD_CONFIG,
    validationRules: VALIDATION_RULES,
    errorLabels: ERROR_LABELS,
    texts: TEXTS,
    filterOptions: FILTER_OPTIONS
};

export default {
    name: "BranchesMain",
    mixins: [EntityFormFeedback, LatestListRequestMixin, InternalCodePrefixMixin],
    components: {ListOrderSelect, ResponsiveTable, FgListLoading, FgSelect, FgEmptyState, FgPageHeader, ActionsDropdown, InternalCodeInput, InitialLoadTransition, SectionNavigation, CatalogListSkeleton, FormModal, BranchCashRegistersModal, BranchRestaurantLayoutModal},
    data() {

        const crudModule = initCrudModule({
            entity: MODULE.config.entity,
            menuId: MODULE.config.menuId,
            pageTitle: MODULE.config.pageTitle,
            pageTitleSingular: MODULE.config.pageTitleSingular
        });

        crudModule.lists[MODULE.config.entity].filters.filter_by = MODULE.filterOptions[0];
        crudModule.forms[MODULE.config.entity].createUpdate.data = Forms.initFormData(MODULE.formFields);

        return {
            sortDirection: "asc",
            ...crudModule,
            MODULE: MODULE,
            isInitialized: false,
            isSaving: false,
            cashRegisterActions: {view: false, create: false, update: false},
            restaurantLayoutActions: {view: false, create: false, update: false},
            branchActions: {create: false, update: false},
            activeFormTab: FORM_TABS[0].id,
            initialLoading: true,
            seriesAudit: {
                visible: false,
                loading: false,
                exporting: false,
                hasCursor: false,
                failed: false,
                sortDirection: "desc",
                sortOptions: [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}],
                records: emptyCursorPagination(),
                gaps: []
            }
        };

    },
    beforeUnmount() { this.seriesAuditRequest?.cancel(); },
    mounted: async function() {

        navbarItem("menu-parent-configuration", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        let initialized;

        try {
            initialized = await this.initParams();
            this.isInitialized = true;
        } finally {
            this.initialLoading = false;
        }

        if(initialized) await this.listEntity({});
        this.$nextTick(() => Alerts.tooltips({}));
    },
    methods: {
        systemFieldAttrs,
        async initParams() {

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert: true
            });

            if(response?.data?.config) {

                this.options.statuses = response.data.config.statuses;
                this.cashRegisterActions = {view: response.data.config.cashRegisterActions?.view === true, create: response.data.config.cashRegisterActions?.create === true, update: response.data.config.cashRegisterActions?.update === true};
                this.restaurantLayoutActions = {view: response.data.config.restaurantLayoutActions?.view === true, create: response.data.config.restaurantLayoutActions?.create === true, update: response.data.config.restaurantLayoutActions?.update === true};
                this.branchActions = {create: response.data.config.actions?.create === true, update: response.data.config.actions?.update === true};
                this.options.internal_code_prefixes = response.data.config.internal_code_prefixes ?? {};

            }

            return Requests.valid({result: response});

        },
        // List
        async listEntity(params = null) {
            const ticket = this.beginEntityListRequest();

            const entityList   = this.lists[this.entity];
            const emptyRecords = emptyCursorPagination();
            const filters      = (entityList.appliedFilters ??= {...entityList.filters});
            const filterData   = {pagination: "cursor", per_page: 10, filter_by: filters.filter_by?.code, word: filters.word, sort_direction: this.sortDirection};

            entityList.extras.loading = true;
            entityList.extras.loadFailed = false;
            this.entityList.records = emptyCursorPagination();

            try {

                const url = this.isDefined(params) && typeof params === "object" ? params.url : params;

                const request = cursorRequest(entityList.extras.route, url, filterData);
                entityList.extras.hasCursor = Boolean(request.data.cursor);

                const response = await Requests.get({...request, showAlert: true, signal: ticket.signal});
                if(!ticket.current()) return;
                entityList.extras.loadFailed = !response?.bool;

                entityList.records = response?.bool ? (response.data || emptyCursorPagination()) : emptyCursorPagination();

            }catch(error) {
                if(!ticket.current()) return;
                entityList.extras.loadFailed = true;

                entityList.records = emptyRecords;

            }finally {
                if(!ticket.current()) return;

                entityList.extras.loading = false;

                this.entityListRequest.finish(ticket);
            }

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
        async toggleSeriesAudit() {

            this.seriesAudit.visible = !this.seriesAudit.visible;

            if(this.seriesAudit.visible && !this.seriesAudit.records.data?.length) {

                await this.loadSeriesAudit({});

            }

            Alerts.tooltips({time: 250});

        },
        changeSeriesAuditSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.seriesAudit.sortDirection) return;
            this.seriesAudit.sortDirection = direction;
            return this.loadSeriesAudit();
        },
        async loadSeriesAudit(params = null) {
            this.seriesAuditRequest ??= createLatestRequest();
            const ticket = this.seriesAuditRequest.start();
            const request = cursorRequest(this.routeActions.seriesAudit, params, {
                pagination: "cursor", per_page: 10, sort_direction: this.seriesAudit.sortDirection
            });
            this.seriesAudit.hasCursor = Boolean(request.data.cursor);
            this.seriesAudit.loading = true;
            this.seriesAudit.failed = false;
            this.seriesAudit.records = emptyCursorPagination();
            this.seriesAudit.gaps = [];
            try {
                const response = await Requests.get({...request, signal: ticket.signal, showAlert: true});
                if(!ticket.current()) return;
                this.seriesAudit.failed = !response?.bool;
                if(response?.bool) {
                    this.seriesAudit.records = response.data.data || emptyCursorPagination();
                    this.seriesAudit.gaps = response.data.gaps || [];
                }
            } catch {
                if(ticket.current()) this.seriesAudit.failed = true;
            } finally {
                if(!ticket.current()) return;
                this.seriesAudit.loading = false;
                this.seriesAuditRequest.finish(ticket);
            }
        },
        async downloadSeriesAudit() {
            if(this.seriesAudit.loading || this.seriesAudit.exporting) return;
            this.seriesAudit.exporting = true;
            try {
                await Requests.downloadExport({
                    route: this.routeActions.seriesAuditExport,
                    data: {sort_direction: this.seriesAudit.sortDirection},
                    fileName: "auditoria-correlativos.csv",
                    format: "CSV",
                    loadingTitle: "Preparando auditoría de series"
                });
            } finally {
                this.seriesAudit.exporting = false;
            }
        },
        // Forms
        openModal(record = null) {
            if(!(this.isDefined(record) ? this.branchActions.update : this.branchActions.create)) return;

            const entityForms = this.forms[this.entity].createUpdate;

            entityForms.errors = {};
            Forms.clearFormData(entityForms.data, this.MODULE.formFields);
            this.activeFormTab = FORM_TABS[0].id;

            if(this.isDefined(record)) {

                // Map record data to form
                const statusOption = this.statuses.find(s => s.code === record.status);

                entityForms.data.id            = record.id;
                entityForms.data.internal_code = this.setEditableInternalCode(record.internal_code);
                entityForms.data.name          = record.name;
                entityForms.data.address       = record.address;
                entityForms.data.reference     = record.reference;
                entityForms.data.telephone     = record.telephone;
                entityForms.data.email         = record.email;
                entityForms.data.capacity      = record.capacity;
                entityForms.data.map_url       = record.map_url;
                entityForms.data.status        = statusOption;

            }else {

                // Set defaults for new record
                entityForms.data.internal_code = this.setEditableInternalCode(this.generateCode({length: 7}), true);
                entityForms.data.status        = this.statuses.length > 0 ? this.statuses[0] : null;

            }

            Alerts.modals({type: "show", id: entityForms.extras.modals.default.id});
            Alerts.tooltips({show: true, time: 500});

        },
        generateCodeAction() {

            this.forms[this.entity].createUpdate.data.internal_code = this.generateCode({length: 7});

            Alerts.toastrs({type: "success", subtitle: "Código interno generado correctamente."});
            Alerts.tooltips({show: false});

        },
        async saveEntity() {

            if(this.isSaving || !(this.isUpdate ? this.branchActions.update : this.branchActions.create)) return;

            const entityForms = this.forms[this.entity].createUpdate;

            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando sucursal…");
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
                const requestMethod = isUpdate ? "patch" : "post";
                const route         = this.routeActions[isUpdate ? "update" : "store"];
                const result        = await Requests[requestMethod]({route, data: preparedData, id});

                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();

                    Alerts.modals({type: "hide", id: entityForms.extras.modals.default.id});
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg});

                    Forms.clearFormData(entityForms.data, this.MODULE.formFields);

                    this.listEntity({});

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

            const result = Forms.validateFormData({...formData, ...this.internalCodePayload(formData.internal_code)}, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

            return result;

        },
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
        // Helpers
        // Others
        isDefined(value) {

            return Utils.isDefined({value});

        },
        generateCode({length}) {

            return Utils.generateCode({length});

        },
        formatDateTime(value) {

            if(!value) return "-";

            return new Date(value).toLocaleString("es-PE");

        },
        seriesActionLabel(action) {

            return {issued: "Emitido", cancelled: "Anulado"}[action] || action || "-";

        },
    },
    computed: {
        listTitle() {
            const word = this.entityList.appliedFilters?.word?.trim();
            return word ? "Resultados de «" + word + "»" : "Sucursales registradas";
        },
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
        statuses() {

            return (this.options?.statuses ?? []).map(e => ({code: e.code, label: e.label}));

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

            const rules = Utils.cloneJson(this.MODULE.validationRules);

            return systemFormRules('branches', rules);

        }
    }
};
</script>

<style scoped>
.fg-branch-form-section {
    min-height: 10rem;
}

@media (max-width: 575.98px) {
    .fg-branch-form-section {
        min-height: 0;
    }
}
</style>
