<template>
    <Breadcrumb :list="breadcrumbTitles"/>
    <FgPageHeader title="Maestros internos" description="Configura las opciones que utiliza tu empresa en sus operaciones."/>

    <InitialLoadTransition>
        <MasterDataSkeleton v-if="initialLoading"/>

        <section v-else class="fg-master-data">
            <AppTabs
                :model-value="selectedResourceCode"
                :tabs="resourceTabs"
                id-prefix="master-data"
                shared-controls-id="master-data-panel"
                variant="descriptive"
                label="Tipos de maestros internos"
                @update:modelValue="selectResource"/>

            <main
                id="master-data-panel"
                class="fg-master-data__workspace"
                role="tabpanel"
                :aria-labelledby="`master-data-tab-trigger-${selectedResourceCode}`">
                <header class="fg-master-data__header">
                    <div>
                        <h2 class="fg-section-title">{{ selectedResource.label }}</h2>
                        <p>{{ selectedResource.help }}</p>
                    </div>
                    <div v-if="selectedResourceCode !== 'automatic'" class="d-flex flex-wrap gap-2">
                        <button v-if="selectedResourceCode === 'company-settings'" type="button" class="fg-button fg-button--secondary" :disabled="loading || saving || imageLimitLoading" @click="editCatalogImageLimit">
                            Límite de imágenes
                        </button>
                        <button type="button" class="fg-button" @click="startCreate">
                            <span>Agregar {{ selectedResource.singular }}</span>
                        </button>
                    </div>
                </header>

                <section v-if="selectedResourceCode === 'automatic'" class="fg-master-data-automatic" aria-label="Datos automáticos">
                    <div class="fg-master-data__records-head">
                        <div class="fg-master-data-search">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <SearchInput v-model.trim="searchTerm" placeholder="Buscar dato automático" aria-label="Buscar dato automático" @search="applySearch"/>
                        </div>
                        <SearchButton class="fg-button--small" @click="applySearch"/>
                        <span>{{ filteredRecords.length }} dato{{ filteredRecords.length === 1 ? "" : "s" }}</span>
                    </div>
                    <header class="fg-list-heading">
                        <h3 class="fg-section-title">{{ recordsTitle }}</h3>
                        <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                    </header>
                    <Loader v-if="loading"/>
                    <FgEmptyState v-else-if="filteredRecords.length === 0"
                        :illustration="appliedSearch ? 'search' : 'documents'"
                        :title="appliedSearch ? 'No encontramos datos automáticos con esta búsqueda' : 'Aún no hay datos automáticos disponibles'"
                        :description="appliedSearch ? 'Prueba con otro término.' : 'Aquí verás los datos que Blapos obtiene de la configuración de tu empresa.'"/>
                    <div v-else class="fg-master-data-automatic__list">
                        <article v-for="record in filteredRecords" :key="record.code" class="fg-master-data-automatic__item">
                            <div class="fg-master-data-automatic__detail">
                                <strong>{{ record.name }}</strong>
                                <span>{{ record.description }}</span>
                                <small>Condición: {{ record.condition_label }} · Origen: {{ record.source }}</small>
                            </div>
                            <div class="fg-master-data-automatic__value">
                                <StatusBadge :status="record.value ? 'active' : 'inactive'" :formatted-status="record.value ? 'Activo' : 'Inactivo'"/>
                                <small>Valor: {{ record.value ? "Sí" : "No" }}</small>
                            </div>
                        </article>
                    </div>
                </section>

                <div v-else class="fg-master-data__grid">
                    <section class="fg-entity-list fg-master-data__records">
                        <div class="fg-master-data__records-head">
                            <div class="fg-master-data-search">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <SearchInput v-model.trim="searchTerm" placeholder="Buscar registro" aria-label="Buscar registro" @search="applySearch"/>
                            </div>
                            <SearchButton class="fg-button--small" @click="applySearch"/>
                        </div>

                        <header class="fg-list-heading px-3">
                            <h3 class="fg-section-title">{{ recordsTitle }}</h3>
                            <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="loading" @update:modelValue="changeSort"/>
                        </header>
                        <Loader v-if="loading"/>
                        <FgEmptyState :illustration="!hasListCursor && appliedSearch ? 'search' : 'documents'" v-else-if="listFailed || records.length === 0" :state="listFailed ? 'error' : 'empty'"
                            :title="listFailed ? 'No se pudo cargar el listado' : hasListCursor ? 'No hay registros en esta página' : appliedSearch ? `No encontramos registros en ${selectedResource.label.toLocaleLowerCase('es')}` : `Aún no hay registros de ${selectedResource.label.toLocaleLowerCase('es')}`"
                            :description="listFailed ? listError : hasListCursor ? 'Vuelve al inicio para continuar con la búsqueda.' : appliedSearch ? 'Prueba con otro término.' : selectedResource.help">
                            <div v-if="listFailed || hasListCursor" class="fg-empty__actions">
                                <button v-if="listFailed" type="button" class="fg-button fg-button--secondary" @click="loadRecords(listRequestLink)">Volver a intentar</button>
                                <button v-if="hasListCursor" type="button" class="fg-button fg-button--secondary" @click="loadRecords()">Volver al inicio</button>
                            </div>
                        </FgEmptyState>
                        <div v-else class="fg-master-data-list">
                            <article
                                v-for="record in records"
                                :key="record.id"
                                :class="['fg-master-data-row', {'is-selected': form.id === record.id}]">
                                <div class="fg-master-data-row__body">
                                    <strong>{{ recordTitle(record) }}</strong>
                                    <span>{{ recordSubtitle(record) }}</span>
                                    <small>{{ recordMeta(record) }}</small>
                                </div>
                                <div class="fg-master-data-row__actions">
                                    <StatusBadge :status="record.status" :formatted-status="statusLabel(record.status)"/>
                                    <button type="button" class="fg-icon-action fg-icon-action-edit" data-bs-toggle="tooltip" title="Editar" @click="startEdit(record)">
                                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </article>
                        </div>
                        <Paginator v-if="loading || records.length" cursor :pagination="recordPage" :loading="loading" :failed="listFailed"
                            :has-cursor="hasListCursor" aria-label="Paginación de maestros internos" @clickPage="loadRecords"/>
                    </section>

                    <section class="fg-master-data-form">
                        <header>
                            <div>
                                <h2>{{ isEditing ? recordTitle(form) : `Agregar ${selectedResource.singular}` }}</h2>
                            </div>
                            <button v-if="isEditing" type="button" class="fg-button fg-button--small fg-button--secondary" @click="startCreate">
                                Limpiar
                            </button>
                        </header>

                        <div class="fg-master-data-form__notice">
                            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                            <span>{{ selectedResource.notice }}</span>
                        </div>

                        <div class="row g-3">
                            <template v-for="field in activeFields" :key="field.key">
                                <div :data-validation-field="field.key" :class="field.wrapperClass || 'form-group col-xl-6 col-lg-6 col-md-12 col-sm-12'">
                                    <label v-if="!usesTextControl(field) && (!isCatalogImageLimit || field.key !== 'value')" class="form-label" :for="isDecimalPrecision && field.key === 'value' ? 'companyDecimalPrecision' : 'master-data-' + field.key">
                                        {{ isDecimalPrecision && field.key === "value" ? "Decimales de operación" : field.label }}<span v-if="field.required || (isDecimalPrecision && field.key === 'value')" class="text-danger ms-1">*</span>
                                    </label>

                                    <template v-if="isDecimalPrecision && field.key === 'value'">
                                        <select id="companyDecimalPrecision" v-model="form.value" class="form-select">
                                            <option value="" disabled>Selecciona la cantidad de decimales</option>
                                            <option v-for="precision in decimalPrecisionOptions" :key="precision" :value="String(precision)">
                                                {{ precision }} {{ precision === 1 ? "decimal" : "decimales" }}
                                            </option>
                                        </select>
                                        <small class="fg-master-data-help">Se aplica a cantidades y montos de toda la empresa.</small>
                                    </template>

                                    <FgField v-else-if="isCatalogImageLimit && field.key === 'value'" label="Máximo de imágenes por ítem" input-id="catalogImageLimit" required
                                        :error="firstError('value')" help="De 1 a 10 enlaces. Puedes reducir el límite sin borrar las imágenes ya guardadas." v-slot="{id, describedBy, invalid}">
                                        <select :id="id" v-model="form.value" class="form-select" :disabled="saving" :aria-describedby="describedBy" :aria-invalid="invalid || undefined">
                                            <option v-for="limit in 10" :key="limit" :value="String(limit)">{{ limit }}</option>
                                        </select>
                                    </FgField>

                                    <template v-else-if="field.type === 'select'">
                                        <FgSelect :aria-label="field.label"
                                            :input-id="'master-data-' + field.key"
                                            v-model="form[field.key]"
                                            :options="field.options"
                                            :disabled="(isDecimalPrecision && ['status', 'value_type'].includes(field.key)) || (isCatalogImageLimit && field.key === 'value_type')"
                                            :clearable="false"
                                            :searchable="field.searchable ?? false"
                                            :class="config.forms.classes.select2">
                                            <template #no-options>Sin opciones disponibles</template>
                                        </FgSelect>
                                    </template>

                                    <template v-else-if="field.type === 'checkbox'">
                                        <label class="fg-master-data-check">
                                            <input :id="'master-data-' + field.key" v-model="form[field.key]" type="checkbox" class="form-check-input">
                                            <span>{{ field.help }}</span>
                                        </label>
                                    </template>

                                    <InputTextArea v-else-if="field.type === 'textarea'" v-model="form[field.key]" :title="field.label"
                                        v-bind="systemFieldAttrs(formContract, field.key)" has-text-bottom :text-bottom-info="errors[field.key]"
                                        :disabled="saving"/>

                                    <template v-else-if="field.type === 'file'">
                                        <div class="fg-import__picker">
                                            <input :id="'master-data-' + field.key" ref="imageInput" class="fg-sr-only" type="file" :accept="paymentImageExtensions" :disabled="saving"
                                                :aria-invalid="Boolean(errors.image)" :aria-describedby="['master-data-image-status', paymentImageValidation && 'master-data-image-help', errors.image && 'master-data-image-error'].filter(Boolean).join(' ')" @change="onImageChange">
                                            <label :for="'master-data-' + field.key" class="fg-button fg-button--secondary" :aria-disabled="saving">
                                                <i class="fa-solid fa-folder-open" aria-hidden="true"/>{{ imageFile ? 'Cambiar archivo' : 'Seleccionar archivo' }}
                                            </label>
                                            <span id="master-data-image-status" class="fg-import__filename" :class="{'fg-import__filename--selected': imageFile}" aria-live="polite">
                                                {{ imageFile?.name || 'Ningún archivo seleccionado' }}
                                            </span>
                                        </div>
                                        <small v-if="paymentImageValidation" id="master-data-image-help" class="fg-master-data-help">{{ paymentImageValidation.messages.max }}</small>
                                        <small v-if="form.image_path" class="fg-master-data-help">Imagen actual: {{ form.image_path }}</small>
                                    </template>

                                    <InputText v-else-if="usesTextControl(field)" v-model="form[field.key]" :title="field.label"
                                        v-bind="systemFieldAttrs(formContract, field.key)" has-text-bottom :text-bottom-info="errors[field.key]"
                                        :disabled="saving || ((isCatalogImageLimit || (isEditing && isDecimalPrecision)) && ['group', 'key'].includes(field.key))"/>

                                    <template v-else>
                                        <input
                                            :id="'master-data-' + field.key"
                                            v-model.trim="form[field.key]"
                                            class="form-control"
                                            :type="field.type || 'text'"
                                            :min="systemFormBound(formContract, field.key, 'min')"
                                            :max="field.decimal ? numericMaxValue() : systemFormBound(formContract, field.key, 'max')"
                                            :step="field.decimal ? decimalStep() : undefined"
                                            :disabled="((isCatalogImageLimit || (isEditing && isDecimalPrecision)) && ['group', 'key'].includes(field.key)) || field.disabled?.(form) || false">
                                    </template>

                                    <small v-if="!usesTextControl(field) && (!isCatalogImageLimit || field.key !== 'value')" :id="field.type === 'file' ? 'master-data-image-error' : null" class="fg-form-error">{{ firstError(field.key) }}</small>
                                    <small v-if="field.help && field.type !== 'checkbox'" class="fg-master-data-help">{{ field.help }}</small>
                                </div>
                            </template>
                        </div>

                        <section v-if="isEditing && statusCode === 'inactive'" class="fg-master-data-warning">
                            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                            <div>
                                <strong>Revisa el impacto antes de inactivar</strong>
                                <span>{{ selectedResource.deactivationImpact }}</span>
                            </div>
                        </section>

                        <footer>
                            <button type="button" class="fg-button fg-button--secondary" @click="startCreate">Cancelar</button>
                            <button type="button" class="fg-button" :disabled="saving" @click="saveRecord">
                                <span>{{ saving ? "Guardando..." : isEditing ? "Guardar cambios" : `Guardar ${selectedResource.singular.toLocaleLowerCase('es-PE')}` }}</span>
                            </button>
                        </footer>
                    </section>
                </div>
            </main>
        </section>
    </InitialLoadTransition>
