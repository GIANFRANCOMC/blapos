<template>
    <FormModal :modal-id="modalId" :title="isMovement ? 'Registrar movimiento' : 'Registrar gasto'" modal-class="fg-cash-transaction-modal" :keyboard="false" :close-disabled="saving" :show-submit="false" @hide="beforeHide" @hidden="hidden">
        <template #body>
            <form v-if="visible && allowed" :id="modalId + '-form'" ref="form" class="fg-stack" @submit.prevent="submit">
                <FgField v-if="scoped" label="Caja"><template #default="{id, describedBy}"><input :id="id" class="fg-input" readonly :aria-describedby="describedBy" :value="[register?.name, register?.branch?.name].filter(Boolean).join(' · ')"/></template></FgField>
                <p v-if="submitDisabled && scoped" class="fg-help" role="status">Esta caja ya no tiene un turno abierto. Cierra este formulario y abre un turno para registrar una operación.</p>
                <FgField v-if="isMovement && !scoped" label="Caja abierta" required :error="errors.cash_session_id" data-validation-field="cash_session_id"><FgSelect v-model="form.cash_session_id" :options="sessions" :reduce="option => option.id" :clearable="false" placeholder="Selecciona un turno abierto"/></FgField>
                <CashMovementFields v-if="isMovement" :form="form" :errors="errors" :types="types" :payment-methods="paymentMethods"/>
                <CashExpenseFields v-else :form="form" :errors="errors" :options="options" :scoped="scoped"/>
            </form>
        </template>
        <template #footer><FgButton type="submit" :form="modalId + '-form'" :loading="saving" :disabled="!allowed || saving || submitDisabled">{{ isMovement ? 'Registrar movimiento' : 'Registrar gasto' }}</FgButton></template>
    </FormModal>
</template>
<script>
import FormModal from '@System/Components/Generics/FormModal.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import CashMovementFields from '../cash_shared/CashMovementFields.vue';
import CashExpenseFields from '../cash_shared/CashExpenseFields.vue';
import * as Alerts from '@System/Helpers/Alerts.js';
import {showModalWithFocusReturn, clearModalFocusReturn} from '@/Shared/modal-focus.js';
import {focusValidationField} from '@/Shared/ValidationFeedback.js';
export default {
    name: 'CashTransactionModal', components: {FormModal, FgButton, FgField, FgSelect, CashMovementFields, CashExpenseFields},
    emits: ['submit', 'closed'],
    props: {modalId: {type: String, required: true}, resource: String, form: {type: Object, required: true}, errors: {type: Object, default: () => ({})}, options: {type: Object, default: () => ({})}, types: Array, paymentMethods: Array, sessions: Array, register: Object, scoped: Boolean, allowed: Boolean, saving: Boolean, submitDisabled: Boolean},
    data() {return {visible: false, opening: 0, opener: null, restore: true, forcedClose: false, closePromise: null, resolveClose: null};},
    computed: {isMovement() {return this.resource === 'movements';}},
    beforeUnmount() {this.close({force: true, restoreFocus: false}); clearModalFocusReturn(document.getElementById(this.modalId));},
    methods: {
        async open({parent = null, opener = null} = {}) {
            if(!this.allowed || this.saving || this.visible || this.closePromise) return false;
            const opening = ++this.opening; this.opener = opener || document.activeElement; this.restore = true; this.visible = true;
            await this.$nextTick(); if(opening !== this.opening || !this.allowed || !this.visible) return false;
            const element = document.getElementById(this.modalId); if(!element) {this.hidden(); return false;}
            element.addEventListener('shown.bs.modal', this.focusFirst, {once: true});
            if(parent?.classList.contains('show')) Alerts.showStackedModal({id: this.modalId, parent, onHidden: this.restoreOpener});
            else showModalWithFocusReturn(element, {modalOptions: {backdrop: 'static', keyboard: false}});
            return true;
        },
        close({force = false, restoreFocus = true} = {}) {
            if(this.saving && !force) return Promise.resolve(false);
            if(this.closePromise) return this.closePromise;
            if(!this.visible) return Promise.resolve(true);
            this.opening++; this.restore = restoreFocus; this.forcedClose = force;
            const element = document.getElementById(this.modalId), modal = globalThis.window?.bootstrap?.Modal?.getInstance(element);
            if(!restoreFocus) clearModalFocusReturn(element);
            if(!modal) {this.hidden(); return Promise.resolve(true);}
            this.closePromise = new Promise(resolve => {this.resolveClose = resolve;});
            const pending = this.closePromise;
            if(modal._isShown && modal._isTransitioning) element.addEventListener('shown.bs.modal', () => modal.hide(), {once: true});
            else modal.hide();
            return pending;
        },
        beforeHide(event) {if(this.saving && !this.forcedClose) event?.preventDefault();},
        hidden() {
            this.visible = false; this.forcedClose = false; this.opening++;
            document.getElementById(this.modalId)?.removeEventListener('shown.bs.modal', this.focusFirst);
            const resolve = this.resolveClose; this.resolveClose = null; this.closePromise = null; resolve?.(true); this.$emit('closed');
        },
        restoreOpener() {if(this.restore && this.opener?.isConnected && !this.opener.disabled && !this.opener.closest?.('[inert], [hidden]') && this.opener.getClientRects?.().length) this.opener.focus({preventScroll: true});},
        focusFirst() {this.$refs.form?.querySelector('input:not([readonly]):not(:disabled), .vs__search, textarea:not(:disabled), button:not(:disabled)')?.focus({preventScroll: true});},
        focusField(field) {focusValidationField(this.$refs.form, field);},
        submit() {if(this.visible && this.allowed && !this.saving && !this.submitDisabled) this.$emit('submit');}
    }
};
</script>
