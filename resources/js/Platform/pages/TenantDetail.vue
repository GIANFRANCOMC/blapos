<template>
    <section>
        <InitialLoadTransition>
            <div v-if="loading" class="platform-detail-skeleton"><div></div><div></div><div></div></div>
            <div v-else-if="tenant" class="fg-page-content">
                <div class="platform-heading platform-heading--detail">
                    <div class="d-flex align-items-start gap-3">
                        <button class="platform-icon-button" type="button" title="Volver a clientes" @click="$emit('back')"><i class="fa-solid fa-arrow-left"></i></button>
                        <div><span class="platform-eyebrow">Cliente de la plataforma</span><h1 class="platform-title">{{ tenant.slug }}</h1><p class="platform-subtitle"><a v-if="tenant.url" :href="tenant.url" target="_blank" rel="noopener">{{ tenant.domain }}</a><span v-if="tenant.domain"> · </span>{{ tenant.database_name }}</p></div>
                    </div>
                    <button v-if="canViewErrors" class="btn platform-btn-subtle platform-action-button" type="button" @click="$emit('errors', tenant)">
                        <PlatformNavigationIcon name="httpErrors"/>
                        <span>Consultar errores</span>
                    </button>
                </div>

                <div class="platform-detail-grid">
                    <div ref="modulesEditor" class="platform-card platform-modules-card" data-validation-field="modules">
                        <div class="platform-card__head platform-card__head--sticky">
                            <div><strong>Módulos habilitados</strong><p class="platform-subtitle">Define las funciones visibles dentro de la organización.</p></div>
                            <div class="d-flex align-items-center gap-2"><span class="platform-chip">{{ enabledModuleIds.length }} / {{ modules.length }}</span><button class="btn btn-sm platform-btn-primary" :disabled="savingModules || !modulesValidation.ready" @click="saveModules"><span v-if="savingModules" class="spinner-border spinner-border-sm me-1"></span>{{ savingModules ? "Guardando…" : "Guardar cambios" }}</button></div>
                        </div>
                        <p v-if="formErrors.modules?.modules || !modulesValidation.ready" class="fg-error px-3" role="alert">{{ formErrors.modules?.modules?.[0] || modulesValidation.error }}</p>
                        <div class="platform-card__body platform-module-categories">
                            <FgEmptyState v-if="!modules.length" illustration="operations"
                                title="No hay módulos disponibles"
                                description="Los módulos asignables a este cliente aparecerán aquí."/>
                            <section v-for="category in groupedModules" :key="category.name" class="platform-module-category">
                                <header><span>{{ category.name }}</span><small>{{ category.enabled }} activos</small></header>
                                <div v-for="section in category.sections" :key="section.name" class="platform-module-section">
                                    <h3>{{ section.name }}</h3>
                                    <div class="platform-module-grid">
                                        <label v-for="module in section.modules" :key="module.id" :class="['platform-module', {'is-enabled': isEnabled(module.id)}]">
                                            <input class="platform-check__input" type="checkbox" :checked="isEnabled(module.id)" @change="toggleModule(module.id)">
                                            <span class="platform-check__box" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                                            <span><strong>{{ module.dom_label }}</strong><small>{{ module.group_name || "Acceso directo" }}</small></span>
                                        </label>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>

                    <aside>
                        <div class="platform-card platform-status-card mb-4">
                            <div class="platform-card__head"><div><strong>Estado del cliente</strong><p class="platform-subtitle">Controla el acceso operativo de esta organización.</p></div></div>
                            <div class="platform-card__body platform-tenant-status-bar">
                                <div><span>El estado actual es</span><strong :class="`is-${tenant.status}`">{{ statusLabel(tenant.status) }}</strong></div>
                                <button class="btn platform-btn-subtle" type="button" :disabled="loadingStatus" @click="openStatusModal"><i :class="loadingStatus ? 'fa-solid fa-spinner fa-spin me-1' : 'fa-solid fa-pen-to-square me-1'"></i>{{ loadingStatus ? "Consultando" : "Cambiar estado" }}</button>
                            </div>
                        </div>

                        <div class="platform-card mb-4">
                            <div class="platform-card__head"><div><strong>Publicar aviso</strong><p class="platform-subtitle">Comunicación visible para los usuarios de esta organización.</p></div></div>
                            <form ref="announcementEditor" class="platform-card__body" novalidate @submit.prevent="publishAnnouncement">
                                <PlatformFormField v-model="announcementForm.title" class="mb-3" v-bind="announcementField('title')"/>
                                <PlatformFormField v-model="announcementForm.message" class="mb-3" v-bind="announcementField('message')" type="textarea"/>
                                <div class="row g-2">
                                    <PlatformFormField v-model="announcementForm.severity" class="col-6" v-bind="announcementField('severity')" type="select" :options="severityOptions" :option-labels="severityLabels"/>
                                    <div class="col-6 d-flex align-items-end pb-1" data-validation-field="dismissible">
                                        <label :class="['platform-toggle-check', {'is-checked': announcementForm.dismissible}]">
                                            <input v-model="announcementForm.dismissible" class="platform-check__input" type="checkbox" :aria-invalid="Boolean(formErrors.announcement?.dismissible) || undefined">
                                            <span class="platform-check__box" aria-hidden="true"><i class="fa-solid fa-check"></i></span><span><strong>Descartable</strong><small>El usuario podrá cerrar el aviso</small></span>
                                        </label>
                                    </div>
                                    <PlatformFormField v-model="announcementForm.starts_at" class="col-12 col-sm-6" v-bind="announcementField('starts_at')" type="datetime-local"/>
                                    <PlatformFormField v-model="announcementForm.ends_at" class="col-12 col-sm-6" v-bind="announcementField('ends_at')" type="datetime-local"/>
                                </div>
                                <p v-if="!announcementValidation.ready" class="fg-error mt-3" role="alert">{{ announcementValidation.error }}</p>
                                <button class="btn platform-btn-primary w-100 mt-3" :disabled="publishing || !announcementValidation.ready"><span v-if="publishing" class="spinner-border spinner-border-sm me-1"></span>{{ publishing ? "Publicando…" : "Publicar aviso" }}</button>
                            </form>
                        </div>

                        <div ref="announcementActions" class="platform-card">
                            <div class="platform-card__head"><div><strong>Avisos recientes</strong><p class="platform-subtitle">Últimas 50 comunicaciones.</p></div></div>
                            <div class="platform-announcements">
                                <article v-for="announcement in announcements" :key="announcement.id" :class="['platform-announcement', `is-${announcement.severity}`]">
                                    <div><strong>{{ announcement.title }}</strong><span :class="['platform-status', `platform-status--${announcement.status}`]">{{ announcement.status === 'active' ? 'Activo' : 'Inactivo' }}</span></div>
                                    <p>{{ announcement.message }}</p>
                                    <button type="button" data-validation-field="status" :disabled="updatingAnnouncementId !== null || !announcementStatusValidation.ready" @click="toggleAnnouncement(announcement, $event.currentTarget)">{{ announcement.status === "active" ? "Desactivar" : "Activar" }}</button>
                                </article>
                                <FgEmptyState v-if="!announcements.length" illustration="documents"
                                    title="Aún no hay avisos publicados"
                                    description="Los avisos que publiques para este cliente aparecerán aquí."/>
                            </div>
                        </div>
                    </aside>
                </div>

                <div v-if="showStatusModal" class="platform-modal" role="dialog" aria-modal="true" aria-labelledby="tenantStatusTitle" @mousedown.self="closeStatusModal">
                    <form ref="statusEditor" class="platform-modal__dialog platform-modal__dialog--small" novalidate @submit.prevent="saveStatus">
                        <header class="platform-modal__head">
                            <div class="platform-modal__title-wrap">
                                <span class="platform-modal__icon"><i class="fa-solid fa-power-off"></i></span>
                                <div><span class="platform-eyebrow">{{ tenant.slug }}</span><h2 id="tenantStatusTitle">Cambiar estado</h2><p>El estado controla el acceso operativo de esta organización.</p></div>
                            </div>
                            <button class="platform-icon-button" type="button" aria-label="Cerrar" :disabled="savingStatus" @click="closeStatusModal"><i class="fa-solid fa-xmark"></i></button>
                        </header>
                        <div class="platform-modal__body">
                            <PlatformFormField v-model="statusForm" v-bind="statusField('status')" type="select" :options="statusOptions" :option-labels="statusLabels"/>
                            <PlatformFormField v-model="statusReason" class="mt-3" v-bind="statusField('reason')" type="textarea" :rows="3" placeholder="Contexto opcional para la auditoría"/>
                            <p class="platform-status-help">Actualmente está <strong>{{ statusLabel(tenant.status).toLowerCase() }}</strong>.</p>
                            <p v-if="!statusValidation.ready" class="fg-error" role="alert">{{ statusValidation.error }}</p>
                        </div>
                        <footer class="platform-modal__footer">
                            <div><button class="btn platform-btn-subtle" type="button" :disabled="savingStatus" @click="closeStatusModal">Cerrar</button><button class="btn platform-btn-primary" :disabled="savingStatus || !statusValidation.ready || statusForm === tenant.status"><span v-if="savingStatus" class="spinner-border spinner-border-sm me-1"></span>{{ savingStatus ? "Actualizando…" : "Actualizar estado" }}</button></div>
                        </footer>
                    </form>
                </div>
            </div>
        </InitialLoadTransition>
    </section>
