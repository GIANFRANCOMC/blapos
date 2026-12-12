<template>
    <div class="platform-app">
        <header class="platform-nav">
            <div class="platform-nav__inner">
                <button class="platform-brand platform-reset-button" type="button" @click="openList">
                    <img class="platform-brand__logo" :src="config.brandLogo" alt="Blapos">
                </button>
                <div ref="userMenu" class="platform-user-menu">
                    <button class="platform-user-menu__trigger" type="button" :aria-expanded="showUserMenu" @click="showUserMenu = !showUserMenu">
                        <span>{{ currentUser.name }}</span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                    </button>
                    <div v-if="showUserMenu" class="platform-user-menu__dropdown">
                        <div class="platform-user-menu__identity"><strong>{{ currentUser.name }}</strong><small>{{ currentUser.email }}</small></div>
                        <button type="button" @click="openProfile"><PlatformNavigationIcon name="profile"/><span>Mi perfil</span></button>
                        <button class="is-danger" type="button" :disabled="loggingOut" @click="logout"><i class="fa-solid fa-arrow-right-from-bracket"></i><span>Cerrar sesión</span></button>
                    </div>
                </div>
            </div>
        </header>

        <nav v-if="config.routes.httpErrors" class="platform-sections" aria-label="Secciones de Platform">
            <a :href="config.routes.tenants" :aria-current="section === 'tenants' ? 'page' : undefined" @click="navigateSection($event, 'tenants')">
                <span class="platform-sections__icon"><PlatformNavigationIcon name="tenants"/></span>
                <span>Clientes</span>
            </a>
            <a :href="config.routes.httpErrors" :aria-current="section === 'httpErrors' ? 'page' : undefined" @click="navigateSection($event, 'httpErrors')">
                <span class="platform-sections__icon"><PlatformNavigationIcon name="httpErrors"/></span>
                <span>Errores HTTP</span>
            </a>
        </nav>

        <div v-if="notice.message" :class="['platform-notice', `is-${notice.type}`]" role="status">
            <i :class="notice.type === 'success' ? 'fa-solid fa-circle-check' : 'fa-solid fa-circle-exclamation'"></i>
            <span>{{ notice.message }}</span>
            <button type="button" aria-label="Cerrar aviso" @click="notice.message = ''"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>

        <main ref="content" class="platform-main" tabindex="-1">
            <HttpErrorIndex
                v-if="section === 'httpErrors'"
                :key="errorPageKey"
                :api-base="config.routes.httpErrorApi"
                :tenant-error-api="config.routes.httpErrorTenantApi"
                :tenant-options-api="config.routes.httpErrorTenantOptions"
                :page-url="config.routes.httpErrors"
                :login-url="config.routes.login"
                :initial-context="activeErrorContext"
                :profile-open="showProfile"
                :validation="config.validation"
                @notify="showNotice"/>
            <TenantDetail
                v-else-if="tenantId"
                :key="tenantId"
                :tenant-id="tenantId"
                :api-base="config.routes.tenantApi"
                :can-view-errors="Boolean(config.routes.httpErrors)"
                :validation="config.validation"
                @back="openList"
                @errors="openErrors"
                @notify="showNotice"/>
            <TenantIndex
                v-else
                :api-base="config.routes.tenantApi"
                :validation="config.validation"
                @open="openTenant"
                @notify="showNotice"/>
        </main>

        <div v-if="showProfile" class="platform-modal" role="dialog" aria-modal="true" aria-labelledby="platformProfileTitle" @mousedown.self="closeProfile">
            <form ref="profileEditor" class="platform-modal__dialog platform-modal__dialog--compact" novalidate @submit.prevent="saveProfile">
                <header class="platform-modal__head">
                    <div class="platform-modal__title-wrap">
                        <span class="platform-modal__icon"><PlatformNavigationIcon name="profile"/></span>
                        <div><span class="platform-eyebrow">Cuenta</span><h2 id="platformProfileTitle">Mi perfil</h2><p>Actualiza tus datos de acceso a la administración.</p></div>
                    </div>
                    <button class="platform-icon-button" type="button" aria-label="Cerrar" :disabled="savingProfile" @click="closeProfile"><i class="fa-solid fa-xmark"></i></button>
                </header>
                <div class="platform-modal__body">
                    <div class="row g-3">
                        <PlatformFormField v-model="profileForm.name" class="col-12" v-bind="profileField('name')" autocomplete="name"/>
                        <PlatformFormField v-model="profileForm.email" class="col-12" v-bind="profileField('email')" type="email" autocomplete="email"/>
                        <PlatformFormField v-model="profileForm.current_password" class="col-12" v-bind="profileField('current_password')" type="password" autocomplete="current-password"/>
                    </div>
                    <div class="platform-modal__section">
                        <strong>Cambiar contraseña <small class="platform-optional">Opcional</small></strong>
                        <div class="row g-3 mt-0">
                            <PlatformFormField v-model="profileForm.password" class="col-12" v-bind="profileField('password')" :help="passwordHelp(profileValidation.fields.password)" type="password" autocomplete="new-password"/>
                            <PlatformFormField v-model="profileForm.password_confirmation" class="col-12" v-bind="profileField('password_confirmation')" type="password" autocomplete="new-password"/>
                        </div>
                    </div>
                </div>
                <p v-if="!profileValidation.ready" class="fg-error px-4" role="alert">{{ profileValidation.error }}</p>
                <footer class="platform-modal__footer">
                    <div><button class="btn platform-btn-subtle" type="button" :disabled="savingProfile" @click="closeProfile">Cerrar</button><button class="btn platform-btn-primary" :disabled="savingProfile || !profileValidation.ready"><span v-if="savingProfile" class="spinner-border spinner-border-sm me-1"></span>{{ savingProfile ? "Guardando…" : "Guardar cambios" }}</button></div>
                </footer>
            </form>
        </div>
    </div>
