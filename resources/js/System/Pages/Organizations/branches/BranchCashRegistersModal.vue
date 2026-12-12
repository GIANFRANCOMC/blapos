<template>
    <FormModal :modal-id="modalId" title="Gestionar cajas" modal-class="fg-branch-cash-registers-modal" modal-size="modal-lg" :show-submit="false" :close-disabled="saving" @hide="closing" @hidden="closed">
        <template #body>
            <section v-if="visible" class="fg-stack" aria-label="Cajas de la sucursal">
                <header class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                    <div><h3 class="h6 mb-1">{{ branch?.name }}</h3><p class="fg-help mb-0">{{ editing ? (form.id ? 'Edita los datos de esta caja.' : 'Agrega una caja a esta sucursal.') : 'Configura las cajas físicas de esta sucursal.' }}</p></div>
                    <FgButton v-if="!editing && !loading && !error && actions.create" :disabled="branch?.status !== 'active'" @click="edit()">Agregar caja</FgButton>
                </header>
                <form v-if="editing" ref="editor" class="fg-stack" novalidate @submit.prevent="save">
                    <p v-if="form.has_open_session" class="fg-help mb-0" role="status">Hay un turno abierto. Puedes corregir el nombre y el código; cierra el turno para cambiar el estado o la caja principal.</p>
                    <div data-validation-field="name"><InputText data-validation-field="name" v-model="form.name" title="Nombre de la caja" v-bind="systemFieldAttrs('branchCashRegisters', 'name')" show-char-counter is-required has-text-bottom :text-bottom-info="errors.name" :disabled="saving"/></div>
                    <div class="row g-3">
                        <div class="col-md-6" data-validation-field="code"><InputText data-validation-field="code" v-model="form.code" title="Código" v-bind="systemFieldAttrs('branchCashRegisters', 'code')" show-char-counter has-text-bottom :text-bottom-info="errors.code" :disabled="saving" help="Si lo dejas vacío al agregar, se genera automáticamente."/></div>
                        <FgField class="col-md-6" label="Estado" required :error="errors.status" data-validation-field="status"><FgSelect v-model="form.status" :options="statuses" :reduce="option => option.id" :clearable="false" :searchable="false" :disabled="saving || form.has_open_session"/></FgField>
                    </div>
                    <FgField label="Uso de la caja" :error="errors.is_main" data-validation-field="is_main" help="La caja principal concentra el cierre de la sucursal. Cambiarla requiere que las cajas afectadas no tengan turnos abiertos."><template #default="{id, describedBy}"><div class="form-check"><input :id="id" v-model="form.is_main" type="checkbox" class="form-check-input" :aria-describedby="describedBy" :disabled="saving || form.has_open_session"/><label :for="id" class="form-check-label">Caja principal</label></div></template></FgField>
                </form>
                <template v-else>
                    <SearchInput v-if="records.length && !loading && !error" v-model="search" title="Búsqueda" placeholder="Nombre o código de caja" maxlength="100"/>
                    <RecordListSection title="Cajas de la sucursal" :count="filteredRecords.length" singular="caja" plural="cajas" :loading="loading" :failed="Boolean(error)">
                        <template #heading="{headingId}">
                            <h2 :id="headingId" class="fg-section-title">{{ search.trim() ? 'Resultados de «' + search.trim() + '»' : 'Cajas de la sucursal' }}</h2>
                            <ListOrderSelect v-model="sortDirection" :disabled="loading || Boolean(error)"/>
                        </template>
                        <template #table><ResponsiveTable><table class="fg-table mb-0">
                            <thead v-if="!loading && !error && filteredRecords.length" class="fg-table-header-surface"><tr><th>Caja</th><th>Tipo</th><th>Estado</th><th>Turno</th><th v-if="actions.update" class="text-end">Acciones</th></tr></thead>
                            <tbody>
                                <RecordListStateRow :illustration="search ? 'search' : 'finance'" v-if="loading || error || !filteredRecords.length" :column-count="actions.update ? 5 : 4" :loading="loading" :failed="Boolean(error)" loading-label="Cargando cajas…" error-title="No pudimos consultar las cajas" :error-description="error" :empty-title="search ? 'No encontramos cajas con esta búsqueda' : 'No hay cajas disponibles'" :empty-description="search ? 'Prueba con otro nombre o código.' : 'Aquí aparecerán las cajas de esta sucursal a las que tengas acceso.'" @retry="load"/>
                                <tr v-for="record in (!loading && !error ? filteredRecords : [])" :key="record.id">
                                    <td>
                                        <span class="fg-entity-table__name">{{ record.name }}</span>
                                        <small class="fg-entity-table__meta fg-copy-value">
                                            <span>{{ record.code || 'Sin código' }}</span>
                                            <CopyButton v-if="record.code" type="button" :value="record.code" label="Código de caja" use-label-in-tooltip/>
                                        </small>
                                    </td>
                                    <td>{{ record.is_main ? 'Principal' : 'Secundaria' }}</td>
                                    <td><span class="fg-badge" :class="record.status === 'active' ? 'fg-status-active' : 'fg-status-inactive'">{{ record.status === 'active' ? 'Activa' : 'Inactiva' }}</span></td>
                                    <td>{{ record.has_open_session ? 'Abierto' : 'Sin turno abierto' }}</td>
                                    <td v-if="actions.update" class="text-end"><FgButton tone="secondary" class="fg-button--small" @click="edit(record)">Editar caja</FgButton></td>
                                </tr>
                            </tbody>
                        </table></ResponsiveTable></template>
                    </RecordListSection>
                </template>
            </section>
        </template>
        <template #footer><template v-if="editing"><FgButton tone="secondary" :disabled="saving" @click="cancelEdit">Volver a cajas</FgButton><FgButton :loading="saving" @click="save">{{ form.id ? 'Guardar cambios' : 'Guardar caja' }}</FgButton></template></template>
    </FormModal>
