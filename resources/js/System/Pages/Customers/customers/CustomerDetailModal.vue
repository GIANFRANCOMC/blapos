<template>
    <FormModal :modal-id="modalId" title="Ficha del cliente" modal-class="fg-customer-detail-modal" :show-submit="false" @hide="closing" @hidden="closed">
        <template #body>
            <div v-if="visible && selected" :key="selected.id" class="fg-customer-detail">
                <header class="fg-customer-detail__identity"><div><h3>{{ selected.name || 'Cliente seleccionado' }}</h3><p v-if="selected.document_number" class="fg-help">{{ selected.identity_document_type?.code?.toUpperCase() || selected.identity_document_type?.name || 'Documento' }} · {{ selected.document_number }}</p></div><StatusBadge v-if="selected.status" :status="selected.status" :formatted-status="selected.formatted_status"/></header>
                <div class="fg-customer-detail__workspace">
                    <CustomerSectionNavigation ref="sectionNavigation" class="fg-customer-detail__navigation" :model-value="activeTab" :tabs="tabs" :id-prefix="modalId" :controls-prefix="modalId" label="Información del cliente" @update:modelValue="activateTab"/>
                    <div ref="viewport" class="fg-customer-detail__viewport">
                    <section v-for="tab in tabs" v-show="activeTab === tab.id" :id="modalId + '-tab-' + tab.id" :key="tab.id" :inert="activeTab !== tab.id || undefined" role="tabpanel" :aria-labelledby="modalId + '-tab-trigger-' + tab.id" :aria-hidden="activeTab !== tab.id || undefined" class="fg-customer-detail__panel" tabindex="0">
                        <template v-if="visited[tab.id]">
                            <template v-if="tab.id === 'profile' || tab.id === 'carnet'">
                                <FgListLoading v-if="detailLoading" :label="tab.id === 'profile' ? 'Consultando la ficha del cliente…' : 'Preparando los datos del carnet…'"/>
                                <FgEmptyState v-else-if="detailError" state="error" :title="tab.id === 'profile' ? 'No se pudo consultar la ficha' : 'No se pudo preparar el carnet'" :description="detailError"><FgButton tone="secondary" @click="retryProfile">Volver a intentar</FgButton></FgEmptyState>
                                <LazySection v-else-if="tab.id === 'profile' && profile" ref="sections" :loader="sectionLoaders.profile" :active="visible && !isClosing && activeTab === 'profile'" :component-props="{record: profile, embedded: true}" loading-label="Cargando la ficha del cliente…" error-title="No se pudo cargar la ficha"/>
                                <LazySection v-else-if="tab.id === 'carnet' && profile && carnetMounted" ref="sections" :loader="sectionLoaders.carnet" :active="visible && !isClosing && activeTab === 'carnet'" :component-props="{customer: profile, active: visible && !isClosing && activeTab === 'carnet'}" loading-label="Cargando el carnet del cliente…" error-title="No se pudo cargar el carnet"/>
                            </template>
                            <LazySection v-else-if="tab.id === 'history'" ref="sections" :loader="sectionLoaders.history" :active="visible && !isClosing && activeTab === 'history'" :component-props="{customerId: selected.id, customer: selected, baseRoute, active: visible && !isClosing && activeTab === 'history', embedded: true}" loading-label="Cargando el historial del cliente…" error-title="No se pudo cargar el historial"/>
                            <LazySection v-else-if="tab.id === 'subscriptions'" ref="sections" :loader="sectionLoaders.subscriptions" :active="visible && !isClosing && activeTab === 'subscriptions'" :component-props="{customerId: selected.id, customer: selected, baseRoute, active: visible && !isClosing && activeTab === 'subscriptions', embedded: true}" loading-label="Cargando las membresías del cliente…" error-title="No se pudieron cargar las membresías"/>
                            <LazySection v-else-if="tab.id === 'notifications'" ref="sections" :loader="sectionLoaders.notifications" :active="visible && !isClosing && activeTab === 'notifications'" :component-props="{customerId: selected.id, customer: selected, baseRoute, active: visible && !isClosing && activeTab === 'notifications', canRetry: actions.retryNotification === true, embedded: true}" loading-label="Cargando las notificaciones del cliente…" error-title="No se pudieron cargar las notificaciones"/>
                            <LazySection v-else-if="tab.id === 'complaints'" ref="sections" :loader="sectionLoaders.complaints" :active="visible && !isClosing && activeTab === 'complaints'" :component-props="{customerId: selected.id, customer: selected, baseRoute, active: visible && !isClosing && activeTab === 'complaints', embedded: true}" loading-label="Cargando las reclamaciones del cliente…" error-title="No se pudieron cargar las reclamaciones"/>
                        </template>
                    </section>
                    </div>
                </div>
            </div>
        </template>
        <template #footer><FgButton v-if="visible && activeTab === 'profile' && profile && actions.update === true && !detailLoading && !detailError" @click="editCustomer">Editar cliente</FgButton></template>
    </FormModal>
