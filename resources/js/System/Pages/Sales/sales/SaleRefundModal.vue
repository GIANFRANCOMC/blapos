<template>
    <FormModal :modal-id="modalId" :title="preview?.refund ? 'Reembolso registrado' : 'Registrar reembolso'" modal-size="modal-lg" dialog-class="modal-dialog-scrollable" modal-class="fg-sale-refund-modal" :show-submit="false" :close-disabled="busy" :keyboard="!busy" @hide="beforeHide" @hidden="hidden">
        <template #body>
            <FgListLoading v-if="loading" label="Consultando el reembolso…"/>
            <FgEmptyState v-else-if="loadError" state="error" title="No pudimos consultar la venta" :description="loadError">
                <FgButton tone="secondary" @click="loadReview()">Volver a intentar</FgButton>
            </FgEmptyState>
            <section v-else-if="visible && preview" class="fg-stack" :aria-busy="busy || undefined">
                <header class="fg-sale-refund__heading">
                    <div><strong class="fg-row-title">{{ preview.sale.code }}</strong><p class="fg-help">{{ preview.sale.branchName }}</p></div>
                    <div class="fg-sale-refund__total"><span class="fg-help">{{ preview.refund ? 'Total reembolsado' : 'Total a reembolsar' }}</span><strong>{{ money(preview.refund?.amount ?? preview.sale.amount) }}</strong></div>
                </header>
                <template v-if="preview.refund">
                    <p class="fg-notice mb-0" role="status">El reembolso quedó registrado. El stock y la atención conservan su estado.</p>
                    <dl class="fg-sale-refund__audit">
                        <div><dt>UUID</dt><dd class="fg-sale-refund__uuid">{{ preview.refund.uuid }}</dd></div>
                        <div><dt>Registrado por</dt><dd>{{ preview.refund.createdBy }}</dd></div>
                        <div><dt>Fecha</dt><dd>{{ date(preview.refund.createdAt) }}</dd></div>
                        <div><dt>Turno de salida</dt><dd>{{ preview.refund.cashSessionLabel }}</dd></div>
                        <div><dt>Motivo</dt><dd>{{ preview.refund.reason }}</dd></div>
                    </dl>
                    <section class="fg-sale-refund__payments" aria-label="Devoluciones registradas">
                        <div v-for="(payment, index) in preview.refund.payments" :key="payment.cashMovementId || index" class="fg-sale-refund__payment">
                            <div class="fg-sale-refund__payment-summary"><div><strong>{{ payment.name }}</strong><span v-if="variant(payment)" class="fg-help">{{ variant(payment) }}</span></div><strong>{{ money(payment.amount) }}</strong></div>
                            <p v-if="payment.reference" class="fg-help">Constancia: {{ payment.reference }}</p>
                            <small class="fg-help">Movimiento #{{ payment.cashMovementId }}</small>
                        </div>
                    </section>
                </template>
                <template v-else-if="preview.eligible && preview.canRefund && allowed">
                    <p class="fg-notice mb-0">Registra el dinero ya devuelto por los métodos originales. Blapos no ejecuta transferencias ni devoluciones de tarjeta. Esta operación no modifica el stock.</p>
                    <form :id="modalId + '-form'" ref="form" class="fg-stack" novalidate @submit.prevent="submit">
                        <FgField label="Turno de salida" required :error="errors.cash_session_id" :help="sessionHelp" data-validation-field="cash_session_id">
                            <FgSelect v-model="form.cash_session_id" :options="preview.sessions" :reduce="session => session.id" :searchable="false" :clearable="false" :disabled="busy" placeholder="Selecciona un turno abierto"/>
                        </FgField>
                        <section class="fg-sale-refund__payments" aria-label="Importes por método de pago">
                            <div v-for="(payment, index) in preview.payments" :key="payment.id" class="fg-sale-refund__payment">
                                <div class="fg-sale-refund__payment-summary"><div><strong>{{ payment.name }}</strong><span v-if="variant(payment)" class="fg-help">{{ variant(payment) }}</span></div><strong>{{ money(payment.amount) }}</strong></div>
                                <FgField :label="payment.referenceRequired ? 'Constancia de devolución' : 'Constancia de devolución (opcional)'" :required="payment.referenceRequired" :error="errors[`payment_references.${index}.reference`]" :data-validation-field="`payment_references.${index}.reference`">
                                    <template #default="{id, invalid, describedBy}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><input :id="id" v-model="form.references[payment.id]" class="fg-input" type="text" maxlength="100" :disabled="busy" :aria-invalid="invalid || undefined" :aria-describedby="describedBy" :required="payment.referenceRequired" autocomplete="off"/></div></template>
                                </FgField>
                            </div>
                        </section>
                        <FgField class="fg-field--textarea" label="Motivo del reembolso" required :error="errors.reason" data-validation-field="reason">
                            <template #default="{id, invalid, describedBy}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><textarea :id="id" v-model="form.reason" class="fg-input" rows="2" maxlength="500" :disabled="busy" :aria-invalid="invalid || undefined" :aria-describedby="describedBy" required></textarea><span class="fg-field__counter">{{ form.reason.length }} / 500</span></div></template>
                        </FgField>
                        <FgField label="Devolución del dinero" required :error="errors.confirmed" data-validation-field="confirmed">
                            <template #default="{id, invalid, describedBy}"><label class="fg-check"><input :id="id" v-model="form.confirmed" type="checkbox" :disabled="busy" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/><span>Confirmo que el dinero fue devuelto al cliente por los métodos e importes indicados.</span></label></template>
                        </FgField>
                    </form>
                    <div v-if="mutationError" class="fg-notice fg-notice--danger" role="alert"><p class="mb-0">{{ mutationError }}</p><FgButton class="mt-2" tone="secondary" :disabled="busy" @click="loadReview({preserveForm: true})">Consultar estado</FgButton></div>
                </template>
                <p v-else class="fg-notice mb-0" role="status">{{ preview.reason || 'No tienes permiso para registrar un reembolso de esta venta.' }}</p>
            </section>
        </template>
        <template #footer><FgButton v-if="canSubmit" type="submit" :form="modalId + '-form'" tone="danger" :loading="busy">{{ saving ? 'Registrando reembolso…' : 'Registrar reembolso' }}</FgButton></template>
    </FormModal>