</template>

<script>
import api, {errorMessage} from "../api";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import PlatformFormField from "../components/PlatformFormField.vue";
import PlatformNavigationIcon from "../components/PlatformNavigationIcon.vue";
import {platformFieldProps, platformProjection, platformServerErrors, platformValidation, platformValidationDialog} from "../formValidation.js";
import {tenantStatusLabel, tenantStatusLabels} from "../tenantStatus.js";

const emptyAnnouncement = () => ({title: "", message: "", severity: "info", starts_at: "", ends_at: "", dismissible: true});

export default {
    components: {FgEmptyState, InitialLoadTransition, PlatformFormField, PlatformNavigationIcon},
    name: "TenantDetail",
    props: {tenantId: {type: String, required: true}, apiBase: {type: String, required: true}, canViewErrors: Boolean, validation: Object},
    emits: ["back", "notify", "errors"],
    data() {
        return {tenant: null, modules: [], announcements: [], enabledModuleIds: [], statusForm: "active", statusReason: "", showStatusModal: false, announcementForm: emptyAnnouncement(), loading: true, loadingStatus: false, savingStatus: false, savingModules: false, publishing: false, updatingAnnouncementId: null, formErrors: {}};
    },
    computed: {
        statusLabels() { return tenantStatusLabels; },
        severityLabels() { return {info: "Información", success: "Éxito", warning: "Advertencia", danger: "Importante"}; },
        statusOptions() { return this.validation?.tenantStatus?.fields?.status?.allowedValues ?? []; },
        severityOptions() { return this.validation?.announcement?.fields?.severity?.allowedValues ?? []; },
        statusValues() { return {status: this.statusForm, reason: this.statusReason}; },
        statusValidation() { return platformProjection(this.validation?.tenantStatus, "tenantStatus", this.statusValues); },
        announcementValidation() { return platformProjection(this.validation?.announcement, "announcement", this.announcementForm); },
        modulesValidation() { return platformProjection(this.validation?.modules, "modules", {modules: this.enabledModuleIds}); },
        announcementStatusValidation() { return platformProjection(this.validation?.announcementStatus, "announcementStatus"); },
        endpoint() { return `${this.apiBase}/${this.tenantId}`; },
        groupedModules() {
            const categories = new Map();
            this.modules.forEach(module => {
                const categoryName = module.category_name || "General";
                const sectionName = module.section_name || "Accesos";
                if(!categories.has(categoryName)) categories.set(categoryName, new Map());
                const sections = categories.get(categoryName);
                if(!sections.has(sectionName)) sections.set(sectionName, []);
                sections.get(sectionName).push(module);
            });
            return [...categories].map(([name, sections]) => ({name, enabled: [...sections.values()].flat().filter(module => this.isEnabled(module.id)).length, sections: [...sections].map(([sectionName, modules]) => ({name: sectionName, modules}))}));
        }
    },
    mounted() { this.loadTenant(); },
    beforeUnmount() { document.body.classList.remove("platform-modal-open"); },
    methods: {
        statusField(name) { return platformFieldProps(this.statusValidation, "tenantStatus", name, this.formErrors.tenantStatus); },
        announcementField(name) { return platformFieldProps(this.announcementValidation, "announcement", name, this.formErrors.announcement); },
        async loadTenant() {
            this.loading = true;
            try {
                const {data} = await api.get(this.endpoint);
                this.tenant = data.data.tenant;
                this.modules = this.uniqueModules(data.data.modules || []);
                this.announcements = data.data.announcements || [];
                this.statusForm = this.tenant.status;
                this.enabledModuleIds = this.modules.filter(module => module.company_status === "active").map(module => Number(module.id));
            } catch(error) { this.$emit("notify", {type: "danger", message: errorMessage(error, "No fue posible cargar el cliente.")}); }
            finally { this.loading = false; }
        },
        isEnabled(id) { return this.enabledModuleIds.includes(Number(id)); },
        uniqueModules(modules) { return [...new Map(modules.map(module => [Number(module.id), module])).values()]; },
        toggleModule(id) { const value = Number(id); this.enabledModuleIds = this.isEnabled(value) ? this.enabledModuleIds.filter(current => current !== value) : [...this.enabledModuleIds, value]; },
        statusLabel: tenantStatusLabel,
        async openStatusModal() {
            if(this.loadingStatus) return;
            this.loadingStatus = true;
            try {
                const {data} = await api.get(this.endpoint);
                this.tenant = {...this.tenant, ...data.data.tenant};
                this.statusForm = this.tenant.status;
                this.statusReason = this.tenant.status_reason || "";
                this.formErrors.tenantStatus = {};
                this.showStatusModal = true;
                document.body.classList.add("platform-modal-open");
            } catch(error) {
                this.$emit("notify", {type: "danger", message: errorMessage(error)});
            } finally {
                this.loadingStatus = false;
            }
        },
        closeStatusModal() { if(this.savingStatus) return; this.showStatusModal = false; document.body.classList.remove("platform-modal-open"); },
        async saveStatus() {
            return this.submitFields("tenantStatus", this.statusValues, "savingStatus", "statusEditor", async payload => {
                const {data} = await api.patch(`${this.endpoint}/status`, payload);
                this.tenant = {...this.tenant, ...data.data};
                this.showStatusModal = false;
                document.body.classList.remove("platform-modal-open");
                this.$emit("notify", data.message);
            });
        },
        async saveModules() {
            return this.submitFields("modules", {modules: this.enabledModuleIds}, "savingModules", "modulesEditor", async payload => {
                const {data} = await api.put(`${this.endpoint}/modules`, payload);
                this.modules = this.modules.map(module => ({...module, company_status: payload.modules.includes(Number(module.id)) ? "active" : "inactive"}));
                this.$emit("notify", data.message);
            });
        },
        async publishAnnouncement() {
            return this.submitFields("announcement", this.announcementForm, "publishing", "announcementEditor", async payload => {
                const {data} = await api.post(`${this.endpoint}/announcements`, payload);
                this.announcements.unshift(data.data);
                this.announcementForm = emptyAnnouncement();
                this.$emit("notify", data.message);
            });
        },
        async submitFields(name, values, busy, editor, save) {
            if(this[busy]) return;
            const checked = platformValidation(this.validation?.[name], name, values);
            if(!checked.available) return;
            this.formErrors[name] = checked.errors;
            if(!Object.keys(checked.errors).length) {
                this[busy] = true;
                try { await save(checked.payload); }
                catch(error) {
                    this.formErrors[name] = platformServerErrors(error, name);
                    if(!Object.keys(this.formErrors[name]).length) this.$emit("notify", {type: "danger", message: errorMessage(error)});
                } finally { this[busy] = false; }
            }
            await this.$nextTick();
            await platformValidationDialog(this.$refs[editor], this.formErrors[name], name);
        },
        async toggleAnnouncement(announcement, opener) {
            if(this.updatingAnnouncementId !== null) return;
            const next = announcement.status === "active" ? "inactive" : "active";
            const checked = platformValidation(this.validation?.announcementStatus, "announcementStatus", {status: next});
            if(!checked.available) return;
            if(Object.keys(checked.errors).length) return platformValidationDialog(opener, checked.errors, "announcementStatus");
            this.updatingAnnouncementId = announcement.id;
            let errors = {};
            try { const {data} = await api.patch(`${this.endpoint}/announcements/${announcement.id}`, checked.payload); const index = this.announcements.findIndex(record => record.id === announcement.id); this.announcements.splice(index, 1, data.data); this.$emit("notify", data.message); }
            catch(error) {
                errors = platformServerErrors(error, "announcementStatus");
                if(!Object.keys(errors).length) this.$emit("notify", {type: "danger", message: errorMessage(error)});
            }
            finally { this.updatingAnnouncementId = null; }
            await this.$nextTick();
            await platformValidationDialog(opener, errors, "announcementStatus");
        }
    }
};
</script>
