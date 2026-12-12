<template>
    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading"/>
        <div v-else class="fg-page-content">
    <main class="fg-guest-home">
        <section class="fg-guest-hero">
            <div class="fg-guest-container fg-guest-hero__grid">
                <div class="fg-guest-hero__content">
                    <p class="fg-guest-eyebrow">Catálogo público</p>
                    <h1>{{ companyName }}</h1>
                    <p>{{ companyDescription }}</p>
                    <div class="fg-guest-hero__actions">
                        <a v-if="whatsappNumber" class="fg-guest-btn fg-guest-btn-primary" :href="whatsappUrl" target="_blank" rel="noopener noreferrer">
                            <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                            <span>Consultar por WhatsApp</span>
                        </a>
                        <a class="fg-guest-btn fg-guest-btn-secondary" href="#catalogo">
                            <GuestNavigationIcon name="catalog"/>
                            <span>Ver catálogo</span>
                        </a>
                    </div>
                </div>
                <div class="fg-guest-hero__brand" aria-hidden="true">
                    <img :src="companyLogo" :alt="companyName">
                </div>
            </div>
        </section>

        <section id="catalogo" class="fg-guest-section" aria-labelledby="guestCatalogHeading">
            <div class="fg-guest-container">
                <div class="fg-guest-section__header">
                    <div>
                        <p class="fg-guest-eyebrow">Disponible para clientes</p>
                        <h2 id="guestCatalogHeading" ref="catalogHeading" tabindex="-1">Productos, servicios y membresías</h2>
                    </div>
                    <div v-if="catalogLoaded" class="fg-guest-catalog-count" role="status">
                        <strong>{{ formatCount(selectedCategoryCount) }}</strong>
                        <span>{{ selectedCategoryCount === 1 ? "artículo" : "artículos" }}</span>
                    </div>
                </div>

                <div class="fg-guest-categories" v-if="categoryOptions.length > 1 || selectedCategory !== 'all'">
                    <button
                        v-for="category in categoryOptions"
                        :key="category.code"
                        type="button"
                        :class="['fg-guest-category', {'is-active': selectedCategory === category.code}]"
                        :aria-pressed="selectedCategory === category.code"
                        @click="selectCategory(category.code)">
                        <span>{{ category.label }}</span>
                        <strong>{{ formatCount(category.count) }}</strong>
                    </button>
                </div>

                <div class="fg-guest-catalog" v-if="!catalogLoading && !catalogError && items.length > 0">
                    <article class="fg-guest-item" v-for="item in items" :key="item.id">
                        <div class="fg-guest-item__top">
                            <span :class="['fg-guest-item__type', `is-${item.type}`]">{{ item.formatted_type }}</span>
                            <span v-if="item.formatted_duration" class="fg-guest-item__duration">{{ item.formatted_duration }}</span>
                        </div>
                        <h3>{{ item.name }}</h3>
                        <p>{{ item.description || "Consulta más información con nuestro equipo de atención." }}</p>
                        <div class="fg-guest-item__footer">
                            <strong v-if="hasVisiblePrice(item)">{{ priceLabel(item) }}</strong>
                            <span v-else class="fg-guest-item__hidden-price">
                                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                Precio a consultar
                            </span>
                            <a v-if="whatsappNumber" :href="itemWhatsappUrl(item)" class="fg-guest-item__link" target="_blank" rel="noopener noreferrer" :aria-label="`Consultar ${item.name} por WhatsApp`">
                                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                </div>

                <div v-else class="fg-guest-empty">
                    <FgListLoading v-if="catalogLoading" label="Cargando catálogo público…"/>
                    <FgEmptyState v-else-if="catalogError" state="error"
                        title="No pudimos cargar el catálogo"
                        description="Vuelve a intentar la consulta.">
                        <FgButton tone="secondary" @click="loadCatalog()">Volver a intentar</FgButton>
                    </FgEmptyState>
                    <FgEmptyState v-else-if="catalogCursor" illustration="catalog"
                        title="No quedan artículos en esta página"
                        description="Vuelve al inicio del listado para continuar."/>
                    <FgEmptyState v-else-if="selectedCategory !== 'all'" illustration="search"
                        title="No hay artículos en esta categoría"
                        description="Selecciona otra categoría para seguir explorando el catálogo."/>
                    <FgEmptyState v-else illustration="catalog"
                        title="Aún no hay artículos publicados"
                        description="Aquí podrás consultar los productos, servicios y membresías que publique la empresa."/>
                </div>
                <nav v-if="!catalogLoading && showCatalogNavigation" class="fg-guest-catalog-pagination" aria-label="Paginación del catálogo">
                    <FgButton v-if="catalogError || !items.length" tone="secondary" @click="navigateCatalog(null)">Volver al inicio</FgButton>
                    <template v-else>
                        <FgButton tone="secondary" :disabled="!options.items.previous_cursor" @click="navigateCatalog(options.items.previous_cursor)">Anterior</FgButton>
                        <FgButton tone="secondary" :disabled="!options.items.next_cursor" @click="navigateCatalog(options.items.next_cursor)">Siguiente</FgButton>
                    </template>
                </nav>
            </div>
        </section>

        <section class="fg-guest-section fg-guest-section--contact">
            <div class="fg-guest-container fg-guest-contact">
                <div>
                    <p class="fg-guest-eyebrow">Contacto</p>
                    <h2>Conecta con {{ companyName }}</h2>
                    <p>Usa los canales oficiales para resolver dudas antes de comprar o visitar una sede.</p>
                </div>
                <div class="fg-guest-contact__grid">
                    <a v-if="company.telephone" :href="`tel:${company.telephone}`">
                        <i class="fa-solid fa-phone" aria-hidden="true"></i>
                        <span>{{ company.telephone }}</span>
                    </a>
                    <a v-if="company.email" :href="`mailto:${company.email}`">
                        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                        <span>{{ company.email }}</span>
                    </a>
                    <span v-if="company.address">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <span>{{ company.address }}</span>
                    </span>
                </div>
            </div>
        </section>
    </main>
        </div>
    </InitialLoadTransition>
