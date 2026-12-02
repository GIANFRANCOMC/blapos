<template>
    <FgPageHeader
        title="Movimientos"
        description="Sigue los ingresos y salidas de dinero, con el detalle de cada operación.">
        <template #actions>
            <FgButton
                icon="fa-solid fa-right-left"
                :disabled="initialLoading || !currentSession"
                @click="openMovement">
                Registrar movimiento
            </FgButton>
            <FgButton
                icon="fa-solid fa-file-excel"
                tone="secondary"
                :disabled="initialLoading || downloading || loading.movements"
                :loading="downloading"
                @click="downloadMovements">
                {{ downloading ? 'Generando reporte…' : 'Descargar' }}
            </FgButton>
        </template>
    </FgPageHeader>
    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" view="movements"/>
        <div v-else class="fg-page-content fg-cash-page">
            <FgEmptyState
                v-if="loadErrors.init"
                state="error"
                title="No se pudo preparar Movimientos"
                :description="queryError || 'Revisa tu conexión y vuelve a intentar.'">
                <FgButton tone="secondary" @click="retryInitialLoad">Volver a intentar</FgButton>
            </FgEmptyState>
            <section v-else class="fg-cash">
                <CashFilters
                    v-model:filters="filters"
                    v-model:register-id="registerFilterId"
                    view="movements"
                    :registers="registerOptions"
                    :payment-methods="paymentMethodOptions"
                    :statuses="options.statuses"
                    :movement-types="options.movementTypes"
                    :loading="loading.movements"
                    @search="searchActiveView"
                    @clear="clearFilters"/>
                <p class="fg-cash__query-note" role="status">
                    {{ periodLabel }}
                    · Las fechas corresponden al movimiento.
                </p>
                <p v-if="!currentSession" class="fg-cash__notice" role="status">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"/>
                    La caja seleccionada no tiene un turno abierto. Puedes consultar su historial.
                </p>
                <RecordListSection
                    title="Detalle de movimientos"
                    description="Trazabilidad de cada ingreso y salida"
                    :count="movements.data?.length || 0"
                    singular="movimiento visible"
                    plural="movimientos visibles"
                    :loading="loading.movements"
                    :failed="loadErrors.movements">
                    <template #table>
                        <ResponsiveTable class="fg-cash-table-scroll">
                            <table role="table" class="fg-table fg-cash-table fg-cash-table--movements mb-0">
                                <thead role="rowgroup" class="fg-table-header-surface">
                                    <tr role="row">
                                        <th scope="col" role="columnheader">Fecha</th>
                                        <th scope="col" role="columnheader">Caja</th>
                                        <th scope="col" role="columnheader">Tipo</th>
                                        <th scope="col" role="columnheader">Método</th>
                                        <th scope="col" role="columnheader">Referencia</th>
                                        <th scope="col" role="columnheader" class="text-end">Importe</th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <RecordListStateRow
                                        v-if="loading.movements || loadErrors.movements || !(movements.data?.length)"
                                        :column-count="6"
                                        :loading="loading.movements"
                                        :failed="loadErrors.movements"
                                        loading-label="Buscando movimientos…"
                                        error-title="No se pudieron consultar los movimientos"
                                        :error-description="queryError || 'Revisa tu conexión y vuelve a intentar la consulta.'"
                                        :empty-title="movementsCursor ? 'No hay movimientos en esta página' : hasAppliedFilters ? 'No encontramos movimientos con estos filtros' : 'Aún no hay movimientos en esta caja'"
                                        :empty-description="movementsCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar con estos filtros.' : hasAppliedFilters ? 'Prueba con otro periodo, tipo o método de pago, o limpia los filtros.' : 'Los movimientos del turno aparecerán aquí cuando registres una operación.'"
                                        @retry="getMovements(movementsRequestLink)">
                                        <FgButton v-if="hasAppliedFilters" tone="secondary" @click="clearFilters">
                                            Limpiar filtros
                                        </FgButton>
                                    </RecordListStateRow>
                                    <template v-else>
                                        <tr role="row" v-for="movement in movements.data" :key="movement.id">
                                            <td role="cell" class="fg-cash-table__identity">
                                                {{ formatDateTime(movement.occurred_at) }}
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ movement.cash_session?.register?.name || 'Sin caja' }}
                                                </div>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ movementTypeLabel(movement.movement_type) }}
                                                </div>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    {{ movement.payment_method?.name || 'Efectivo / caja' }}
                                                </div>
                                            </td>
                                            <td role="cell">

                                                <div class="fg-cash-table__value">
                                                    <strong>{{ movement.reference || "Sin referencia" }}</strong>
                                                    <span
                                                        v-if="movement.user?.name"
                                                        class="fg-cash__muted d-block">
                                                        {{ movement.user.name }}
                                                    </span>
                                                </div>
                                            </td>
                                            <td role="cell" class="text-end fg-money__value">

                                                <div class="fg-cash-table__value">
                                                    S/
                                                    {{ separatorNumber(movement.amount) }}
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                    <template #footer>
                        <CursorPaginator
                            v-if="!loadErrors.movements || Boolean(movementsCursor)"
                            :pagination="movements"
                            :loading="loading.movements"
                            :failed="loadErrors.movements"
                            :has-cursor="Boolean(movementsCursor)"
                            singular="movimiento"
                            plural="movimientos"
                            aria-label="Paginación de movimientos"
                            @navigate="getMovements"
                            @reset="getMovements()"/>
                    </template>
                </RecordListSection>
            </section>
        </div>
    </InitialLoadTransition>
    <div
        class="modal fade fg-modal fg-modal--compact"
        id="cashMovementModal"
        tabindex="-1"
        aria-labelledby="cashMovementModalTitle"
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashMovementModalTitle" class="modal-title fg-modal__title">Registrar movimiento</h2>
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
                    <FgField label="Tipo de movimiento" required :error="errors.movement_type">
                        <FgSelect
                            v-model="forms.movement.type"
                            :options="movementTypeOptions"
                            :clearable="false"
                            :searchable="false"
                            placeholder="Seleccione"/>
                    </FgField>
                    <FgField label="Método de pago" :error="errors.payment_method_id">
                        <FgSelect
                            v-model="forms.movement.payment_method"
                            :options="paymentMethodOptions"
                            :searchable="false"
                            placeholder="Efectivo / caja"/>
                    </FgField>
                    <InputNumber
                        v-model="forms.movement.amount"
                        hasDiv
                        title="Importe"
                        :titleClass="['form-label']"
                        isRequired
                        hasTextBottom
                        :textBottomInfo="errors.amount"/>
                    <InputText
                        v-model="forms.movement.reference"
                        hasDiv
                        title="Referencia"
                        :titleClass="['form-label']"
                        maxlength="100"
                        hasTextBottom
                        :textBottomInfo="errors.reference"/>
                    <InputText
                        v-model="forms.movement.note"
                        hasDiv
                        title="Nota interna"
                        :titleClass="['form-label']"
                        maxlength="300"/>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <FgButton tone="secondary" data-bs-dismiss="modal" :disabled="saving">Cerrar</FgButton>
                    <FgButton :disabled="saving" :loading="saving" @click="submitMovement">
                        {{ saving ? "Registrando movimiento…" : "Registrar movimiento" }}
                    </FgButton>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import {emptyCursorPagination, cursorRequest} from "@System/Helpers/CursorPagination.js";
