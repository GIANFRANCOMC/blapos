<template>
    <FgPageHeader title="Clientes" description="Administra los datos y el estado de tus clientes.">
        <template #actions>
            <FgButton v-if="customerActions.create" icon="fa-solid fa-plus" :disabled="initialLoading || initError" @click="openModal()">Agregar cliente</FgButton>
            <ActionsDropdown v-if="customerActions.import || customerActions.export" type="button" text="Acciones" label="Acciones de clientes" :disabled="initialLoading || initError">
                <li v-if="customerActions.import"><button type="button" class="fg-menu__item" @click="openImportModal">Importar clientes</button></li>
                <li v-if="customerActions.export"><button type="button" class="fg-menu__item" :disabled="isExporting || entityList.extras.loading" @click="downloadRecords">Descargar Excel</button></li>
            </ActionsDropdown>
        </template>
    </FgPageHeader>
    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" label="Cargando clientes" table/>
        <div v-else class="fg-page-content fg-customer-directory">
            <FgEmptyState v-if="initError" state="error" title="No se pudo preparar Clientes" description="Revisa tu conexión y vuelve a intentarlo.">
                <FgButton tone="secondary" @click="initializeCustomers">Volver a intentar</FgButton>
            </FgEmptyState>
            <main v-else class="fg-entity">
                <CustomerFilters ref="customerFilters" v-model:filters="entityList.filters" :fields="filterByOptions" :statuses="statusFilterOptions" :loading="entityList.extras.loading" @search="handleSearch" @clear="clearCustomerFilters"/>
                <RecordListSection :title="customerListTitle" class="fg-customer-directory__list">
                    <template #heading="{headingId}">
                        <h2 :id="headingId" class="fg-section-title">{{ customerListTitle }}</h2>
                        <FgField class="fg-list-order" label="Ordenado por" input-id="fg-customers-order">
                            <FgSelect input-id="fg-customers-order" :model-value="sortDirection" :options="sortOptions" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="entityList.extras.loading" @update:modelValue="changeSort"/>
                        </FgField>
                    </template>
                    <template #table>
                        <CustomerDirectoryTable :records="entityList.records.data || []" :loading="entityList.extras.loading" :failed="listFailed" :error="listError" :has-filters="hasAppliedFilters" :has-cursor="hasCustomerCursor" :actions="customerActions" :can-register-fingerprint="canRegisterCustomerFingerprint"
                            @view="openCustomerProfile" @edit="openModal" @carnet="openCarnetModal" @fingerprint="openRegisterBiometricModal" @retry="listEntity(listRequestLink)" @clear="clearCustomerFilters"/>
                    </template>
                    <template #footer>
                        <CursorPaginator aria-label="Paginación de clientes" :pagination="entityList.records" :loading="entityList.extras.loading" :failed="listFailed" :has-cursor="hasCustomerCursor" singular="cliente" plural="clientes" @navigate="listEntity" @reset="listEntity()"/>
                    </template>
                </RecordListSection>
            </main>
            <FileImportModal v-if="customerActions.import" ref="customerImportModal" modal-id="customerImportModal" resource="clientes" template-file-name="plantilla_clientes.xlsx"
                instructions="Usa dni o ruc y conserva el documento como texto. Si hay errores, no se guarda ninguna fila."
                upload-title="2. Selecciona el archivo"
                help="Excel o CSV · máximo 500 filas · género: male/female/other · fecha: AAAA-MM-DD."
                :import-route="routeActions.import" @imported="listEntity()"/>
        </div>
    </InitialLoadTransition>
    <FormModal :modal-id="customerProfileModalId" title="Ficha del cliente" modal-size="modal-lg" modal-class="fg-customer-modal" :show-submit="false" @hidden="closeCustomerDetail('view')">
        <template #body>
            <FgListLoading v-if="detailLoading && detailAction === 'view'" label="Consultando la ficha del cliente…"/>
            <FgEmptyState v-else-if="detailError && detailAction === 'view'" state="error" title="No se pudo consultar el cliente" :description="detailError"><FgButton tone="secondary" @click="retryCustomerDetail">Volver a intentar</FgButton></FgEmptyState>
            <CustomerProfile v-else-if="detailRecord && detailAction === 'view'" :record="detailRecord"/>
        </template>
        <template #footer><FgButton v-if="detailRecord && customerActions.update && !detailLoading && !detailError" @click="editProfileCustomer">Editar cliente</FgButton></template>
    </FormModal>
    <FormModal :modal-id="customerFormModalId" :title="isUpdate ? 'Editar cliente' : 'Agregar cliente'"
        modal-size="modal-lg" modal-class="fg-modal--editor fg-customer-editor"
        :submit-button-text="submitButtonText"
        :submit-disabled="isSaving || isSearchingDocument || detailLoading || Boolean(detailError)" :close-disabled="isSaving"
        @hidden="closeCustomerDetail('edit')" @submit="saveEntity">
        <template #body>
            <FgListLoading v-if="detailLoading && detailAction === 'edit'" label="Consultando los datos del cliente…"/>
            <FgEmptyState v-else-if="detailError && detailAction === 'edit'" state="error" title="No se pudo consultar el cliente" :description="detailError"><FgButton tone="secondary" @click="retryCustomerDetail">Volver a intentar</FgButton></FgEmptyState>
            <div v-else class="fg-editor">
                <AppTabs v-model="activeFormTab" :tabs="customerFormTabs" :has-errors="tabHasErrors"
                    :id-prefix="customerFormModalId" :controls-prefix="customerFormModalId" variant="compact" layout="content" label="Secciones del cliente"/>
                <form class="fg-editor__panel" @submit.prevent="saveEntity">
                    <section v-show="activeFormTab === 'client'" :id="customerFormModalId + '-tab-client'"
                        :aria-labelledby="customerFormModalId + '-tab-trigger-client'" role="tabpanel" class="fg-stack fg-customer-editor__fields">
                        <div class="fg-section-heading"><h3 class="fg-section-title">Datos del cliente</h3><span class="fg-help"><span class="fg-required">*</span> Obligatorios</span></div>
                        <div class="fg-grid">
                            <FgField :label="MODULE.texts.form.identityDocumentType" required :input-id="customerFormModalId + '-document-type'" :error="entityForms.errors?.identity_document_type_id || entityForms.errors?.identity_document_type">
                                <FgSelect :input-id="customerFormModalId + '-document-type'" v-model="entityForms.data.identity_document_type" :options="identityDocumentTypes" :clearable="false" :searchable="false" :disabled="isSaving"/>
                            </FgField>
                            <InputText v-model="entityForms.data.document_number" :title="MODULE.texts.form.documentNumber" is-required :maxlength="documentNumberMaxLength" show-char-counter has-text-bottom :text-bottom-info="entityForms.errors?.document_number" :disabled="isSaving">
                                <template #default><button v-if="isDocumentTypeSearchable" class="fg-link" type="button" :disabled="isSaving || isSearchingDocument" title="Buscar datos del documento" @click="searchDocumentNumber">{{ isSearchingDocument ? 'Buscando…' : 'Buscar' }}</button></template>
                            </InputText>
                        </div>
                        <InputText v-model="entityForms.data.name" :title="MODULE.texts.form.name" is-required maxlength="100" show-char-counter placeholder="Nombre o razón social del cliente" has-text-bottom :text-bottom-info="entityForms.errors?.name" :disabled="isSaving"/>
                        <div class="fg-grid fg-customer-editor__contact">
                            <InputText v-model="entityForms.data.email" :title="MODULE.texts.form.email" maxlength="100" show-char-counter placeholder="nombre@ejemplo.com" has-text-bottom :text-bottom-info="entityForms.errors?.email" :disabled="isSaving"/>
                            <InputText v-model="entityForms.data.phone_number" :title="MODULE.texts.form.phoneNumber" maxlength="15" show-char-counter placeholder="Número de contacto" has-text-bottom :text-bottom-info="entityForms.errors?.phone_number" :disabled="isSaving"/>
                            <FgField :label="MODULE.texts.form.status" required :input-id="customerFormModalId + '-status'" :error="entityForms.errors?.status">
                                <FgSelect :input-id="customerFormModalId + '-status'" v-model="entityForms.data.status" :options="statuses" :clearable="false" :searchable="false" :disabled="isSaving"/>
                            </FgField>
                        </div>
                        <details class="fg-disclosure" :open="detailsOpen" @toggle="detailsOpen = $event.target.open">
                            <summary><span><span>Género y fecha de nacimiento</span><small class="fg-help">{{ personalDetailsSummary }}</small></span><span class="fg-chevron" aria-hidden="true"></span></summary>
                            <div class="fg-grid">
                                <FgField :label="MODULE.texts.form.gender" :input-id="customerFormModalId + '-gender'" :error="entityForms.errors?.gender">
                                    <FgSelect :input-id="customerFormModalId + '-gender'" v-model="entityForms.data.gender" :options="genders" :clearable="false" :searchable="false" :disabled="isSaving"/>
                                </FgField>
                                <InputDate v-model="entityForms.data.birthdate" :title="MODULE.texts.form.birthdate" has-text-bottom :text-bottom-info="entityForms.errors?.birthdate" :disabled="isSaving"/>
                            </div>
                        </details>
                    </section>
                    <section v-show="activeFormTab === 'emergency'" :id="customerFormModalId + '-tab-emergency'"
                        :aria-labelledby="customerFormModalId + '-tab-trigger-emergency'" role="tabpanel" class="fg-stack">
                        <h3 class="fg-section-title">Información adicional</h3>
                        <div class="fg-grid">
                            <InputText v-model="entityForms.data.emergency_contact_name" :title="MODULE.texts.form.emergencyContactName" maxlength="255" show-char-counter placeholder="Nombre de la persona de contacto" has-text-bottom :text-bottom-info="entityForms.errors?.emergency_contact_name" :disabled="isSaving"/>
                            <InputText v-model="entityForms.data.emergency_contact_phone" :title="MODULE.texts.form.emergencyContactPhone" maxlength="50" show-char-counter placeholder="Número de emergencia" has-text-bottom :text-bottom-info="entityForms.errors?.emergency_contact_phone" :disabled="isSaving"/>
                        </div>
                        <InputTextArea v-model="entityForms.data.medical_notes" :title="MODULE.texts.form.medicalNotes" maxlength="5000" rows="4" placeholder="Información relevante para la atención del cliente" has-text-bottom :text-bottom-info="entityForms.errors?.medical_notes" :disabled="isSaving"/>
                    </section>
                </form>
            </div>
        </template>
    </FormModal>
    <FormModal :modal-id="forms[entity].carnet.extras.modals.default.id" title="Carnet del cliente" modal-class="fg-customer-modal" :show-footer="false" :show-submit="false" @hidden="closeCustomerDetail('carnet')">
        <template #body>
            <FgListLoading v-if="detailLoading && detailAction === 'carnet'" label="Preparando los datos del carnet…"/>
            <FgEmptyState v-else-if="detailError && detailAction === 'carnet'" state="error" title="No se pudo preparar el carnet" :description="detailError"><FgButton tone="secondary" @click="retryCustomerDetail">Volver a intentar</FgButton></FgEmptyState>
            <template v-else-if="detailAction === 'carnet' && forms[entity].carnet.data.id">
                <CarnetCustomer :customer="forms[entity].carnet.data"/>
            </template>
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
                        <InputSlot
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
                        <InputSlot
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
                        <InputSlot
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
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import { validateOnlyDigits } from "@System/Helpers/ValidationHelpers.js";
import AppTabs from "@/Shared/AppTabs.vue";
import FileImportModal from "@System/Components/Generics/FileImportModal.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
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
import CustomerProfile from "./CustomerProfile.vue";
import {customerFilters, customerSort, customerQueryError, fetchCustomerPage, fetchCustomerDetail} from "./customerDirectory.js";
import {MODULE, CUSTOMER_FORM_TABS, FORM_FIELDS_REGISTER_BIOMETRIC, FORM_FIELD_CONFIG_REGISTER_BIOMETRIC, VALIDATION_RULES_REGISTER_BIOMETRIC, ERROR_LABELS_REGISTER_BIOMETRIC} from "./customerForm.js";
import "../../../../../css/System/fg/modules/customer-directory.css";

