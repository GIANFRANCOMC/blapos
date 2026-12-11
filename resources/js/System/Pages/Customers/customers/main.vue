<template>
    <FgPageHeader title="Clientes" :description="customerActions.view ? 'Administra los datos y el estado de tus clientes.' : 'Selecciona un cliente para consultar su actividad.'">
        <template #actions>
            <FgButton v-if="customerActions.create" icon="fa-solid fa-plus" :disabled="initialLoading || initError" @click="openModal()">Agregar cliente</FgButton>
            <ActionsDropdown v-if="customerActions.import || customerActions.export" type="button" text="Acciones" label="Acciones de clientes" :disabled="initialLoading || initError">
                <li v-if="customerActions.import"><button type="button" class="fg-menu__item" @click="openImportModal">Importar cliente</button></li>
                <li v-if="customerActions.export"><button type="button" class="fg-menu__item" :disabled="isExporting || hasActiveCustomerExport || exportProgress.sessionExpired || entityList.extras.loading" @click="downloadRecords">Exportar clientes</button></li>
            </ActionsDropdown>
        </template>
    </FgPageHeader>
    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" label="Cargando clientes" table/>
        <div v-else class="fg-page-content fg-customer-directory">
            <FgEmptyState v-if="initError" state="error" title="No se pudo preparar Clientes" :description="validationConfigError || 'Revisa tu conexión y vuelve a intentarlo.'">
                <FgButton tone="secondary" @click="initializeCustomers">Volver a intentar</FgButton>
            </FgEmptyState>
            <main v-else class="fg-entity">
                <FileExportStatus ref="customerExportStatus" :progress="exportProgress" resource="clientes" singular="cliente" plural="clientes" @cancel="cancelCustomerExport" @retry="retryCustomerExport" @restart="downloadRecords" @dismiss="dismissCustomerExport"/>
                <CustomerFilters ref="customerFilters" v-model:filters="entityList.filters" :fields="filterByOptions" :statuses="statusFilterOptions" :allow-contact="customerActions.view" :loading="entityList.extras.loading" @search="handleSearch" @clear="clearCustomerFilters"/>
                <RecordListSection :title="customerListTitle" class="fg-customer-directory__list">
                    <template #heading="{headingId}">
                        <h2 :id="headingId" class="fg-section-title">{{ customerListTitle }}</h2>
                        <FgField class="fg-list-order" label="Ordenado por" input-id="fg-customers-order">
                            <FgSelect input-id="fg-customers-order" :model-value="sortDirection" :options="sortOptions" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="entityList.extras.loading" @update:modelValue="changeSort"/>
                        </FgField>
                    </template>
                    <template #table>
                        <CustomerDirectoryTable :records="entityList.records.data || []" :loading="entityList.extras.loading" :failed="listFailed" :error="listError" :has-filters="hasAppliedFilters" :has-cursor="hasCustomerCursor" :actions="customerActions" :can-register-fingerprint="canRegisterCustomerFingerprint"
                            @view="openCustomerProfile" @edit="openModal" @fingerprint="openRegisterBiometricModal" @retry="listEntity(listRequestLink)" @reset="resetCustomerCursor"/>
                    </template>
                    <template v-if="showCustomerPagination" #footer>
                        <CursorPaginator aria-label="Paginación de clientes" :pagination="entityList.records" :loading="entityList.extras.loading" :failed="listFailed" :has-cursor="hasCustomerCursor" singular="cliente" plural="clientes" @navigate="listEntity" @reset="resetCustomerCursor"/>
                    </template>
                </RecordListSection>
            </main>
            <FileImportModal v-if="customerActions.import" ref="customerImportModal" modal-id="customerImportModal" resource="clientes" action-label="Importar cliente" template-file-name="plantilla_clientes.xlsx"
                instructions="Usa dni o ruc y conserva el documento como texto. Si hay errores, no se guarda ninguna fila."
                upload-title="2. Selecciona el archivo"
                help="Excel o CSV · máximo 500 filas · género: male/female/other · fecha: AAAA-MM-DD."
                :import-route="routeActions.import" @imported="listEntity()"/>
        </div>
    </InitialLoadTransition>
    <CustomerDetailModal v-if="customerActions.view || customerActions.history || customerActions.notifications" ref="customerDetailModal" :modal-id="customerDetailModalId" :base-route="routeActions.consult" :actions="customerActions" @edit="editDetailCustomer" @fallback-focus="focusCustomerDirectory"/>
    <FormModal :modal-id="customerFormModalId" :title="isUpdate ? 'Editar cliente' : 'Agregar cliente'"
        modal-size="modal-lg" modal-class="fg-modal--editor fg-customer-editor"
        :submit-button-text="submitButtonText"
        :submit-disabled="isSaving || isSearchingDocument || detailLoading || Boolean(detailError) || !customerValidation.ready || isRefreshingValidation" :close-disabled="isSaving"
        @hide="$refs.customerFormNavigation?.closeSectionNavigation(false)" @hidden="closeCustomerDetail('edit')" @submit="saveEntity">
        <template #body>
            <FgListLoading v-if="detailLoading && detailAction === 'edit'" label="Consultando los datos del cliente…"/>
            <FgEmptyState v-else-if="detailError && detailAction === 'edit'" state="error" title="No se pudo consultar el cliente" :description="detailError"><FgButton tone="secondary" @click="retryCustomerDetail">Volver a intentar</FgButton></FgEmptyState>
            <div v-else class="fg-editor">
                <SectionNavigation ref="customerFormNavigation" v-model="activeFormTab" :tabs="customerFormTabs" :has-errors="tabHasErrors"
                    :id-prefix="customerFormModalId" :controls-prefix="customerFormModalId" label="Secciones del cliente"/>
                <form ref="customerEditor" class="fg-editor__panel" novalidate @submit.prevent="saveEntity">
                    <div v-if="!customerValidation.ready" class="fg-notice fg-notice--danger mb-3" role="alert">
                        <p class="mb-2">{{ validationConfigError || customerValidation.error }}</p>
                        <FgButton tone="secondary" :disabled="isRefreshingValidation" @click="refreshCustomerValidation">{{ isRefreshingValidation ? 'Actualizando…' : 'Actualizar configuración' }}</FgButton>
                    </div>
                    <section v-show="activeFormTab === 'client'" :id="customerFormModalId + '-tab-client'"
                        :aria-labelledby="customerFormModalId + '-tab-trigger-client'" role="tabpanel" class="fg-stack fg-customer-editor__fields">
                        <div class="fg-section-heading"><h3 class="fg-section-title">Datos del cliente</h3><span class="fg-help"><span class="fg-required">*</span> Obligatorios</span></div>
                        <div class="fg-grid">
                            <FgField data-validation-field="identity_document_type" :label="MODULE.texts.form.identityDocumentType" :required="customerFields.identity_document_type.required" :input-id="customerFormModalId + '-document-type'" :error="entityForms.errors?.identity_document_type_id || entityForms.errors?.identity_document_type">
                                <FgSelect :input-id="customerFormModalId + '-document-type'" v-model="entityForms.data.identity_document_type" :options="identityDocumentTypes" :clearable="false" :searchable="false" :disabled="isSaving || !customerValidation.ready"/>
                            </FgField>
                            <InputText data-validation-field="document_number" v-model="entityForms.data.document_number" v-bind="customerFields.document_number.attrs" :title="MODULE.texts.form.documentNumber" has-text-bottom :text-bottom-info="entityForms.errors?.document_number" :disabled="isSaving || !customerValidation.ready">
                                <template #default><SearchButton v-if="isDocumentTypeSearchable" button-class="fg-link" :disabled="isSaving" :loading="isSearchingDocument" title="Buscar datos del documento" @click="searchDocumentNumber"/></template>
                            </InputText>
                        </div>
                        <InputText data-validation-field="name" v-model="entityForms.data.name" v-bind="customerFields.name.attrs" :title="MODULE.texts.form.name" placeholder="Nombre o razón social del cliente" has-text-bottom :text-bottom-info="entityForms.errors?.name" :disabled="isSaving || !customerValidation.ready"/>
                        <div class="fg-grid fg-customer-editor__contact">
                            <InputText data-validation-field="email" v-model="entityForms.data.email" v-bind="customerFields.email.attrs" :title="MODULE.texts.form.email" placeholder="nombre@ejemplo.com" has-text-bottom :text-bottom-info="entityForms.errors?.email" :disabled="isSaving || !customerValidation.ready"/>
                            <InputText data-validation-field="phone_number" v-model="entityForms.data.phone_number" v-bind="customerFields.phone_number.attrs" :title="MODULE.texts.form.phoneNumber" placeholder="Número de contacto" has-text-bottom :text-bottom-info="entityForms.errors?.phone_number" :disabled="isSaving || !customerValidation.ready"/>
                            <FgField data-validation-field="status" :label="MODULE.texts.form.status" :required="customerFields.status.required" :input-id="customerFormModalId + '-status'" :error="entityForms.errors?.status">
                                <FgSelect :input-id="customerFormModalId + '-status'" v-model="entityForms.data.status" :options="statuses" :clearable="false" :searchable="false" :disabled="isSaving || !customerValidation.ready"/>
                            </FgField>
                        </div>
                        <details class="fg-disclosure" :open="detailsOpen" @toggle="detailsOpen = $event.target.open">
                            <summary><span><span>Género y fecha de nacimiento</span><small class="fg-help">{{ personalDetailsSummary }}</small></span><span class="fg-chevron" aria-hidden="true"></span></summary>
                            <div class="fg-grid">
                                <FgField data-validation-field="gender" :label="MODULE.texts.form.gender" :required="customerFields.gender.required" :input-id="customerFormModalId + '-gender'" :error="entityForms.errors?.gender">
                                    <FgSelect :input-id="customerFormModalId + '-gender'" v-model="entityForms.data.gender" :options="genders" placeholder="Selecciona género" :clearable="true" :searchable="false" :disabled="isSaving || !customerValidation.ready"/>
                                </FgField>
                                <InputDate data-validation-field="birthdate" v-model="entityForms.data.birthdate" v-bind="customerFields.birthdate.attrs" :title="MODULE.texts.form.birthdate" :help="birthdateHelp" has-text-bottom :text-bottom-info="entityForms.errors?.birthdate" :disabled="isSaving || !customerValidation.ready"/>
                            </div>
                        </details>
                    </section>
                    <section v-show="activeFormTab === 'emergency'" :id="customerFormModalId + '-tab-emergency'"
                        :aria-labelledby="customerFormModalId + '-tab-trigger-emergency'" role="tabpanel" class="fg-stack">
                        <h3 class="fg-section-title">Información adicional</h3>
                        <div class="fg-grid">
                            <InputText data-validation-field="emergency_contact_name" v-model="entityForms.data.emergency_contact_name" v-bind="customerFields.emergency_contact_name.attrs" :title="MODULE.texts.form.emergencyContactName" placeholder="Nombre de la persona de contacto" has-text-bottom :text-bottom-info="entityForms.errors?.emergency_contact_name" :disabled="isSaving || !customerValidation.ready"/>
                            <InputText data-validation-field="emergency_contact_phone" v-model="entityForms.data.emergency_contact_phone" v-bind="customerFields.emergency_contact_phone.attrs" :title="MODULE.texts.form.emergencyContactPhone" placeholder="Número de emergencia" has-text-bottom :text-bottom-info="entityForms.errors?.emergency_contact_phone" :disabled="isSaving || !customerValidation.ready"/>
                        </div>
                        <InputTextArea data-validation-field="medical_notes" v-model="entityForms.data.medical_notes" v-bind="customerFields.medical_notes.attrs" :title="MODULE.texts.form.medicalNotes" rows="4" placeholder="Información relevante para la atención del cliente" has-text-bottom :text-bottom-info="entityForms.errors?.medical_notes" :disabled="isSaving || !customerValidation.ready"/>
                    </section>
                </form>
            </div>
        </template>
    </FormModal>
    <FormModal
        :modal-id="forms[entity].registerBiometric.extras.modals.default.id"
        title="REGISTRAR HUELLA BIOMÉTRICA"
        modal-class="fg-customer-modal"
        :submit-button-text="MODULE.texts.modal.registerFingerprint"
        submit-button-class="fg-button"
        :submit-disabled="isSavingBiometric"
        :close-disabled="isSavingBiometric"
        @submit="registerBiometricFingerprint">
        <template #body>
            <div class="fg-entity-form-section">
                    <p class="fg-entity-table__meta mb-3">Cliente: <span v-text="forms[entity].registerBiometric.data.customer_name"></span></p>
                    <div class="row g-3">
                        <InputSlot data-validation-field="biometric_device_id"
                            hasDiv
                            :title="MODULE.texts.form.biometricDevice"
                            :titleClass="[config.forms.classes.title]"
                            isRequired
                            hasTextBottom
                            :textBottomInfo="forms[entity].registerBiometric.errors?.biometric_device_id"
                            xl="12"
                            lg="12">
                            <template v-slot:input="{id, describedBy}">
                                <FgSelect :input-id="id" :aria-describedby="describedBy"
                                    v-model="forms[entity].registerBiometric.data.biometric_device"
                                    :options="biometricDevicesOptions"
                                    :class="config.forms.classes.select2"
                                    @close="tooltips({show: true, time: 500})"
                                    :clearable="false"
                                    :searchable="true"/>
                            </template>
                        </InputSlot>
                        <InputSlot data-validation-field="device_user_id"
                            hasDiv
                            :title="MODULE.texts.form.deviceUserId"
                            :titleClass="[config.forms.classes.title]"
                            hasTextBottom
                            :textBottomInfo="forms[entity].registerBiometric.errors?.device_user_id"
                            xl="6"
                            lg="6">
                            <template v-slot:input="{id, describedBy}">
                                <input
                                    :id="id"
                                    :aria-describedby="describedBy"
                                    v-model="forms[entity].registerBiometric.data.device_user_id"
                                    type="number"
                                    class="form-control"
                                    min="1"/>
                            </template>
                        </InputSlot>
                        <InputSlot data-validation-field="finger_index"
                            hasDiv
                            :title="MODULE.texts.form.fingerIndex"
                            :titleClass="[config.forms.classes.title]"
                            isRequired
                            hasTextBottom
                            :textBottomInfo="forms[entity].registerBiometric.errors?.finger_index"
                            xl="6"
                            lg="6">
                            <template v-slot:input="{id, describedBy}">
                                <FgSelect :input-id="id" :aria-describedby="describedBy"
                                    v-model="forms[entity].registerBiometric.data.finger_index"
                                    :options="fingerIndexes"
                                    :class="config.forms.classes.select2"
                                    :clearable="false"
                                    :searchable="true"/>
                            </template>
                        </InputSlot>
                    </div>
            </div>
        </template>
    </FormModal>