import {showModalWithFocusReturn, clearModalFocusReturn} from "@/Shared/modal-focus.js";
import CashPageMixin from "../cash_shared/CashPageMixin.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
export default {
    components: {CursorPaginator, FgField, FgSelect, InputNumber, InputText},
    mixins: [CashPageMixin],
    cashView: "movements",
    cashMenu: "menu-cash-movements",
    data() {
        return {
            config: Requests.config({entity: "cash-movements"}),
            movementConfig: Requests.config({entity: "cash-movements"}),
            movements: emptyCursorPagination(),
            movementsRequestLink: null, movementsCursor: null,
            forms: {movement: {type: null, payment_method: null, amount: "", reference: "", note: ""}},
            errors: {}, saving: false, downloading: false
        };
    },
    computed: {
        movementTypeOptions() {
            return [
                {id: "income", label: "Ingreso"},
                {id: "expense", label: "Salida"},
                {id: "adjustment", label: "Ajuste"}
            ];
        }
    },
    beforeUnmount() { clearModalFocusReturn(document.getElementById("cashMovementModal")); },
    methods: {
        async getMovements(pageUrl = null) {
            pageUrl = typeof pageUrl === "object" ? pageUrl?.url : pageUrl;
            const request = cursorRequest(this.movementConfig.routes.list, pageUrl, this.baseFilters());
            this.movementsRequestLink = pageUrl ?? null;
            this.movementsCursor = request.data.cursor || null;
            const sequence = this.requestSequence = (this.requestSequence || 0) + 1;
            this.loading.movements = true;
            this.loadErrors.movements = false;
            try {
                this.movements = emptyCursorPagination();
                const result = await Requests.get(request);
                if(sequence !== this.requestSequence) return;
                this.loadErrors.movements = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.loadErrors.movements) this.movements = result.data.data;
            } finally {
                if(sequence === this.requestSequence) this.loading.movements = false;
            }
        },
        async submitMovement() {
            if(this.saving) return;
            this.saving = true;
            const result = await Requests.post({
                route: this.movementConfig.routes.store,
                data: {
                    cash_session_id: this.currentSession?.id,
                    movement_type: this.forms.movement.type?.id,
                    payment_method_id: this.forms.movement.payment_method?.id,
                    amount: this.forms.movement.amount,
                    reference: this.forms.movement.reference,
                    note: this.forms.movement.note
                }
            });
            this.saving = false;
            if(!Requests.valid({result})) return this.handleError(result);
            this.hideModal("cashMovementModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.getMovements();
        },
        async downloadMovements() {
            if(this.downloading) return;
            this.downloading = true;
            Alerts.swals({type: "loading", message: "Preparando descarga"});
            const result = await Requests.download({
                route: this.movementConfig.routes.export,
                data: this.baseFilters(),
                fileName: "caja_movimientos.csv",
                showAlert: true
            });
            this.downloading = false;
            Alerts.swals({show: false});
            if(result.bool) {
                Alerts.toastrs({type: "success", subtitle: "Descarga preparada correctamente."});
            }
        },
        handleError(result) {
            this.errors = result.errors || {};
            Alerts.toastrs({
                type: "error",
                subtitle: result.data?.msg || "No fue posible completar la acción."
            });
        },
        showModal(id) {
            const element = document.getElementById(id);
            showModalWithFocusReturn(element, {modalOptions: {backdrop: "static", keyboard: false}});
        },
        hideModal(id) {
            const element = document.getElementById(id);
            window.bootstrap.Modal.getOrCreateInstance(element).hide();
        },
        refreshActiveView(pageUrl = null) { return this.getMovements(pageUrl); },
        openMovement() { if(this.saving || !this.currentSession) return; this.errors={}; this.forms.movement={type:this.movementTypeOptions[0],payment_method:null,amount:"",reference:"",note:""}; this.showModal("cashMovementModal"); }
    }
};
</script>
