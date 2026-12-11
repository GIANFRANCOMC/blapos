<template>
    <FgPageHeader title="Gestión de cajas" description="Consulta tus cajas y gestiona sus movimientos y gastos."/>
    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" view="registers"/>
        <div v-else class="fg-page-content fg-cash-page">
            <FgEmptyState
                v-if="loadErrors.init"
                state="error"
                title="No se pudo preparar Gestión de cajas"
                :description="queryError || 'Revisa tu conexión y vuelve a intentar.'">
                <FgButton tone="secondary" @click="retryInitialLoad">Volver a intentar</FgButton>
            </FgEmptyState>
            <template v-else>
                <AppTabs class="fg-cash-workspace-tabs" :model-value="activeWorkspace" :tabs="workspaceTabs" label="Gestión de cajas" id-prefix="cash-workspace" controls-prefix="cash-workspace" orientation="horizontal" :inert="workspaceBusy || undefined" @update:model-value="activateWorkspace"/>
            <section v-if="workspaceVisited.registers" v-show="activeWorkspace === 'registers'" id="cash-workspace-tab-registers" role="tabpanel" aria-labelledby="cash-workspace-tab-trigger-registers" :aria-hidden="activeWorkspace !== 'registers' || undefined" :inert="activeWorkspace !== 'registers' || undefined" class="fg-cash">
                <CashOverviewSkeleton v-if="canSeeSession && loading.registers"/>
                <CashOverview v-else-if="canSeeSession && !loadErrors.registers" :registers="registers"/>
                <CashFilters
                    v-model:filters="filters"
                    :loading="loading.registers"
                    @search="searchActiveView"
                    @clear="clearFilters"/>
                <RecordListSection
                    title="Tus cajas"
                    description="Apertura y cierre por sucursal"
                    :count="visibleRegisters.length"
                    :loading="loading.registers"
                    :failed="loadErrors.registers">
                    <template #heading="{headingId}">
                        <div>
                            <h2 :id="headingId" class="fg-section-title">{{ appliedSearch.trim() ? 'Resultados de «' + appliedSearch.trim() + '»' : 'Tus cajas' }}</h2>
                            <p class="fg-help">Apertura y cierre por sucursal</p>
                        </div>
                        <ListOrderSelect :model-value="sortDirection" :disabled="loading.registers" @update:model-value="changeRegisterSort"/>
                    </template>
                    <template #table>
                        <ResponsiveTable class="fg-cash-table-scroll">
                            <table role="table" class="fg-table fg-cash-table fg-cash-table--registers mb-0">
                                <thead role="rowgroup" class="fg-table-header-surface">
                                    <tr role="row">
                                        <th scope="col" role="columnheader">Caja</th>
                                        <th scope="col" role="columnheader">Sucursal</th>
                                        <th v-if="canSeeSession" scope="col" role="columnheader">Sesión actual</th>
                                        <th v-if="canReadBalances" scope="col" role="columnheader" class="text-end">Esperado</th>
                                        <th scope="col" role="columnheader" class="text-center">Estado</th>
                                        <th v-if="hasRegisterActions" scope="col" role="columnheader" class="text-center fg-cash-table__actions">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <RecordListStateRow :illustration="hasAppliedFilters ? 'search' : 'finance'"
                                        v-if="loading.registers || loadErrors.registers || !(visibleRegisters.length)"
                                        :column-count="3 + (canSeeSession ? 1 : 0) + (canReadBalances ? 1 : 0) + (hasRegisterActions ? 1 : 0)"
                                        :loading="loading.registers"
                                        :failed="loadErrors.registers"
                                        loading-label="Buscando cajas…"
                                        error-title="No se pudieron consultar las cajas"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="hasAppliedFilters ? 'No encontramos cajas' : 'Aún no hay cajas registradas'"
                                        :empty-description="hasAppliedFilters ? 'Prueba con otro nombre, código o sucursal, o limpia la búsqueda.' : 'Aquí aparecerán las cajas disponibles en tus sucursales.'"
                                        @retry="getRegisters()"/>
                                    <template v-else>
                                        <tr role="row" v-for="register in visibleRegisters" :key="register.id">
                                            <td role="cell" class="fg-cash-table__identity">
                                                <strong>{{ register.name }}</strong>
                                                <span class="fg-cash__muted d-block">{{ register.code }}</span>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ register.branch?.name || 'Sin sucursal' }}
                                                </div>
                                            </td>
                                            <td v-if="canSeeSession" role="cell">

                                                <div class="fg-cash-table__value">
                                                    <span
                                                        v-if="register.is_open"
                                                        class="fg-status fg-status-active">
                                                        Abierta
                                                    </span>
                                                    <span v-else class="fg-status fg-status-inactive">
                                                        Sin apertura
                                                    </span>
                                                </div>
                                            </td>
                                            <td v-if="canReadBalances" role="cell" class="text-end fg-money__value">

                                                <div class="fg-cash-table__value">
                                                    {{ register.is_open && register.current_amount != null ? 'S/ ' + separatorNumber(register.current_amount) : '—' }}
                                                </div>
                                            </td>
                                            <td role="cell" class="text-center fg-cash-table__state">
                                                <span
                                                    :class="['fg-badge', register.status === 'active' ? 'fg-status-active' : 'fg-status-inactive']">
                                                    {{ register.status === 'active' ? 'Activa' : 'Inactiva' }}
                                                </span>
                                            </td>
                                            <td v-if="hasRegisterActions" role="cell" class="text-center fg-cash-table__actions">
                                                <div class="fg-cash-register-actions">
                                                <FgButton v-if="detailTabs.length" icon="fa-solid fa-address-card" class="fg-button--small" tone="secondary" :aria-label="'Ver ficha de ' + register.name" @click="openDetail(register, $event)">Ver ficha</FgButton>
                                                <FgButton
                                                    icon="fa-solid fa-scale-balanced"
                                                    v-if="hasCashAction('operate') && register.is_open"
                                                    class="fg-button--small"
                                                    tone="secondary"
                                                    title="Cerrar caja"
                                                    :aria-label="'Arqueo y cierre de ' + register.name"
                                                    @click="openModal('close', register)">
                                                    Arqueo y cierre
                                                </FgButton>
                                                <FgButton
                                                    icon="fa-solid fa-door-open"
                                                    v-else-if="hasCashAction('operate')"
                                                    class="fg-button--small"
                                                    tone="secondary"
                                                    :disabled="register.status !== 'active'"
                                                    title="Abrir caja"
                                                    :aria-label="'Abrir caja ' + register.name"
                                                    @click="openModal('open', register)">
                                                    Abrir caja
                                                </FgButton>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                </RecordListSection>
            </section>
            <section v-if="workspaceVisited.movements" v-show="activeWorkspace === 'movements'" id="cash-workspace-tab-movements" role="tabpanel" aria-labelledby="cash-workspace-tab-trigger-movements" :aria-hidden="activeWorkspace !== 'movements' || undefined" :inert="activeWorkspace !== 'movements' || undefined"><LazySection ref="movements" :loader="movementsLoader" :active="activeWorkspace === 'movements' && !pageDisposed" :component-props="{active: activeWorkspace === 'movements' && !pageDisposed, capabilities: movementSources, actions: movementActions, onFinancialChange: globalFinancialChange, onBusy: value => workspaceBusy = value, onReturnList: restoreGlobalListStart}" loading-label="Cargando movimientos…"/></section>
            </template>
        </div>
    </InitialLoadTransition>
    <CashRegisterDetailModal ref="detail" :capabilities="detailCapabilities" :movement-sources="movementSources" :movement-actions="movementActions" :can-read-balances="canReadBalances" @fallback-focus="focusRegisterList" @financial-change="refreshRegisterBalance"/>
    <div
        class="modal fade fg-modal fg-modal--compact"
        id="cashOpenModal"
        tabindex="-1"
        aria-labelledby="cashOpenModalTitle"
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div v-if="hasCashAction('operate')" class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashOpenModalTitle" class="modal-title fg-modal__title">Abrir caja</h2>
                    <button
                        type="button"
                        class="fg-modal-close"
                        data-bs-dismiss="modal"
                        :disabled="saving"
                        aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"/>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <FgField data-validation-field="cash_register_id" label="Caja" required :error="errors.cash_register_id">
                        <FgSelect
                            v-model="forms.open.cash_register"
                            :options="registerOptions"
                            :clearable="false"
                            :searchable="false"
                            placeholder="Seleccione una caja"/>
                    </FgField>
                    <InputNumber data-validation-field="opening_amount"
                        v-model="forms.open.opening_amount"
                        hasDiv
                        title="Fondo inicial"
                        :min-value="systemFieldAttrs('cashOpen', 'opening_amount').minValue"
                        :titleClass="['form-label']"
                        hasTextBottom
                        :textBottomInfo="errors.opening_amount"/>
                    <InputText data-validation-field="observation"
                        v-model="forms.open.observation"
                        hasDiv
                        title="Observación"
                        :titleClass="['form-label']"
                        v-bind="systemFieldAttrs('cashOpen', 'observation')"
                        hasTextBottom :text-bottom-info="errors.observation"/>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <FgButton tone="secondary" data-bs-dismiss="modal" :disabled="saving">Cerrar</FgButton>
                    <FgButton :disabled="saving" :loading="saving" @click="submitOpen">
                        {{ saving ? "Abriendo caja…" : "Abrir caja" }}
                    </FgButton>
                </div>
            </div>
        </div>
    </div>
    <div
        class="modal fade fg-modal"
        id="cashCloseModal"
        tabindex="-1"
        aria-labelledby="cashCloseModalTitle"
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div v-if="hasCashAction('operate')" class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashCloseModalTitle" class="modal-title fg-modal__title">Cerrar caja</h2>
                    <button
                        type="button"
                        class="fg-modal-close"
                        data-bs-dismiss="modal"
                        :disabled="saving || closeBatchBusy"
                        aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"/>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <InputText title="Caja" :model-value="selectedRegister?.label || ''" readonly/>
                    <FgListLoading v-if="preparingClose" label="Preparando arqueo e inventario de esta caja…"/>
                    <FgEmptyState state="error"
                        v-else-if="closePreviewError"
                        title="No se pudo preparar el cierre"
                        :description="closePreviewError">
                        <FgButton tone="secondary" @click="prepareClose({preserveDraft: true})">Volver a intentar</FgButton>
                    </FgEmptyState>
                    <template v-else>
                        <div class="fg-cash-close-summary">
                            <span>Esperado</span>
                            <strong>S/ {{ separatorNumber(forms.close.expected_amount) }}</strong>
                        </div>
                        <p class="fg-cash__muted mb-0">
                            Registra lo contado por método. Los campos vacíos se consideran cero. El saldo se vuelve a calcular al confirmar el cierre.
                        </p>
                        <div class="fg-cash-payment-grid">
                            <InputNumber
 :data-validation-field="'payments.' + index + '.counted_amount'"                                v-for="(payment, index) in forms.close.payments"
                                :key="payment.payment_method_id || 'opening'"
                                v-model="payment.counted_amount"
                                hasDiv
                                :min-value="systemFieldAttrs('cashClose', 'payments.*.counted_amount').minValue"
                                :title="payment.label"
                                :help="'Esperado: S/ ' + separatorNumber(payment.expected_amount || 0)"
                                hasTextBottom
                                :textBottomInfo="errors['payments.' + index + '.counted_amount']"
                                :titleClass="['form-label']"
                                xl="6"
                                lg="6"/>
                        </div>
                        <div class="fg-cash-close-summary" aria-live="polite">
                            <span>Contado: S/ {{ separatorNumber(countedCloseAmount) }}</span>
                            <strong :class="differenceClass(closeDifference)">
                                Diferencia: S/
                                {{ separatorNumber(closeDifference) }}
                            </strong>
                        </div>
                        <CashInventoryCountBatch
                            v-if="closePreviewOpen && forms.close.inventory_count_batched"
                            ref="inventoryCountBatch"
                            :key="forms.close.cash_session_id"
                            :session-id="forms.close.cash_session_id"
                            :progress="forms.close.inventory_count_batched"
                            :routes="options.inventoryCountRoutes"
                            :draft="closeBatchDrafts[forms.close.cash_session_id]?.inventory"
                            :closing="saving"
                            @update:draft="rememberInventoryDraft"
                            @update:ready="closeBatchReady = $event"
                            @update:busy="closeBatchBusy = $event"/>
                        <section v-else-if="forms.close.requires_inventory_count" class="fg-cash-inventory-count">
                            <header class="fg-cash-inventory-count__header">
                                <div>
                                    <strong>Conteo físico de inventario</strong>
                                    <span>Revisa las existencias reales antes de cerrar la caja principal.</span>
                                </div>
                                <FgButton
                                    icon="fa-solid fa-check-double"
                                    class="fg-button--small"
                                    tone="secondary"
                                    @click="fillInventoryCountWithSystemStock">
                                    Usar saldo sistema
                                </FgButton>
                            </header>
                            <div class="fg-cash-inventory-count__summary">
                                <span>{{ forms.close.inventory_counts.length }} productos por almacén</span>
                                <strong :class="differenceClass(inventoryCountDifferenceTotal)">
                                    Diferencia neta:
                                    {{ separatorNumber(inventoryCountDifferenceTotal) }}
                                </strong>
                            </div>
                            <ResponsiveTable v-if="forms.close.inventory_counts.length" class="fg-cash-table-scroll">
                                <table class="fg-table fg-cash-table fg-cash-table--inventory mb-0">
                                    <thead class="fg-table-header-surface">
                                        <tr>
                                            <th>Producto</th>
                                            <th>Almacén</th>
                                            <th class="text-end">Sistema</th>
                                            <th class="text-end">Conteo real</th>
                                            <th class="text-end">Diferencia</th>
                                            <th>Observación</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(row, index) in forms.close.inventory_counts"
                                            :key="`${row.warehouse_id}-${row.item_id}`">
                                            <td>
                                                <strong>{{ row.item_name }}</strong>
                                                <span class="fg-cash__muted d-block">
                                                    {{ [row.item_internal_code, row.brand_name].filter(Boolean).join(' · ') || 'Producto sin referencia' }}
                                                </span>
                                            </td>
                                            <td>
                                                <span>{{ row.warehouse_name }}</span>
                                            </td>
                                            <td class="text-end fw-medium">
                                                {{ separatorNumber(row.system_quantity) }}
                                            </td>
                                            <td class="text-end">
                                                <InputNumber
 :data-validation-field="'inventory_counts.' + index + '.counted_quantity'"                                                    v-model="row.counted_quantity"
                                                    title=""
                                                    :ariaLabel="'Conteo real de ' + row.item_name + ' en ' + row.warehouse_name"
                                                    hasTextBottom
                                                    :textBottomInfo="errors['inventory_counts.' + index + '.counted_quantity']"
                                                    :titleClass="[]"
                                                    :inputClass="['form-control', {'is-invalid': row.counted_quantity === '' || row.counted_quantity === null}]"
                                                    :min-value="systemFieldAttrs('cashClose', 'inventory_counts.*.counted_quantity').minValue"/>
                                            </td>
                                            <td
                                                class="text-end fw-medium"
                                                :class="differenceClass(inventoryRowDifference(row))">
                                                {{ separatorNumber(inventoryRowDifference(row)) }}
                                            </td>
                                            <td>
                                                <InputText
                                                    :data-validation-field="'inventory_counts.' + index + '.observation'"
                                                    v-model="row.observation"
                                                    v-bind="systemFieldAttrs('cashClose', 'inventory_counts.*.observation')"
                                                    title="" :ariaLabel="'Observación de ' + row.item_name + ' en ' + row.warehouse_name"
                                                    hasTextBottom :text-bottom-info="errors['inventory_counts.' + index + '.observation']"
                                                    placeholder="Opcional"/>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </ResponsiveTable>
                            <p v-else class="fg-cash-inventory-count__empty mb-0">
                                No hay productos con stock configurado para la sucursal de esta caja.
                            </p>
                        </section>
                        <InputText data-validation-field="observation"
                            v-model="forms.close.observation"
                            hasDiv
                            title="Observación"
                            :titleClass="['form-label']"
                            v-bind="systemFieldAttrs('cashClose', 'observation')"
                            hasTextBottom :text-bottom-info="errors.observation"/>
                    </template>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <FgButton tone="secondary" data-bs-dismiss="modal" :disabled="saving || closeBatchBusy">Cerrar</FgButton>
                    <FgButton
                        :disabled="!canSubmitClose || (Boolean(forms.close.inventory_count_batched) && !closeBatchReady)"
                        :loading="saving"
                        @click="submitClose">
                        {{ saving ? "Cerrando caja…" : "Confirmar cierre" }}
                    </FgButton>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import {showModalWithFocusReturn, clearModalFocusReturn} from "@/Shared/modal-focus.js";