</template>

<script>
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import { initCrudModule } from "@System/Helpers/ModuleFactory.js";
import {getStatusLabel} from "@System/Helpers/ModuleConstants.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import {customerValidationProjection} from "@System/Components/Customers/customerValidation.js";
import {CUSTOMER_BIRTHDATE_HELP} from "@System/Components/Customers/customerBirthdate.js";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import {beginFormValidation, showFormValidationDialog} from "@System/Helpers/FormValidationDialog.js";
import {getValidationIssues, focusValidationField} from "@/Shared/ValidationFeedback.js";
import FileImportModal from "@System/Components/Generics/FileImportModal.vue";
import FileExportStatus from "@System/Components/Generics/FileExportStatus.vue";
import {createFileExportTask, emptyFileExportProgress, isFileExportActive, isFileExportReady} from "@System/Helpers/FileExportTask.js";
import {downloadCatalogList} from "@System/Components/Catalogs/downloadCatalogList.js";
import FormModal from "@System/Components/Generics/FormModal.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import SearchButton from "@/Shared/SearchButton.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import CustomerFilters from "./CustomerFilters.vue";
import CustomerDirectoryTable from "./CustomerDirectoryTable.vue";
import CustomerDetailModal from "./CustomerDetailModal.vue";
import {customerFilters, customerSort, customerQueryError, fetchCustomerPage, fetchCustomerDetail} from "./customerDirectory.js";
import {canOpenCustomerWorkspace} from "./customerWorkspace.js";
import {MODULE, CUSTOMER_FORM_TABS, FORM_FIELDS_REGISTER_BIOMETRIC, FORM_FIELD_CONFIG_REGISTER_BIOMETRIC, VALIDATION_RULES_REGISTER_BIOMETRIC, ERROR_LABELS_REGISTER_BIOMETRIC} from "./customerForm.js";
import "../../../../../css/System/fg/modules/customer-directory.css";

