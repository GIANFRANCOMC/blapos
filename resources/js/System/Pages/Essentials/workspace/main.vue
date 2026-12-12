<template>
    <main class="fg-workspace" aria-label="Inicio">
        <InitialLoadTransition>
            <WorkspaceSkeleton v-if="loading" :show-favorites="Boolean(favoritesSettingsUrl)"/>
            <div v-else class="fg-workspace__content">
                <header class="fg-workspace__welcome">
                    <div class="fg-workspace__welcome-copy">
                        <h1>{{ firstName ? "Hola, " + firstName : "Inicio" }}</h1>
                    </div>
                    <button type="button" class="fg-button fg-button--secondary fg-workspace__search" @click="focusModuleSearch">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <span>Buscar módulos</span>
                    </button>
                </header>

                <p class="fg-sr-only" role="status">{{ refreshStatus }}</p>
                <section v-if="!loadError && pending.length" class="fg-workspace__pending" aria-labelledby="workspace-pending-title">
                    <header class="fg-workspace__pending-heading">
                        <h2 id="workspace-pending-title">Pendientes</h2>
                        <button type="button" class="fg-button fg-button--secondary fg-workspace__pending-refresh"
                                aria-label="Actualizar pendientes" :aria-disabled="refreshing" @click="refreshWorkOverview">
                            <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                            <span>{{ refreshing ? "Actualizando…" : "Actualizar" }}</span>
                        </button>
                    </header>

                    <p v-if="refreshError" class="fg-workspace__pending-error" role="alert">{{ refreshError }}</p>
                    <ul class="fg-workspace__pending-list" :aria-busy="refreshing">
                        <li v-for="queue in pending" :key="queue.key" class="fg-workspace__pending-row">
                            <span class="fg-workspace__overview-icon" aria-hidden="true">
                                <i :class="queue.icon"></i>
                            </span>
                            <div class="fg-workspace__pending-copy">
                                <h3>{{ queue.label }}</h3>
                                <p v-if="queue.description">{{ queue.description }}</p>
                            </div>
                            <span class="fg-badge fg-workspace__pending-state" :class="queue.badgeClass">
                                {{ queue.badgeLabel }}
                            </span>
                            <a class="fg-link fg-workspace__pending-action" :href="queue.url"
                               :aria-label="`${queue.action}: ${queue.label}`">{{ queue.action }}</a>
                        </li>
                    </ul>
                </section>

                <section v-if="loadError" class="fg-workspace__empty">
                    <p role="alert">{{ loadError }}</p>
                    <button type="button" class="fg-button fg-button--secondary" @click="loadWorkspace">Reintentar</button>
                    <a v-if="favoritesSettingsUrl" :href="favoritesSettingsUrl" class="fg-link">Mis favoritos</a>
                </section>
                <div v-else class="fg-workspace__layout">
                    <div class="fg-workspace__main">
                        <section class="fg-workspace__section" aria-labelledby="workspace-popular-title">
                            <header class="fg-workspace__section-heading">
                                <h2 id="workspace-popular-title">Accesos frecuentes</h2>
                            </header>

                            <nav v-if="actions.length" class="fg-workspace__links" aria-labelledby="workspace-popular-title">
                                <a v-for="item in actions" :key="item.id" :href="item.url" class="fg-workspace__link">
                                    <FgNavigationIcon class="fg-workspace__link-icon" :navigation-id="item.id" :icon="item.icon"/>
                                    <span class="fg-workspace__link-copy">
                                        <strong>{{ item.label }}</strong>
                                        <small v-if="item.description">{{ item.description }}</small>
                                    </span>
                                    <span class="fg-workspace__link-arrow" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
                                </a>
                            </nav>
                            <FgEmptyState v-else illustration="operations" title="No hay módulos disponibles para tu perfil"/>
                        </section>

                        <section v-if="favoritesSettingsUrl" class="fg-workspace__favorites" aria-labelledby="workspace-favorites-title">
                            <h2 id="workspace-favorites-title" class="fg-workspace__favorites-heading">Mis favoritos</h2>
                            <ul v-if="favoriteItems.length" class="fg-workspace__favorites-list">
                                <li v-for="item in favoriteItems" :key="item.url">
                                    <a class="fg-workspace__favorite" :href="item.url">
                                        <FgNavigationIcon class="fg-workspace__favorite-icon" :navigation-id="item.id" :icon="item.icon"/>
                                        <span>{{ item.label }}</span>
                                    </a>
                                </li>
                            </ul>
                            <FgEmptyState v-else illustration="activity" title="Aún no tienes favoritos"/>
                            <a :href="favoritesSettingsUrl" class="fg-link fg-workspace__favorites-config" aria-label="Configurar mis favoritos">
                                {{ favoriteItems.length ? "Configurar" : "Configurar mis favoritos" }}
                            </a>
                        </section>
                    </div>

                    <aside class="fg-workspace__aside" aria-label="Recursos, empresa y ayuda">
                        <section v-if="resources.length" class="fg-workspace__panel fg-workspace__context fg-workspace__resources" aria-labelledby="workspace-resources-title">
                            <h2 id="workspace-resources-title">Recursos de trabajo</h2>
                            <ul class="fg-workspace__resource-list" :aria-busy="refreshing">
                                <li v-for="resource in resources" :key="resource.key">
                                    <a class="fg-workspace__resource-link" :href="resource.url"
                                       :aria-label="`${resource.label}. ${resource.action}`">
                                        <span class="fg-workspace__overview-icon" aria-hidden="true">
                                            <i :class="resource.icon"></i>
                                        </span>
                                        <div class="fg-workspace__resource-copy">
                                            <h3>{{ resource.label }}</h3>
                                            <ul v-if="resource.items?.length" class="fg-workspace__resource-samples">
                                                <li v-for="item in resource.items" :key="item.id">
                                                    {{ item.name }}<span v-if="item.context"> · {{ item.context }}</span>
                                                </li>
                                            </ul>
                                        </div>
                                        <i class="fa-solid fa-chevron-right fg-workspace__resource-chevron" aria-hidden="true"></i>
                                    </a>
                                </li>
                            </ul>
                        </section>
                        <CompanyCard :company="company" :support="support"/>
                    </aside>
                </div>
            </div>
        </InitialLoadTransition>
    </main>