</template>

<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import GuestNavigationIcon from "../../Components/GuestNavigationIcon.vue";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import * as Constants from "../../Helpers/Constants.js";
import * as Requests from "../../Helpers/Requests.js";
import {getAsset, isDefined} from "../../Helpers/Utils.js";
import {separatorNumber} from "@/Shared/Numbers.js";

export default {
    components: {FgButton, FgEmptyState, FgListLoading, GuestNavigationIcon},
    mixins: [InitialPageMixin],
    data() {
        return {
            selectedCategory: "all",
            catalogCursor: null,
            catalogRequest: createLatestRequest(),
            catalogLoaded: false,
            catalogLoading: false,
            catalogError: false,
            options: {
                company: {records: []},
                items: {records: [], total: 0, next_cursor: null, previous_cursor: null},
                categories: {records: []}
            },
            config: {
                ...Constants.generalConfig,
                entity: {
                    ...Requests.config({entity: "home"})
                }
            }
        };
    },
    async mounted() {
        await this.loadInitialParams(() => this.loadCatalog());
    },
    beforeUnmount() {
        this.catalogRequest.cancel();
    },
    methods: {
        async loadCatalog(cursor = this.catalogCursor) {
            const ticket = this.catalogRequest.start();
            this.catalogCursor = cursor;
            this.catalogLoading = true;
            this.catalogError = false;
            try {
                const result = await Requests.get({
                    route: this.config.entity.routes.initParams,
                    data: {
                        page: "main",
                        ...(this.selectedCategory === "all" ? {} : {category_id: this.selectedCategory}),
                        ...(cursor ? {cursor} : {})
                    },
                    signal: ticket.signal
                });
                if(!ticket.current()) return;

                const config = result.data?.config;
                if(!Requests.valid({result}) || !Array.isArray(config?.items?.records)) {
                    this.catalogError = true;
                    return;
                }

                this.options.company = config.company || {records: []};
                this.options.items = config.items;
                this.options.categories = config.categories || {records: []};
                this.catalogLoaded = true;
            } catch {
                if(ticket.current()) this.catalogError = true;
            } finally {
                if(ticket.current()) {
                    this.catalogLoading = false;
                    this.catalogRequest.finish(ticket);
                }
            }
        },
        selectCategory(category) {
            if(this.selectedCategory === category) return;

            this.selectedCategory = category;
            return this.loadCatalog(null);
        },
        navigateCatalog(cursor) {
            const heading = this.$refs.catalogHeading;
            heading?.focus({preventScroll: true});
            heading?.scrollIntoView({block: "start", behavior: "instant"});
            return this.loadCatalog(cursor);
        },
        formatCount(count) {
            return separatorNumber(count, 0, "es-PE");
        },
        hasVisiblePrice(item) {
            return item?.see_my_web_price && isDefined({value: item?.price}) && isDefined({value: item?.currency?.sign});
        },
        priceLabel(item) {
            return `${item.currency.sign} ${separatorNumber(item.price)}`;
        },
        itemWhatsappUrl(item) {
            const message = `Hola, quiero información sobre ${item.name}.`;
            return `https://wa.me/${this.whatsappNumber}?text=${encodeURIComponent(message)}`;
        }
    },
    computed: {
        company() {
            return this.options.company?.records?.[0] || this.config.essential.company || {};
        },
        companyName() {
            return this.company.commercial_name || this.company.legal_name || "Catálogo";
        },
        companyDescription() {
            return this.company.description || this.company.tagline || "Explora la información pública disponible para clientes.";
        },
        whatsappNumber() {
            return String(this.company.whatsapp || "").replace(/\D/g, "");
        },
        companyLogo() {
            const logo = this.company.combinationmark || this.company.logotype || this.company.logomark;

            return logo
                ? getAsset(logo, {type: "storage"})
                : getAsset(this.config.essential.ownerApp?.assets?.img?.combinationmark, {type: "none", back: 1});
        },
        whatsappUrl() {
            return `https://wa.me/${this.whatsappNumber}?text=${encodeURIComponent(`Hola, quiero información de ${this.companyName}.`)}`;
        },
        items() {
            return this.options.items?.records || [];
        },
        categories() {
            return this.options.categories?.records || [];
        },
        categoryOptions() {
            const options = this.categories.map(category => ({
                code: category.id,
                label: category.name,
                count: category.public_items_count
            })).filter(category => category.count > 0 || category.code === this.selectedCategory);

            return [
                {code: "all", label: "Todo", count: this.options.items.total},
                ...options
            ];
        },
        selectedCategoryCount() {
            return this.categoryOptions.find(category => category.code === this.selectedCategory)?.count ?? 0;
        },
        showCatalogNavigation() {
            if(this.catalogError || !this.items.length) return Boolean(this.catalogCursor);

            return Boolean(this.options.items.previous_cursor || this.options.items.next_cursor);
        }
    }
};
</script>