</template>
<script>
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import FormModal from '@System/Components/Generics/FormModal.vue';
import CopyButton from '@System/Components/CopyButton.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import InputText from '@System/Components/InputText.vue';
import SearchInput from '@System/Components/Generics/SearchInput.vue';
import RecordListSection from '@System/Components/Generics/RecordListSection.vue';
import ListOrderSelect from '@System/Components/Generics/ListOrderSelect.vue';
import RecordListStateRow from '@System/Components/Generics/RecordListStateRow.vue';
import ResponsiveTable from '@/Shared/ResponsiveTable.vue';
import {createLatestRequest} from '@System/Helpers/LatestRequest.js';
import {beginFormValidation} from '@System/Helpers/FormValidationDialog.js';
import {focusValidationField} from '@/Shared/ValidationFeedback.js';
import * as Alerts from '@System/Helpers/Alerts.js';
import {newBranchCashRegister, fetchBranchCashRegisters, saveBranchCashRegister} from './branchCashRegisters.js';

const byName = new Intl.Collator('es-PE', {numeric: true, sensitivity: 'base'});
const LABELS = {name: 'Nombre de la caja', code: 'Código', status: 'Estado', is_main: 'Caja principal'};

export default {
    name: 'BranchCashRegistersModal', components: {FormModal, CopyButton, FgButton, FgField, FgSelect, InputText, SearchInput, RecordListSection, ListOrderSelect, RecordListStateRow, ResponsiveTable},
    props: {modalId: {type: String, default: 'branchCashRegistersModal'}}, emits: ['changed'],
    data() {return {visible: false, branch: null, records: [], actions: {create: false, update: false}, loading: false, error: '', search: '', sortDirection: 'asc', editing: false, saving: false, form: newBranchCashRegister(), errors: {}, opener: null, readRequest: createLatestRequest(), writeRequest: createLatestRequest(), statuses: [{id: 'active', label: 'Activa'}, {id: 'inactive', label: 'Inactiva'}]};},
    computed: {
        filteredRecords() {
            const term = this.search.trim().toLocaleLowerCase('es-PE');
            const records = this.records.filter(row => `${row.name} ${row.code || ''}`.toLocaleLowerCase('es-PE').includes(term));
            const direction = this.sortDirection === 'desc' ? -1 : 1;
            return records.sort((left, right) => (byName.compare(left.name, right.name) || byName.compare(String(left.id), String(right.id))) * direction);
        }
    },
    beforeUnmount() {this.readRequest.cancel(); this.writeRequest.cancel();},
    methods: {
        systemFieldAttrs,
        open(branch, opener = null) {if(this.saving || !/^[1-9]\d{0,19}$/.test(String(branch?.id))) return; this.readRequest.cancel(); this.branch = {id: branch.id, name: branch.name, status: branch.status}; this.records = []; this.actions = {create: false, update: false}; this.search = ''; this.editing = false; this.visible = true; this.opener = opener || document.activeElement; Alerts.modals({type: 'show', id: this.modalId}); this.load();},
        async load() {if(!this.visible || !this.branch) return; const branchId = this.branch.id, ticket = this.readRequest.start(); this.loading = true; this.error = ''; try {const data = await fetchBranchCashRegisters(branchId, ticket.signal); if(!ticket.current() || String(this.branch?.id) !== String(branchId)) return; this.branch = data.branch; this.records = data.records; this.actions = {create: data.actions.create === true, update: data.actions.update === true};} catch(error) {if(ticket.current()) {this.records = []; this.actions = {create: false, update: false}; this.error = 'Revisa tus permisos y vuelve a intentarlo.';}} finally {if(ticket.current()) {this.loading = false; this.readRequest.finish(ticket);}}},
        edit(record = null) {if(this.saving || this.loading || (record ? !this.actions.update : !this.actions.create || this.branch?.status !== 'active')) return; this.form = record ? {...newBranchCashRegister(), ...record, is_main: record.is_main === true, has_open_session: record.has_open_session === true} : newBranchCashRegister(); this.errors = {}; this.editing = true; this.$nextTick(() => this.$refs.editor?.querySelector('input:not(:disabled)')?.focus());},
        cancelEdit() {if(this.saving) return; this.editing = false; this.errors = {}; this.form = newBranchCashRegister();},
        async save() {
            if(this.saving || !this.editing || !this.visible || (this.form.id ? !this.actions.update : !this.actions.create)) return;
            const branchId = this.branch.id, ticket = this.writeRequest.start(); this.saving = true; this.errors = {}; let feedback;
            try {
                feedback = await beginFormValidation({title: 'Guardando caja…', signal: ticket.signal});
                if(!ticket.current()) return;
                const errors = systemFormLimitErrors('branchCashRegisters', this.form);
                if(Object.keys(errors).length) {
                    await this.presentErrors(errors, feedback, ticket);
                    return;
                }
                const result = await saveBranchCashRegister(branchId, this.form, ticket.signal);
                if(!ticket.current()) return;
                await feedback.close();
                this.editing = false;
                this.search = '';
                Alerts.toastrs({type: 'success', subtitle: result.msg});
                this.$emit('changed', branchId);
                await this.load();
            } catch(error) {
                if(!ticket.current()) return;
                const errors = error?.response?.data?.errors;
                if(errors && typeof errors === 'object') {
                    await this.presentErrors(errors, feedback, ticket);
                } else {
                    await feedback?.close();
                    Alerts.toastrs({type: 'error', subtitle: error?.response?.data?.msg || error?.response?.data?.message || 'No pudimos confirmar los cambios. Revisa las cajas antes de volver a guardar.'});
                }
            }
            finally {await feedback?.close(); if(ticket.current()) {this.saving = false; this.writeRequest.finish(ticket);}}
        },
        async presentErrors(errors, feedback, ticket) {
            this.errors = errors;
            const result = await feedback?.showErrors({errors, labels: LABELS});
            if(result?.field && ticket.current()) {
                this.saving = false;
                await this.$nextTick();
                focusValidationField(this.$refs.editor, result.field);
            }
        },
        closing(event) {if(this.saving) {event?.preventDefault(); return;} this.readRequest.cancel(); this.loading = false;},
        closed() {const opener = this.opener; this.visible = false; this.branch = null; this.records = []; this.editing = false; this.opener = null; this.$nextTick(() => {if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true});});}
    }
};
</script>
<style>
@media (max-width: 767px) {
    .fg-branch-cash-registers-modal .fg-button { min-block-size: 44px; }
    .fg-branch-cash-registers-modal .fg-button--icon { min-inline-size: 44px; }
}
</style>