export default {
    mixins: [InitialPageMixin],
    name: "CustomersMain",
    components: {FgEmptyState, FgPageHeader, SectionNavigation, FileImportModal, FileExportStatus, FormModal, FgButton, SearchButton, FgSelect, FgListLoading, RecordListSection, CursorPaginator, CustomerFilters, CustomerDirectoryTable, CustomerDetailModal, FgField, ActionsDropdown},
    data() {

        const crudModule = initCrudModule({
            entity: MODULE.config.entity,
            menuId: MODULE.config.menuId,
            pageTitle: MODULE.config.pageTitle,
            pageTitleSingular: MODULE.config.pageTitleSingular
        });

        crudModule.lists[MODULE.config.entity].filters.filter_by = MODULE.filterOptions[0];
        crudModule.lists[MODULE.config.entity].filters.status = {code: "", label: "Todos los estados"};
        crudModule.lists[MODULE.config.entity].records = emptyCursorPagination();
        crudModule.forms[MODULE.config.entity].createUpdate.data = Forms.initFormData(MODULE.formFields);

        // Add registerBiometric form
        crudModule.forms[MODULE.config.entity].registerBiometric = {
            extras: {
                modals: {
                    default: {
                        id: Utils.uuid(),
                        titles: {
                            default: "Registrar huella biométrica"
                        }
                    }
                }
            },
            data: {
                customer_id: null,
                customer_name: "",
                biometric_device: null,
                device_user_id: "",
                finger_index: null
            },
            errors: {}
        };

        return {
            ...crudModule,
            MODULE: MODULE,
            birthdateHelp: CUSTOMER_BIRTHDATE_HELP,
            isInitialized: false,
            isSaving: false,
            customerSaveAbort: null,
            isRefreshingValidation: false,
            validationConfigError: "",
            isSearchingDocument: false,
            detailsOpen: false,
            isSavingBiometric: false,
            isExporting: false,
            exportWorkflow: null,
            exportBaseUrl: null,
            exportProgress: emptyFileExportProgress(),
            exportDisposed: false,
            exportReadyTask: null,
            exportReadyFocusId: null,
            exportReadyOpening: false,
            exportReadyWatchCleanup: null,
            initError: false,
            listFailed: false,
            listError: "",
            listRequestLink: null,
            hadCustomerPagination: false,
            sortDirection: "asc",
            sortOptions: [{code: "asc", label: "Nombre A–Z"}, {code: "desc", label: "Nombre Z–A"}],
            customerDetailModalId: Utils.uuid(),
            detailLoading: false,
            detailError: "",
            detailAction: null,
            detailId: null,
            detailRecord: null,
            customerDetailOpener: null,
            actionPermissions: {},
            listRequest: createLatestRequest(),
            documentRequest: createLatestRequest(),
            detailRequest: createLatestRequest(),
            automaticSettings: {},
            activeFormTab: CUSTOMER_FORM_TABS[0].id
        };

    },
    mounted: async function() {

        navbarItem("menu-parent-operations", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        await this.initializeCustomers();

    },
    beforeUnmount() {
        this.customerSaveAbort?.abort();
        this.exportDisposed = true;
        this.exportReadyWatchCleanup?.();
        this.exportReadyWatchCleanup = null;
        this.exportReadyTask = null;
        this.exportReadyFocusId = null;
        this.exportWorkflow?.dispose();
        this.listRequest.cancel();
        this.detailRequest.cancel();
        this.cancelDocumentSearch();
    },
    methods: {
        async initializeCustomers() {
            this.initialLoading = true;
            this.initError = false;
            const ready = await this.loadInitialParams(() => this.initParams());
            this.isInitialized = true;
            this.initError = !ready;
            if(ready) {
                await this.listEntity();
                this.ensureCustomerExportWorkflow?.();
            }
        },
        async initParams() {

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert: false
            });

            if(response?.data?.config) {

                this.options.biometricDevices      = response.data.config.biometricDevices;
                this.options.identityDocumentTypes = response.data.config.identityDocumentTypes;
                this.options.genders               = response.data.config.genders;
                this.options.statuses              = response.data.config.statuses;
                this.options.customerBirthdatePolicy = response.data.config.customerBirthdatePolicy ?? null;
                this.options.validation = response.data.config.validation ?? null;
                this.automaticSettings              = response.data.config.automatic || {};
                this.actionPermissions              = response.data.config.actions || {};
                this.exportBaseUrl = response.data.config.customerExportUrl ?? null;
                if(!this.customerActions.view && (this.customerActions.history || this.customerActions.notifications) && this.entityList?.filters) this.entityList.filters.filter_by = this.filterByOptions[0];

            }

            this.validationConfigError = this.customerValidation.error;
            return Requests.valid({result: response}) && this.customerValidation.ready;

        },
        async refreshCustomerValidation() {
            if(this.isRefreshingValidation || this.isSaving) return;
            this.isRefreshingValidation = true;
            try {
                await this.initParams();
            } catch {
                this.validationConfigError = "No se pudo actualizar la configuración. Vuelve a intentarlo.";
            } finally {
                this.isRefreshingValidation = false;
            }
        },
        // List
        async listEntity(link = null) {
            const list = this.entityList;
            const ticket = this.listRequest.start();
            list.appliedFilters ??= {...list.filters};
            this.listRequestLink = typeof link === "object" ? link?.url || null : link;
            this.hadCustomerPagination = Boolean(list.records?.data?.length) || (list.extras.loading && this.hadCustomerPagination);
            list.extras.loading = true;
            this.listFailed = false;
            this.listError = "";
            list.records = emptyCursorPagination();
            try {
                const page = await fetchCustomerPage({route: list.extras.route, link: this.listRequestLink, filters: list.appliedFilters, sortDirection: this.sortDirection, perPage: MODULE.config.perPage}, ticket.signal);
                if(ticket.current()) list.records = page;
            } catch(error) {
                if(!ticket.current()) return;
                this.listFailed = true;
                this.listError = customerQueryError(error);
            } finally {
                if(ticket.current()) {
                    list.extras.loading = false;
                    this.listRequest.finish(ticket);
                }
            }
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listEntity();
        },
        handleSearch() {
            this.entityList.appliedFilters = {...this.entityList.filters};
            return this.listEntity();
        },
        async clearCustomerFilters() {
            this.entityList.filters = {filter_by: this.filterByOptions[0], word: "", status: this.statusFilterOptions[0]};
            await this.handleSearch();
            this.focusCustomerDirectory();
        },
        async resetCustomerCursor() {
            await this.listEntity();
            this.focusCustomerDirectory();
        },
        async downloadRecords() {
            if(this.isExporting || this.hasActiveCustomerExport || this.exportProgress?.sessionExpired || this.exportProgress?.forbidden || this.entityList.extras.loading || !this.customerActions.export || !this.exportBaseUrl) return;
            const filters = {...customerFilters(this.entityList.appliedFilters), ...customerSort(this.sortDirection)};
            const scope = {...this.customerExportScope};
            this.isExporting = true;
            try {
                await downloadCatalogList({
                    resource: "clientes",
                    route: this.exportBaseUrl,
                    filters,
                    fileName: "clientes.xlsx",
                    scope,
                    compactConfirmation: true,
                    performDownload: ({data}) => this.startCustomerExport(data)
                });
            }finally {
                this.isExporting = false;
            }
        },
        ensureCustomerExportWorkflow() {
            if(this.exportWorkflow || this.exportDisposed || !this.customerActions.export || !this.exportBaseUrl) return this.exportWorkflow;
            let storage;
            try {storage = window.sessionStorage;} catch {storage = null;}
            this.exportWorkflow = createFileExportTask({
                baseUrl: this.exportBaseUrl, origin: window.location.origin, userId: window.user?.id, storage,
                onChange: progress => {
                    if(this.exportDisposed) return;
                    this.exportProgress = progress;
                    if(progress.forbidden) this.actionPermissions = {...this.actionPermissions, export: false};
                    if(this.exportReadyTask || this.exportReadyFocusId) void this.flushCustomerExportReady();
                },
                onReady: task => this.announceCustomerExportReady(task)
            });
            void this.exportWorkflow.restore();
            return this.exportWorkflow;
        },
        customerExportReadyIsCurrent(taskId) {
            return !this.exportDisposed && this.customerActions.export && isFileExportReady(this.exportProgress)
                && this.exportProgress.task.id === taskId && Date.parse(this.exportProgress.task.expires_at) > Date.now();
        },
        customerExportOverlayOpen() {
            return Boolean(document.querySelector('.modal.show, .modal[style*="display: block"], .swal2-container'));
        },
        watchCustomerExportReady() {
            if(this.exportReadyWatchCleanup || this.exportDisposed) return;
            const resume = () => {void this.flushCustomerExportReady();};
            document.addEventListener("hidden.bs.modal", resume);
            const observer = window.MutationObserver ? new window.MutationObserver(resume) : null;
            // SweetAlert removes its container directly from body when destruction finishes.
            observer?.observe(document.body, {childList: true});
            this.exportReadyWatchCleanup = () => {
                document.removeEventListener("hidden.bs.modal", resume);
                observer?.disconnect();
            };
        },
        async announceCustomerExportReady(task) {
            if(!this.customerExportReadyIsCurrent(task.id)) return;
            this.exportReadyTask = {...task};
            await this.flushCustomerExportReady();
        },
        async flushCustomerExportReady() {
            if(this.exportDisposed || this.exportReadyOpening) return;
            await this.$nextTick();
            if(this.exportDisposed || this.exportReadyOpening) return;
            if(this.exportReadyTask && !this.customerExportReadyIsCurrent(this.exportReadyTask.id)) this.exportReadyTask = null;
            if(this.exportReadyFocusId && !this.customerExportReadyIsCurrent(this.exportReadyFocusId)) this.exportReadyFocusId = null;
            if(!this.exportReadyTask && !this.exportReadyFocusId) {
                this.exportReadyWatchCleanup?.();
                this.exportReadyWatchCleanup = null;
                return;
            }
            if(this.customerExportOverlayOpen()) {
                this.watchCustomerExportReady();
                return;
            }
            this.exportReadyWatchCleanup?.();
            this.exportReadyWatchCleanup = null;
            if(this.exportReadyFocusId) {
                this.$refs.customerExportStatus?.focusDownload(this.exportReadyFocusId);
                this.exportReadyFocusId = null;
            }
            const task = this.exportReadyTask;
            if(!task) return;
            this.exportReadyTask = null;
            this.exportReadyOpening = true;
            try {
                await Alerts.showExportReady({format: "Excel", text: "El archivo de clientes está listo. Usa Descargar Excel para iniciar la descarga."});
            } catch { /* The authenticated native link remains usable if the dialog cannot open. */ }
            finally {
                this.exportReadyOpening = false;
                if(this.customerExportReadyIsCurrent(task.id)) this.exportReadyFocusId = task.id;
                if(!this.exportDisposed) void this.flushCustomerExportReady();
            }
        },
        startCustomerExport(filters) {
            return this.ensureCustomerExportWorkflow()?.start(filters);
        },
        cancelCustomerExport() {return this.exportWorkflow?.cancel();},
        retryCustomerExport() {return this.exportWorkflow?.retry();},
        dismissCustomerExport() {return this.exportWorkflow?.clear();},
        openImportModal() {

            if(!this.customerActions.import) return;
            Alerts.tooltips({show: false});
            this.$refs.customerImportModal?.open();

        },
        // Forms
        openModal(record = null) {
            if(record ? !this.customerActions.update : !this.customerActions.create) return;
            this.cancelDocumentSearch();
            this.detailsOpen = false;
            const form = this.forms[this.entity].createUpdate;
            form.errors = {};
            this.activeFormTab = CUSTOMER_FORM_TABS[0].id;
            Forms.clearFormData(form.data, this.MODULE.formFields);
            if(record) {
                form.data.id = record.id;
                return this.loadCustomerDetail(record.id, "edit", form.extras.modals.default.id, customer => this.fillCustomerForm(customer));
            }
            this.closeCustomerDetail(this.detailAction);
            this.detailAction = "edit";
            this.rememberCustomerOpener();
            this.fillCustomerForm();
            Alerts.modals({type: "show", id: form.extras.modals.default.id});
        },
        fillCustomerForm(record = null) {
            const data = this.forms[this.entity].createUpdate.data;
            data.id = record?.id || null;
            data.identity_document_type = record
                ? this.identityDocumentTypes.find(option => option.code === record.identity_document_type_id) || null
                : this.identityDocumentTypes.length > 1 ? this.identityDocumentTypes[1] : null;
            data.gender = record ? this.genders.find(option => option.code === record.gender) || null : null;
            data.status = record ? this.statuses.find(option => option.code === record.status) || null : this.statuses[0] || null;
            for(const field of ["document_number", "name", "email", "phone_number", "birthdate", "emergency_contact_name", "emergency_contact_phone", "medical_notes"]) data[field] = record?.[field] || "";
        },
        async loadCustomerDetail(id, action, modalId, apply = null) {
            const ticket = this.detailRequest.start();
            this.rememberCustomerOpener();
            this.detailId = id;
            this.detailAction = action;
            this.detailRecord = null;
            this.detailError = "";
            this.detailLoading = true;
            Alerts.modals({type: "show", id: modalId});
            try {
                const record = await fetchCustomerDetail(this.routeActions.consult, id, ticket.signal);
                if(!ticket.current() || this.detailAction !== action || String(this.detailId) !== String(id)) return;
                this.detailRecord = record;
                apply?.(record);
            } catch(error) {
                if(ticket.current()) this.detailError = customerQueryError(error, "consultar la ficha del cliente");
            } finally {
                if(ticket.current()) {
                    this.detailLoading = false;
                    this.detailRequest.finish(ticket);
                }
            }
        },
        openCustomerProfile(record) {
            if(!canOpenCustomerWorkspace(this.customerActions)) return;
            return this.$refs.customerDetailModal?.open(record, "profile");
        },
        closeCustomerDetail(action) {
            if(this.detailAction !== action) return;
            if(action === "edit") this.cancelDocumentSearch();
            this.detailRequest.cancel();
            this.detailLoading = false;
            this.detailError = "";
            this.detailRecord = null;
            this.detailId = null;
            this.detailAction = null;
            const opener = this.customerDetailOpener;
            this.customerDetailOpener = null;
            this.$nextTick(() => {
                if(this.detailAction || document.querySelector('.modal.show, .swal2-container')) return;
                if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true});
                else this.focusCustomerDirectory();
            });
        },
        focusCustomerDirectory() {
            if(this.detailAction || document.querySelector('.modal.show, .swal2-container')) return;
            this.$refs.customerFilters?.focus();
        },
        rememberCustomerOpener() {
            const active = document.activeElement;
            if(active && !active.closest(".modal")) {
                this.customerDetailOpener = active.closest(".dropdown")?.querySelector('[data-bs-toggle="dropdown"]') || active;
            }
        },
        retryCustomerDetail() {
            const record = {id: this.detailId};
            if(this.detailAction === "edit") return this.openModal(record);
        },
        editDetailCustomer(record, opener) {
            if(!record?.id || !this.customerActions.update) return;
            this.customerDetailOpener = opener;
            return this.openModal(record);
        },
        async saveEntity() {

            if(this.isSaving || this.isSearchingDocument || this.detailLoading || this.detailError || !this.customerValidation.ready || this.isRefreshingValidation || !(this.isUpdate ? this.customerActions.update : this.customerActions.create)) return;

            const entityForms = this.forms[this.entity].createUpdate;

            this.isSaving = true;
            const saveAbort = new AbortController();
            this.customerSaveAbort = saveAbort;
            let feedback;

            try {

                feedback = await beginFormValidation({title: "Validando cliente…", signal: saveAbort.signal});
                if(!feedback.active) return;
                entityForms.errors = {};
                const formData   = this.customerValidation.normalize(Utils.cloneJson(entityForms.data));
                const validation = Forms.validateFormData(formData, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

                if(!validation.bool) {

                    entityForms.errors = validation.errors;
                    this.isSaving = false;
                    await this.revealCustomerValidationErrors(feedback);
                    return;

                }

                const preparedData = Forms.prepareFormData(formData, this.MODULE.formFieldConfig);

                // Map input data to request data
                preparedData.identity_document_type_id = preparedData.identity_document_type;
                delete preparedData.identity_document_type;

                const id            = preparedData.id;
                const isUpdate      = this.isDefined(id);
                const requestMethod = isUpdate ? "patch" : "post";
                const route         = this.routeActions[isUpdate ? "update" : "store"];
                const result        = await Requests[requestMethod]({route, data: preparedData, id});
                if(!feedback.active) return;

                if(Requests.valid({result})) {

                    await feedback.close();
                    Alerts.modals({type: "hide", id: entityForms.extras.modals.default.id});
                    const feedback = Alerts.generateAlert({type: "success", msgContent: result.data.msg});

                    Forms.clearFormData(entityForms.data, this.MODULE.formFields);

                    await Promise.all([feedback, this.listEntity()]);
                    if(!saveAbort.signal.aborted) this.focusCustomerDirectory();

                }else {

                    const hasValidationErrors = result?.code === 422 && getValidationIssues(result?.errors ?? result?.data?.errors, this.MODULE.errorLabels, this.MODULE.errorAliases).length > 0;
                    if(!hasValidationErrors) await feedback.close();
                    Forms.handleFormResponseErrors({result, formErrorsObject: entityForms.errors, config: this.config,
                        errorLabels: this.MODULE.errorLabels, errorAliases: this.MODULE.errorAliases, showAlert: !hasValidationErrors});
                    if(hasValidationErrors) {
                        this.isSaving = false;
                        await this.revealCustomerValidationErrors(feedback);
                    }

                }

            }catch(error) {

                await feedback?.close();
                if(!saveAbort.signal.aborted) Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});

            }finally {

                await feedback?.close();
                this.isSaving = false;
                if(this.customerSaveAbort === saveAbort) this.customerSaveAbort = null;

            }

        },
        // Register Biometric
        openRegisterBiometricModal(record = null) {

            if(!this.canRegisterCustomerFingerprint) return;

            const registerBiometricForm = this.forms[this.entity].registerBiometric;

            registerBiometricForm.errors = {};
            Forms.clearFormData(registerBiometricForm.data, FORM_FIELDS_REGISTER_BIOMETRIC);

            if(this.isDefined(record)) {

                registerBiometricForm.data.customer_id      = record.id;
                registerBiometricForm.data.customer_name    = record.name;
                registerBiometricForm.data.biometric_device = this.biometricDevicesOptions.length > 0 ? this.biometricDevicesOptions[0] : null;
                registerBiometricForm.data.finger_index     = this.fingerIndexes.length > 0 ? this.fingerIndexes[0] : null;

            }else {

                registerBiometricForm.data.customer_id   = null;
                registerBiometricForm.data.customer_name = "";

            }

            Alerts.modals({type: "show", id: registerBiometricForm.extras.modals.default.id});
            Alerts.tooltips({show: true, time: 500});

        },
        async registerBiometricFingerprint() {

            if(!this.canRegisterCustomerFingerprint) return;

            if(this.isSavingBiometric) return;

            const registerBiometricForm = this.forms[this.entity].registerBiometric;

            Alerts.swals({});

            registerBiometricForm.errors = {};
            this.isSavingBiometric = true;

            try {

                const formData   = Utils.cloneJson(registerBiometricForm.data);
                const validation = Forms.validateFormData(formData, VALIDATION_RULES_REGISTER_BIOMETRIC, {isDescriptive: true, errorLabels: ERROR_LABELS_REGISTER_BIOMETRIC});

                if(!validation.bool) {

                    Alerts.generateAlert({messages: Utils.getErrors({errors: validation.errors}), msgContent: this.config.messages.errorValidate});
                    this.isSavingBiometric = false;
                    return;

                }

                const preparedData = Forms.prepareFormData(formData, FORM_FIELD_CONFIG_REGISTER_BIOMETRIC);

                // Map input data to request data
                const data = {
                    biometric_device_id: preparedData.biometric_device,
                    device_user_id: preparedData.device_user_id || null,
                    finger_index: preparedData.finger_index || 0
                };

                const route       = Requests.config({entity: "customers", type: "registerBiometricFingerprint"});
                const routeWithId = `${route}/${registerBiometricForm.data.customer_id}`;
                const result      = await Requests.post({route: routeWithId, data});

                if(Requests.valid({result})) {

                    Alerts.modals({type: "hide", id: registerBiometricForm.extras.modals.default.id});
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg});

                    Forms.clearFormData(registerBiometricForm.data, FORM_FIELDS_REGISTER_BIOMETRIC);

                }else {

                    Forms.handleFormResponseErrors({result, formErrorsObject: registerBiometricForm.errors, config: this.config});

                }

            }catch(error) {

                Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});

            }finally {

                this.isSavingBiometric = false;

            }

        },
        // Helpers
        tabHasErrors(tabId) {

            const tab = CUSTOMER_FORM_TABS.find(item => item.id === tabId);
            const errors = this.forms[this.entity].createUpdate.errors ?? {};

            return Boolean(tab?.fields.some(field => Boolean(errors[field]?.length)));

        },
        focusFirstTabWithErrors(errors) {

            const tab = CUSTOMER_FORM_TABS.find(item => item.fields.some(field => Boolean(errors?.[field]?.length)));

            if(tab) {

                this.activeFormTab = tab.id;

            }

            if(errors?.gender?.length || errors?.birthdate?.length) this.detailsOpen = true;

        },
        async focusCustomerValidationField(field) {
            const resolved = this.MODULE.errorAliases?.[field] || field;
            this.focusFirstTabWithErrors({[resolved]: [true]});
            await this.$nextTick();
            focusValidationField(this.$refs.customerEditor, resolved);
        },
        async revealCustomerValidationErrors(feedback = null) {
            const options = {
                errors: this.forms[this.entity].createUpdate.errors,
                labels: this.MODULE.errorLabels,
                aliases: this.MODULE.errorAliases
            };
            const {field} = await (feedback ? feedback.showErrors(options) : showFormValidationDialog(options));
            if(field && !this.customerSaveAbort?.signal.aborted) await this.focusCustomerValidationField(field);
        },
        cancelDocumentSearch() {
            this.documentRequest.cancel();
            if(this.isSearchingDocument) Alerts.swals({show: false});
            this.isSearchingDocument = false;
        },
        async searchDocumentNumber() {

            if(this.isSaving || this.isSearchingDocument) return;

            const entityForms          = this.forms[this.entity].createUpdate;
            const documentNumber       = entityForms.data.document_number;
            const identityDocumentType = entityForms.data.identity_document_type;
            const customerId           = entityForms.data.id;
            const customerName         = entityForms.data.name;

            if(!this.isDefined(documentNumber)) {

                Alerts.generateAlert({msgContent: "Debe ingresar el número de documento para realizar la búsqueda."});
                return;

            }

            if(!this.isDefined(identityDocumentType)) {

                Alerts.generateAlert({msgContent: "Debe seleccionar el tipo de documento."});
                return;

            }

            if(!this.isDocumentTypeSearchable) return;

            const ticket = this.documentRequest.start();
            this.isSearchingDocument = true;
            Alerts.swals({});

            try {

                const route    = Requests.config({entity: "helpers", type: "searchDocumentNumber"});
                const formJson = {document_number: documentNumber, type: identityDocumentType.data?.code};
                const response = await Requests.get({route, data: formJson});

                if(!ticket.current() || this.detailAction !== "edit"
                    || entityForms.data.document_number !== documentNumber || entityForms.data.id !== customerId
                    || entityForms.data.identity_document_type?.data?.code !== identityDocumentType.data?.code
                    || entityForms.data.name !== customerName) return;

                if(Requests.valid({result: response})) {

                    const data = response.data.data;

                    if(identityDocumentType.data?.code === "dni") {
                        entityForms.data.name = `${data?.first_name || ""} ${data?.last_name || ""} ${data?.second_last_name || ""}`.trim();
                    }else if(identityDocumentType.data?.code === "ruc") {
                        entityForms.data.name = data?.legal_name || "";
                    }

                    Alerts.toastrs({type: "success", subtitle: response?.data?.msg});

                }else {
                    Alerts.toastrs({type: "error", subtitle: response?.data?.msg});
                }

            } catch(error) {
                if(ticket.current()) Alerts.toastrs({type: "error", subtitle: "No pudimos consultar el documento. Vuelve a intentarlo."});
            } finally {
                if(ticket.current()) {
                    this.isSearchingDocument = false;
                    this.documentRequest.finish(ticket);
                    Alerts.swals({show: false});
                    Alerts.tooltips({show: false});
                }
            }

        },
        // Others
        isDefined(value) {

            return Utils.isDefined({value});

        },
        legibleFormatDate({dateString = null, type = "datetime"}) {

            return Utils.legibleFormatDate({dateString, type});

        },
        tooltips({show = true, time = 10}) {

            Alerts.tooltips({show, time});

        }
    },
    computed: {
        customerValidation() {
            return customerValidationProjection(this.options?.validation, this.forms[this.entity].createUpdate.data);
        },
        customerFields() {
            return this.customerValidation.fields;
        },
        birthdateMaxDate() {
            return this.customerFields.birthdate.attrs.max || "";
        },
        personalDetailsSummary() {
            const data = this.entityForms.data;
            const birthdate = String(data.birthdate || "").slice(0, 10);
            const dateLabel = /^\d{4}-\d{2}-\d{2}$/.test(birthdate)
                ? this.legibleFormatDate({dateString: birthdate, type: "date"}) : "";
            return [data.gender?.label, dateLabel].filter(Boolean).join(" · ") || "Opcional · Sin configurar";
        },
        submitButtonText() {
            return this.isSaving ? "Guardando…" : this.isUpdate ? "Guardar cambios" : "Guardar cliente";
        },
        customerListTitle() {
            const word = customerFilters(this.entityList.appliedFilters).word;
            return word ? `Resultados de «${word}»` : "Clientes registrados";
        },
        showCustomerPagination() {
            return !this.listFailed && (this.entityList.extras.loading ? this.hadCustomerPagination : Boolean(this.entityList.records.data?.length));
        },
        hasActiveCustomerExport() {
            return Boolean(this.exportProgress.pending) || isFileExportActive(this.exportProgress.task);
        },
        customerExportScope() {
            const filters = customerFilters(this.entityList.appliedFilters);
            const applied = [];
            if(filters.word) {
                const field = filters.filter_by === "all" ? "Búsqueda" : this.filterByOptions.find(option => option.code === filters.filter_by)?.label || "Búsqueda";
                applied.push(`${field}: «${filters.word}»`);
            }
            if(filters.status) applied.push(`Estado: ${getStatusLabel(filters.status, this.statuses.find(option => option.code === filters.status)?.label)}`);
            const order = this.sortDirection === "desc" ? "Nombre Z–A" : "Nombre A–Z";
            return {
                label: applied.length ? "Filtros aplicados" : "Todos los clientes",
                description: `${applied.length ? `El Excel incluye los clientes filtrados. ${applied.join(". ")}.` : "El Excel incluye todos los clientes."} Orden: ${order}.`
            };
        },
        customerActions() {
            return Object.fromEntries(["view", "subscriptions", "history", "notifications", "complaints", "retryNotification", "create", "update", "import", "export", "registerBiometricFingerprint"].map(action => [action, this.actionPermissions[action] === true]));
        },
        statusFilterOptions() {
            return [{code: "", label: "Todos los estados"}, ...this.statuses];
        },
        hasAppliedFilters() {
            const filters = customerFilters(this.entityList.appliedFilters || {});
            return Boolean(filters.word || filters.status || filters.filter_by !== "all");
        },
        hasCustomerCursor() {
            const link = typeof this.listRequestLink === "object" ? this.listRequestLink?.url : this.listRequestLink;
            return typeof link === "string" && new URL(link, window.location.origin).searchParams.has("cursor");
        },
        canRegisterCustomerFingerprint() {

            return this.customerActions.registerBiometricFingerprint && this.automaticSettings.customer_fingerprint_registration === true;

        },
        customerFormTabs() {

            return CUSTOMER_FORM_TABS;

        },
        customerFormModalId() {

            return this.forms[this.entity].createUpdate.extras.modals.default.id;

        },
        entity() {

            return this.MODULE.config.entity;

        },
        routeActions() {

            return this.config.entity.routes;

        },
        entityForms() {

            return this.forms[this.entity].createUpdate;

        },
        entityList() {

            return this.lists[this.entity];

        },
        identityDocumentTypes() {

            return (this.options?.identityDocumentTypes?.records ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        genders() {

            return (this.options?.genders ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        statuses() {

            return (this.options?.statuses ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        isUpdate() {

            return this.isDefined(this.forms[this.entity].createUpdate.data.id);

        },
        biometricDevicesOptions() {

            return (this.options?.biometricDevices?.records ?? []).map(e => ({
                code: e.id,
                label: `${e.name} (${e.branch?.name ?? ""}) - ${e.ip_address}`,
                data: e
            }));

        },
        fingerIndexes() {

            return [
                {code: 0, label: "Pulgar derecho"},
                {code: 1, label: "Índice derecho"},
                {code: 2, label: "Medio derecho"},
                {code: 3, label: "Anular derecho"},
                {code: 4, label: "Meñique derecho"},
                {code: 5, label: "Pulgar izquierdo"},
                {code: 6, label: "Índice izquierdo"},
                {code: 7, label: "Medio izquierdo"},
                {code: 8, label: "Anular izquierdo"},
                {code: 9, label: "Meñique izquierdo"}
            ];

        },
        filterByOptions() {

            if(this.customerActions.view) return this.MODULE.filterOptions;
            return this.MODULE.filterOptions.filter(option => ["all", "document_number", "name"].includes(option.code)).map(option => option.code === "all" ? {...option, label: "Documento o nombre"} : option);

        },
        isDocumentTypeSearchable() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            return documentType?.is_searchable === true || documentType?.is_searchable === 1;

        },
        documentNumberMinLength() {
            return this.customerValidation.rules.document_number?.minLength;
        },
        documentNumberMaxLength() {
            return this.customerFields.document_number.attrs.maxlength;
        },
        validationRules() {
            return this.customerValidation.rules;
        }
    },
    watch: {
        "forms.customers.createUpdate.data.document_number"() {
            this.cancelDocumentSearch();
        },
        "forms.customers.createUpdate.data.identity_document_type": {
            handler(newValue) {

                this.cancelDocumentSearch();

                const maxLength    = this.documentNumberMaxLength;
                const currentValue = this.forms[this.entity].createUpdate.data.document_number?.toString() || "";

                if(maxLength && currentValue.length > maxLength) {

                    this.forms[this.entity].createUpdate.data.document_number = currentValue.substring(0, maxLength);

                }

            },
            immediate: false
        }
    }
};
</script>

<style scoped>
</style>