</template>
<script>
import FormModal from "@System/Components/Generics/FormModal.vue";
import LazySection from "@System/Components/Generics/LazySection.vue";
import CustomerSectionNavigation from "./CustomerSectionNavigation.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import {customerHistoryIdentity} from "./customerHistory.js";
import {fetchCustomerDetail, customerQueryError} from "./customerDirectory.js";
import {customerWorkspaceTabs} from "./customerWorkspace.js";
import "../../../../../css/System/fg/modules/customer-detail.css";

const SECTION_LOADERS = {
    profile: () => import("./CustomerProfile.vue"),
    subscriptions: () => import("./CustomerSubscriptionsPanel.vue"),
    history: () => import("./CustomerHistoryPanel.vue"),
    notifications: () => import("./CustomerNotificationsPanel.vue"),
    complaints: () => import("./CustomerComplaintsPanel.vue"),
    carnet: () => import("@System/Components/Customers/CarnetCustomer.vue")
};

export default {
    name: "CustomerDetailModal",
    components: {FormModal, LazySection, CustomerSectionNavigation, FgButton, FgListLoading, FgEmptyState, StatusBadge},
    emits: ["edit", "fallback-focus"],
    props: {modalId: {type: String, default: "customerDetailModal"}, baseRoute: {type: String, default: "/customers"}, actions: {type: Object, required: true}},
    data() {return {visible: false, isClosing: false, selected: null, activeTab: "profile", visited: {}, opener: null, pendingEdit: null, profile: null, detailLoading: false, detailError: "", carnetMounted: false, detailRequest: createLatestRequest(), scrollPositions: {}};},
    computed: {
        tabs() {return customerWorkspaceTabs(this.actions);},
        sectionLoaders() {return SECTION_LOADERS;}
    },
    watch: {
        actions: {deep: true, handler() {this.reconcilePermissions();}},
        baseRoute() {if(this.visible) this.dismiss();}
    },
    beforeUnmount() {this.closing();},
    methods: {
        open(record, requestedTab = "profile", opener = null) {
            if(this.isClosing || !/^[1-9]\d{0,19}$/.test(String(record?.id)) || !this.tabs.length) return;
            const tab = this.tabs.some(tab => tab.id === requestedTab) ? requestedTab : this.tabs[0].id;
            if(this.visible && String(this.selected?.id) === String(record.id)) return this.activateTab(tab);
            this.reset();
            const active = document.activeElement;
            this.opener = opener || active?.closest(".dropdown")?.querySelector('[data-bs-toggle="dropdown"]') || active;
            this.selected = {...customerHistoryIdentity(record), status: record.status || null, formatted_status: record.formatted_status || null};
            this.visible = true;
            this.activateTab(tab);
            Alerts.modals({type: "show", id: this.modalId});
        },
        activateTab(id) {
            if(!this.visible || this.isClosing || !this.selected || !this.tabs.some(tab => tab.id === id)) return;
            if(this.activeTab === id && this.visited[id]) return;
            if(this.$refs.viewport) this.scrollPositions[this.activeTab] = this.$refs.viewport.scrollTop;
            this.detailRequest.cancel(); this.detailLoading = false;
            this.activeTab = id; this.visited = {...this.visited, [id]: true};
            this.$nextTick(() => {if(this.$refs.viewport) this.$refs.viewport.scrollTop = this.scrollPositions[id] || 0;});
            if(id === "profile" || id === "carnet") {
                if(this.profile) {if(id === "carnet") this.carnetMounted = true;}
                else if(!this.detailError) return this.loadProfile();
            }
        },
        async loadProfile() {
            if(!this.visible || this.isClosing || !this.selected || this.actions.view !== true || !["profile", "carnet"].includes(this.activeTab)) return;
            const ticket = this.detailRequest.start(), id = this.selected.id;
            this.detailLoading = true; this.detailError = "";
            try {
                const record = await fetchCustomerDetail(this.baseRoute, id, ticket.signal);
                if(!ticket.current() || !this.visible || this.isClosing || String(this.selected?.id) !== String(id) || this.actions.view !== true || !["profile", "carnet"].includes(this.activeTab)) return;
                this.profile = record;
                this.selected = {...customerHistoryIdentity(record), status: record.status || null, formatted_status: record.formatted_status || null};
                if(this.activeTab === "carnet") this.carnetMounted = true;
            } catch(error) {
                if(ticket.current()) this.detailError = customerQueryError(error, "consultar la ficha del cliente");
            } finally {if(ticket.current()) {this.detailLoading = false; this.detailRequest.finish(ticket);}}
        },
        retryProfile() {this.detailError = ""; return this.loadProfile();},
        reconcilePermissions() {
            if(!this.visible) return;
            if(this.actions.view !== true) {this.detailRequest.cancel(); this.profile = null; this.detailLoading = false; this.detailError = ""; this.carnetMounted = false;}
            const allowed = new Set(this.tabs.map(tab => tab.id));
            const activeControlId = this.modalId + '-tab-trigger-' + this.activeTab;
            const activePanelId = this.modalId + '-tab-' + this.activeTab;
            const focusInRemovedSection = !allowed.has(this.activeTab) && (
                this.$refs.sectionNavigation?.$el?.querySelector(`[id="${activeControlId}"]`)?.contains(document.activeElement)
                || this.$refs.viewport?.querySelector(`[id="${activePanelId}"]`)?.contains(document.activeElement)
            );
            this.cancelSections(allowed);
            this.visited = Object.fromEntries(Object.entries(this.visited).filter(([id]) => allowed.has(id)));
            if(!allowed.size) return this.dismiss();
            if(!allowed.has(this.activeTab)) {
                this.activateTab(this.tabs[0].id);
                if(focusInRemovedSection) this.$nextTick(() => this.$refs.sectionNavigation?.focusSelectedSection());
            }
        },
        editCustomer() {
            if(this.isClosing || this.actions.update !== true || !this.profile || this.activeTab !== "profile" || this.detailLoading || this.detailError) return;
            this.pendingEdit = {record: this.profile, opener: this.opener};
            Alerts.modals({type: "hide", id: this.modalId});
        },
        closing() {
            this.isClosing = true; this.detailRequest.cancel(); this.detailLoading = false;
            this.$refs.sectionNavigation?.closeSectionNavigation(false);
            this.cancelSections();
        },
        cancelSections(allowed = null) {
            for(const section of [this.$refs.sections].flat().filter(Boolean)) {
                const id = Object.keys(this.sectionLoaders).find(id => this.sectionLoaders[id] === section.loader);
                if(!allowed || !allowed.has(id)) section.cancelRequests();
            }
        },
        dismiss() {this.reset(); Alerts.modals({type: "hide", id: this.modalId});},
        reset() {this.detailRequest.cancel(); this.cancelSections(); this.visible = false; this.isClosing = false; this.selected = null; this.profile = null; this.detailLoading = false; this.detailError = ""; this.visited = {}; this.carnetMounted = false; this.scrollPositions = {}; this.pendingEdit = null;},
        closed() {
            const opener = this.opener, edit = this.pendingEdit;
            this.reset(); this.opener = null; this.pendingEdit = null;
            this.$nextTick(() => {
                if(edit) {if(this.actions.update === true) this.$emit("edit", edit.record, edit.opener); return;}
                if(document.querySelector('.modal.show, .swal2-container')) return;
                if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true});
                else this.$emit("fallback-focus");
            });
        }
    }
};
</script>
