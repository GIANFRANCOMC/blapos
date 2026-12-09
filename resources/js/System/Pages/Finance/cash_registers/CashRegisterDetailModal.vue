<template>
    <FormModal :modal-id="modalId" title="Ficha de caja" modal-class="fg-cash-history-modal" :show-submit="false" :close-disabled="busy" @hide="closing" @hidden="closed">
        <template #body>
            <div v-if="visible && selected && tabs.length" class="fg-cash-history">
                <header class="fg-cash-history__identity"><div><h3>{{ selected.name }}</h3><p class="fg-help">{{ selected.code }}<template v-if="selected.code && selected.branch?.name"> · </template>{{ selected.branch?.name || 'Sin sucursal' }}</p></div><p v-if="canReadBalances && selected.is_open && selected.current_amount != null" class="fg-cash-detail__balance">Esperado <strong>S/ {{ separatorNumber(selected.current_amount) }}</strong></p></header>
                <div class="fg-cash-detail__workspace">
                    <SectionNavigation ref="navigation" :model-value="activeTab" :tabs="tabs" :id-prefix="modalId" :controls-prefix="modalId" label="Información de la caja" :inert="busy || undefined" @update:model-value="activateTab"/>
                    <div ref="viewport" class="fg-cash-history__viewport">
                        <section v-for="tab in tabs" v-show="activeTab === tab.id" :id="modalId + '-tab-' + tab.id" :key="tab.id" role="tabpanel" :aria-labelledby="modalId + '-tab-trigger-' + tab.id" :aria-hidden="activeTab !== tab.id || undefined" :inert="activeTab !== tab.id || undefined" tabindex="0">
                            <LazySection v-if="visited[tab.id]" ref="sections" :loader="loaders[tab.id]" :active="visible && !isClosing && activeTab === tab.id" :component-props="{registerId: selected.id, register: selected, baseRoute, resource: tab.id, capabilities: movementSources, actions: movementActions, active: visible && !isClosing && activeTab === tab.id, onFinancialChange: () => financialChange(tab.id), onBusy: value => setBusy(tab.id, value), onReturnList: () => restoreListStart(tab.id)}" :loading-label="'Cargando ' + tab.label.toLocaleLowerCase('es-PE') + '…'" :error-title="'No se pudo cargar ' + tab.label.toLocaleLowerCase('es-PE')"/>
                        </section>
                    </div>
                </div>
            </div>
        </template>
    </FormModal>