</template>

<script>
import api, {errorMessage} from "./api";
import TenantDetail from "./pages/TenantDetail.vue";
import TenantIndex from "./pages/TenantIndex.vue";
import HttpErrorIndex from "./pages/HttpErrorIndex.vue";
import PlatformFormField from "./components/PlatformFormField.vue";
import PlatformNavigationIcon from "./components/PlatformNavigationIcon.vue";
import {passwordHelp, platformFieldProps, platformProjection, platformServerErrors, platformValidation, platformValidationDialog} from "./formValidation.js";
import {centralErrorContext, emptyErrorFilters, errorLocationState, errorLocationUrl, resolvePlatformPage} from "./httpErrors.js";

export default {
    name: "PlatformApp",
    components: {TenantDetail, TenantIndex, HttpErrorIndex, PlatformFormField, PlatformNavigationIcon},
    props: {
        config: {type: Object, required: true}
    },
    data() {
        const location = resolvePlatformPage(window.location.pathname, this.config.routes);
        return {
            tenantId: location.tenantId,
            section: location.section,
            errorPageKey: 0,
            activeErrorContext: errorLocationState({search: window.location.search, state: window.history.state}, this.config.initialErrorContext).context,
            currentUser: {...this.config.user},
            showUserMenu: false,
            showProfile: false,
            savingProfile: false,
            profileForm: this.emptyProfileForm(),
            profileErrors: {},
            loggingOut: false,
            notice: {type: "success", message: ""},
            noticeTimer: null
        };
    },
    computed: {
        profileValidation() { return platformProjection(this.config.validation?.profile, "profile", this.profileForm); }
    },
    mounted() {
        window.addEventListener("popstate", this.syncLocation);
        document.addEventListener("click", this.closeUserMenuOutside);
        this.updateTitle();
    },
    beforeUnmount() {
        window.removeEventListener("popstate", this.syncLocation);
        document.removeEventListener("click", this.closeUserMenuOutside);
        window.clearTimeout(this.noticeTimer);
        document.body.classList.remove("platform-modal-open");
    },
    methods: {
        passwordHelp,
        profileField(name) { return platformFieldProps(this.profileValidation, "profile", name, this.profileErrors); },
        emptyProfileForm() {
            return {name: this.config.user?.name || "", email: this.config.user?.email || "", current_password: "", password: "", password_confirmation: ""};
        },
        syncLocation() {
            const location = resolvePlatformPage(window.location.pathname, this.config.routes);
            this.section = location.section;
            this.tenantId = location.tenantId;
            this.errorPageKey++;
            this.activeErrorContext = errorLocationState({search: window.location.search, state: window.history.state}, this.config.initialErrorContext).context;
            this.updateTitle();
        },
        updateTitle() { document.title = `${this.section === "httpErrors" ? "Errores HTTP" : "Clientes"} | Blapos`; },
        navigateSection(event, section) {
            if(event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0) return;
            event.preventDefault();
            if(section === "httpErrors") { if(this.section !== section) this.openErrors(); }
            else this.openList();
        },
        openList() {
            if(window.location.href !== new URL(this.config.routes.tenants, window.location.href).href) {
                window.history.pushState({}, "", this.config.routes.tenants);
            }
            this.section = "tenants";
            this.tenantId = null;
            this.updateTitle();
        },
        openTenant(tenant) {
            const url = `${this.config.routes.tenants}/${tenant.id}`;
            window.history.pushState({}, "", url);
            this.section = "tenants";
            this.tenantId = tenant.id;
            this.updateTitle();
        },
        openErrors(tenant = null) {
            const context = tenant ? {type: "tenant", id: tenant.id, label: tenant.slug, status: tenant.status} : centralErrorContext();
            const url = errorLocationUrl(this.config.routes.httpErrors, context, emptyErrorFilters(), null, window.location.href);
            window.history.pushState({httpErrorContext: context}, "", url);
            this.tenantId = null;
            this.section = "httpErrors";
            this.activeErrorContext = context;
            this.errorPageKey++;
            this.updateTitle();
            this.$nextTick(() => { this.$refs.content?.focus({preventScroll: true}); window.scrollTo(0, 0); });
        },
        closeUserMenuOutside(event) {
            if(this.showUserMenu && !this.$refs.userMenu?.contains(event.target)) this.showUserMenu = false;
        },
        openProfile() {
            this.profileForm = {name: this.currentUser.name, email: this.currentUser.email, current_password: "", password: "", password_confirmation: ""};
            this.profileErrors = {};
            this.showUserMenu = false;
            this.showProfile = true;
            document.body.classList.add("platform-modal-open");
        },
        closeProfile() {
            if(this.savingProfile) return;
            this.showProfile = false;
            document.body.classList.remove("platform-modal-open");
        },
        async saveProfile() {
            if(this.savingProfile) return;
            const checked = platformValidation(this.config.validation?.profile, "profile", this.profileForm);
            if(!checked.available) return;
            this.profileErrors = checked.errors;
            if(Object.keys(this.profileErrors).length) return this.showProfileErrors();
            this.savingProfile = true;
            try {
                const {data} = await api.patch(this.config.routes.profile, checked.payload);
                this.currentUser = {...data.data};
                this.showProfile = false;
                document.body.classList.remove("platform-modal-open");
                this.showNotice(data.message);
            } catch(error) {
                this.profileErrors = platformServerErrors(error, "profile");
                if(!Object.keys(this.profileErrors).length) this.showNotice({type: "danger", message: errorMessage(error, "No fue posible actualizar el perfil.")});
            } finally {
                this.savingProfile = false;
            }
            if(Object.keys(this.profileErrors).length) await this.showProfileErrors();
        },
        async showProfileErrors() {
            await this.$nextTick();
            await platformValidationDialog(this.$refs.profileEditor, this.profileErrors, "profile");
        },
        showNotice(payload) {
            window.clearTimeout(this.noticeTimer);
            this.notice = typeof payload === "string"
                ? {type: "success", message: payload}
                : {type: payload.type || "success", message: payload.message};
            this.noticeTimer = window.setTimeout(() => { this.notice.message = ""; }, 6000);
        },
        async logout() {
            if(this.loggingOut || !window.confirm("¿Deseas cerrar la sesión de administración?")) return;

            this.showUserMenu = false;
            this.loggingOut = true;
            try {
                await api.post(this.config.routes.logout);
                window.location.assign(this.config.routes.login);
            } catch(error) {
                this.showNotice({type: "danger", message: errorMessage(error, "No fue posible cerrar la sesión.")});
                this.loggingOut = false;
            }
        }
    }
};
</script>
