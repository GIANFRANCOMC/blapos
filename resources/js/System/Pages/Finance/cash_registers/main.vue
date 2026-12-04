<template>
    <FgPageHeader title="Cajas" description="Administra tus cajas y prepara cada turno con un saldo claro.">
        <template v-if="hasCashAction('create')" #actions>
            <FgButton
                icon="fa-solid fa-plus"
                :disabled="initialLoading || loadErrors.init"
                @click="openModal('register')">
                Agregar caja
            </FgButton>
        </template>
    </FgPageHeader>
    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" view="registers"/>
        <div v-else class="fg-page-content fg-cash-page">
            <FgEmptyState
                v-if="loadErrors.init"
                state="error"
                title="No se pudo preparar Cajas"
                :description="queryError || 'Revisa tu conexión y vuelve a intentar.'">
                <FgButton tone="secondary" @click="retryInitialLoad">Volver a intentar</FgButton>
            </FgEmptyState>
            <section v-else class="fg-cash">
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
                                    <RecordListStateRow
                                        v-if="loading.registers || loadErrors.registers || !(visibleRegisters.length)"
                                        :column-count="3 + (canSeeSession ? 1 : 0) + (canReadBalances ? 1 : 0) + (hasRegisterActions ? 1 : 0)"
                                        :loading="loading.registers"
                                        :failed="loadErrors.registers"
                                        loading-label="Buscando cajas…"
                                        error-title="No se pudieron consultar las cajas"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="hasAppliedFilters ? 'No encontramos cajas' : 'Aún no hay cajas registradas'"
                                        :empty-description="hasAppliedFilters ? 'Prueba con otro nombre, código o sucursal, o limpia la búsqueda.' : hasCashAction('create') ? 'Agrega una caja para comenzar a registrar sus turnos.' : 'Aquí aparecerán las cajas disponibles en tus sucursales.'"
                                        @retry="getRegisters()">
                                        <FgButton v-if="!hasAppliedFilters && hasCashAction('create')" icon="fa-solid fa-plus" @click="openModal('register')">
                                            Agregar caja
                                        </FgButton>
                                    </RecordListStateRow>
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
        </div>
    </InitialLoadTransition>
    <CashRegisterDetailModal ref="detail" :capabilities="detailCapabilities" :can-read-balances="canReadBalances" @fallback-focus="focusRegisterList" @financial-change="refreshRegisterBalance"/>
    <div
        class="modal fade fg-modal fg-modal--compact"
        id="cashRegisterModal"
        tabindex="-1"
        aria-labelledby="cashRegisterModalTitle"
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div v-if="hasCashAction('create')" class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashRegisterModalTitle" class="modal-title fg-modal__title">Agregar caja</h2>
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
                    <FgField label="Sucursal" required :error="errors.branch_id">
                        <FgSelect
                            v-model="forms.register.branch"
                            :options="branchOptions"
                            :clearable="false"
                            :searchable="branchOptions.length > 6"
                            placeholder="Seleccione sucursal"/>
                    </FgField>
                    <InputText
                        v-model="forms.register.name"
                        hasDiv
                        title="Nombre de caja"
                        :titleClass="['form-label']"
                        isRequired
                        maxlength="100"
                        hasTextBottom
                        :textBottomInfo="errors.name"
                        placeholder="Ej. Caja mostrador 2"/>
                    <InputText
                        v-model="forms.register.code"
                        hasDiv
                        title="Código interno"
                        :titleClass="['form-label']"
                        maxlength="30"
                        hasTextBottom
                        :textBottomInfo="errors.code"
                        placeholder="Se genera automáticamente si lo dejas vacío"/>
                    <FgField label="Estado" required :error="errors.status">
                        <FgSelect
                            v-model="forms.register.status"
                            :options="statusOptions"
                            :clearable="false"
                            :searchable="false"/>
                    </FgField>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <FgButton tone="secondary" data-bs-dismiss="modal" :disabled="saving">Cerrar</FgButton>
                    <FgButton :disabled="saving" :loading="saving" @click="submitRegister">
                        {{ saving ? "Agregando caja…" : "Agregar caja" }}
                    </FgButton>
                </div>
            </div>
        </div>
    </div>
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
                    <FgField label="Caja" required :error="errors.cash_register_id">
                        <FgSelect
                            v-model="forms.open.cash_register"
                            :options="registerOptions"
                            :clearable="false"
                            :searchable="false"
                            placeholder="Seleccione una caja"/>
                    </FgField>
                    <InputNumber
                        v-model="forms.open.opening_amount"
                        hasDiv
                        title="Fondo inicial"
                        :titleClass="['form-label']"
                        hasTextBottom
                        :textBottomInfo="errors.opening_amount"/>
                    <InputText
                        v-model="forms.open.observation"
                        hasDiv
                        title="Observación"
                        :titleClass="['form-label']"
                        maxlength="300"/>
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
                        :disabled="saving"
                        aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"/>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <InputText title="Caja" :model-value="selectedRegister?.label || ''" readonly/>
                    <FgListLoading v-if="preparingClose" label="Preparando arqueo e inventario de esta caja…"/>
                    <FgEmptyState
                        v-else-if="closePreviewError"
                        title="No se pudo preparar el cierre"
                        :description="closePreviewError">
                        <FgButton tone="secondary" @click="prepareClose">Volver a intentar</FgButton>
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
                                v-for="(payment, index) in forms.close.payments"
                                :key="payment.payment_method_id || 'opening'"
                                v-model="payment.counted_amount"
                                hasDiv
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
                        <section v-if="forms.close.requires_inventory_count" class="fg-cash-inventory-count mt-3">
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
                                                    v-model="row.counted_quantity"
                                                    title=""
                                                    :ariaLabel="'Conteo real de ' + row.item_name + ' en ' + row.warehouse_name"
                                                    hasTextBottom
                                                    :textBottomInfo="errors['inventory_counts.' + index + '.counted_quantity']"
                                                    :titleClass="[]"
                                                    :inputClass="['form-control', {'is-invalid': row.counted_quantity === '' || row.counted_quantity === null}]"
                                                    :minValue="0"/>
                                            </td>
                                            <td
                                                class="text-end fw-medium"
                                                :class="differenceClass(inventoryRowDifference(row))">
                                                {{ separatorNumber(inventoryRowDifference(row)) }}
                                            </td>
                                            <td>
                                                <input
                                                    v-model.trim="row.observation"
                                                    type="text"
                                                    class="form-control"
                                                    maxlength="500"
                                                    :aria-label="'Observación de ' + row.item_name + ' en ' + row.warehouse_name"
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
                        <InputText
                            v-model="forms.close.observation"
                            hasDiv
                            title="Observación"
                            :titleClass="['form-label']"
                            maxlength="300"/>
                    </template>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <FgButton tone="secondary" data-bs-dismiss="modal" :disabled="saving">Cerrar</FgButton>
                    <FgButton
                        :disabled="saving || preparingClose || Boolean(closePreviewError)"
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
import {showModalWithFocusReturn, clearModalFocusReturn} from "@/Shared/modal-focus.js";
import CashPageMixin from "../cash_shared/CashPageMixin.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import CashOverview from "./CashOverview.vue";
import CashOverviewSkeleton from "../cash_shared/CashOverviewSkeleton.vue";
import CashRegisterDetailModal from "./CashRegisterDetailModal.vue";
import {cashRegisterTabs} from "./cashRegisterWorkspace.js";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
export default {
    components: {CashOverview, CashOverviewSkeleton, CashRegisterDetailModal, FgListLoading, FgField, FgSelect, InputNumber, InputText},
    mixins: [CashPageMixin],
    cashView: "registers",
    cashMenu: "menu-cash-registers",
    cashActionModals: {cashRegisterModal: "create", cashOpenModal: "operate", cashCloseModal: "operate"},
    data() {
        return {
            config: Requests.config({entity: "cash_registers"}),
            sessionConfig: Requests.config({entity: "cash-sessions"}),
            registers: [],
            forms: {
                register: {branch: null, name: "", code: "", status: null},
                open: {cash_register: null, opening_amount: "", observation: ""},
                close: {cash_session_id: null, expected_amount: 0, payments: [], inventory_counts: [], requires_inventory_count: false, observation: ""}
            },
            errors: {}, saving: false,
            preparingClose: false, closePreviewError: "", closePreviewSequence: 0
        };
    },
    computed: {
        canReadBalances() {return this.hasCashAction('view');},
        canSeeSession() {return this.hasCashAction('view') || this.hasCashAction('operate');},
        detailCapabilities() {return !this.pageDisposed && !this.initialLoading && !this.loading.init && !this.loadErrors.init ? this.options.tabs || {} : {};},
        detailTabs() {return cashRegisterTabs(this.detailCapabilities);},
        hasRegisterActions() {return this.detailTabs.length > 0 || this.hasCashAction('operate');},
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
        branchOptions() {
            return this.options.branches.map(branch => ({...branch, label: branch.name}));
        },
        statusOptions() {
            return [
                {id: "active", label: "Activa"},
                {id: "inactive", label: "Inactiva"}
            ];
        },
        inventoryCountDifferenceTotal() {
            return Utils.sum(this.forms.close.inventory_counts.map(row => this.inventoryRowDifference(row)));
        }
    },
    mounted() { document.getElementById("cashCloseModal")?.addEventListener("hidden.bs.modal", this.resetClosePreview); },
    watch: {"cashActions.operate"(allowed) {if(allowed !== true) this.resetClosePreview();}},
    beforeUnmount() {
        this.resetClosePreview();
        document.getElementById("cashCloseModal")?.removeEventListener("hidden.bs.modal", this.resetClosePreview);
        ["cashRegisterModal", "cashOpenModal", "cashCloseModal"].forEach(id => clearModalFocusReturn(document.getElementById(id)));
    },
    methods: {
        openDetail(register, event) {
            if(!this.detailTabs.length || !this.visibleRegisters.some(row => String(row.id) === String(register?.id))) return;
            this.$refs.detail?.open(register, event?.currentTarget);
        },
        async refreshRegisterBalance() {if(this.canSeeSession) await this.getRegisters();},
        focusRegisterList() {document.getElementById('cash-work-filters')?.querySelector('input, button:not(:disabled)')?.focus({preventScroll: true});},
        searchActiveView() {
            if(this.loading.registers) return;
            this.appliedSearch = this.filters.search;
            // The complete physical-register list is already loaded; its search is local.
            if(this.loadErrors.registers) return this.getRegisters();
        },
        async getRegisters() {
            const sequence = this.requestSequence = (this.requestSequence || 0) + 1;
            this.loading.registers = true;
            this.loadErrors.registers = false;
            this.registers = [];
            try {
                const result = await Requests.get({route: this.config.routes.list});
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
            const action = type === "register" ? "create" : ["open", "close"].includes(type) ? "operate" : null;
            if(!this.hasCashAction(action) || this.saving || this.preparingClose) return;
            if(register) {
                this.selectedRegisterId = register.id;
                this.registerFilterId = register.id;
            }
            this.errors = {};
            if(type === "register") {
                this.forms.register = {
                    branch: this.branchOptions[0] || null,
                    name: "",
                    code: "",
                    status: this.statusOptions[0]
                };
                this.showModal("cashRegisterModal");
                return;
            }
            if(type === "open") {
                this.forms.open = {cash_register: this.selectedRegister, opening_amount: "", observation: ""};
                this.showModal("cashOpenModal");
                return;
            }
            const session = register?.open_session || this.currentSession;
            const closeRegister = register || this.selectedRegister || {};
            this.forms.close = {
                cash_session_id: session?.id,
                expected_amount: session?.expected_amount || 0,
                observation: "",
                payments: this.closePaymentRows(),
                requires_inventory_count: Boolean(closeRegister?.is_main),
                inventory_counts: []
            };
            this.showModal("cashCloseModal");
            await this.prepareClose();
        },
        resetClosePreview() {
            this.closePreviewSequence++;
            this.preparingClose = false;
        },
        async prepareClose() {
            if(!this.hasCashAction("operate")) return;
            const sequence = ++this.closePreviewSequence;
            this.preparingClose = true;
            this.closePreviewError = "";
            try {
                const result = await Requests.get({route: this.sessionConfig.routes.consult + "/" + this.forms.close.cash_session_id + "/closePreview"});
                if(sequence !== this.closePreviewSequence || !this.hasCashAction("operate")) return;
                if(!Requests.valid({result})) {
                    this.closePreviewError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "No se pudo preparar el cierre. Vuelve a intentar.";
                    return;
                }
                const preview = result.data.data;
                this.forms.close.expected_amount = preview.expected_amount;
                const rows = this.closePaymentRows();
                for(const payment of preview.payments) {
                    const row = rows.find(row => row.payment_method_id === payment.payment_method_id);
                    if(row) Object.assign(row, {expected_amount: payment.expected_amount});
                    else rows.push({...payment, counted_amount: ""});
                }
                this.forms.close.payments = rows;
                this.forms.close.inventory_counts = preview.inventory_counts.map(row => ({...row, counted_quantity: "", observation: ""}));
            } finally {
                if(sequence === this.closePreviewSequence) this.preparingClose = false;
            }
        },
        fillInventoryCountWithSystemStock() {
            if(!this.hasCashAction("operate")) return;
            this.forms.close.inventory_counts = this.forms.close.inventory_counts.map(row => ({
                ...row,
                counted_quantity: Number(row.system_quantity || 0)
            }));
        },
        inventoryRowDifference(row) {
            if(row.counted_quantity === "" || row.counted_quantity === null) return 0;
            return Utils.subtract(row.counted_quantity, row.system_quantity);
        },
        inventoryCountsAreComplete() {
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
        async submitRegister() {
            if(!this.hasCashAction("create") || this.saving) return;
            this.saving = true;
            const result = await Requests.post({
                route: this.config.routes.store || "/cashRegisters",
                data: {
                    branch_id: this.forms.register.branch?.id,
                    name: this.forms.register.name,
                    code: this.forms.register.code,
                    status: this.forms.register.status?.id || "active"
                }
            });
            this.saving = false;
            if(!Requests.valid({result})) return this.handleError(result);
            this.hideModal("cashRegisterModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        async submitOpen() {
            if(!this.hasCashAction("operate") || this.saving) return;
            this.saving = true;
            const result = await Requests.post({
                route: this.sessionConfig.routes.open,
                data: {
                    cash_register_id: this.forms.open.cash_register?.id,
                    opening_amount: this.forms.open.opening_amount,
                    observation: this.forms.open.observation
                }
            });
            this.saving = false;
            if(!Requests.valid({result})) return this.handleError(result);
            this.hideModal("cashOpenModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        async submitClose() {
            if(!this.hasCashAction("operate") || this.saving || this.preparingClose || this.closePreviewError) return;
            if(!this.inventoryCountsAreComplete()) {
                Alerts.toastrs({
                    type: "warning",
                    subtitle: "Completa el conteo físico de inventario antes de cerrar la caja principal."
                });
                return;
            }
            this.saving = true;
            const payload = {
                ...this.forms.close,
                inventory_counts: this.forms.close.requires_inventory_count
                    ? this.forms.close.inventory_counts.map(row => ({
                        warehouse_id: row.warehouse_id,
                        item_id: row.item_id,
                        counted_quantity: Number(row.counted_quantity || 0),
                        observation: row.observation || null
                    }))
                    : []
            };
            delete payload.requires_inventory_count;
            const result = await Requests.post({
                route: this.sessionConfig.routes.close,
                data: payload
            });
            this.saving = false;
            if(!Requests.valid({result})) return this.handleError(result);
            this.hideModal("cashCloseModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        handleError(result) {
            this.errors = result.errors || {};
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
        refreshActiveView(pageUrl = null) { return this.getRegisters(pageUrl); }
    }
};
</script>
