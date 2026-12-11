<template>
    <FgPageHeader title="Maestros internos" description="Configura las opciones que utiliza tu empresa en sus operaciones."/>

    <InitialLoadTransition>
        <MasterDataSkeleton v-if="initialLoading" :show-create="actions.create" :show-update="actions.update"/>

        <section v-else class="fg-master-data">
            <AppTabs
                class="fg-master-data__tabs"
                :model-value="selectedResourceCode"
                :tabs="resourceTabs"
                id-prefix="master-data"
                shared-controls-id="master-data-panel"
                orientation="horizontal"
                label="Tipos de maestros internos"
                @update:modelValue="selectResource"/>

            <section
                id="master-data-panel"
                class="fg-master-data__workspace"
                role="tabpanel"
                :aria-labelledby="'master-data-tab-trigger-' + selectedResourceCode">
                <header class="fg-master-data__header">
                    <div>
                        <h2 class="fg-section-title">{{ selectedResource.label }}</h2>
                        <p class="fg-help">{{ selectedResource.help }}</p>
                    </div>
                    <div v-if="editableResource && (actions.create || actions.update)" class="fg-page-header__actions">
                        <FgButton v-if="selectedResourceCode === 'company-settings'" tone="secondary" :disabled="saving || imageLimitLoading" @click="editCatalogImageLimit">
                            Límite de imágenes
                        </FgButton>
                        <FgButton v-if="actions.create" icon="fa-solid fa-plus" :disabled="saving || imageLimitLoading" @click="startCreate()">
                            Agregar {{ selectedResource.singular }}
                        </FgButton>
                    </div>
                </header>

                <section class="fg-filters fg-filter-grid fg-master-data__filters" role="search" aria-label="Filtros de maestros internos">
                    <SearchInput ref="directorySearch" v-model="searchTerm" title="Búsqueda" :placeholder="editableResource ? 'Buscar registro' : 'Buscar dato automático'"
                        :maxlength="wordLimit" length-unit="codePoint" :disabled="loading" @search="applySearch"/>
                    <FgField label="Estado" v-slot="{id}">
                        <FgSelect :input-id="id" v-model="statusFilter" :options="statusFilterOptions" :clearable="false" :searchable="false" :disabled="loading"/>
                    </FgField>
                    <div class="fg-filter-bar__actions">
                        <FgFilterActions :loading="loading" @search="applySearch" @clear="clearFilters"/>
                    </div>
                </section>

                <RecordListSection :title="recordsTitle">
                    <template #heading="{headingId}">
                        <h3 :id="headingId" class="fg-section-title">{{ recordsTitle }}</h3>
                        <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                    </template>
                    <template #table>
                        <ResponsiveTable :aria-busy="loading">
                            <table class="fg-table fg-record-table fg-master-data__table" role="table">
                                <thead role="rowgroup">
                                    <tr role="row">
                                        <th scope="col" role="columnheader">{{ editableResource ? 'Registro' : 'Dato automático' }}</th>
                                        <th scope="col" role="columnheader">{{ editableResource ? 'Detalle' : 'Valor' }}</th>
                                        <th scope="col" role="columnheader" class="fg-align-center">Estado</th>
                                        <th v-if="canEditRecords" scope="col" role="columnheader" class="fg-master-data__actions"><span class="visually-hidden">Acciones</span></th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <tr v-if="loading" class="fg-table__state" role="row">
                                        <td :colspan="columnCount" role="cell"><FgListLoading :label="'Buscando ' + selectedResource.label.toLocaleLowerCase('es-PE') + '…'"/></td>
                                    </tr>
                                    <tr v-else-if="listFailed || !records.length" class="fg-table__state" role="row">
                                        <td :colspan="columnCount" role="cell">
                                            <FgEmptyState :illustration="!hasListCursor && hasAppliedFilters ? 'search' : 'documents'" :state="listFailed ? 'error' : 'empty'"
                                                :title="emptyTitle" :description="emptyDescription">
                                                <div v-if="listFailed || hasListCursor" class="fg-empty__actions">
                                                    <FgButton v-if="listFailed" tone="secondary" @click="loadRecords(listRequestLink)">Volver a intentar</FgButton>
                                                    <FgButton v-if="hasListCursor" tone="secondary" @click="resetListCursor">Volver al inicio</FgButton>
                                                </div>
                                            </FgEmptyState>
                                        </td>
                                    </tr>
                                    <tr v-else v-for="record in records" :key="editableResource ? record.id : record.code" role="row">
                                        <td role="cell" class="fg-record-table__identity">
                                            <div class="fg-record-codes">
                                                <strong class="fg-entity-table__name">{{ recordTitle(record) }}</strong>
                                                <small>{{ recordSubtitle(record) }}</small>
                                            </div>
                                        </td>
                                        <td role="cell">
                                            <span class="fg-record-table__label" aria-hidden="true">{{ editableResource ? 'Detalle' : 'Valor' }}</span>
                                            <span class="fg-record-table__value">{{ recordMeta(record) }}</span>
                                        </td>
                                        <td class="fg-align-center fg-record-table__state" role="cell">
                                            <StatusBadge :status="recordStatus(record)" :formatted-status="statusLabel(recordStatus(record))"/>
                                        </td>
                                        <td v-if="canEditRecords" class="fg-align-end fg-record-table__actions" role="cell">
                                            <FgButton tone="link" :aria-label="'Editar ' + recordTitle(record)" :disabled="saving || imageLimitLoading" @click="startEdit(record)">Editar</FgButton>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                    <template v-if="editableResource && (records.length || loading || hasListCursor)" #footer>
                        <CursorPaginator :pagination="recordPage" :loading="loading" :failed="listFailed"
                            :has-cursor="hasListCursor" aria-label="Paginación de maestros internos" @navigate="loadRecords" @reset="resetListCursor"/>
                    </template>
                </RecordListSection>
            </section>
        </section>
    </InitialLoadTransition>

    <FormModal v-if="editableResource && (actions.create || actions.update)" :modal-id="editorModalId"
        :title="(isEditing ? 'Editar ' : 'Agregar ') + selectedResource.singular" modal-size="modal-lg"
        :close-disabled="saving" @submit="saveRecord" @hidden="resetEditor">
        <div class="fg-stack">
            <p class="fg-help">{{ selectedResource.notice }}</p>
            <div class="fg-grid">
                <template v-for="field in activeFields" :key="field.key">
                    <InputTextArea v-if="field.type === 'textarea'" class="fg-master-data-field--wide" :data-validation-field="field.key"
                        v-model="form[field.key]" :title="field.label" v-bind="systemFieldAttrs(formContract, field.key)"
                        has-text-bottom :text-bottom-info="errors[field.key]" :disabled="saving"/>

                    <InputText v-else-if="usesTextControl(field)" :data-validation-field="field.key"
                        v-model="form[field.key]" :title="field.label" v-bind="systemFieldAttrs(formContract, field.key)"
                        has-text-bottom :text-bottom-info="errors[field.key]" :disabled="fieldDisabled(field)"/>

                    <FgField v-else :class="{'fg-master-data-field--wide': field.wide}" :data-validation-field="field.key" :input-id="'master-data-' + field.key"
                        :label="fieldLabel(field)" :required="field.required || (field.key === 'value' && (isDecimalPrecision || isCatalogImageLimit))"
                        :error="errors[field.key]" :help="fieldHelp(field)" v-slot="{id, describedBy, invalid}">
                        <select v-if="field.key === 'value' && (isDecimalPrecision || isCatalogImageLimit)" :id="id" v-model="form.value" class="form-select"
                            :disabled="saving" :aria-describedby="describedBy" :aria-invalid="invalid || undefined">
                            <option v-for="value in isDecimalPrecision ? decimalPrecisionOptions : 10" :key="value" :value="String(value)">
                                {{ isDecimalPrecision ? value + (value === 1 ? ' decimal' : ' decimales') : value }}
                            </option>
                        </select>

                        <FgSelect v-else-if="field.type === 'select'" :input-id="id" v-model="form[field.key]" :options="field.options"
                            :disabled="fieldDisabled(field)" :clearable="false" :searchable="false"/>

                        <div v-else-if="field.type === 'checkbox'" class="fg-field__control">
                            <input :id="id" v-model="form[field.key]" type="checkbox" class="form-check-input" :disabled="saving" :aria-describedby="describedBy">
                        </div>

                        <div v-else-if="field.type === 'file'" class="fg-import__picker">
                            <input :id="id" ref="imageInput" class="fg-sr-only" type="file" :accept="paymentImageExtensions" :disabled="saving"
                                :aria-invalid="invalid || undefined" :aria-describedby="[describedBy, 'master-data-image-status'].filter(Boolean).join(' ')" @change="onImageChange">
                            <label :for="id" class="fg-button fg-button--secondary" :aria-disabled="saving">
                                <i class="fa-solid fa-folder-open" aria-hidden="true"/>{{ imageFile ? 'Cambiar archivo' : 'Seleccionar archivo' }}
                            </label>
                            <span id="master-data-image-status" class="fg-import__filename" :class="{'fg-import__filename--selected': imageFile}" aria-live="polite">
                                {{ imageFile?.name || (form.image_path ? 'Imagen actual guardada' : 'Ningún archivo seleccionado') }}
                            </span>
                        </div>

                        <div v-else class="fg-field__control">
                            <input :id="id" v-model.trim="form[field.key]" class="fg-input" :type="field.type || 'text'"
                                :min="systemFormBound(formContract, field.key, 'min')"
                                :max="field.decimal ? numericMaxValue() : systemFormBound(formContract, field.key, 'max')"
                                :step="field.decimal ? decimalStep() : undefined" :disabled="fieldDisabled(field)"
                                :aria-describedby="describedBy" :aria-invalid="invalid || undefined">
                        </div>
                    </FgField>
                </template>
            </div>

            <aside v-if="isEditing && statusCode === 'inactive'" class="fg-notice">
                <strong>Revisa el impacto antes de inactivar</strong>
                <p class="mb-0">{{ selectedResource.deactivationImpact }}</p>
            </aside>
        </div>
    </FormModal>