</template>

<script>
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import FgNavigationIcon from "@System/Components/Layout/FgNavigationIcon.vue";
import * as Requests from "@System/Helpers/Requests.js";
import {getFavoriteGroups} from "@System/Layout/Menu.js";

const queueStates = new Map([
    ["pending", {badgeLabel: "Requiere atención", badgeClass: "fg-badge--warning"}],
    ["clear", {badgeLabel: "Al día", badgeClass: "fg-badge--success"}],
    ["unavailable", {badgeLabel: "Sin confirmar", badgeClass: "fg-workspace__pending-state--unavailable"}]
]);

export default {
    components: {InitialLoadTransition, FgEmptyState, FgNavigationIcon},
    data() {
        return {
            firstName: "",
            actions: [],
            company: {},
            support: {},
            favoritesSettingsUrl: document.querySelector("[data-fg-favorites-settings]")?.getAttribute("href") || "",
            favoriteItems: [],
            pending: [],
            resources: [],
            loading: true,
            refreshing: false,
            refreshStatus: "",
            refreshError: "",
            loadError: ""
        };
    },
    mounted() {
        if(this.favoritesSettingsUrl) {
            this.favoriteItems = getFavoriteGroups(window.sections, window.preferences)
                .flatMap(group => group.items)
                .filter(item => item.url && item.url !== "#")
                .slice(0, 3);
        }

        this.loadWorkspace();
    },
    methods: {
        focusModuleSearch() {
            document.getElementById("brNavbarSearchInput")?.focus();
        },
        requestWorkspace() {
            return Requests.get({route: document.getElementById("app").dataset.endpoint});
        },
        applyWorkOverview(data) {
            this.pending = (Array.isArray(data.pending) ? data.pending : [])
                .map(queue => ({...queue, ...(queueStates.get(queue.state) || queueStates.get("unavailable"))}));
            this.resources = Array.isArray(data.resources) ? data.resources : [];
        },
        async refreshWorkOverview() {
            if(this.loading || this.refreshing) return;

            this.refreshing = true;
            this.refreshError = "";
            this.refreshStatus = "Actualizando pendientes y recursos…";

            try {
                const result = await this.requestWorkspace();

                if(!result.bool || !Array.isArray(result.data?.pending) || !Array.isArray(result.data?.resources)) {
                    throw new Error("La consulta de pendientes y recursos está incompleta.");
                }

                this.applyWorkOverview(result.data);
                this.refreshStatus = "Pendientes y recursos actualizados.";
            } catch {
                this.refreshError = "No se pudieron actualizar los pendientes y recursos. Se conserva la consulta anterior.";
                this.refreshStatus = "";
            } finally {
                this.refreshing = false;
            }
        },
        async loadWorkspace() {
            this.loading = true;
            this.loadError = "";

            try {
                const result = await this.requestWorkspace();

                if(!result.bool || !result.data?.company) {
                    this.loadError = result.data?.msg || "No se pudo cargar Inicio.";
                    return;
                }

                this.firstName = result.data.first_name || "";
                this.actions = (result.data.actions || []).filter(item => item.url && item.url !== "#");
                this.company = result.data.company;
                this.support = result.data.support || {};
                this.applyWorkOverview(result.data);
            } catch {
                this.loadError = "No se pudo cargar Inicio.";
            } finally {
                this.loading = false;
            }
        }
    }
};
</script>
