<template>
    <main class="fg-account-page" aria-labelledby="account-title">
        <header class="fg-page-header fg-account-page__hero">
            <div>
                <h1 id="account-title" class="fg-title">Mi cuenta</h1>
                <p class="fg-help">Actualiza tus datos de contacto y consulta tu perfil de acceso.</p>
            </div>
            <div v-if="!loadError" class="fg-page-header__actions">
                <FgButton type="submit" form="fg-account-data-form" :disabled="loading || confirming || !validation.ready" :loading="saving">
                    {{ saving ? 'Guardando cambios…' : 'Guardar cambios' }}
                </FgButton>
            </div>
        </header>

        <InitialLoadTransition>
            <AccountSkeleton v-if="loading"/>
            <div v-else-if="loadError" class="fg-account-page__load-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span>{{ loadError }}</span>
                <button type="button" class="fg-button fg-button--secondary" @click="loadAccount">Reintentar</button>
            </div>

            <div v-else class="fg-account-page__layout">
                <form id="fg-account-data-form" class="fg-account-page__panel" aria-labelledby="account-personal-title" novalidate @submit.prevent="saveAccount">
                    <h2 id="account-personal-title" class="fg-section-title">Datos personales</h2>
                    <div v-if="!validation.ready" class="fg-notice fg-notice--danger" role="alert">
                        <p>{{ validation.error }}</p><FgButton tone="secondary" @click="loadAccount">Reintentar</FgButton>
                    </div>

                    <div class="fg-account-page__fields">
                        <div class="fg-account-page__field">
                            <InputText data-validation-field="email" v-model="form.email" input-type="email" title="Correo electrónico" v-bind="validation.fields.email.attrs" :disabled="saving || !validation.ready" :has-text-bottom="true" :text-bottom-info="errors.email || []"/>
                        </div>
                        <div class="fg-account-page__field">
                            <InputText data-validation-field="phone_number" v-model="form.phone_number" title="Celular" v-bind="validation.fields.phone_number.attrs" placeholder="Sin información" :disabled="saving || !validation.ready" :has-text-bottom="true" :text-bottom-info="errors.phone_number || []"/>
                        </div>
                        <div class="fg-account-page__field">
                            <InputSelect data-validation-field="gender" v-model="form.gender" title="Género" :options="genderOptions" default-option-label="Sin especificar" :disabled="saving || !validation.ready" :has-text-bottom="true" :text-bottom-info="errors.gender || []"/>
                        </div>
                        <div class="fg-account-page__field">
                            <InputDate data-validation-field="birthdate" v-model="form.birthdate" title="Fecha de nacimiento" :max="validation.fields.birthdate.attrs.max" :disabled="saving || !validation.ready" :has-text-bottom="true" :text-bottom-info="errors.birthdate || []"/>
                        </div>
                    </div>

                    <div class="fg-account-page__scope">
                        <p class="fg-section-title">Alcance de la edición</p>
                        <p>El nombre, documento y perfil de acceso se gestionan desde Colaboradores.</p>
                    </div>
                </form>

                <aside class="fg-account-page__aside" aria-label="Identidad de la empresa y del usuario">
                    <AccountUserCard :account="account"/>
                    <AccountCompanyCard :company="company"/>
                </aside>
            </div>
        </InitialLoadTransition>
    </main>
</template>

<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import * as Requests from "@System/Helpers/Requests.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";
import {validateForm} from "@System/Helpers/ValidationHelpers.js";
import {projectFormValidationContract} from "@/Shared/FormValidationContract.js";
import {normalizeValidationErrors} from "@/Shared/ValidationFeedback.js";
import AccountSkeleton from "./AccountSkeleton.vue";
import AccountCompanyCard from "./AccountCompanyCard.vue";
import AccountUserCard from "./AccountUserCard.vue";

const emptyForm = () => ({email: "", phone_number: "", gender: "", birthdate: ""});
const expectedFields = Object.keys(emptyForm());
const genderLabels = {male: "Masculino", female: "Femenino", other: "Otro"};
const fieldLabels = {email: "Correo electrónico", phone_number: "Celular", gender: "Género", birthdate: "Fecha de nacimiento"};

export default {
    components: {FgButton, InitialLoadTransition, AccountSkeleton, AccountCompanyCard, AccountUserCard},
    data() {
        return {
            account: null,
            company: {},
            form: emptyForm(),
            validationContract: null,
            errors: {},
            loading: true,
            saving: false,
            confirming: false,
            loadError: ""
        };
    },
    computed: {
        validation() {
            return projectFormValidationContract({contract: this.validationContract, expectedFields, values: this.form});
        },
        genderOptions() {
            return (this.validationContract?.fields?.gender?.allowedValues || []).map(code => ({code, label: genderLabels[code] || "No especificado"}));
        }
    },
    mounted() {
        this.loadAccount();
    },
    methods: {
        async loadAccount() {
            this.loading = true;
            this.loadError = "";

            try {
                const result = await Requests.get({route: document.getElementById("app").dataset.endpoint});

                if(!result.bool || !result.data?.account) {
                    this.loadError = result.data?.msg || "No fue posible cargar los datos de tu cuenta.";
                    return;
                }

                const initialLoad = !this.account;
                this.account = result.data.account;
                this.company = result.data.company || {};
                this.validationContract = result.data.validation;
                if(initialLoad) this.fillForm(this.account);
            } catch(error) {
                this.loadError = "No fue posible cargar los datos de tu cuenta.";
            } finally {
                this.loading = false;
            }
        },
        fillForm(account) {
            this.form = {
                email: account.email || "",
                phone_number: account.phone_number || "",
                gender: account.gender || "",
                birthdate: account.birthdate ? String(account.birthdate).slice(0, 10) : ""
            };
        },
        async saveAccount() {
            if(this.saving || this.confirming || !this.validation.ready) return;

            this.errors = validateForm(this.validation.normalize(this.form), this.validation.rules).errors;
            if(Object.keys(this.errors).length) return this.showAccountErrors();

            this.confirming = true;
            let confirmed = false;
            try {
                confirmed = await Alerts.confirmAction({
                    title: "¿Guardar cambios de cuenta?",
                    text: "Se guardarán los cambios de correo, celular, género y fecha de nacimiento. La identificación y el nombre permanecerán sin cambios.",
                    confirmButtonText: "Guardar cambios"
                });
            } finally {
                this.confirming = false;
            }
            if(!confirmed) return;

            this.saving = true;
            this.errors = {};
            const result = await Requests.patch({route: window.location.pathname, data: this.form});
            this.saving = false;

            if(!result.bool) {
                this.errors = normalizeValidationErrors(result.data?.errors ?? result.errors, fieldLabels);
                if(result.code === 422 && Object.keys(this.errors).length) await this.showAccountErrors();
                else Alerts.toastrs({type: "error", subtitle: result.data?.msg || "No se pudo guardar la cuenta."});
                return;
            }

            this.account = result.data.account;
            this.fillForm(this.account);
            await Alerts.showMessage({
                type: "success",
                title: result.data.msg || "Cambios guardados"
            });
        },
        async showAccountErrors() {
            await this.$nextTick();
            await presentFormErrors({errors: this.errors, labels: fieldLabels, root: document.getElementById("fg-account-data-form")});
        }
    }
};
</script>