</template>

<script>
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import SearchButton from "@/Shared/SearchButton.vue";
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
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputText from "@System/Components/InputText.vue";
import InputTextArea from "@System/Components/InputTextArea.vue";
import {systemFieldAttrs, systemFormBound, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import Paginator from "@System/Components/Paginator.vue";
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
        typeLabel: "Valor calculado",
        scopeLabel: "Empresa actual",
        impact: "Controla funciones dependientes de módulos activos.",
        fields: []
    },
    {
        code: "company-settings",
        label: "Configuraciones",
        singular: "configuración",
        icon: "fa-solid fa-sliders",
        shortHelp: "Políticas y parámetros",
        help: "Administra políticas tipadas por grupo y clave. No almacena secretos ni credenciales.",
        typeLabel: "Clave tipada",
        scopeLabel: "Empresa actual",
        impact: "Afecta reglas de negocio, prefijos, caja, inventario y módulos dependientes.",
        notice: "Describe siempre qué hace la clave y qué módulo consume el valor.",
        deactivationImpact: "La clave dejará de ser usada por consumidores que lean solo configuraciones activas.",
        fields: [
            {key: "group", label: "Grupo", required: true},
            {key: "key", label: "Clave", required: true},
            {key: "value_type", label: "Tipo de valor", type: "select", options: OPTION.valueTypes, required: true},
            {key: "value", label: "Valor", wrapperClass: "form-group col-xl-12 col-lg-12 col-md-12 col-sm-12"},
            {key: "description", label: "Descripción e impacto", type: "textarea", wrapperClass: "form-group col-12"},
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
        typeLabel: "Tributo financiero",
        scopeLabel: "Ventas o compras",
        impact: "Afecta totales, trazabilidad contable, POS, compras y reportes financieros.",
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
            {key: "description", label: "Descripción e impacto", type: "textarea", wrapperClass: "form-group col-12"},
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
        typeLabel: "Medio de pago",
        scopeLabel: "Ventas, compras o ambos",
        impact: "Afecta caja, ventas, compras, arqueos y reportes de liquidación.",
        notice: "Si requiere referencia, ventas y compras deben registrar el comprobante o código asociado.",
        deactivationImpact: "El método dejará de estar disponible en nuevos pagos; los documentos históricos mantienen su información.",
        fields: [
            {key: "code", label: "Código", required: true},
            {key: "name", label: "Nombre", required: true},
            {key: "sunat_code", label: "Código SUNAT"},
            {key: "scope", label: "Alcance", type: "select", options: OPTION.scopesBoth, required: true},
            {key: "requires_reference", label: "Requiere referencia", type: "checkbox", help: "Solicita operación, voucher o número externo."},
            {key: "is_default", label: "Predeterminado", type: "checkbox", help: "Se sugiere como medio inicial cuando aplica."},
            {key: "image", label: "Imagen", type: "file", wrapperClass: "form-group col-xl-12 col-lg-12 col-md-12 col-sm-12"},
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
        typeLabel: "Maestro estructural",
        scopeLabel: "Empresa actual",
        impact: "Afecta validaciones de personas, empresas y consultas externas.",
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
        typeLabel: "Maestro estructural",
        scopeLabel: "Empresa actual",
        impact: "Afecta series documentales, emisión y correlativos.",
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
        typeLabel: "Maestro financiero",
        scopeLabel: "Empresa actual",
        impact: "Afecta importes, reportes, compras, ventas y catálogo comercial.",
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
    components: {FgField, FgSelect, FgEmptyState, FgPageHeader, InputText, InputTextArea, SearchButton, InitialLoadTransition, AppTabs, SearchInput, ListOrderSelect, MasterDataSkeleton, Paginator},
    data() {
        return {
            resources: RESOURCES,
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
            sortDirection: "asc",
            listSequence: 0,
            imageFile: null,
            imageLimitLoading: false,
            config: {
                ...Constants.generalConfig,
                entity: {
                    page: {
                        title: "Maestros internos",
                        active: true,
                        menu: {id: "menu-configuration-master-data"}
                    }
                }
            }
        };
    },
    async mounted() {
        navbarItem("menu-parent-configuration", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        try {
            this.startCreate();
            await this.loadRecords();
        } finally {
            this.initialLoading = false;
        }

        this.$nextTick(() => Alerts.tooltips({time: 250}));
    },
    computed: {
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
        filteredRecords() {
            const term = this.appliedSearch.toLowerCase();
            if(!term) return this.records;

            return this.records.filter(record => JSON.stringify(record).toLowerCase().includes(term));
        },
        hasListCursor() {
            return hasListCursor(this.listRequestLink);
        },
        isEditing() {
            return Boolean(this.form?.id);
        },
        statusCode() {
            return this.form.status?.code || this.form.status;
        },
        breadcrumbTitles() {
            return [{title: "Configuración"}, this.config.entity.page];
        }
    },
    methods: {
        decimalStep: Utils.decimalStep,
        numericMaxValue: () => Utils.numericInputConfig().maxValue,
        systemFieldAttrs,
        systemFormBound,
        usesTextControl(field) {
            return field.type === "textarea" || (!field.type && systemFormBound(this.formContract, field.key) !== null);
        },
        applySearch() {
            this.appliedSearch = this.searchTerm;
            if(this.selectedResourceCode !== "automatic") return this.loadRecords();
        },
        changeSort(direction) {
            if(this.loading || this.sortDirection === direction) return;
            this.sortDirection = direction;
            return this.loadRecords();
        },
        async selectResource(resourceCode) {
            if(this.selectedResourceCode === resourceCode) return;

            this.selectedResourceCode = resourceCode;
            this.searchTerm = "";
            this.appliedSearch = "";
            this.startCreate();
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
                const filters = {sort_direction: this.sortDirection};
                const query = cursorMode
                    ? cursorRequest(this.resourceRoute(), link, {...filters, pagination: "cursor", word: this.appliedSearch})
                    : {route: this.resourceRoute(), data: filters};
                const result = await Requests.get({...query, showAlert: !cursorMode});

                if(sequence !== this.listSequence) return;
                const payload = result?.data?.data;
                if(!Requests.valid({result}) || (cursorMode && (payload?.pagination_type !== "cursor" || !Array.isArray(payload.data)))) {
                    this.listFailed = true;
                    this.listError = result?.data?.errors?.cursor?.[0] || "Vuelve a intentar la consulta.";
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
        startCreate() {
            this.form = this.emptyForm();
            this.originalRecord = null;
            this.errors = {};
            this.imageFile = null;
            const imageInput = Array.isArray(this.$refs.imageInput) ? this.$refs.imageInput[0] : this.$refs.imageInput;
            if(imageInput) imageInput.value = "";
        },
        startEdit(record) {
            this.originalRecord = record;
            this.errors = {};
            this.imageFile = null;
            this.form = this.mapRecordToForm(record);
            this.$nextTick(() => Alerts.tooltips({time: 250}));
        },
        async editCatalogImageLimit() {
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
                this.startEdit(record);
            } else {
                this.startCreate();
                this.form = this.mapRecordToForm(CATALOG_IMAGE_SETTING);
            }
            this.$nextTick(() => document.getElementById("catalogImageLimit")?.focus());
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
            if(this.saving) return;
            this.saving = true;
            let feedback;
            try {
            if(!(await this.confirmDeactivationImpact())) return;
            this.errors = {};

            feedback = await this.beginEntityFeedback("Validando registro…");
            if(!feedback.active) return;
            const errorOptions = {feedback, labels: Object.fromEntries(this.activeFields.map(field => [field.key, field.label])), root: document.getElementById("app")};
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
            const request = this.isEditing
                ? Requests.patch({route: this.resourceRoute(), id: this.form.id, formData: payload instanceof FormData ? payload : null, data: payload instanceof FormData ? {} : payload})
                : Requests.post({route: this.resourceRoute(), formData: payload instanceof FormData ? payload : null, data: payload instanceof FormData ? {} : payload});
            const result = await request;




            if(!feedback.active) return;
            if(Requests.valid({result})) {
                await feedback.close();
                this.saving = false;
                await this.$nextTick();
                if(this.isDecimalPrecision) {
                    Constants.applyGeneralConfig({forms: {inputs: {round: normalizePrecision(payload.value)}}});
                }
                Alerts.generateAlert({type: "success", msgContent: result.data.msg || "Registro guardado correctamente."});
                await this.loadRecords();
                this.startCreate();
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
                html: `
                    <p class="mb-2"><strong>${this.recordTitle(this.form)}</strong> dejará de estar disponible para nuevas operaciones.</p>
                    <div class="text-start">
                        <p class="mb-1"><strong>Tipo:</strong> ${this.selectedResource.typeLabel}</p>
                        <p class="mb-1"><strong>Alcance:</strong> ${this.selectedResource.scopeLabel}</p>
                        <p class="mb-0"><strong>Impacto:</strong> ${this.selectedResource.deactivationImpact}</p>
                    </div>
                `,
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
            return `/master-data/${this.selectedResourceCode}`;
        },
        firstError(field) {
            return this.errors?.[field]?.[0] || "";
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
            if(this.selectedResourceCode === "company-settings") return record.description || "Sin descripción";
            if(this.selectedResourceCode === "taxes") return record.description || `${this.scopeLabel(record.scope)} · ${this.calculationLabel(record)}`;
            if(this.selectedResourceCode === "payment-methods") return `${this.scopeLabel(record.scope)} · ${record.requires_reference ? "Requiere referencia" : "Sin referencia obligatoria"}`;
            if(this.selectedResourceCode === "currencies") return `${record.sign || ""} · ${record.singular_name || ""} / ${record.plural_name || ""}`;

            return record.code || "Sin código";
        },
        recordMeta(record) {
            if(this.selectedResourceCode === "company-settings") return `Tipo: ${this.valueTypeLabel(record.value_type)} · Valor: ${record.value ?? "Sin valor"}`;
            if(this.selectedResourceCode === "taxes") return `${record.operation_type === "subtraction" ? "Resta" : "Suma"} · ${record.is_required ? "Obligatorio" : "Opcional"}`;
            if(this.selectedResourceCode === "payment-methods") return `Código: ${record.code}${record.sunat_code ? ` · SUNAT: ${record.sunat_code}` : ""}`;

            return `Código: ${record.code}`;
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