</template>
<script>
import FormModal from "@System/Components/Generics/FormModal.vue";
import LazySection from "@System/Components/Generics/LazySection.vue";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import {separatorNumber} from "@/Shared/Numbers.js";
import {cashRegisterTabs} from "./cashRegisterWorkspace.js";
const HISTORY_LOADER = () => import("./CashRegisterHistoryPanel.vue");
const SUMMARY_LOADER = () => import("./CashRegisterSummaryPanel.vue");
const RECORDS_LOADER = () => import("./CashMovementsWorkspace.vue");
const LOADERS = {summary: SUMMARY_LOADER, history: HISTORY_LOADER, movements: RECORDS_LOADER};
export default {
    name: "CashRegisterDetailModal", components: {FormModal, LazySection, SectionNavigation}, emits: ['fallback-focus', 'financial-change'],
    props: {modalId: {type: String, default: 'cashRegisterDetailModal'}, baseRoute: {type: String, default: '/cash-registers'}, capabilities: {type: Object, default: () => ({})}, movementSources: {type: Object, default: () => ({})}, movementActions: {type: Object, default: () => ({})}, canReadBalances: Boolean},
    data() {return {visible: false, isClosing: false, selected: null, opener: null, activeTab: '', visited: {}, scrollPositions: {}, busyTabs: {}};},
    computed: {tabs() {return cashRegisterTabs(this.capabilities);}, loaders() {return LOADERS;}, busy() {return Object.values(this.busyTabs).some(value => value === true);}},
    watch: {capabilities: {deep: true, handler() {this.reconcilePermissions();}}, baseRoute() {if(this.visible) this.dismiss();}, canReadBalances(value) {if(!value && this.selected) {delete this.selected.current_amount; delete this.selected.is_open;}}},
    beforeUnmount() {this.closing();},
    methods: {
        separatorNumber,
        setBusy(id, value) {this.busyTabs = {...this.busyTabs, [id]: value === true};},
        open(register, opener = null) {
            if(this.isClosing || !this.tabs.length || !/^[1-9]\d{0,19}$/.test(String(register?.id))) return;
            if(this.visible && String(this.selected?.id) === String(register.id)) return;
            this.cancelSections(); this.visited = {}; this.scrollPositions = {}; this.activeTab = '';
            this.opener = opener || document.activeElement; this.selected = this.projectRegister(register); this.visible = true;
            this.activateTab(this.tabs[0].id); Alerts.modals({type: 'show', id: this.modalId});
        },
        projectRegister(register) {return {id: register.id, name: register.name, code: register.code, branch: register.branch ? {id: register.branch.id, name: register.branch.name} : null, ...(this.canReadBalances ? {is_open: register.is_open, current_amount: register.current_amount} : {})};},
        updateRegister(register) {if(this.visible && String(register?.id) === String(this.selected?.id)) this.selected = this.projectRegister(register);},
        activateTab(id) {
            if(!this.visible || this.isClosing || this.busy || !this.tabs.some(tab => tab.id === id) || this.activeTab === id) return;
            if(this.$refs.viewport) this.scrollPositions[this.activeTab] = this.$refs.viewport.scrollTop;
            this.activeTab = id; this.visited = {...this.visited, [id]: true};
            this.$nextTick(() => {if(this.$refs.viewport) this.$refs.viewport.scrollTop = this.scrollPositions[id] || 0;});
        },
        restoreListStart(id) {
            if(!this.visible || this.isClosing || this.activeTab !== id || !this.selected) return;
            const registerId = this.selected.id;
            this.scrollPositions = {...this.scrollPositions, [id]: 0};
            this.$nextTick(() => {if(this.visible && !this.isClosing && this.activeTab === id && String(this.selected?.id) === String(registerId) && this.$refs.viewport) this.$refs.viewport.scrollTop = 0;});
        },
        cancelSections(allowed = null) {for(const section of [this.$refs.sections].flat().filter(Boolean)) {const id = section.componentProps?.resource === 'miscExpenses' ? 'expenses' : section.componentProps?.resource; if(!allowed || !allowed.has(id)) section.cancelRequests();}},
        reconcilePermissions() {
            if(!this.visible) return;
            const allowed = new Set(this.tabs.map(tab => tab.id)); this.cancelSections(allowed);
            this.busyTabs = Object.fromEntries(Object.entries(this.busyTabs).filter(([id]) => allowed.has(id)));
            this.visited = Object.fromEntries(Object.entries(this.visited).filter(([id]) => allowed.has(id)));
            if(!allowed.size) return this.dismiss();
            if(!allowed.has(this.activeTab)) {this.activateTab(this.tabs[0].id); this.$nextTick(() => this.$refs.navigation?.focusSelectedSection());}
        },
        financialChange(source) {
            if(!this.visible || this.isClosing) return;
            for(const section of [this.$refs.sections].flat().filter(Boolean)) {const id = section.componentProps?.resource === 'miscExpenses' ? 'expenses' : section.componentProps?.resource; if(id !== source) section.markDirty();}
            this.$emit('financial-change', this.selected.id);
        },
        closing() {this.isClosing = true; this.cancelSections(); this.$refs.navigation?.closeSectionNavigation(false);},
        dismiss() {this.closing(); this.selected = null; Alerts.modals({type: 'hide', id: this.modalId});},
        closed() {
            const opener = this.opener; this.cancelSections(); this.visible = false; this.isClosing = false; this.busyTabs = {}; this.selected = null; this.opener = null; this.visited = {}; this.scrollPositions = {}; this.activeTab = '';
            this.$nextTick(() => {if(document.querySelector('.modal.show, .swal2-container')) return; if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true}); else this.$emit('fallback-focus');});
        }
    }
};
</script>