import CashPageMixin from "../cash_shared/CashPageMixin.js";
import * as Requests from "@System/Helpers/Requests.js";
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";
import * as Utils from "@System/Helpers/Utils.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import CashOverview from "./CashOverview.vue";
import CashOverviewSkeleton from "../cash_shared/CashOverviewSkeleton.vue";
import CashRegisterDetailModal from "./CashRegisterDetailModal.vue";
import CashInventoryCountBatch from "./CashInventoryCountBatch.vue";
import {inventoryCountEntry, inventoryCountKey} from "./cashInventoryCount.js";
import {cashRegisterTabs} from "./cashRegisterWorkspace.js";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
import AppTabs from "@/Shared/AppTabs.vue";
import LazySection from "@System/Components/Generics/LazySection.vue";
const MOVEMENTS_LOADER = () => import('./CashMovementsWorkspace.vue');
export default {
    components: {ListOrderSelect, CashOverview, CashOverviewSkeleton, CashRegisterDetailModal, CashInventoryCountBatch, FgListLoading, FgField, FgSelect, InputNumber, InputText, AppTabs, LazySection},
    mixins: [CashPageMixin],
    cashView: "registers",
    cashMenu: "menu-cash-registers",
    cashActionModals: {cashOpenModal: "operate", cashCloseModal: "operate"},
    data() {
        return {
            config: Requests.config({entity: "cash_registers"}),
            sessionConfig: Requests.config({entity: "cash-sessions"}),
            sortDirection: "asc",
            registers: [], activeWorkspace: '', workspaceVisited: {}, workspaceBusy: false, registersDirty: false,
            forms: {
                open: {cash_register: null, opening_amount: "", observation: ""},
                close: {cash_session_id: null, expected_amount: 0, payments: [], inventory_counts: [], requires_inventory_count: false, observation: ""}
            },
            errors: {}, saving: false,
            preparingClose: false, closePreviewError: "", closePreviewSequence: 0, closePreviewOpen: false,
            closePreviewHiding: false, pendingCloseRegister: null,
            closeBatchReady: false, closeBatchBusy: false, closeBatchDrafts: {}
        };
    },
    computed: {
        workspaceTabs() {const flags = this.options.workspace || {registers: true}; return [{id: 'registers', label: 'Cajas'}, {id: 'movements', label: 'Movimientos'}].filter(tab => flags[tab.id] === true);},
        movementSources() {return !this.pageDisposed && !this.initialLoading && !this.loading.init && !this.loadErrors.init ? this.options.movementSources || {} : {};},
        movementActions() {return !this.pageDisposed && !this.initialLoading && !this.loading.init && !this.loadErrors.init ? this.options.movementActions || {} : {};},
        movementsLoader() {return MOVEMENTS_LOADER;},
        canReadBalances() {return this.hasCashAction('view');},
        canSeeSession() {return this.hasCashAction('view') || this.hasCashAction('operate');},
        detailCapabilities() {return !this.pageDisposed && !this.initialLoading && !this.loading.init && !this.loadErrors.init ? this.options.tabs || {} : {};},
        detailTabs() {return cashRegisterTabs(this.detailCapabilities);},
        hasRegisterActions() {return this.detailTabs.length > 0 || this.hasCashAction('operate');},
        canSubmitClose() {
            return this.closePreviewOpen && !this.closePreviewHiding && !this.saving && !this.preparingClose && !this.closePreviewError;
        },
        countedCloseAmount() {
            return Utils.sum(this.forms.close.payments.map(payment => payment.counted_amount || 0));
        },
        closeDifference() {
            return Utils.subtract(this.countedCloseAmount, this.forms.close.expected_amount);
        },
        visibleRegisters() {
            const search = this.appliedSearch.trim().toLocaleLowerCase("es-PE");
            if(!search) return this.registers;
            return this.registers.filter(register =>
                [register.name, register.code, register.branch?.name]
                    .some(value => String(value ?? "").toLocaleLowerCase("es-PE").includes(search)));
        },
        inventoryCountDifferenceTotal() {
            return Utils.sum(this.forms.close.inventory_counts.map(row => this.inventoryRowDifference(row)));
        }
    },
    mounted() {
        const modal = document.getElementById("cashCloseModal");
        modal?.addEventListener("hide.bs.modal", this.beginClosePreviewHide);
        modal?.addEventListener("hidden.bs.modal", this.finishClosePreviewHide);
    },
    watch: {"cashActions.operate"(allowed) {
        if(allowed !== true) {
            this.resetClosePreview();
            this.pendingCloseRegister = null;
            this.closeBatchDrafts = {};
        }
    }, workspaceTabs: {deep: true, handler() {this.reconcileWorkspace();}}},
    beforeUnmount() {
        this.resetClosePreview();
        this.pendingCloseRegister = null;
        const modal = document.getElementById("cashCloseModal");
        modal?.removeEventListener("hide.bs.modal", this.beginClosePreviewHide);
        modal?.removeEventListener("hidden.bs.modal", this.finishClosePreviewHide);
        ["cashOpenModal", "cashCloseModal"].forEach(id => clearModalFocusReturn(document.getElementById(id)));
    },
    methods: {
        systemFieldAttrs,
        reconcileWorkspace() {
            if(this.initialLoading || this.loading.init) return;
            const allowed = new Set(this.workspaceTabs.map(tab => tab.id));
            if(!allowed.has('movements')) this.$refs.movements?.cancelRequests();
            if(!allowed.has('registers')) {this.requestSequence++; this.registers = []; this.$refs.detail?.dismiss();}
            this.workspaceVisited = Object.fromEntries(Object.entries(this.workspaceVisited).filter(([id]) => allowed.has(id)));
            if(!allowed.has(this.activeWorkspace)) {this.activeWorkspace = ''; this.activateWorkspace(this.workspaceTabs[0]?.id);}
        },
        async activateWorkspace(id) {
            if(this.workspaceBusy || !this.workspaceTabs.some(tab => tab.id === id) || this.activeWorkspace === id) return;
            const visited = this.workspaceVisited[id]; this.activeWorkspace = id; this.workspaceVisited = {...this.workspaceVisited, [id]: true};
            if(id === 'registers' && (!visited || this.registersDirty)) {this.registersDirty = false; await this.getRegisters();}
        },
        globalFinancialChange(change) {if(change?.cashSessionId) this.registersDirty = true;},
        restoreGlobalListStart(change) {
            if(change?.reason !== 'editor' || change.registerId != null || this.pageDisposed || this.activeWorkspace !== 'movements') return;
            const sequence = this.initRequestSequence;
            this.$nextTick(() => {if(!this.pageDisposed && sequence === this.initRequestSequence && this.activeWorkspace === 'movements' && this.workspaceTabs.some(tab => tab.id === 'movements')) document.getElementById('cash-workspace-tab-movements')?.scrollIntoView?.({block: 'start', behavior: 'instant'});});
        },
        openDetail(register, event) {
            if(!this.detailTabs.length || !this.visibleRegisters.some(row => String(row.id) === String(register?.id))) return;
            this.$refs.detail?.open(register, event?.currentTarget);
        },
        async refreshRegisterBalance() {this.$refs.movements?.markDirty(); if(this.canSeeSession) await this.getRegisters();},
        focusRegisterList() {document.getElementById('cash-work-filters')?.querySelector('input, button:not(:disabled)')?.focus({preventScroll: true});},
        searchActiveView() {
            if(this.loading.registers) return;
            this.appliedSearch = this.filters.search;
            // The complete physical-register list is already loaded; its search is local.
            if(this.loadErrors.registers) return this.getRegisters();
        },
        changeRegisterSort(direction) {
            if(this.loading.registers || direction === this.sortDirection || !["asc", "desc"].includes(direction)) return;
            this.sortDirection = direction;
            return this.getRegisters();
        },
        async getRegisters() {
            const sequence = this.requestSequence = (this.requestSequence || 0) + 1;
            this.loading.registers = true;
            this.loadErrors.registers = false;
            this.registers = [];
            try {
                const result = await Requests.get({route: this.config.routes.list, data: {sort_direction: this.sortDirection}});
                if(sequence !== this.requestSequence) return;
                this.loadErrors.registers = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(this.loadErrors.registers) return;
                this.registers = result.data.data || [];
                this.options.registers = this.registers;
                const selected = this.registers.find(row => String(row.id) === String(this.$refs?.detail?.selected?.id));
                if(selected) this.$refs?.detail?.updateRegister(selected);
                if(!this.selectedRegister) {
                    this.selectedRegisterId = this.registers[0]?.id ?? null;
                    this.registerFilterId = this.selectedRegisterId;
                }
            } finally {
                if(sequence === this.requestSequence) this.loading.registers = false;
            }
        },
        async openModal(type, register = null) {
            const action = ["open", "close"].includes(type) ? "operate" : null;
            if(!this.hasCashAction(action) || this.saving || this.closeBatchBusy) return;
            if(type === "close" && this.closePreviewHiding) {
                this.pendingCloseRegister = register || this.selectedRegister;
                return;
            }
            if(this.preparingClose || (type === "close" && this.closePreviewOpen)) return;
            if(register) {
                this.selectedRegisterId = register.id;
                this.registerFilterId = register.id;
            }
            this.errors = {};
            if(type === "open") {
                this.forms.open = {cash_register: this.selectedRegister, opening_amount: "", observation: ""};
                this.showModal("cashOpenModal");
                return;
            }
            const session = register?.open_session || this.currentSession;
            const closeRegister = register || this.selectedRegister || {};
            const draft = this.closeBatchDrafts[session?.id];
            this.forms.close = {
                cash_session_id: session?.id,
                expected_amount: session?.expected_amount || 0,
                observation: draft?.observation || "",
                payments: this.closePaymentRows(),
                requires_inventory_count: Boolean(closeRegister?.is_main),
                inventory_counts: []
            };
            this.closePreviewOpen = true;
            this.showModal("cashCloseModal");
            await this.prepareClose();
        },
        beginClosePreviewHide(event) {
            if(event.target === event.currentTarget && !event.defaultPrevented) this.closePreviewHiding = true;
        },
        finishClosePreviewHide(event) {
            if(event.target !== event.currentTarget) return;
            this.resetClosePreview();
            this.closePreviewHiding = false;
            const register = this.pendingCloseRegister;
            this.pendingCloseRegister = null;
            // Bootstrap finishes removing the backdrop before reopening the same dialog.
            if(register) this.$nextTick(() => this.openModal("close", register));
        },
        resetClosePreview() {
            const {cash_session_id: id, payments, observation, inventory_count_batched: batch} = this.forms.close;
            if(batch && id && this.closePreviewOpen) {
                this.closeBatchDrafts[id] = {...this.closeBatchDrafts[id], payments, observation};
            }
            this.closePreviewSequence++;
            this.preparingClose = false;
            this.closePreviewOpen = false;
            this.closeBatchReady = false;
            this.closeBatchBusy = false;
        },
        rememberInventoryDraft(draft) {
            const id = this.forms.close.cash_session_id;
            this.closeBatchDrafts[id] = {...this.closeBatchDrafts[id], inventory: draft};
        },
        async prepareClose({preserveDraft = false} = {}) {
            if(!this.hasCashAction("operate")) return;
            const sequence = ++this.closePreviewSequence;
            const previousRows = preserveDraft ? new Map(this.forms.close.inventory_counts.map(row => [inventoryCountKey(row), row])) : new Map();
            this.preparingClose = true;
            this.closePreviewError = "";
            try {
                const result = await Requests.get({route: this.sessionConfig.routes.consult + "/" + this.forms.close.cash_session_id + "/close-preview"});
                if(sequence !== this.closePreviewSequence || !this.hasCashAction("operate")) return;
                if(!Requests.valid({result})) {
                    this.closePreviewError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "No se pudo preparar el cierre. Vuelve a intentar.";
                    return;
                }
                const preview = result.data.data;
                this.forms.close.expected_amount = preview.expected_amount;
                const payments = preserveDraft ? this.forms.close.payments : this.closeBatchDrafts[this.forms.close.cash_session_id]?.payments || [];
                const rows = this.closePaymentRows();
                for(const payment of preview.payments) {
                    const row = rows.find(row => row.payment_method_id === payment.payment_method_id);
                    if(row) Object.assign(row, {expected_amount: payment.expected_amount});
                    else rows.push({...payment, counted_amount: ""});
                }
                this.forms.close.payments = rows.map(row => ({
                    ...row,
                    counted_amount: payments.find(saved => saved.payment_method_id === row.payment_method_id)?.counted_amount ?? ""
                }));
                this.forms.close.inventory_count_batched = preview.inventory_count_batched || false;
                this.forms.close.inventory_counts = preview.inventory_counts.map(row => {
                    const previous = previousRows.get(inventoryCountKey(row));
                    const draft = previous && previous.system_quantity === row.system_quantity ? previous : null;
                    return {...row, counted_quantity: draft?.counted_quantity ?? "", observation: draft?.observation ?? ""};
                });
            } finally {
                if(sequence === this.closePreviewSequence) this.preparingClose = false;
            }
        },
        fillInventoryCountWithSystemStock() {
            if(!this.hasCashAction("operate")) return;
            this.forms.close.inventory_counts = this.forms.close.inventory_counts.map(row => ({
                ...row,
                counted_quantity: Utils.compareNumbers(row.system_quantity, 0) < 0 ? row.counted_quantity : Utils.roundNumber(row.system_quantity)
            }));
        },
        inventoryRowDifference(row) {
            if(row.counted_quantity === "" || row.counted_quantity === null) return 0;
            return Utils.subtract(row.counted_quantity, row.system_quantity);
        },
        inventoryCountsAreComplete() {
            if(this.forms.close.inventory_count_batched) return this.closeBatchReady;
            if(!this.forms.close.requires_inventory_count) return true;
            return this.forms.close.inventory_counts.every(row => row.counted_quantity !== "" && row.counted_quantity !== null);
        },
        closePaymentRows() {
            const rows = this.options.paymentMethods.map(method => ({
                payment_method_id: method.id,
                label: method.name,
                counted_amount: ""
            }));
            return [{payment_method_id: null, label: "Efectivo / fondo", counted_amount: ""}, ...rows];
        },
        async submitOpen() {
            if(!this.hasCashAction("operate") || this.saving) return;
            const payload = {cash_register_id: this.forms.open.cash_register?.id, opening_amount: this.forms.open.opening_amount, observation: this.forms.open.observation};
            this.errors = systemFormLimitErrors("cashOpen", payload);
            if(Object.keys(this.errors).length) return this.presentCashErrors("cashOpenModal");
            this.saving = true;
            const result = await Requests.post({
                route: this.sessionConfig.routes.open,
                data: payload
            });
            this.saving = false;
            if(!Requests.valid({result})) return this.handleError(result, "cashOpenModal");
            this.hideModal("cashOpenModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        async submitClose() {
            if(!this.hasCashAction("operate") || !this.canSubmitClose) return;
            if(!this.inventoryCountsAreComplete()) {
                Alerts.toastrs({
                    type: "warning",
                    subtitle: "Completa el conteo físico de inventario antes de cerrar la caja principal."
                });
                return;
            }
            const {requires_inventory_count: requiresCount, inventory_count_batched: batch, ...form} = this.forms.close;
            const payload = {
                ...form,
                ...(batch ? {inventory_count_batched: true} : {}),
                inventory_counts: requiresCount && !batch
                    ? form.inventory_counts.map(row => inventoryCountEntry({...row, counted_quantity: Number(row.counted_quantity || 0)}))
                    : []
            };
            this.errors = systemFormLimitErrors("cashClose", payload);
            if(Object.keys(this.errors).length) return this.presentCashErrors("cashCloseModal");
            this.saving = true;
            const result = await Requests.post({
                route: this.sessionConfig.routes.close,
                data: payload
            });
            this.saving = false;
            if(!Requests.valid({result})) {
                if(requiresCount && result.errors?.inventory_counts) {
                    if(batch) {
                        this.closeBatchReady = false;
                        await this.$refs?.inventoryCountBatch?.reviewPending(result.errors.inventory_counts);
                    } else {
                        await this.prepareClose({preserveDraft: true});
                    }
                }
                return this.handleError(result, "cashCloseModal");
            }
            delete this.closeBatchDrafts[form.cash_session_id];
            this.forms.close.inventory_count_batched = false;
            this.hideModal("cashCloseModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        presentCashErrors(modalId) {
            return presentFormErrors({errors: this.errors, modalId, labels: {payments: "Métodos de pago", inventory_counts: "Conteo físico", "inventory_counts.*.counted_quantity": "Conteo real", "inventory_counts.*.observation": "Observación del conteo"}});
        },
        handleError(result, modalId) {
            this.errors = result.errors || {};
            if(modalId && (result?.code === 422 || result?.status === 422) && Object.keys(this.errors).length) return this.presentCashErrors(modalId);
            Alerts.toastrs({
                type: "error",
                subtitle: result.data?.msg || "No fue posible completar la acción."
            });
        },
        showModal(id) {
            if(!this.hasCashModal(id)) return;
            const element = document.getElementById(id);
            showModalWithFocusReturn(element, {modalOptions: {backdrop: "static", keyboard: false}});
        },
        hideModal(id) {
            const element = document.getElementById(id);
            window.bootstrap.Modal.getOrCreateInstance(element).hide();
        },
        async refreshAll() { await this.getRegisters(); },
        refreshActiveView() {this.reconcileWorkspace();}
    }
};
</script>
