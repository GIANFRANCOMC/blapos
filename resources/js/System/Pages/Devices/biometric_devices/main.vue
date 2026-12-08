<template>
    <Breadcrumb :list="breadcrumbTitles"/>
    <FgPageHeader title="Dispositivos biométricos" description="Consulta el último contacto de cada equipo y revisa sus eventos.">
        <template #actions>
            <button type="button" class="fg-button" :disabled="initialLoading" @click="openModal()"><i class="fa-solid fa-plus" aria-hidden="true"/><span>Agregar dispositivo</span></button>

        </template>
    </FgPageHeader>

    <!-- Filters -->
    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" table/>
        <div v-else class="fg-page-content">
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
                @add="openModal()"/>

            <!-- Records -->
            <header class="fg-list-heading">
                <h2 class="fg-section-title">{{ listTitle }}</h2>
                <ListOrderSelect :model-value="sortDirection" :disabled="entityList.extras.loading" @update:modelValue="changeSort"/>
            </header>
            <ResponsiveTable class="mb-2" role="region" aria-label="Dispositivos biométricos registrados">
                <table class="fg-table fg-entity-table fg-entity-table--directory mb-0 fg-record-table" role="table">
                    <thead class="fg-table-header-surface" role="rowgroup">
                        <tr role="row">
                            <th scope="col" style="width: 22%;" class="text-center" role="columnheader">Dispositivo</th>
                            <th scope="col" style="width: 15%;" class="text-center" role="columnheader">Marca y modelo</th>
                            <th scope="col" style="width: 13%;" class="text-center" role="columnheader">IP y puerto</th>
                            <th scope="col" style="width: 14%;" class="text-center" role="columnheader">Sucursal</th>
                            <th scope="col" style="width: 18%;" class="text-center" role="columnheader">Último contacto</th>
                            <th scope="col" style="width: 10%;" class="text-center" role="columnheader">Estado</th>
                            <th scope="col" style="width: 8%;" class="text-center" role="columnheader">Acciones</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        <tr class="fg-table__state" v-if="entityList.extras.loading" role="row">
                            <td colspan="7" role="cell">
                                <FgListLoading label="Buscando dispositivos biométricos…"/>
                            </td>
                        </tr>
                        <tr v-else-if="entityList.extras.loadFailed" class="fg-table__state" role="row"><td colspan="7" role="cell"><FgEmptyState state="error" title="No se pudieron cargar los dispositivos biométricos" description="Vuelve a intentar con los filtros aplicados."><button type="button" class="fg-button fg-button--secondary" @click="listEntity({})">Volver a intentar</button></FgEmptyState></td></tr>
                        <template v-else-if="entityList.records.data?.length > 0">
                            <tr v-for="record in entityList.records.data" :key="record.id" role="row">
                                <td class="text-center fg-record-table__identity" role="cell">
                                    <span v-text="record.name" class="fw-medium d-block"></span>
                                    <small v-if="record.serial_number" v-text="`Serie: ${record.serial_number}`" class="text-muted"></small>
                                </td>
                                <td class="text-center" role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Marca y modelo</span>
                                    <div class="fg-record-table__value">
                                        <span v-text="record.brand_name" class="fw-medium d-block"></span>
                                        <small v-text="record.model_name" class="text-muted"></small>
                                    </div>
                                </td>
                                <td class="text-center" role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">IP y puerto</span>
                                    <div class="fg-record-table__value">
                                        <span v-text="record.ip_address" class="fw-medium d-block"></span>
                                        <small v-text="`Puerto: ${record.port}`" class="text-muted"></small>
                                    </div>
                                </td>
                                <td class="text-center" role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Sucursal</span>
                                    <div class="fg-record-table__value">
                                        <span v-text="record.branch?.name"></span>
                                    </div>
                                </td>
                                <td class="text-center" role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Último contacto</span>
                                    <div class="fg-record-table__value">
                                        <span class="fw-medium d-block">{{ formatDateTime(record.last_seen_at) }}</span>
                                        <small v-if="record.failed_events_count || record.pending_events_count" class="text-danger">
                                            {{ record.failed_events_count || 0 }} fallidos / {{ record.pending_events_count || 0 }} pendientes
                                        </small>
                                        <small v-else class="text-muted">Sin alertas</small>
                                    </div>
                                </td>
                                <td class="text-center fg-record-table__state" role="cell">
                                    <StatusBadge class="flex-shrink-none" :status="record.status" :formatted-status="record.formatted_status"/>
                                </td>
                                <td class="text-center fg-record-table__actions" role="cell">
                                    <TableActionsDropdown :label="'Acciones de ' + record.name">
                                        <li><button type="button" class="dropdown-item" @click="openEvents(record)">Ver eventos</button></li>
                                        <li><button type="button" class="dropdown-item" @click="rotateCredentials(record)">Rotar credenciales</button></li>
                                        <li><button type="button" class="dropdown-item" @click="openModal(record)">Editar dispositivo</button></li>
                                    </TableActionsDropdown>
                                </td>
                            </tr>
                        </template>
                        <tr class="fg-table__state" v-else role="row">
                            <td colspan="7" role="cell">
                                <FgEmptyState v-if="entityList.extras.loadFailed" title="No se pudo completar la búsqueda" description="Reintenta con los mismos filtros." role="alert">
                                    <button type="button" class="fg-button fg-button--secondary" @click="listEntity({})">Reintentar</button>
                                </FgEmptyState>
                                <FgEmptyState v-else :title="entityList.appliedFilters?.word ? 'No hay coincidencias' : 'Aún no hay dispositivos registrados'" :description="entityList.appliedFilters?.word ? 'Prueba con otros filtros.' : undefined"/>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </ResponsiveTable>

            <!-- Pagination -->
            <Paginator cursor :has-cursor="entityList.extras.hasCursor" :failed="entityList.extras.loadFailed" :links="entityList.records.links" :pagination="entityList.records" :loading="entityList.extras.loading" @clickPage="listEntity"/>

            <!-- Modal: Create/Update -->

        </div>
    </InitialLoadTransition>
    <div class="modal fade fg-modal fg-modal--compact" aria-labelledby="biometric-device-title" v-on="{ 'hide.bs.modal': guardEntityFormClose }" :id="forms[entity].createUpdate.extras.modals.default.id" data-bs-backdrop="static" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <div class="fg-modal__header">
                    <h2 id="biometric-device-title" class="fg-modal__title mb-0" v-text="modalTitles.createUpdate[isUpdate ? 'update' : 'store']"></h2>
                    <button type="button" class="fg-button fg-button--icon" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="fg-modal__body">
                    <form @submit.prevent="saveEntity">
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <InputSlot
                                    hasDiv
                                    :title="MODULE.texts.form.branch"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.branch_id" data-validation-field="branch_id">
                                    <template #input="{id}">
                                        <FgSelect :input-id="id"
                                            v-model="forms[entity].createUpdate.data.branch"
                                            :options="branches"
                                            :class="config.forms.classes.select2"
                                            :clearable="false"
                                            :searchable="false"/>
                                    </template>
                                </InputSlot>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputText
                                    v-model="forms[entity].createUpdate.data.name"
                                    hasDiv
                                    :title="MODULE.texts.form.name"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    v-bind="systemFieldAttrs('biometricDevices', 'name')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.name" data-validation-field="name"/>
                            </div>
                            <div class="col-12">
                                <InputText
                                    v-model="forms[entity].createUpdate.data.description"
                                    hasDiv
                                    :title="MODULE.texts.form.description"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('biometricDevices', 'description')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.description" data-validation-field="description"/>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputSlot
                                    hasDiv
                                    :title="MODULE.texts.form.brand"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.brand" data-validation-field="brand">
                                    <template #input="{id}">
                                        <FgSelect :input-id="id"
                                            v-model="forms[entity].createUpdate.data.brand"
                                            :options="brands"
                                            :class="config.forms.classes.select2"
                                            :clearable="false"
                                            :searchable="false"/>
                                    </template>
                                </InputSlot>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputSlot
                                    hasDiv
                                    :title="MODULE.texts.form.model"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.model" data-validation-field="model">
                                    <template #input="{id}">
                                        <FgSelect :input-id="id"
                                            v-model="forms[entity].createUpdate.data.model"
                                            :options="modelsByBrand"
                                            :class="config.forms.classes.select2"
                                            :clearable="false"
                                            :searchable="false"/>
                                    </template>
                                </InputSlot>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputText
                                    v-model="forms[entity].createUpdate.data.serial_number"
                                    hasDiv
                                    :title="MODULE.texts.form.serialNumber"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('biometricDevices', 'serial_number')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.serial_number" data-validation-field="serial_number"/>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputText
                                    v-model="forms[entity].createUpdate.data.ip_address"
                                    hasDiv
                                    :title="MODULE.texts.form.ipAddress"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    autocomplete="off"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.ip_address" data-validation-field="ip_address"/>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputNumber
                                    v-model="forms[entity].createUpdate.data.port"
                                    hasDiv
                                    :title="MODULE.texts.form.port"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    v-bind="systemFieldAttrs('biometricDevices', 'port')"
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.port" data-validation-field="port"/>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputText
                                    v-model="forms[entity].createUpdate.data.device_id"
                                    hasDiv
                                    :title="MODULE.texts.form.deviceId"
                                    :titleClass="[config.forms.classes.title]"
                                    v-bind="systemFieldAttrs('biometricDevices', 'device_id')"
                                    showCharCounter
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.device_id" data-validation-field="device_id"/>
                            </div>
                            <div class="col-12 col-sm-6">
                                <InputSlot
                                    hasDiv
                                    :title="MODULE.texts.form.status"
                                    :titleClass="[config.forms.classes.title]"
                                    isRequired
                                    hasTextBottom
                                    :textBottomInfo="forms[entity].createUpdate.errors?.status" data-validation-field="status">
                                    <template #input="{id}">
                                        <FgSelect :input-id="id"
                                            v-model="forms[entity].createUpdate.data.status"
                                            :options="statuses"
                                            :class="config.forms.classes.select2"
                                            :clearable="false"
                                            :searchable="false"/>
                                    </template>
                                </InputSlot>
                            </div>
                            <div class="col-12">
                                <p class="fg-notice mb-0">Al generar o rotar una credencial, el secreto se muestra una sola vez.</p>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="fg-modal__footer">
                    <button
                        type="button"
                        class="fg-button fg-button--secondary"
                        data-bs-dismiss="modal"
                        :disabled="isSaving" v-text="MODULE.texts.modal.close">
                    </button>
                    <button
                        type="button"
                        class="fg-button"
                        @click="saveEntity"
                        :disabled="isSaving">
                        <span>{{ isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar dispositivo' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade fg-modal" :id="secretModal.id" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <div>
                        <p class="fg-entity-modal__eyebrow mb-1">Credenciales</p>
                        <h2 class="modal-title fg-modal__title">Secreto visible una sola vez</h2>
                    </div>
                    <button type="button" class="fg-modal-close" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body">
                    <p class="fg-field-help mb-3">Guarda estas credenciales ahora. Por seguridad, el secreto no podrá consultarse nuevamente.</p>
                    <div class="fg-credential-box">
                        <small>Access key</small>
                        <strong>{{ secretModal.data.access_key }}</strong>
                    </div>
                    <div class="fg-credential-box mt-2">
                        <small>Secreto</small>
                        <strong>{{ secretModal.data.secret }}</strong>
                    </div>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade fg-modal" :id="eventsModal.id" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <div>
                        <p class="fg-entity-modal__eyebrow mb-1">Biométricos</p>
                        <h2 class="modal-title fg-modal__title">Eventos del dispositivo</h2>
                        <p v-if="eventsModal.device" class="fg-entity-table__meta mb-0">{{ eventsModal.device.name }} - {{ eventsModal.device.branch?.name }}</p>
                    </div>
                    <button type="button" class="fg-modal-close" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body">
                    <header class="fg-list-heading">
                        <h3 class="fg-section-title">Eventos registrados</h3>
                        <ListOrderSelect :model-value="eventsModal.sortDirection" :options="eventsModal.sortOptions" :disabled="eventsModal.loading" @update:modelValue="changeEventsSort"/>
                    </header>
                    <ResponsiveTable class="fg-entity-table-wrap">
                        <table class="fg-table fg-entity-table mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Evento</th>
                                    <th>Sujeto</th>
                                    <th>Intentos</th>
                                    <th>Estado</th>
                                    <th>Error</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="fg-table__state" v-if="eventsModal.loading">
                                    <td colspan="6"><FgListLoading label="Buscando eventos del dispositivo…"/></td>
                                </tr>
                                <tr v-else-if="eventsModal.failed" class="fg-table__state">
                                    <td colspan="6"><FgEmptyState state="error" title="No se pudieron cargar los eventos" description="Vuelve a intentar la consulta."><button type="button" class="fg-button fg-button--secondary" @click="listEvents()">Volver a intentar</button></FgEmptyState></td>
                                </tr>
                                <template v-else-if="eventsModal.records.data?.length > 0">
                                    <tr v-for="event in eventsModal.records.data" :key="event.id">
                                        <td>{{ formatDateTime(event.occurred_at) }}</td>
                                        <td>{{ eventTypeLabel(event.event_type) }}</td>
                                        <td>{{ event.subject_type }} #{{ event.device_user_id }}</td>
                                        <td>{{ event.attempts }}</td>
                                        <td><span :class="['fg-badge', eventStatusClass(event.processing_status)]">{{ eventStatusLabel(event.processing_status) }}</span></td>
                                        <td>{{ event.last_error || "-" }}</td>
                                    </tr>
                                </template>
                                <tr class="fg-table__state" v-else>
                                    <td colspan="6"><WithoutData type="image"/></td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                    <Paginator cursor :has-cursor="eventsModal.hasCursor" :failed="eventsModal.failed" :links="eventsModal.records.links" :pagination="eventsModal.records" :loading="eventsModal.loading" @clickPage="listEvents"/>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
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
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import { initCrudModule } from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";

const MODULE_CONFIG = {
    entity: "biometric_devices",
    menuId: "menu-configuration-biometric-devices",
    pageTitle: "Dispositivos biométricos",
    pageTitleSingular: "Dispositivo biométrico",
    breadcrumbParent: "Equipo y activos",
    perPage: 10
};

const FORM_FIELDS = {
    branch: null,
    name: "",
    description: "",
    brand: null,
    model: null,
    serial_number: "",
    ip_address: "",
    port: null,
    device_id: "",
    status: null
};

const FORM_FIELD_CONFIG = {
    branch: {getCode: true},
    name: {trim: true},
    description: {normalize: true},
    brand: {getCode: true},
    model: {getCode: true},
    serial_number: {trim: true},
    ip_address: {trim: true},
    port: {toNumber: true},
    device_id: {trim: true},
    status: {getCode: true}
};

const VALIDATION_RULES = {
    branch: {required: true},
    name: {required: true},
    description: {required: false},
    brand: {required: true},
    model: {required: true},
    serial_number: {required: false},
    ip_address: {required: true, ip: true},
    port: {required: true, number: true},
    device_id: {required: false},
    status: {required: true}
};

const ERROR_LABELS = {
    branch: "Sucursal",
    name: "Nombre",
    description: "Descripción",
    brand: "Marca",
    model: "Modelo",
    serial_number: "Número de serie",
    ip_address: "Dirección IP",
    port: "Puerto",
    device_id: "ID del dispositivo",
    status: "Estado"
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "name", label: "Nombre"},
    {code: "serial_number", label: "Serie"},
    {code: "brand", label: "Marca"},
    {code: "model", label: "Modelo"},
    {code: "ip_address", label: "IP"},
    {code: "port", label: "Puerto"}
];

const TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar",
        edit: "Editar"
    },
    form: {
        branch: "Sucursal",
        name: "Nombre",
        description: "Descripción",
        brand: "Marca",
        model: "Modelo",
        serialNumber: "Número de serie",
        ipAddress: "Dirección IP",
        port: "Puerto",
        deviceId: "ID del dispositivo",
        status: "Estado"
    },
    modal: {
        close: "Cerrar",
        save: "Guardar dispositivo"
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
    components: {ListOrderSelect, ResponsiveTable, FgListLoading, FgSelect, TableActionsDropdown, FgEmptyState, FgPageHeader},
    mixins: [EntityFormFeedback, LatestListRequestMixin, InitialPageMixin],
    name: "BiometricDevicesMain",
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
            secretModal: {
                id: Utils.uuid(),
                data: {}
            },
            eventsModal: {
                id: Utils.uuid(),
                device: null,
                loading: false,
                hasCursor: false,
                failed: false,
                sortDirection: "desc",
                sortOptions: [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}],
                records: emptyCursorPagination()
            }
        };

    },
    beforeUnmount() { this.deviceEventsRequest?.cancel(); },
    mounted: async function() {

        navbarItem("menu-parent-people", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        const initParams = await this.loadInitialParams(() => this.initParams());

        this.isInitialized = true;

        if(initParams) {

            this.listEntity({});

        }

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

                this.options.branches = response.data.config.branches;
                this.options.brands   = response.data.config.brands;
                this.options.models   = response.data.config.models;
                this.options.statuses = response.data.config.statuses;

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

                const response = await Requests.get({...request, signal: ticket.signal});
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
        async rotateCredentials(record) {

            const confirmation = await Swal.fire({
                allowEscapeKey: false,
                title: "¿Rotar credenciales?",
                text: "El dispositivo dejará de aceptar las credenciales anteriores. El nuevo secreto se mostrará una sola vez.",
                icon: "warning",
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: "Rotar credenciales",
                customClass: {
                    container: "fg-swal-layer",
                    popup: "fg-swal fg-swal--confirm",
                    confirmButton: "fg-button fg-button--danger",
                    cancelButton: "fg-button fg-button--secondary ms-2"
                }
            });

            if(!confirmation.isConfirmed) return;

            Alerts.swals({type: "loading", message: "Rotando credenciales"});
            const result = await Requests.patch({route: `${this.routeActions.store}/${record.id}/credentials`});
            Alerts.swals({show: false});

            if(Requests.valid({result})) {
                this.secretModal.data = result.data.data || {};
                Alerts.modals({type: "show", id: this.secretModal.id});
                await this.listEntity({});
                return;
            }

            Alerts.generateAlert({type: "error", msgContent: result?.data?.msg || "No se pudieron rotar las credenciales."});

        },
        async openEvents(record) {

            this.eventsModal.device = record;
            this.eventsModal.sortDirection = "desc";
            this.eventsModal.records = emptyCursorPagination();
            Alerts.modals({type: "show", id: this.eventsModal.id});
            await this.listEvents();

        },
        changeEventsSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.eventsModal.sortDirection) return;
            this.eventsModal.sortDirection = direction;
            return this.listEvents();
        },
        async listEvents(url = null) {
            if(!this.eventsModal.device?.id) return;
            this.deviceEventsRequest ??= createLatestRequest();
            const ticket = this.deviceEventsRequest.start();
            const request = cursorRequest(`${this.routeActions.store}/${this.eventsModal.device.id}/events`, url, {
                pagination: "cursor", per_page: 10, sort_direction: this.eventsModal.sortDirection
            });
            this.eventsModal.hasCursor = Boolean(request.data.cursor);
            this.eventsModal.loading = true;
            this.eventsModal.failed = false;
            this.eventsModal.records = emptyCursorPagination();
            try {
                const result = await Requests.get({...request, signal: ticket.signal, showAlert: true});
                if(!ticket.current()) return;
                this.eventsModal.failed = !result?.bool;
                if(result?.bool) this.eventsModal.records = result.data.data || emptyCursorPagination();
            } catch {
                if(ticket.current()) this.eventsModal.failed = true;
            } finally {
                if(!ticket.current()) return;
                this.eventsModal.loading = false;
                this.deviceEventsRequest.finish(ticket);
            }
        },
        // Forms
        openModal(record = null) {

            const entityForms = this.forms[this.entity].createUpdate;

            entityForms.errors = {};
            Forms.clearFormData(entityForms.data, this.MODULE.formFields);

            if(this.isDefined(record)) {

                // Map record data to form
                const branchOption = this.branches.find(b => b.code === record?.branch?.id),
                      brandOption  = this.brands.find(b => b.code === record.brand),
                      modelOption  = this.modelsByBrand.find(m => m.code === record.model),
                      statusOption = this.statuses.find(s => s.code === record.status);

                entityForms.data.id            = record.id;
                entityForms.data.branch        = branchOption;
                entityForms.data.name          = record.name;
                entityForms.data.description   = record.description;
                entityForms.data.brand         = brandOption;
                entityForms.data.model         = modelOption;
                entityForms.data.serial_number = record.serial_number;
                entityForms.data.ip_address    = record.ip_address;
                entityForms.data.port          = record.port;
                entityForms.data.device_id     = record.device_id;
                entityForms.data.status        = statusOption;

            }else {

                // Set defaults for new record
                entityForms.data.branch = this.branches.length > 0 ? this.branches[0] : null;
                entityForms.data.brand  = this.brands.length > 0 ? this.brands[0] : null;
                entityForms.data.model  = this.modelsByBrand.length > 0 ? this.modelsByBrand[0] : null;
                entityForms.data.status = this.statuses.length > 0 ? this.statuses[0] : null;
                entityForms.data.port   = 4370;

            }

            Alerts.modals({type: "show", id: entityForms.extras.modals.default.id});
            Alerts.tooltips({show: true, time: 500});

        },
        async saveEntity() {

            if(this.isSaving) return;

            const entityForms = this.forms[this.entity].createUpdate;

            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando dispositivo biométrico…");
                if(!feedback.active) return;
                entityForms.errors = {};

                const formData   = Utils.cloneJson(entityForms.data);
                const validation = Forms.validateFormData({...formData, brand: formData.brand?.code ?? formData.brand, model: formData.model?.code ?? formData.model}, systemFormRules("biometricDevices", this.MODULE.validationRules), {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

                if(!validation.bool) {
                    entityForms.errors = validation.errors;
                    this.isSaving = false;
                    await this.presentEntityErrors(entityForms.errors, {feedback});
                    return;
                }

                const preparedData = Forms.prepareFormData(formData, this.MODULE.formFieldConfig);

                // Map input data to request data
                preparedData.branch_id = preparedData.branch;
                delete preparedData.branch;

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
        // Others
        isDefined(value) {

            return Utils.isDefined({value});

        },
        formatDateTime(value) {

            return value ? Utils.legibleFormatDate({dateString: value, type: "datetime"}) : "Sin contacto";

        },
        eventStatusLabel(status) {

            return {
                pending: "Pendiente",
                processed: "Procesado",
                failed: "Fallido",
                ignored: "Ignorado"
            }[status] || status || "-";

        },
        eventStatusClass(status) {

            return {
                pending: "fg-badge--warning",
                processed: "fg-status-active",
                failed: "fg-status-inactive",
                ignored: "fg-status-inactive"
            }[status] || "fg-status-inactive";

        },
        eventTypeLabel(type) {

            return {
                check_in: "Ingreso",
                check_out: "Salida",
                fingerprint_sync: "Sincronizacion de huella",
                heartbeat: "Contacto",
                error: "Error"
            }[type] || type || "-";

        },
    },
    computed: {
        listTitle() {
            const word = this.entityList.appliedFilters?.word?.trim();
            return word ? "Resultados de «" + word + "»" : "Dispositivos biométricos registrados";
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
                {title: "Control de acceso"},
                this.config.entity.page
            ];

        },
        branches() {

            return (this.options?.branches?.records ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        brands() {

            return (this.options?.brands ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        modelsByBrand() {

            const brand  = this.forms[this.entity].createUpdate.data.brand?.code || "ZKTeco";
            const models = this.options.models?.[brand] ?? [];

            return models.map(m => ({code: m.code, label: m.label}));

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
    },
    watch: {
        "forms.biometric_devices.createUpdate.data.brand": {
            handler(newBrand) {

                // Reset model when brand changes
                // this.forms.biometric_devices.createUpdate.data.model = null;

                // Future implementation

            },
            immediate: false
        }
    }
};
</script>

<style scoped>
</style>
