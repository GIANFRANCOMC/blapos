<template>
    <section>
        <InitialLoadTransition>
            <PageSkeleton v-if="initialLoading" table/>
            <div v-else>
                <div class="platform-heading">
                    <div>
                        <span class="platform-eyebrow">Administración central</span>
                        <h1 class="platform-title">Clientes tenant</h1>
                        <p class="platform-subtitle">Controla el acceso, estado y configuración de cada organización.</p>
                    </div>
                    <button class="btn platform-btn-primary platform-action-button text-white" type="button" @click="openCreateModal">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Nuevo cliente</span>
                    </button>
                </div>

                <div class="platform-kpi-grid">
                    <button v-for="card in countCards" :key="card.code" :class="['platform-card', 'platform-kpi', {'is-selected': filters.status === card.filter}]" :aria-pressed="filters.status === card.filter" type="button" @click="selectStatus(card.filter)">
                        <span :class="['platform-kpi__icon', `is-${card.code}`]"><i :class="card.icon"></i></span>
                        <span><strong class="platform-kpi__value">{{ card.value }}</strong><small class="platform-kpi__label">{{ card.label }}</small></span>
                    </button>
                </div>

                <form class="fg-filters fg-filter-bar--compact platform-tenant-filters" role="search" aria-label="Filtros de clientes tenant" @submit.prevent="searchTenants">
                    <SearchInput ref="tenantSearch" v-model="filters.search" title="Búsqueda" placeholder="Cliente, dominio o base de datos" maxlength="100"/>
                    <FgField label="Estado">
                        <FgSelect v-model="filters.status" :options="statusOptions" :reduce="option => option.code" :clearable="false" :searchable="false"/>
                    </FgField>
                    <div class="fg-filter-bar__actions">
                        <FgFilterActions submit :loading="loading" clear-tone="secondary" @clear="clearTenantFilters"/>
                    </div>
                </form>

                <RecordListSection class="platform-tenant-list" :title="listTitle">
                    <template #heading="{headingId}">
                        <h2 :id="headingId" class="fg-section-title">{{ listTitle }}</h2>
                        <FgField class="fg-list-order" label="Ordenado por" input-id="fg-platform-tenants-order">
                            <FgSelect input-id="fg-platform-tenants-order" :model-value="sortDirection" :options="sortOptions" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="loading" @update:model-value="changeSort"/>
                        </FgField>
                    </template>
                    <template #table>
                        <ResponsiveTable :aria-busy="loading">
                            <table class="fg-table fg-record-table platform-tenant-table" role="table">
                                <colgroup><col style="width: 22%"><col style="width: 23%"><col style="width: 24%"><col style="width: 16%"><col style="width: 15%"></colgroup>
                                <thead role="rowgroup"><tr role="row">
                                    <th scope="col" role="columnheader">Cliente</th>
                                    <th scope="col" role="columnheader">Dominio</th>
                                    <th scope="col" role="columnheader">Base de datos</th>
                                    <th scope="col" role="columnheader" class="fg-align-center">Estado</th>
                                    <th scope="col" role="columnheader"><span class="visually-hidden">Acciones</span></th>
                                </tr></thead>
                                <tbody role="rowgroup">
                                    <RecordListStateRow v-if="loading || listError || !tenants.length"
                                        :column-count="5" :loading="loading" :failed="Boolean(listError)" loading-label="Cargando clientes…"
                                        error-title="No se pudieron consultar los clientes" :error-description="listError"
                                        :empty-title="hasAppliedFilters ? 'No encontramos clientes con estos filtros' : 'Aún no hay clientes registrados'"
                                        :empty-description="hasAppliedFilters ? 'Prueba con otro cliente, dominio o estado.' : 'Agrega un cliente para comenzar.'"
                                        @retry="loadTenants(requestedPage)"/>
                                    <tr v-for="tenant in tenants" v-else :key="tenant.id" role="row">
                                        <td class="fg-record-table__identity" role="cell">
                                            <button class="platform-tenant-name" type="button" @click="$emit('open', tenant)">
                                                <span aria-hidden="true">{{ tenant.slug.charAt(0).toUpperCase() }}</span>
                                                <strong class="fg-entity-table__name">{{ tenant.slug }}</strong>
                                            </button>
                                        </td>
                                        <td role="cell">
                                            <span class="fg-record-table__label" aria-hidden="true">Dominio</span>
                                            <div class="fg-record-table__value">
                                                <a v-if="tenant.url" :href="tenant.url" target="_blank" rel="noopener noreferrer">{{ tenant.domain }} <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                                <span v-else class="fg-help">Sin dominio</span>
                                            </div>
                                        </td>
                                        <td role="cell">
                                            <span class="fg-record-table__label" aria-hidden="true">Base de datos</span>
                                            <div class="fg-record-table__value"><code>{{ tenant.database_name }}</code></div>
                                        </td>
                                        <td class="fg-record-table__state" role="cell">
                                            <span :class="['platform-status', `platform-status--${tenant.status}`]">{{ statusLabel(tenant.status) }}</span>
                                            <small v-if="tenant.status === 'provisioning' && tenant.status_reason" class="platform-provisioning-stage">{{ tenant.status_reason }}</small>
                                        </td>
                                        <td class="fg-record-table__actions" role="cell">
                                            <FgButton tone="secondary" class="fg-button--small" icon="fa-solid fa-sliders" :aria-label="`Configurar ${tenant.slug}`" @click="$emit('open', tenant)">Configurar</FgButton>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </template>
                    <template v-if="!loading && meta.last_page > 1" #footer>
                        <div class="platform-pagination">
                            <span>{{ meta.total }} clientes</span>
                            <div>
                                <button type="button" aria-label="Página anterior" :disabled="meta.current_page <= 1" @click="loadTenants(meta.current_page - 1)"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
                                <span>{{ meta.current_page }} / {{ meta.last_page }}</span>
                                <button type="button" aria-label="Página siguiente" :disabled="meta.current_page >= meta.last_page" @click="loadTenants(meta.current_page + 1)"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    </template>
                </RecordListSection>
            </div>
        </InitialLoadTransition>

        <div v-if="showCreate" class="platform-modal" role="dialog" aria-modal="true" aria-labelledby="createTenantTitle" @mousedown.self="closeCreateModal">
            <form class="platform-modal__dialog" @submit.prevent="createTenant">
                <header class="platform-modal__head">
                    <div class="platform-modal__title-wrap">
                        <span class="platform-modal__icon"><i class="fa-solid fa-building-circle-check"></i></span>
                        <div><span class="platform-eyebrow">Nuevo cliente</span><h2 id="createTenantTitle">Crear organización tenant</h2><p>Aprovisiona una base aislada, la empresa y su administrador.</p></div>
                    </div>
                    <button class="platform-icon-button" type="button" aria-label="Cerrar" :disabled="creating" @click="closeCreateModal"><i class="fa-solid fa-xmark"></i></button>
                </header>
                <div class="platform-modal__body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Subdominio <span class="platform-required" aria-hidden="true">*</span></label><div class="input-group"><input v-model.trim="form.slug" class="form-control" autocomplete="off" pattern="[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?" required maxlength="60" @input="normalizeSlug"><span class="input-group-text">.blapos.test</span></div><small class="platform-field-help">Solo minúsculas, números y guiones.</small></div>
                        <div class="col-md-6"><label class="form-label">Documento <span class="platform-required" aria-hidden="true">*</span></label><input v-model.trim="form.document_number" class="form-control" inputmode="numeric" autocomplete="off" required maxlength="20"></div>
                        <div class="col-md-6"><label class="form-label">Nombre comercial <span class="platform-required" aria-hidden="true">*</span></label><input v-model.trim="form.commercial_name" class="form-control" autocomplete="organization" required maxlength="180"></div>
                        <div class="col-md-6"><label class="form-label">Razón social <span class="platform-required" aria-hidden="true">*</span></label><input v-model.trim="form.legal_name" class="form-control" required maxlength="220"></div>
                    </div>
                    <div class="platform-modal__section">
                        <strong>Administrador inicial</strong>
                        <div class="row g-3 mt-0">
                            <div class="col-md-6"><label class="form-label">Nombre <span class="platform-required" aria-hidden="true">*</span></label><input v-model.trim="form.admin_name" class="form-control" autocomplete="name" required maxlength="150"></div>
                            <div class="col-md-6"><label class="form-label">Correo <span class="platform-required" aria-hidden="true">*</span></label><input v-model.trim="form.admin_email" class="form-control" type="email" autocomplete="email" required maxlength="190"></div>
                            <div class="col-md-6"><label class="form-label">Contraseña temporal <span class="platform-required" aria-hidden="true">*</span></label><input v-model="form.admin_password" class="form-control" type="password" autocomplete="new-password" minlength="12" required><small class="platform-field-help">Mínimo 12 caracteres, con mayúscula, minúscula, número y símbolo.</small></div>
                            <div class="col-md-6"><label class="form-label">Confirmar contraseña <span class="platform-required" aria-hidden="true">*</span></label><input v-model="form.admin_password_confirmation" class="form-control" type="password" autocomplete="new-password" minlength="12" required></div>
                        </div>
                    </div>
                </div>
                <footer class="platform-modal__footer">
                    <div><button class="btn platform-btn-subtle" type="button" :disabled="creating" @click="closeCreateModal">Cerrar</button><button class="btn platform-btn-primary platform-action-button text-white" :disabled="creating"><span v-if="creating" class="spinner-border spinner-border-sm"></span><i v-else class="fa-solid fa-wand-magic-sparkles"></i><span>{{ creating ? "Creando organización…" : "Crear cliente" }}</span></button></div>
                </footer>
            </form>
            <div v-if="creating" class="platform-provisioning-lock" role="status" aria-live="assertive">
                <span class="platform-provisioning-lock__spinner"></span>
                <strong>Preparando el nuevo cliente</strong>
                <p>{{ creatingStage }} Tiempo transcurrido: {{ creatingSeconds }} s.</p>
                <p>No envíes otra solicitud. Si se interrumpe la conexión, revisa el estado del cliente en el listado.</p>
            </div>
        </div>
    </section>
</template>

<script>
import api, {errorMessage} from "../api";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";

const emptyForm = () => ({slug: "", commercial_name: "", legal_name: "", document_number: "", admin_name: "", admin_email: "", admin_password: "", admin_password_confirmation: ""});

export default {
    mixins: [InitialPageMixin],
    components: {ResponsiveTable, FgButton, FgField, FgFilterActions, FgSelect, RecordListSection, RecordListStateRow, SearchInput},
    name: "TenantIndex",
    props: {apiBase: {type: String, required: true}},
    emits: ["open", "notify"],
    data() {
        return {
            tenants: [],
            counts: {total: 0, active: 0, inactive: 0, suspended: 0, provisioning: 0, provisioning_failed: 0, maintenance: 0},
            meta: {current_page: 1, last_page: 1, total: 0},
            filters: {search: "", status: ""},
            appliedFilters: {search: "", status: ""},
            statusOptions: [
                {code: "", label: "Todos los estados"},
                {code: "active", label: "Activos"},
                {code: "inactive", label: "Inactivos"},
                {code: "suspended", label: "Suspendidos"},
                {code: "maintenance", label: "Mantenimiento"},
                {code: "provisioning", label: "En preparación"},
                {code: "provisioning_failed", label: "Preparación fallida"}
            ],
            sortDirection: "asc",
            sortOptions: [{code: "asc", label: "Nombre A–Z"}, {code: "desc", label: "Nombre Z–A"}],
            listRequest: createLatestRequest(),
            loading: true,
            listError: "",
            requestedPage: 1,
            creating: false,
            creatingSeconds: 0,
            creatingStage: "Iniciando el entorno aislado.",
            creatingTimer: null,
            creatingStatusTimer: null,
            creatingStatusPending: false,
            showCreate: false,
            form: emptyForm()
        };
    },
    computed: {
        listTitle() {
            const search = this.appliedFilters.search;
            return search ? `Resultados de «${search}»` : "Clientes registrados";
        },
        hasAppliedFilters() {
            return Boolean(this.appliedFilters.search.trim() || this.appliedFilters.status);
        },
        countCards() {
            return [
                {code: "total", label: "Total", value: this.counts.total, filter: "", icon: "fa-solid fa-building"},
                {code: "active", label: "Activos", value: this.counts.active, filter: "active", icon: "fa-solid fa-circle-check"},
                {code: "inactive", label: "Inactivos", value: this.counts.inactive, filter: "inactive", icon: "fa-solid fa-circle-pause"},
                {code: "suspended", label: "Suspendidos", value: this.counts.suspended, filter: "suspended", icon: "fa-solid fa-shield-halved"}
            ];
        }
    },
    async mounted() { await this.loadInitialParams(() => this.loadTenants()); },
    beforeUnmount() {
        this.listRequest.cancel();
        window.clearInterval(this.creatingTimer);
        window.clearInterval(this.creatingStatusTimer);
        window.removeEventListener("beforeunload", this.preventUnload);
        document.body.classList.remove("platform-modal-open");
    },
    methods: {
        async loadTenants(page = 1) {
            const request = this.listRequest.start();
            this.loading = true;
            this.listError = "";
            this.requestedPage = page;
            this.tenants = [];
            this.meta = {current_page: 1, last_page: 1, total: 0};
            try {
                const {data} = await api.get(this.apiBase, {
                    params: {...this.appliedFilters, sort_direction: this.sortDirection, page, per_page: 20},
                    signal: request.signal
                });
                if(!request.current()) return;
                if(!Array.isArray(data?.data) || !data.meta) throw new Error("Invalid tenant list response");
                this.tenants = data.data;
                this.counts = data.counts || this.counts;
                this.meta = data.meta;
            } catch(error) {
                if(request.current()) this.listError = errorMessage(error, "Revisa tu conexión y vuelve a intentar la consulta.");
            } finally {
                if(request.current()) this.loading = false;
                this.listRequest.finish(request);
            }
        },
        searchTenants() {
            if(this.loading) return;
            this.appliedFilters = {search: this.filters.search.trim(), status: this.filters.status};
            return this.loadTenants(1);
        },
        async clearTenantFilters() {
            if(this.loading) return;
            this.filters = {search: "", status: ""};
            await this.searchTenants();
            this.$refs.tenantSearch?.focus();
        },
        changeSort(direction) {
            if(this.loading || direction === this.sortDirection || !this.sortOptions.some(option => option.code === direction)) return;
            this.sortDirection = direction;
            return this.loadTenants(1);
        },
        selectStatus(status) { this.filters.status = this.filters.status === status && status !== "" ? "" : status; },
        statusLabel(status) { return {active: "Activo", inactive: "Inactivo", suspended: "Suspendido", provisioning: "En preparación", provisioning_failed: "Preparación fallida", maintenance: "Mantenimiento"}[status] || status; },
        openCreateModal() { this.showCreate = true; document.body.classList.add("platform-modal-open"); },
        closeCreateModal() { if(this.creating) return; this.showCreate = false; document.body.classList.remove("platform-modal-open"); },
        normalizeSlug(event) { this.form.slug = event.target.value.toLowerCase().replace(/[^a-z0-9-]/g, "").replace(/-{2,}/g, "-"); },
        preventUnload(event) { event.preventDefault(); event.returnValue = ""; },
        async refreshCreatingStatus(slug) {

            if(!this.creating || this.creatingStatusPending) return;

            this.creatingStatusPending = true;

            try {

                const {data} = await api.get(this.apiBase, {params: {search: slug, per_page: 10}});
                const tenant = (data.data || []).find(item => item.slug === slug);

                if(tenant?.status === "provisioning") {

                    this.creatingStage = tenant.status_reason || "Preparando la base de datos.";

                } else if(tenant?.status === "active") {

                    this.creatingStage = "Finalizando la creación del cliente.";

                } else if(tenant?.status === "provisioning_failed") {

                    this.creatingStage = "No se pudo completar la preparación. Revisando el error.";

                }

            } catch(error) {

                // El seguimiento es auxiliar; la solicitud de creación conserva su propio resultado.

            } finally {

                this.creatingStatusPending = false;

            }

        },
        async createTenant() {

            if(this.creating) return;

            const slug = this.form.slug;

            this.creating = true;
            this.creatingSeconds = 0;
            this.creatingStage = "Iniciando el entorno aislado.";
            this.creatingTimer = window.setInterval(() => this.creatingSeconds++, 1000);
            this.creatingStatusTimer = window.setInterval(() => this.refreshCreatingStatus(slug), 10000);
            window.addEventListener("beforeunload", this.preventUnload);

            try {

                const {data} = await api.post(this.apiBase, this.form);
                this.$emit("notify", data.message);
                this.form = emptyForm();
                this.showCreate = false;
                await this.loadTenants(1);

            } catch(error) {

                let message = errorMessage(error, "No fue posible crear el cliente.");
                let noticeType = "danger";

                try {

                    const {data} = await api.get(this.apiBase, {
                        params: {search: slug, per_page: 10}
                    });
                    const tenant = (data.data || []).find(item => item.slug === slug);

                    if(tenant?.status === "active") {

                        message = "El cliente se creó correctamente. La respuesta inicial se interrumpió, pero el aprovisionamiento terminó.";
                        noticeType = "success";
                        this.form = emptyForm();
                        this.showCreate = false;

                    } else if(tenant?.status === "provisioning") {

                        message = "El cliente sigue en preparación. No vuelvas a crearlo; actualiza el listado para consultar su estado.";
                        noticeType = "warning";
                        this.form = emptyForm();
                        this.showCreate = false;

                    } else if(tenant?.status === "provisioning_failed") {

                        message = tenant.status_reason || message;

                    }

                } catch(lookupError) {

                    // Se conserva el error original si el listado tampoco responde.

                }

                this.$emit("notify", {
                    type: noticeType,
                    message
                });
                await this.loadTenants(1);

            } finally {

                this.creating = false;
                window.clearInterval(this.creatingTimer);
                window.clearInterval(this.creatingStatusTimer);
                this.creatingTimer = null;
                this.creatingStatusTimer = null;
                window.removeEventListener("beforeunload", this.preventUnload);

                if(!this.showCreate) document.body.classList.remove("platform-modal-open");

            }

        }
    }
};
</script>