export default {
    mixins: [InitialPageMixin],
    name: "CustomersMain",
    components: {FgEmptyState, FgPageHeader, AppTabs, FileImportModal, FormModal, FgButton, FgSelect, FgListLoading, RecordListSection, CursorPaginator, CustomerFilters, CustomerDirectoryTable, CustomerProfile, FgField, ActionsDropdown},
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

        // Add carnet form
        crudModule.forms[MODULE.config.entity].carnet = {
            extras: {
                modals: {
                    default: {
                        id: Utils.uuid(),
                        titles: {
                            default: "Carnet del cliente"
                        }
                    }
                }
            },
            data: {},
            errors: {}
        };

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
            isInitialized: false,
            isSaving: false,
            isSearchingDocument: false,
            detailsOpen: false,
            isSavingBiometric: false,
            isExporting: false,
            initError: false,
            listFailed: false,
            listError: "",
            listRequestLink: null,
            sortDirection: "asc",
            sortOptions: [{code: "asc", label: "Nombre A–Z"}, {code: "desc", label: "Nombre Z–A"}],
            customerProfileModalId: Utils.uuid(),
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
            if(ready) await this.listEntity();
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
                this.automaticSettings              = response.data.config.automatic || {};
                this.actionPermissions              = response.data.config.actions || {};

            }

            return Requests.valid({result: response});

        },
        // List
        async listEntity(link = null) {
            const list = this.entityList;
            const ticket = this.listRequest.start();
            list.appliedFilters ??= {...list.filters};
            this.listRequestLink = typeof link === "object" ? link?.url || null : link;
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
        async downloadRecords() {

            if(this.isExporting || !this.customerActions.export) {

                return;

            }

            const confirmed = await Alerts.confirmDownload({resource: "el listado de clientes"});

            if(!confirmed) {

                return;

            }

            this.isExporting = true;
            Alerts.swals({type: "default", title: "Preparando reporte de clientes"});

            try {

                await Requests.download({
                    route: this.routeActions.export,
                    data: {
                        ...customerFilters(this.entityList.appliedFilters),
                        ...customerSort(this.sortDirection)
                    },
                    fileName: "clientes.xlsx",
                    showAlert: true
                });

            }finally {

                Alerts.swals({show: false});
                this.isExporting = false;

            }

        },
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
            data.gender = record ? this.genders.find(option => option.code === record.gender) || null : this.genders[0] || null;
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
            if(!this.customerActions.view) return;
            return this.loadCustomerDetail(record.id, "view", this.customerProfileModalId);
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
            if(this.detailAction === "carnet") return this.openCarnetModal(record);
            if(this.detailAction === "view") return this.openCustomerProfile(record);
        },
        editProfileCustomer() {
            if(!this.detailRecord || !this.customerActions.update) return;
            const record = this.detailRecord;
            const opener = this.customerDetailOpener;
            document.getElementById(this.customerProfileModalId)?.addEventListener("hidden.bs.modal", () => {this.customerDetailOpener = opener; this.openModal(record);}, {once: true});
            Alerts.modals({type: "hide", id: this.customerProfileModalId});
        },
        async saveEntity() {

            if(this.isSaving || this.isSearchingDocument || this.detailLoading || this.detailError || !(this.isUpdate ? this.customerActions.update : this.customerActions.create)) return;

            const entityForms = this.forms[this.entity].createUpdate;

            Alerts.swals({});

            entityForms.errors = {};
            this.isSaving = true;

            try {

                const formData   = Utils.cloneJson(entityForms.data);
                const validation = Forms.validateFormData(formData, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

                if(!validation.bool) {

                    entityForms.errors = validation.errors;
                    this.focusFirstTabWithErrors(validation.errors);
                    Alerts.generateAlert({messages: Utils.getErrors({errors: validation.errors}), msgContent: this.config.messages.errorValidate});
                    this.isSaving = false;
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

                if(Requests.valid({result})) {

                    Alerts.modals({type: "hide", id: entityForms.extras.modals.default.id});
                    const feedback = Alerts.generateAlert({type: "success", msgContent: result.data.msg});

                    Forms.clearFormData(entityForms.data, this.MODULE.formFields);

                    await Promise.all([feedback, this.listEntity()]);
                    this.focusCustomerDirectory();

                }else {

                    Forms.handleFormResponseErrors({result, formErrorsObject: entityForms.errors, config: this.config});
                    this.focusFirstTabWithErrors(entityForms.errors);

                }

            }catch(error) {

                Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});

            }finally {

                this.isSaving = false;

            }

        },
        // Carnet
        openCarnetModal(record = null) {
            if(!record || !this.customerActions.view) return;
            const form = this.forms[this.entity].carnet;
            form.data = {};
            return this.loadCustomerDetail(record.id, "carnet", form.extras.modals.default.id, customer => {
                form.data = {...customer,
                    identity_document_type: this.identityDocumentTypes.find(option => option.code === customer.identity_document_type_id),
                    gender: this.genders.find(option => option.code === customer.gender),
                    status: this.statuses.find(option => option.code === customer.status)
                };
            });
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
        customerActions() {
            return Object.fromEntries(["view", "create", "update", "import", "export", "registerBiometricFingerprint"].map(action => [action, this.actionPermissions[action] === true]));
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

            return this.MODULE.filterOptions;

        },
        isDocumentTypeSearchable() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            return documentType?.is_searchable === true || documentType?.is_searchable === 1;

        },
        documentNumberMinLength() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            if(documentType?.min_length) {

                return parseInt(documentType.min_length);

            }

            return 1;

        },
        documentNumberMaxLength() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            if(documentType?.max_length) {

                return parseInt(documentType.max_length);

            }

            return 1;

        },
        validationRules() {

            const rules = Utils.cloneJson(this.MODULE.validationRules);

            rules.document_number = {
                ...rules.document_number,
                minLength: this.documentNumberMinLength,
                maxLength: this.documentNumberMaxLength,
                custom: (value) => validateOnlyDigits(value, this.MODULE.errorLabels.document_number)
            };

            return rules;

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

                if(currentValue.length > maxLength) {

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
