<template>
    <FgPageHeader title="Sucursales" description="Administra las sedes de tu empresa y consulta sus datos de operación.">
        <template #actions>
            <FgButton v-if="branchActions.create" icon="fa-solid fa-plus" :disabled="initialLoading || initFailed" @click="openModal()">Agregar sucursal</FgButton>
        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <CatalogListSkeleton v-if="initialLoading" kind="branches" label="sucursales" show-order show-status/>
        <main v-else-if="initFailed" aria-label="Sucursales">
            <FgEmptyState state="error" title="No se pudo preparar Sucursales" description="Revisa tu conexión y vuelve a intentarlo.">
                <FgButton tone="secondary" @click="initializeBranches">Volver a intentar</FgButton>
            </FgEmptyState>
        </main>
        <main v-else class="fg-entity">
            <section class="fg-filters fg-catalog-filters fg-catalog-filters--status" role="search" aria-label="Filtros de sucursales">
                <FgField label="Buscar por" v-slot="{id}">
                    <FgSelect :input-id="id" v-model="filterByValue" :options="filterByOptions" :clearable="false" :searchable="false"
                        :disabled="entityList.extras.loading"/>
                </FgField>
                <SearchInput ref="directorySearch" v-model="filterWordValue" title="Búsqueda" :placeholder="searchPlaceholder"
                    v-bind="systemFieldAttrs('branchDirectoryFilters', 'word')" :disabled="entityList.extras.loading" @search="handleSearch"/>
                <FgField label="Estado" v-slot="{id}">
                    <FgSelect :input-id="id" v-model="entityList.filters.status" :options="statusFilterOptions" :clearable="false" :searchable="false"
                        :disabled="entityList.extras.loading"/>
                </FgField>
                <div class="fg-filter-bar__actions">
                    <FgFilterActions :loading="entityList.extras.loading" @search="handleSearch" @clear="clearBranchFilters"/>
                </div>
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
                            <tr v-else-if="entityList.extras.loadFailed" class="fg-table__state" role="row">
                                <td colspan="7" role="cell"><FgEmptyState state="error" title="No se pudieron cargar las sucursales"
                                    :description="entityList.extras.hasCursor ? 'Vuelve a intentar o regresa al inicio con los mismos filtros.' : 'Vuelve a intentar con los filtros aplicados.'">
                                    <FgButton tone="secondary" @click="listEntity(listRequestLink)">Volver a intentar</FgButton>
                                </FgEmptyState></td>
                            </tr>
                        <template v-else-if="entityList.records.data?.length > 0">
                                <tr v-for="record in entityList.records.data" :key="record.id" role="row">
                                    <td class="fg-entity-table__identification-cell" role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Código interno</span>
                                        <span class="fg-record-table__value fg-branches-list__primary" v-text="record.internal_code || '—'"></span>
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
                                            <span class="fg-branches-list__primary" v-text="record.telephone || record.email || 'Sin contacto'"></span>
                                            <span v-if="record.telephone && record.email" class="fg-entity-table__meta" v-text="record.email"></span>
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
                                            <li v-if="branchAttendanceLinkRoute && record.status === 'active'"><button type="button" class="dropdown-item" @click="$refs.attendanceLink.open(record, $event.currentTarget)">Enlace de asistencia</button></li>
                                            <li v-if="branchActions.update">
                                                <button type="button" class="dropdown-item" @click="openModal(record)">
                                                    Editar sucursal
                                                </button>
                                            </li>
                                            <li v-if="isDefined(record.map_url)">
                                                <a :href="record.map_url" class="dropdown-item" target="_blank" rel="noopener noreferrer">
                                                    Ver mapa
                                                </a>
                                            </li>
                                        </TableActionsDropdown>
                                    </td>
                                </tr>
                            </template>
                            <tr class="fg-table__state" v-else role="row">
                                <td colspan="7" role="cell"><FgEmptyState :illustration="hasAppliedFilters ? 'search' : 'locations'"
                                    :title="hasAppliedFilters ? 'No encontramos sucursales con estos filtros' : 'Aún no hay sucursales registradas'"
                                    :description="hasAppliedFilters ? 'Cambia el término de búsqueda o el estado.' : 'Las sedes de tu empresa aparecerán aquí cuando se registren.'"/></td>
                            </tr>
                        </tbody>
                    </table>
                </ResponsiveTable>
            </section>

            <!-- Pagination -->
            <CursorPaginator :has-cursor="entityList.extras.hasCursor" :failed="entityList.extras.loadFailed" :pagination="entityList.records"
                :loading="entityList.extras.loading" singular="sucursal" plural="sucursales" @navigate="listEntity" @reset="resetListCursor"/>
        </main>
    </InitialLoadTransition>

    <BranchCashRegistersModal ref="cashRegisters"/>
    <BranchRestaurantLayoutModal ref="restaurantLayout" :allowed="restaurantLayoutActions.view" :routes="restaurantLayoutRoutes"/>
    <BranchAttendanceLinkModal v-if="branchAttendanceLinkRoute" ref="attendanceLink" :route-template="branchAttendanceLinkRoute"
        :validity="branchAttendanceLinkValidity"/>
    <FormModal
        :modal-id="forms[entity].createUpdate.extras.modals.default.id"
        :title="isUpdate ? 'Editar sucursal' : 'Agregar sucursal'"
        modal-class="fg-modal--editor"
        modal-size="modal-lg"
        @hidden="$refs.branchFormNavigation?.closeSectionNavigation(false)"
        @submit="saveEntity" @hide="guardEntityFormClose" :close-disabled="isSaving" :submit-disabled="isSaving" :submit-button-text="isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar sucursal'">
        <template #body>
            <div class="fg-editor fg-branch-editor">
                <SectionNavigation ref="branchFormNavigation" v-model="activeFormTab" :tabs="formTabs" :has-errors="tabHasErrors"
                    id-prefix="branch" controls-prefix="branch" label="Secciones de la sucursal"/>
                <form class="fg-editor__panel" @submit.prevent="saveEntity">
                    <section v-show="activeFormTab === 'general'" id="branch-tab-general" class="fg-stack"
                        role="tabpanel" aria-labelledby="branch-tab-trigger-general">
                        <InternalCodeInput
                            v-model="forms[entity].createUpdate.data.internal_code"
                            v-bind="{...internalCodeInputProps(forms[entity].createUpdate.data), ...systemFieldAttrs('branches', 'internal_code')}"
                            :title="MODULE.texts.form.internalCode"
                            :disabled="isSaving"
                            :show-char-counter="false"
                            is-required
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.internal_code"
                            data-validation-field="internal_code">
                            <template #action v-if="!isUpdate"><button type="button" class="fg-link" :disabled="isSaving" @click="generateCodeAction">Generar</button></template>
                        </InternalCodeInput>
                        <InputText
                            v-model="forms[entity].createUpdate.data.name"
                            v-bind="systemFieldAttrs('branches', 'name')"
                            :title="MODULE.texts.form.name"
                            :disabled="isSaving"
                            is-required
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.name"
                            data-validation-field="name"/>
                        <div class="fg-grid fg-branch-editor__capacity-status">
                            <InputNumber
                                v-model="forms[entity].createUpdate.data.capacity"
                                v-bind="systemFieldAttrs('branches', 'capacity')"
                                :title="MODULE.texts.form.capacity"
                                :decimals="0"
                                :help="MODULE.texts.form.capacityHelp"
                                :disabled="isSaving"
                                has-text-bottom
                                :text-bottom-info="forms[entity].createUpdate.errors?.capacity"
                                data-validation-field="capacity"/>
                            <FgField :label="MODULE.texts.form.status" :error="forms[entity].createUpdate.errors?.status" required data-validation-field="status">
                                <FgSelect v-model="forms[entity].createUpdate.data.status" :disabled="isSaving" :options="statuses"
                                    :clearable="false" :searchable="false"/>
                            </FgField>
                        </div>
                    </section>
                    <section v-show="activeFormTab === 'location'" id="branch-tab-location" class="fg-stack"
                        role="tabpanel" aria-labelledby="branch-tab-trigger-location">
                        <InputText
                            v-model="forms[entity].createUpdate.data.address"
                            v-bind="systemFieldAttrs('branches', 'address')"
                            :title="MODULE.texts.form.address"
                            :disabled="isSaving"
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.address"
                            data-validation-field="address"/>
                        <InputText
                            v-model="forms[entity].createUpdate.data.reference"
                            v-bind="systemFieldAttrs('branches', 'reference')"
                            :title="MODULE.texts.form.reference"
                            :disabled="isSaving"
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.reference"
                            data-validation-field="reference"/>
                        <InputText
                            v-model="forms[entity].createUpdate.data.map_url"
                            v-bind="systemFieldAttrs('branches', 'map_url')"
                            :title="MODULE.texts.form.mapUrl"
                            :disabled="isSaving"
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.map_url"
                            data-validation-field="map_url"/>
                    </section>
                    <section v-show="activeFormTab === 'contact'" id="branch-tab-contact" class="fg-grid"
                        role="tabpanel" aria-labelledby="branch-tab-trigger-contact">
                        <InputText
                            v-model="forms[entity].createUpdate.data.telephone"
                            v-bind="systemFieldAttrs('branches', 'telephone')"
                            :title="MODULE.texts.form.telephone"
                            :disabled="isSaving"
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.telephone"
                            data-validation-field="telephone"/>
                        <InputText
                            v-model="forms[entity].createUpdate.data.email"
                            v-bind="systemFieldAttrs('branches', 'email')"
                            :title="MODULE.texts.form.email"
                            :disabled="isSaving"
                            has-text-bottom
                            :text-bottom-info="forms[entity].createUpdate.errors?.email"
                            data-validation-field="email"/>
                    </section>
                </form>
            </div>
        </template>
    </FormModal>