</template>\
\
<script>
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import {clearModalFocusReturn, showModalWithFocusReturn} from "@/Shared/modal-focus.js";
import {closeModal} from "@/Shared/modal-results.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Constants from "@System/Helpers/Constants.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import AppTabs from "@/Shared/AppTabs.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import {normalizePrecision, precisionOptions} from "../../../../Shared/Numbers.js";
import MasterDataSkeleton from "./MasterDataSkeleton.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputText from "@System/Components/InputText.vue";
import InputTextArea from "@System/Components/InputTextArea.vue";
import {systemFieldAttrs, systemFormBound, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import {cursorRequest, emptyCursorPagination, hasListCursor} from "@System/Helpers/CursorPagination.js";

function isDecimalPrecisionSetting(record) {
    return record?.group?.toLowerCase() === "numeric_validation" && record?.key?.toLowerCase() === "decimal_precision";
}

const CATALOG_IMAGE_SETTING = {
    group: "catalog",
    key: "max_images_per_item",
    value: "10",
    value_type: "integer",
    description: "Máximo de imágenes por ítem de catálogo. La primera imagen es la portada.",
    status: "active"
};
const ALL_STATUSES = {code: "", label: "Todos los estados"};
const EDITOR_MODAL_ID = "master-data-editor";

function isCatalogImageLimitSetting(record) {
    return record?.group === CATALOG_IMAGE_SETTING.group && record?.key === CATALOG_IMAGE_SETTING.key;
}

const OPTION = {
    statuses: [{code: "active", label: "Activo"}, {code: "inactive", label: "Inactivo"}],
    scopesSalePurchase: [{code: "sale", label: "Ventas"}, {code: "purchase", label: "Compras"}],
    scopesBoth: [{code: "sale", label: "Ventas"}, {code: "purchase", label: "Compras"}, {code: "both", label: "Ventas y compras"}],
    calculationTypes: [{code: "percentage", label: "Porcentaje"}, {code: "fixed", label: "Monto fijo"}],
    operationTypes: [{code: "addition", label: "Suma"}, {code: "subtraction", label: "Resta"}],
    valueTypes: [
        {code: "string", label: "Texto"},
        {code: "boolean", label: "Booleano"},
        {code: "integer", label: "Entero"},
        {code: "decimal", label: "Decimal"},
        {code: "json", label: "JSON"}
    ]
};

const FORM_CONTRACTS = {
    "company-settings": "masterCompanySettings",
    "taxes": "masterTaxes",
    "payment-methods": "masterPaymentMethods",
    "identity-documents": "masterIdentityDocuments",
    "document-types": "masterDocumentTypes",
    "currencies": "masterCurrencies"
};

const RESOURCES = [
    {
        code: "automatic",
        label: "Automáticos",
        icon: "fa-solid fa-bolt",
        shortHelp: "Valores condicionados",
        help: "Valores de solo lectura calculados a partir de condiciones reales de la empresa.",
        fields: []
    },
    {
        code: "company-settings",
        label: "Configuraciones",
        singular: "configuración",
        icon: "fa-solid fa-sliders",
        shortHelp: "Políticas y parámetros",
        help: "Administra políticas tipadas por grupo y clave. No almacena secretos ni credenciales.",
        notice: "Describe siempre qué hace la clave y qué módulo consume el valor.",
        deactivationImpact: "La clave dejará de ser usada por consumidores que lean solo configuraciones activas.",
        fields: [
            {key: "group", label: "Grupo", required: true},
            {key: "key", label: "Clave", required: true},
            {key: "value_type", label: "Tipo de valor", type: "select", options: OPTION.valueTypes, required: true},
            {key: "value", label: "Valor", wide: true},
            {key: "description", label: "Descripción e impacto", type: "textarea"},
            {key: "status", label: "Estado", type: "select", options: OPTION.statuses, required: true}
        ]
    },
    {
        code: "taxes",
        label: "Tributos",
        singular: "tributo",
        icon: "fa-solid fa-receipt",
        shortHelp: "IGV, ICBP y cargos",
        help: "Configura tributos por alcance de venta o compra, con cálculo porcentual o fijo.",
        notice: "Los tributos obligatorios se aplican automáticamente; los opcionales se muestran como impuestos extras.",
        deactivationImpact: "El tributo ya no se calculará en documentos nuevos, aunque los documentos históricos conservan su foto.",
        fields: [
            {key: "code", label: "Código", required: true},
            {key: "name", label: "Nombre", required: true},
            {key: "scope", label: "Alcance", type: "select", options: OPTION.scopesSalePurchase, required: true},
            {key: "rate", label: "Valor", type: "number", decimal: true, required: true},
            {key: "calculation_type", label: "Tipo de cálculo", type: "select", options: OPTION.calculationTypes, required: true},
            {key: "operation_type", label: "Operación", type: "select", options: OPTION.operationTypes, required: true},
            {key: "min_apply_quantity", label: "Cantidad mínima", type: "number", disabled: form => form.calculation_type?.code === "percentage"},
            {key: "max_apply_quantity", label: "Cantidad máxima", type: "number", disabled: form => form.calculation_type?.code === "percentage"},
            {key: "is_required", label: "Obligatorio", type: "checkbox", help: "Se aplica siempre en el alcance configurado."},
            {key: "is_default", label: "Predeterminado", type: "checkbox", help: "Prioriza el tributo en listados y resúmenes."},
            {key: "description", label: "Descripción e impacto", type: "textarea"},
            {key: "status", label: "Estado", type: "select", options: OPTION.statuses, required: true}
        ]
    },
    {
        code: "payment-methods",
        label: "Métodos de pago",
        singular: "método de pago",
        icon: "fa-solid fa-wallet",
        shortHelp: "Efectivo, tarjetas, billeteras",
        help: "Administra medios de pago para ventas y compras, incluyendo referencia e imagen visible.",
        notice: "Si requiere referencia, ventas y compras deben registrar el comprobante o código asociado.",
        deactivationImpact: "El método dejará de estar disponible en nuevos pagos; los documentos históricos mantienen su información.",
        fields: [
            {key: "code", label: "Código", required: true},
            {key: "name", label: "Nombre", required: true},
            {key: "sunat_code", label: "Código SUNAT"},
            {key: "scope", label: "Alcance", type: "select", options: OPTION.scopesBoth, required: true},
            {key: "requires_reference", label: "Requiere referencia", type: "checkbox", help: "Solicita operación, voucher o número externo."},
            {key: "is_default", label: "Predeterminado", type: "checkbox", help: "Se sugiere como medio inicial cuando aplica."},
            {key: "image", label: "Imagen", type: "file", wide: true},
            {key: "status", label: "Estado", type: "select", options: OPTION.statuses, required: true}
        ]
    },
    {
        code: "identity-documents",
        label: "Documentos de identidad",
        singular: "documento",
        icon: "fa-solid fa-id-card",
        shortHelp: "DNI, RUC, CE",
        help: "Configura documentos usados por clientes, colaboradores, empresa y libro de reclamaciones.",
        notice: "No inactives documentos usados en clientes, usuarios o empresa.",
        deactivationImpact: "El backend bloqueará la inactivación si el documento está referenciado.",
        fields: [
            {key: "code", label: "Código", required: true},
            {key: "name", label: "Nombre", required: true},
            {key: "min_length", label: "Longitud mínima", type: "number", required: true},
            {key: "max_length", label: "Longitud máxima", type: "number", required: true},
            {key: "is_searchable", label: "Permite búsqueda externa", type: "checkbox", help: "Habilita consulta por servicios externos cuando exista integración."},
            {key: "status", label: "Estado", type: "select", options: OPTION.statuses, required: true}
        ]
    },
    {
        code: "document-types",
        label: "Tipos de comprobante",
        singular: "tipo de comprobante",
        icon: "fa-solid fa-file-invoice",
        shortHelp: "Boleta, factura, notas",
        help: "Administra comprobantes comerciales usados por series, ventas y compras.",
        notice: "Inactivar un comprobante usado por series puede bloquear operaciones; el backend valida referencias.",
        deactivationImpact: "No estará disponible para nuevas series o documentos si no tiene bloqueo por referencia.",
        fields: [
            {key: "code", label: "Código", required: true},
            {key: "name", label: "Nombre", required: true},
            {key: "status", label: "Estado", type: "select", options: OPTION.statuses, required: true}
        ]
    },
    {
        code: "currencies",
        label: "Monedas",
        singular: "moneda",
        icon: "fa-solid fa-coins",
        shortHelp: "Signo y nombre",
        help: "Define monedas disponibles para empresa, catálogo, ventas, compras y activos.",
        notice: "No inactives monedas usadas por productos, compras, ventas o empresa.",
        deactivationImpact: "El backend bloqueará la inactivación si la moneda está referenciada.",
        fields: [
            {key: "code", label: "Código", required: true},
            {key: "sign", label: "Signo", required: true},
            {key: "singular_name", label: "Nombre singular", required: true},
            {key: "plural_name", label: "Nombre plural", required: true},
            {key: "status", label: "Estado", type: "select", options: OPTION.statuses, required: true}
        ]
    }
];

export default {
    mixins: [EntityFormFeedback],
    components: {
        FgButton, FgField, FgFilterActions, FgListLoading, FgSelect, FgEmptyState, FgPageHeader, InputText, InputTextArea,
        InitialLoadTransition, AppTabs, SearchInput, ListOrderSelect, MasterDataSkeleton, FormModal, RecordListSection, ResponsiveTable, CursorPaginator, StatusBadge
    },
    data() {
        return {
            resources: RESOURCES,
            directory: window.masterDataDirectory,
            editorModalId: EDITOR_MODAL_ID,
            selectedResourceCode: "company-settings",
            records: [],
            recordPage: emptyCursorPagination(),
            listRequestLink: null,
            listFailed: false,
            listError: "",
            form: {},
            originalRecord: null,
            errors: {},
            loading: false,
            initialLoading: true,
            saving: false,
            searchTerm: "",
            appliedSearch: "",
            statusFilter: ALL_STATUSES,
            appliedStatus: "",
            sortDirection: "asc",
            listSequence: 0,
            imageFile: null,
            imageLimitLoading: false
        };
    },
    async mounted() {
        navbarItem("menu-parent-configuration", {addClass: "open"});
        navbarItem("menu-configuration-master-data", {});

        try {
            this.resetEditor();
            await this.loadRecords();
        } finally {
            this.initialLoading = false;
        }

        this.$nextTick(() => Alerts.tooltips({time: 250}));
    },
    beforeUnmount() {
        this.listSequence++;
        clearModalFocusReturn(document.getElementById(this.editorModalId));
    },
    computed: {
        actions() {
            return this.directory?.actions || {create: false, update: false};
        },
        wordLimit() {
            return this.directory?.wordLimit;
        },
        editableResource() {
            return this.selectedResourceCode !== "automatic";
        },
        canEditRecords() {
            return this.editableResource && this.actions.update;
        },
        columnCount() {
            return this.canEditRecords ? 4 : 3;
        },
        statusFilterOptions() {
            return [ALL_STATUSES, ...OPTION.statuses];
        },
        hasAppliedFilters() {
            return Boolean(this.appliedSearch || this.appliedStatus);
        },
        resourceTabs() {
            return this.resources.map(resource => ({
                id: resource.code,
                label: resource.label.toLocaleUpperCase("es-PE"),
                description: resource.shortHelp,
                icon: resource.icon
            }));
        },
        selectedResource() {
            return this.resources.find(resource => resource.code === this.selectedResourceCode) || this.resources[0];
        },
        activeFields() {
            return this.selectedResource.fields;
        },
        formContract() {
            return FORM_CONTRACTS[this.selectedResourceCode];
        },
        paymentImageValidation() {
            return window.masterDataPaymentImageValidation;
        },
        paymentImageExtensions() {
            return this.paymentImageValidation?.extensions.map(extension => "." + extension).join(",");
        },
        isDecimalPrecision() {
            return this.selectedResourceCode === "company-settings" && isDecimalPrecisionSetting(this.form);
        },
        isCatalogImageLimit() {
            return this.selectedResourceCode === "company-settings" && isCatalogImageLimitSetting(this.form);
        },
        decimalPrecisionOptions() {
            return precisionOptions();
        },
        recordsTitle() {
            if(this.appliedSearch) return `Resultados de «${this.appliedSearch}»`;
            return this.selectedResourceCode === "automatic" ? "Datos automáticos" : `Registros de ${this.selectedResource.label.toLocaleLowerCase("es-PE")}`;
        },
        sortOptions() {
            const criterion = this.selectedResourceCode === "company-settings" ? "Grupo y clave" :
                this.selectedResourceCode === "currencies" ? "Código" : "Nombre";
            return [{code: "asc", label: `${criterion} A–Z`}, {code: "desc", label: `${criterion} Z–A`}];
        },
        hasListCursor() {
            return hasListCursor(this.listRequestLink);
        },
        emptyTitle() {
            if(this.listFailed) return "No se pudo cargar el listado";
            if(this.hasListCursor) return "No hay registros en esta página";
            if(this.hasAppliedFilters) return "No encontramos registros con estos filtros";
            return this.editableResource
                ? `Aún no hay registros de ${this.selectedResource.label.toLocaleLowerCase("es-PE")}`
                : "Aún no hay datos automáticos disponibles";
        },
        emptyDescription() {
            if(this.listFailed) return this.listError;
            if(this.hasListCursor) return "Vuelve al inicio para continuar con la búsqueda.";
            if(this.hasAppliedFilters) return "Cambia el término de búsqueda o el estado.";
            return this.selectedResource.help;
        },
        isEditing() {
            return Boolean(this.form?.id);
        },
        statusCode() {
            return this.form.status?.code || this.form.status;
        }
    },
    methods: {
        decimalStep: Utils.decimalStep,
        numericMaxValue: () => Utils.numericInputConfig().maxValue,
        systemFieldAttrs,
        systemFormBound,
        usesTextControl(field) {
            return !field.type && systemFormBound(this.formContract, field.key) !== null;
        },
        applySearch() {
            this.appliedSearch = this.searchTerm.trim();
            this.appliedStatus = this.statusFilter.code;
            return this.loadRecords();
        },
        async clearFilters() {
            this.searchTerm = "";
            this.statusFilter = ALL_STATUSES;
            await this.applySearch();
            this.$refs.directorySearch?.focus();
        },
        async resetListCursor() {
            await this.loadRecords();
            this.$refs.directorySearch?.focus();
        },
        fieldLabel(field) {
            if(field.key !== "value") return field.label;
            if(this.isDecimalPrecision) return "Decimales de operación";
            return this.isCatalogImageLimit ? "Máximo de imágenes por ítem" : field.label;
        },
        fieldHelp(field) {
            if(field.type === "file") return this.paymentImageValidation?.messages.max;
            if(field.key === "value" && this.isDecimalPrecision) return "Se aplica a cantidades y montos de toda la empresa.";
            if(field.key === "value" && this.isCatalogImageLimit) return "De 1 a 10 enlaces. Puedes reducir el límite sin borrar las imágenes ya guardadas.";
            return field.help;
        },
        fieldDisabled(field) {
            return this.saving || Boolean(field.disabled?.(this.form))
                || ((this.isCatalogImageLimit || (this.isEditing && this.isDecimalPrecision)) && ["group", "key"].includes(field.key))
                || (this.isDecimalPrecision && ["status", "value_type"].includes(field.key))
                || (this.isCatalogImageLimit && field.key === "value_type");
        },
        changeSort(direction) {
            if(this.loading || this.sortDirection === direction) return;
            this.sortDirection = direction;
            return this.loadRecords();
        },
        async selectResource(resourceCode) {
            if(this.saving || this.selectedResourceCode === resourceCode) return;

            this.selectedResourceCode = resourceCode;
            this.searchTerm = "";
            this.appliedSearch = "";
            this.statusFilter = ALL_STATUSES;
            this.appliedStatus = "";
            this.resetEditor();
            await this.loadRecords();
        },
        async loadRecords(link = null) {
            const sequence = ++this.listSequence;
            const cursorMode = this.selectedResourceCode !== "automatic";
            this.listRequestLink = link;
            this.loading = true;
            this.listFailed = false;
            this.listError = "";

            try {
                this.records = [];
                this.recordPage = emptyCursorPagination();
                const filters = {
                    sort_direction: this.sortDirection,
                    ...(this.appliedSearch ? {word: this.appliedSearch} : {}),
                    ...(this.appliedStatus ? {status: this.appliedStatus} : {})
                };
                const query = cursorMode
                    ? cursorRequest(this.resourceRoute(), link, {...filters, pagination: "cursor", per_page: 10})
                    : {route: this.resourceRoute(), data: filters};
                const result = await Requests.get(query);

                if(sequence !== this.listSequence) return;
                const payload = result?.data?.data;
                if(!Requests.valid({result}) || (cursorMode ? payload?.pagination_type !== "cursor" || !Array.isArray(payload.data) : !Array.isArray(payload))) {
                    this.listFailed = true;
                    this.listError = result?.data?.errors?.cursor?.[0] || (result?.code === 403
                        ? "Tu perfil no permite consultar este maestro."
                        : "Vuelve a intentar la consulta.");
                    return;
                }
                if(cursorMode) this.recordPage = payload;
                this.records = cursorMode ? payload.data : payload || [];
                Alerts.tooltips({time: 250});
            } catch {
                if(sequence !== this.listSequence) return;
                this.listFailed = true;
                this.listError = "Revisa tu conexión y vuelve a intentar la consulta.";
            } finally {
                if(sequence === this.listSequence) this.loading = false;
            }
        },
        resetEditor() {
            this.form = this.emptyForm();
            this.originalRecord = null;
            this.errors = {};
            this.imageFile = null;
            const imageInput = Array.isArray(this.$refs.imageInput) ? this.$refs.imageInput[0] : this.$refs.imageInput;
            if(imageInput) imageInput.value = "";
        },
        startCreate(record = null, focusField = null) {
            if(!this.editableResource || !this.actions.create || this.saving) return;
            this.resetEditor();
            if(record) this.form = this.mapRecordToForm(record);
            this.openEditor(focusField);
        },
        startEdit(record, focusField = null) {
            if(!this.canEditRecords || this.saving) return;
            this.resetEditor();
            this.originalRecord = record;
            this.form = this.mapRecordToForm(record);
            this.openEditor(focusField);
        },
        openEditor(focusField) {
            const modal = document.getElementById(this.editorModalId);
            if(focusField) modal?.addEventListener("shown.bs.modal", () => {
                document.getElementById(`master-data-${focusField}`)?.focus();
            }, {once: true});
            showModalWithFocusReturn(modal);
        },
        async editCatalogImageLimit() {
            if(this.selectedResourceCode !== "company-settings" || !(this.actions.create || this.actions.update) || this.imageLimitLoading) return;
            let record = this.records.find(isCatalogImageLimitSetting);
            if(!record) {
                this.imageLimitLoading = true;
                try {
                    const result = await Requests.get({route: this.resourceRoute(),
                        data: {pagination: "cursor", word: CATALOG_IMAGE_SETTING.key}, showAlert: true});
                    if(!Requests.valid({result}) || this.selectedResourceCode !== "company-settings") return;
                    record = result.data.data?.data?.find(isCatalogImageLimitSetting);
                } finally {
                    this.imageLimitLoading = false;
                }
            }
            if(record) {
                if(!this.actions.update) {
                    Alerts.generateAlert({type: "info", msgContent: "Tu perfil permite crear configuraciones. Editar este límite requiere el permiso de actualización."});
                    return;
                }
                this.startEdit(record, "value");
            } else {
                if(!this.actions.create) {
                    Alerts.generateAlert({type: "info", msgContent: "Tu perfil requiere el permiso de creación para registrar este límite."});
                    return;
                }
                this.startCreate(CATALOG_IMAGE_SETTING, "value");
            }
        },
        emptyForm() {
            const form = {id: null};

            this.activeFields.forEach(field => {
                form[field.key] = this.defaultValueForField(field);
            });

            form.status = this.optionByCode(OPTION.statuses, "active");

            return form;
        },
        mapRecordToForm(record) {
            const form = {id: record.id};

            this.activeFields.forEach(field => {
                const value = record[field.key];

                if(field.type === "select") {
                    form[field.key] = this.optionByCode(field.options, value);
                }else if(field.type === "checkbox") {
                    form[field.key] = Boolean(value);
                }else if(field.type === "file") {
                    form[field.key] = null;
                    form.image_path = record.image_path;
                }else {
                    form[field.key] = value ?? "";
                }
            });

            form.status = this.optionByCode(OPTION.statuses, record.status || "active");

            if(this.selectedResourceCode === "company-settings" && isDecimalPrecisionSetting(record)) {
                form.value = String(normalizePrecision(record.value));
                form.value_type = this.optionByCode(OPTION.valueTypes, "integer");
                form.status = this.optionByCode(OPTION.statuses, "active");
            }

            return form;
        },
        defaultValueForField(field) {
            if(field.type === "select") return field.options[0] || null;
            if(field.type === "checkbox") return false;
            if(field.type === "number") return "";

            return "";
        },
        optionByCode(options, code) {
            return options.find(option => option.code === code) || options[0] || null;
        },
        onImageChange(event) {
            this.imageFile = event.target.files?.[0] || null;
        },
        async saveRecord() {
            if(this.saving || !this.editableResource || !(this.isEditing ? this.actions.update : this.actions.create)) return;
            this.saving = true;
            let feedback;
            try {
                if(!(await this.confirmDeactivationImpact())) return;
                this.errors = {};

                feedback = await this.beginEntityFeedback("Validando registro…");
                if(!feedback.active) return;
                const errorOptions = {feedback, modalId: this.editorModalId};
                this.errors = systemFormLimitErrors(this.formContract, this.form);
                if(this.formContract === "masterTaxes" && Number(this.form.rate) > this.numericMaxValue()) {
                    this.errors.rate = ["El valor máximo permitido es " + this.numericMaxValue() + "."];
                }
                if(this.formContract === "masterPaymentMethods" && this.imageFile) {
                    const rules = this.paymentImageValidation;
                    if(rules && this.imageFile.size > rules.maxSizeKb * 1024) this.errors.image = [rules.messages.max];
                    else if(!rules) this.errors.image = ["Actualiza la configuración para validar el archivo."];
                }
                if(Object.keys(this.errors).length) {
                    this.saving = false;
                    await this.presentEntityErrors(this.errors, errorOptions);
                    return;
                }
                const payload = this.preparePayload();
                const multipart = payload instanceof FormData;
                const request = {route: this.resourceRoute(), formData: multipart ? payload : null, data: multipart ? {} : payload};
                const result = await (this.isEditing ? Requests.patch({...request, id: this.form.id}) : Requests.post(request));
                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.saving = false;
                    await this.$nextTick();
                    if(this.isDecimalPrecision) {
                        Constants.applyGeneralConfig({forms: {inputs: {round: normalizePrecision(payload.value)}}});
                    }
                    const modal = document.getElementById(this.editorModalId);
                    const modalInstance = window.bootstrap?.Modal?.getInstance(modal);
                    if(modalInstance) await closeModal(modal, modalInstance);
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg || "Registro guardado correctamente."});
                    await this.loadRecords();
                    return;
                }

                this.errors = result?.errors || result?.data?.errors || {};
                if(result?.code === 422 && Object.keys(this.errors).length) {
                    this.saving = false;
                    await this.presentEntityErrors(this.errors, errorOptions);
                } else {
                    await feedback.close();
                    Alerts.generateAlert({type: "error", msgContent: result?.data?.msg || "No pudimos confirmar el guardado. Consulta el listado antes de volver a guardar."});
                }
            } catch {
                await feedback?.close();
                if(!this.entityFeedbackAbort?.signal.aborted) Alerts.generateAlert({type: "error", msgContent: "No pudimos confirmar el guardado. Consulta el listado antes de volver a guardar."});
            } finally {
                await feedback?.close();
                this.saving = false;
            }

        },
        async confirmDeactivationImpact() {
            const wasActive = (this.originalRecord?.status || "active") === "active";
            const willDeactivate = this.isEditing && wasActive && this.statusCode === "inactive";

            if(!willDeactivate) return true;

            const confirmation = await Swal.fire({
                title: "¿Inactivar registro?",
                icon: "warning",
                text: `${this.recordTitle(this.form)} dejará de estar disponible para nuevas operaciones. ${this.selectedResource.deactivationImpact}`,
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: "Inactivar registro",
                allowOutsideClick: false,
                allowEscapeKey: false,
                customClass: {
                    container: "fg-swal-layer",
                    popup: "fg-swal fg-swal--confirm",
                    confirmButton: "fg-button fg-button--danger",
                    cancelButton: "fg-button fg-button--secondary ms-2"
                }
            });

            return confirmation.isConfirmed;
        },
        preparePayload() {
            const data = {};

            this.activeFields.forEach(field => {
                if(field.type === "file") return;

                const value = this.form[field.key];
                data[field.key] = this.normalizeValue(field, value);
            });

            if(this.isDecimalPrecision) {
                data.value_type = "integer";
                data.status = "active";
            }

            if(this.selectedResourceCode === "taxes" && data.calculation_type === "percentage") {
                data.min_apply_quantity = null;
                data.max_apply_quantity = null;
            }

            if(this.selectedResourceCode !== "payment-methods" || !this.imageFile) {
                return data;
            }

            const formData = new FormData();
            Object.entries(data).forEach(([key, value]) => formData.append(key, value ?? ""));
            formData.append("image", this.imageFile);

            return formData;
        },
        normalizeValue(field, value) {
            if(field.type === "select") return value?.code || "";
            if(field.type === "checkbox") return value ? 1 : 0;
            if(field.type === "number") return value === "" || value === null ? null : value;

            return value ?? "";
        },
        resourceRoute() {
            return this.directory.route.replace("__resource__", this.selectedResourceCode);
        },
        recordTitle(record) {
            if(this.selectedResourceCode === "company-settings") {
                if(isDecimalPrecisionSetting(record)) return "Decimales de operación";
                if(isCatalogImageLimitSetting(record)) return "Máximo de imágenes por ítem";
                return `${record.group || ""}.${record.key || ""}`;
            }

            return record.name || record.code || "-";
        },
        recordSubtitle(record) {
            if(!this.editableResource) return record.description;
            if(this.selectedResourceCode === "company-settings") return record.description || "Sin descripción";
            if(this.selectedResourceCode === "taxes") return record.description || `${this.scopeLabel(record.scope)} · ${this.calculationLabel(record)}`;
            if(this.selectedResourceCode === "payment-methods") return `${this.scopeLabel(record.scope)} · ${record.requires_reference ? "Requiere referencia" : "Sin referencia obligatoria"}`;
            if(this.selectedResourceCode === "currencies") return `${record.sign || ""} · ${record.singular_name || ""} / ${record.plural_name || ""}`;

            return record.code || "Sin código";
        },
        recordMeta(record) {
            if(!this.editableResource) return `${record.value ? "Sí" : "No"} · ${record.condition_label} · ${record.source}`;
            if(this.selectedResourceCode === "company-settings") return `Tipo: ${this.valueTypeLabel(record.value_type)} · Valor: ${this.settingValueLabel(record)}`;
            if(this.selectedResourceCode === "taxes") return `${record.operation_type === "subtraction" ? "Resta" : "Suma"} · ${record.is_required ? "Obligatorio" : "Opcional"}`;
            if(this.selectedResourceCode === "payment-methods") return `Código: ${record.code}${record.sunat_code ? ` · SUNAT: ${record.sunat_code}` : ""}`;

            return `Código: ${record.code}`;
        },
        settingValueLabel({value, value_type: type}) {
            if(value == null || value === "") return "Sin valor";
            if(type !== "boolean") return value;

            const normalized = String(value).trim().toLowerCase();
            if(["true", "1", "yes", "on"].includes(normalized)) return "Sí";
            if(["false", "0", "no", "off"].includes(normalized)) return "No";
            return value;
        },
        recordStatus(record) {
            return this.editableResource ? record.status : (record.value ? "active" : "inactive");
        },
        statusLabel(status) {
            return status === "active" ? "Activo" : "Inactivo";
        },
        scopeLabel(scope) {
            return {sale: "Ventas", purchase: "Compras", both: "Ventas y compras"}[scope] || "Empresa";
        },
        valueTypeLabel(type) {
            return OPTION.valueTypes.find(option => option.code === type)?.label || (type ? "Tipo no identificado" : "-");
        },
        calculationLabel(record) {
            if(record.calculation_type === "percentage") return `${record.rate}%`;

            return `Monto fijo ${record.rate}`;
        }
    }
};
</script>