</template>
<script>
import FormModal from '@System/Components/Generics/FormModal.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import FgListLoading from '@System/Components/Figma/FgListLoading.vue';
import FgEmptyState from '@System/Components/Figma/FgEmptyState.vue';
import * as Requests from '@System/Helpers/Requests.js';
import * as Alerts from '@System/Helpers/Alerts.js';
import * as Utils from '@System/Helpers/Utils.js';
import {beginFormValidation, showFormValidationDialog} from '@System/Helpers/FormValidationDialog.js';
import {focusValidationField} from '@/Shared/ValidationFeedback.js';
import {showModalWithFocusReturn, clearModalFocusReturn} from '@/Shared/modal-focus.js';
import {formatRefundAmount, refundVariant, refundForm, refundErrors, refundPayload, refundLabels} from './saleRefund.js';

export default {
    name: 'SaleRefundModal', components: {FormModal, FgButton, FgField, FgSelect, FgListLoading, FgEmptyState},
    emits: ['recorded', 'closed'],
    props: {modalId: {type: String, default: 'saleRefundModal'}, allowed: Boolean},
    data() {return {visible: false, disposed: false, selected: null, preview: null, form: refundForm(null), loading: false, loadError: '', mutationError: '', errors: {}, pending: false, saving: false, needsReview: false, epoch: 0, submitAbort: null, opener: null};},
    computed: {
        busy() {return this.pending || this.saving;},
        canSubmit() {return this.visible && !this.loading && !this.loadError && !this.needsReview && this.preview?.eligible === true && this.preview?.canRefund === true && this.allowed && !this.preview?.refund;},
        sessionHelp() {
            return this.preview?.sale?.originalCashSessionId
                ? 'La salida se registrará en el turno elegido. Los turnos cerrados conservan su arqueo.'
                : 'La venta se cobró sin caja. La devolución se registrará como salida del turno que elijas.';
        }
    },
    beforeUnmount() {
        this.disposed = true; this.epoch++; this.submitAbort?.abort();
        const element = document.getElementById(this.modalId);
        clearModalFocusReturn(element); window.bootstrap?.Modal?.getInstance(element)?.hide();
    },
    methods: {
        async open(record, {parent = null, opener = null} = {}) {
            if(this.disposed || this.busy || !/^[1-9]\d*$/.test(String(record?.id))) return false;
            this.epoch++; this.selected = {id: record.id}; this.preview = null; this.form = refundForm(null); this.errors = {}; this.mutationError = ''; this.needsReview = false;
            this.opener = opener || document.activeElement;
            const wasVisible = this.visible; this.visible = true;
            const request = this.loadReview();
            const openingEpoch = this.epoch;
            await this.$nextTick();
            if(!this.current(openingEpoch, record.id)) return false;
            if(!wasVisible) {
                const element = document.getElementById(this.modalId);
                if(parent?.classList.contains('show')) Alerts.showStackedModal({id: this.modalId, parent, onHidden: this.restoreOpener});
                else showModalWithFocusReturn(element, {modalOptions: {backdrop: 'static', keyboard: true}});
            }
            await request;
            return true;
        },
        async loadReview({preserveForm = false} = {}) {
            if(!this.visible || this.disposed || this.busy || !this.selected) return false;
            const epoch = ++this.epoch, id = this.selected.id, previous = preserveForm ? this.form : null;
            this.loading = true; this.loadError = '';
            try {
                const result = await Requests.get({route: `/sales/${id}/refund`});
                if(!this.current(epoch, id)) return false;
                if(!Requests.valid({result}) || !result.data?.data?.sale) {
                    this.loadError = result.data?.msg || 'Vuelve a intentar la consulta.';
                    return false;
                }
                this.preview = result.data.data; this.form = refundForm(this.preview, previous); this.errors = {}; this.mutationError = ''; this.needsReview = false;
                if(preserveForm && this.preview.refund) this.$emit('recorded', {saleId: id, refund: this.preview.refund});
                return true;
            } catch(error) {
                if(this.current(epoch, id)) this.loadError = 'No se pudo confirmar el estado de la venta. Vuelve a consultar.';
                return false;
            } finally {if(this.current(epoch, id)) this.loading = false;}
        },
        current(epoch, id) {return !this.disposed && this.visible && this.epoch === epoch && this.selected?.id === id;},
        async submit() {
            if(!this.canSubmit || this.busy) return false;
            const epoch = this.epoch, id = this.selected.id, controller = new AbortController();
            this.submitAbort = controller; this.pending = true; this.mutationError = ''; let feedback = null, focusField = null;
            try {
                feedback = await beginFormValidation({title: 'Revisando el reembolso…', signal: controller.signal});
                if(!this.current(epoch, id) || !this.canSubmit) return false;
                this.errors = refundErrors(this.form, this.preview);
                if(Object.keys(this.errors).length) {
                    ({field: focusField} = await feedback.showErrors({errors: this.errors, labels: refundLabels(this.preview), description: 'Completa los datos para registrar el reembolso.'}));
                    return false;
                }
                await feedback.close();
                const payload = refundPayload(this.form, this.preview), amount = this.money(this.preview.sale.amount), session = this.preview.sessions.find(session => String(session.id) === String(payload.cash_session_id));
                const confirmed = await Alerts.confirmAction({title: '¿Registrar reembolso?', text: `Se registrará la devolución de ${amount} de la venta ${this.preview.sale.code} en ${session.label}, por sus métodos originales. Confirma sólo si el dinero ya fue devuelto. El stock no se modificará.`, actionIcon: 'warning', confirmTone: 'danger', confirmButtonText: 'Registrar reembolso'});
                if(!confirmed || !this.current(epoch, id) || !this.canSubmit || controller.signal.aborted) return false;
                this.saving = true;
                const result = await Requests.post({route: `/sales/${id}/refund`, data: payload});
                if(!this.current(epoch, id)) return false;
                if(!Requests.valid({result}) || !result.data?.data?.refund?.uuid) {
                    this.needsReview = true;
                    this.mutationError = result.data?.msg || 'No se pudo confirmar el reembolso. Consulta su estado antes de volver a registrarlo.';
                    this.errors = result.errors || result.data?.errors || {};
                    if(Object.keys(this.errors).length) ({field: focusField} = await showFormValidationDialog({errors: this.errors, labels: refundLabels(this.preview)}));
                    return false;
                }
                this.preview = {...this.preview, refund: result.data.data.refund, confirmationToken: null};
                this.$emit('recorded', {saleId: id, refund: result.data.data.refund});
                Alerts.toastrs({type: 'success', subtitle: result.data.msg || 'Reembolso registrado correctamente.'});
                this.$nextTick(() => document.getElementById(this.modalId)?.querySelector('[aria-label="Cerrar"]')?.focus());
                return true;
            } catch(error) {
                if(this.current(epoch, id) && !controller.signal.aborted) {this.needsReview = true; this.mutationError = 'No se pudo confirmar el resultado. Consulta el estado de la venta antes de repetir la operación.';}
                return false;
            } finally {
                await feedback?.close();
                this.pending = false; this.saving = false;
                if(this.submitAbort === controller) this.submitAbort = null;
                if(focusField && this.current(epoch, id)) this.$nextTick(() => focusValidationField(this.$refs.form, focusField));
            }
        },
        beforeHide(event) {if(this.busy && !this.disposed) event?.preventDefault(); else {this.epoch++; this.submitAbort?.abort();}},
        hidden() {
            const id = this.selected?.id;
            this.epoch++; this.visible = false; this.loading = false; this.preview = null; this.selected = null;
            this.$emit('closed', id);
        },
        restoreOpener() {if(this.opener?.isConnected && !this.opener.disabled && !this.opener.closest?.('[inert], [hidden]') && this.opener.getClientRects?.().length) this.opener.focus({preventScroll: true});},
        money(value) {return `${this.preview?.sale?.currencySign || ''} ${formatRefundAmount(value)}`.trim();},
        variant(payment) {return refundVariant(payment);},
        date(value) {return Utils.legibleFormatDate({dateString: value, type: 'datetime', separator: '/'});}
    }
};
</script>