</template>

<script>
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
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
import BranchAttendanceLinkModal from "./BranchAttendanceLinkModal.vue";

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
    capacity: {normalize: true, toNumber: true},
    map_url: {normalize: true},
    status: {getCode: true}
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
    {code: "all", label: "Todos los campos"},
    {code: "internal_code", label: "Código interno"},
    {code: "name", label: "Nombre"},
    {code: "address", label: "Dirección"},
    {code: "reference", label: "Referencia"},
    {code: "telephone", label: "Teléfono"},
    {code: "email", label: "Correo electrónico"}
];
const ALL_STATUSES = {code: "", label: "Todos los estados"};

const TEXTS = {
    form: {
        internalCode: "Código interno",
        name: "Nombre",
        address: "Dirección",
        reference: "Referencia",
        telephone: "Teléfono",
        email: "Correo electrónico",
        capacity: "Aforo",
        capacityHelp: "Número máximo de personas que admite la sucursal",
        mapUrl: "URL del mapa",
        status: "Estado"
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
    name: "BranchesMain",
    mixins: [EntityFormFeedback, LatestListRequestMixin, InternalCodePrefixMixin],
    components: {ListOrderSelect, SearchInput, ResponsiveTable, CursorPaginator, FgButton, FgField, FgFilterActions, FgListLoading, FgSelect, FgEmptyState, FgPageHeader, InternalCodeInput, InitialLoadTransition, SectionNavigation, CatalogListSkeleton, FormModal, BranchCashRegistersModal, BranchRestaurantLayoutModal, BranchAttendanceLinkModal},
    data() {

        const crudModule = initCrudModule({
            entity: MODULE.config.entity,
            menuId: MODULE.config.menuId,
            pageTitle: MODULE.config.pageTitle,
            pageTitleSingular: MODULE.config.pageTitleSingular
        });

        crudModule.lists[MODULE.config.entity].filters.filter_by = MODULE.filterOptions[0];
        crudModule.lists[MODULE.config.entity].filters.status = ALL_STATUSES;
        crudModule.forms[MODULE.config.entity].createUpdate.data = Forms.initFormData(MODULE.formFields);

        return {
            sortDirection: "asc",
            listRequestLink: null,
            ...crudModule,
            MODULE: MODULE,
            isSaving: false,
            cashRegisterActions: {view: false, create: false, update: false},
            restaurantLayoutActions: {view: false, create: false, update: false},
            restaurantLayoutRoutes: {},
            branchAttendanceLinkRoute: null,
            branchAttendanceLinkValidity: null,
            branchActions: {create: false, update: false},
            activeFormTab: FORM_TABS[0].id,
            initialLoading: true,
            initFailed: false
        };

    },
    mounted: async function() {

        navbarItem("menu-parent-configuration", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        await this.initializeBranches();
    },
    methods: {
        systemFieldAttrs,
        async initializeBranches() {
            const recovering = this.initFailed;
            this.initialLoading = true;
            this.initFailed = false;

            try {
                this.initFailed = !(await this.initParams());
            } catch {
                this.initFailed = true;
            } finally {
                this.initialLoading = false;
            }

            if(this.initFailed) return;
            await this.listEntity();
            await this.$nextTick();
            if(recovering) this.$refs.directorySearch?.focus();
            Alerts.tooltips({});
        },
        async initParams() {

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"}
            });

            const config = response?.data?.config;
            if(!Requests.valid({result: response}) || !Array.isArray(config?.statuses)) return false;

            this.options.statuses = config.statuses;
            this.cashRegisterActions = {view: config.cashRegisterActions?.view === true, create: config.cashRegisterActions?.create === true, update: config.cashRegisterActions?.update === true};
            this.restaurantLayoutRoutes = config.restaurantLayoutRoutes ?? {};
            this.restaurantLayoutActions = {view: config.restaurantLayoutActions?.view === true, create: config.restaurantLayoutActions?.create === true, update: config.restaurantLayoutActions?.update === true};
            this.branchAttendanceLinkValidity = config.branchAttendanceLinkValidity ?? null;
            this.branchAttendanceLinkRoute = this.branchAttendanceLinkValidity ? config.branchAttendanceLinkRoute ?? null : null;
            this.branchActions = {create: config.actions?.create === true, update: config.actions?.update === true};
            this.options.internal_code_prefixes = config.internal_code_prefixes ?? {};
            return true;

        },
        // List
        async listEntity(params = null) {
            this.listRequestLink = typeof params === "string" ? params : params?.url ?? null;
            return this.loadEntityCursorPage(this.listRequestLink, Requests.get);
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listEntity();
        },
        handleSearch() {
            const filters = this.entityList.filters;
            this.entityList.appliedFilters = {...filters, word: filters.word.trim()};
            return this.listEntity();
        },
        async clearBranchFilters() {
            this.entityList.filters = {filter_by: this.filterByOptions[0], word: "", status: ALL_STATUSES};
            await this.handleSearch();
            await this.$nextTick();
            this.$refs.directorySearch?.focus();
            Alerts.showFiltersCleared();
        },
        async resetListCursor() {
            await this.listEntity();
            await this.$nextTick();
            this.$refs.directorySearch?.focus();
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
            const errors = systemFormLimitErrors('branches', {...formData, ...this.internalCodePayload(formData.internal_code)});
            return {bool: Object.keys(errors).length === 0, errors};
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
    },
    computed: {
        listTitle() {
            const word = this.entityList.appliedFilters?.word?.trim();
            return word ? "Resultados de «" + word + "»" : "Sucursales registradas";
        },
        hasAppliedFilters() {
            const filters = this.entityList.appliedFilters;
            return Boolean(filters?.word || filters?.status?.code);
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
        statusFilterOptions() {
            return [ALL_STATUSES, ...this.statuses];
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
            const filterBy = this.filterByValue;
            return filterBy.code === "all" ? "Código, nombre, dirección o contacto" : filterBy.label;
        }
    }
};
</script>

<style scoped>
.fg-branch-editor {
    block-size: min(400px, calc(100dvh - 180px));
}

.fg-grid.fg-branch-editor__capacity-status {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
}

@media (max-width: 767.98px) {
    .fg-branch-editor {
        block-size: min(400px, calc(100dvh - 144px));
    }
}
</style>
