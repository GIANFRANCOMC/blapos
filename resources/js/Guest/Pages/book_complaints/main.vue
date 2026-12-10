<template>
    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading"/>
        <div v-else class="fg-page-content">
    <main class="fg-guest-section">
        <div class="fg-guest-container">
            <header class="fg-guest-public-header">
                <p class="fg-guest-eyebrow">Canal público</p>
                <h1>Libro de reclamaciones</h1>
                <p>Registra una queja, reclamo o sugerencia. También puedes consultar el estado usando tu código de seguimiento.</p>
            </header>

            <div class="fg-guest-switch">
                <button type="button" :class="{'is-active': mode === 'form'}" @click="mode = 'form'">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                    Registrar solicitud
                </button>
                <button type="button" :class="{'is-active': mode === 'status'}" @click="mode = 'status'">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <span>Consultar código</span>
                </button>
            </div>

            <section v-if="mode === 'form'" class="fg-guest-card">
                <div class="fg-guest-form-grid">
                    <div class="fg-guest-field fg-guest-field--full">
                        <label>Tipo <span>*</span></label>
                        <div class="fg-guest-type-grid">
                            <button
                                v-for="type in types"
                                :key="type.code"
                                type="button"
                                :class="['fg-guest-type', {'is-active': form.type === type.code}]"
                                @click="form.type = type.code">
                                <i :class="type.data?.icon" aria-hidden="true"></i>
                                <strong>{{ type.label }}</strong>
                                <small>{{ type.data?.description }}</small>
                            </button>
                        </div>
                        <small class="fg-guest-error">{{ firstError("type") }}</small>
                    </div>

                    <div class="fg-guest-field">
                        <label for="guest-complaint-document-type">Tipo de documento <span>*</span></label>
                        <FgSelect input-id="guest-complaint-document-type" aria-label="Tipo de documento" v-model="form.identity_document_type" :options="identityDocumentTypes" :clearable="false" :searchable="false"/>
                        <small class="fg-guest-error">{{ firstError("identity_document_type_id") || firstError("identity_document_type") }}</small>
                    </div>
                    <div class="fg-guest-field">
                        <label for="guest-complaint-branch">Sucursal <span>*</span></label>
                        <FgSelect input-id="guest-complaint-branch" aria-label="Sucursal" v-model="form.branch" :options="branches" :clearable="false" :searchable="branches.length > 6"/>
                        <small class="fg-guest-error">{{ firstError("branch_id") || firstError("branch") }}</small>
                    </div>
                    <div class="fg-guest-field">
                        <label for="guest-complaint-document">Número de documento <span>*</span></label>
                        <input id="guest-complaint-document" v-model.trim="form.document_number" class="form-control" type="text" :maxlength="formLimits.text.document_number" placeholder="Ej. 12345678">
                        <small class="fg-guest-error">{{ firstError("document_number") }}</small>
                    </div>
                    <div class="fg-guest-field">
                        <label for="guest-complaint-name">Nombre completo <span>*</span></label>
                        <input id="guest-complaint-name" v-model.trim="form.name" class="form-control" type="text" :maxlength="formLimits.text.name" placeholder="Nombre y apellido">
                        <small class="fg-guest-error">{{ firstError("name") }}</small>
                    </div>
                    <div class="fg-guest-field">
                        <label for="guest-complaint-email">Correo electrónico</label>
                        <input id="guest-complaint-email" v-model.trim="form.email" class="form-control" type="email" :maxlength="formLimits.text.email" placeholder="correo@ejemplo.com">
                        <small class="fg-guest-error">{{ firstError("email") }}</small>
                    </div>
                    <div class="fg-guest-field">
                        <label for="guest-complaint-phone">Celular</label>
                        <input id="guest-complaint-phone" v-model.trim="form.phone_number" class="form-control" type="text" :maxlength="formLimits.text.phone_number" placeholder="987654321">
                        <small class="fg-guest-error">{{ firstError("phone_number") }}</small>
                    </div>
                    <div class="fg-guest-field fg-guest-field--full">
                        <label for="guest-complaint-description">Descripción <span>*</span></label>
                        <textarea id="guest-complaint-description" v-model.trim="form.description" class="form-control" rows="4" :maxlength="formLimits.text.description" placeholder="Cuéntanos qué ocurrió, cuándo ocurrió y qué necesitas que revisemos."></textarea>
                        <small class="fg-guest-error">{{ firstError("description") }}</small>
                    </div>
                    <div class="fg-guest-field fg-guest-field--full">
                        <label for="guest-complaint-request">Pedido o solución esperada</label>
                        <textarea id="guest-complaint-request" v-model.trim="form.request" class="form-control" rows="3" :maxlength="formLimits.text.request" placeholder="Ej. Solicito revisión, cambio, respuesta o devolución."></textarea>
                        <small class="fg-guest-error">{{ firstError("request") }}</small>
                    </div>
                    <div class="fg-guest-field fg-guest-field--full">
                        <label for="guest-complaint-attachments">Adjuntos</label>
                        <input id="guest-complaint-attachments" ref="attachmentsInput" type="file" multiple :accept="attachmentAccept" hidden @change="setAttachments">
                        <button type="button" class="fg-guest-btn fg-guest-btn-secondary" aria-describedby="guest-complaint-attachments-help" @click="$refs.attachmentsInput?.click()">Seleccionar archivos</button>
                        <small id="guest-complaint-attachments-help" class="fg-guest-help">{{ attachmentHelp }}</small>
                        <div class="fg-guest-files" v-if="attachments.length">
                            <span v-for="file in attachments" :key="file.name">{{ file.name }}</span>
                        </div>
                        <small class="fg-guest-error">{{ firstError("attachments") || firstError("attachments.0") }}</small>
                    </div>

                    <div class="fg-guest-field fg-guest-field--full d-none">
                        <label>Sitio web</label>
                        <input v-model="form.website" type="text" tabindex="-1" autocomplete="off">
                    </div>

                    <div v-if="captchaSiteKey" class="fg-guest-field fg-guest-field--full">
                        <div ref="turnstile" class="cf-turnstile" :data-sitekey="captchaSiteKey" data-size="flexible"></div>
                        <small class="fg-guest-error">{{ firstError("captcha") || firstError("cf-turnstile-response") }}</small>
                    </div>
                </div>

                <footer class="fg-guest-card__footer">
                    <span>Usaremos estos datos solo para atender esta solicitud.</span>
                    <button type="button" class="fg-guest-btn fg-guest-btn-primary" :disabled="saving" @click="submit">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                        <span>{{ saving ? "Enviando" : "Enviar solicitud" }}</span>
                    </button>
                </footer>
            </section>

            <section v-if="mode === 'status'" class="fg-guest-card">
                <div class="fg-guest-status-search">
                    <div class="fg-guest-field">
                        <label for="guest-complaint-tracking">Código de seguimiento</label>
                        <input id="guest-complaint-tracking" v-model.trim="trackingCode" class="form-control" type="text" maxlength="20" placeholder="Ej. ABC123XYZ789" @keyup.enter="consultStatus">
                    </div>
                    <SearchButton button-class="fg-guest-btn fg-guest-btn-secondary" :disabled="consulting || !normalizedTrackingCode" @click="consultStatus" :aria-busy="consulting"/>
                </div>

                <div class="fg-guest-result" v-if="statusResult">
                    <span class="fg-guest-result__badge">{{ statusResult.status }}</span>
                    <strong>{{ statusResult.type }} {{ statusResult.tracking_code }}</strong>
                    <p v-if="statusResult.public_response">{{ statusResult.public_response }}</p>
                    <FgEmptyState v-else illustration="documents"
                        title="Aún no hay una respuesta pública"
                        description="Conserva tu código para volver a consultar esta solicitud."/>
                    <small>Registrado: {{ formatDate(statusResult.created_at) }}</small>
                </div>
                <FgEmptyState v-else-if="notFoundCode === normalizedTrackingCode" illustration="search"
                    title="No encontramos una solicitud con ese código"
                    description="Revisa el código de seguimiento y vuelve a buscar."/>
            </section>
        </div>
    </main>
        </div>
    </InitialLoadTransition>
</template>

<script>
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import SearchButton from "@/Shared/SearchButton.vue";
import {getAppLocale} from "@/Shared/Locale.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "../../Helpers/Alerts.js";
import * as Constants from "../../Helpers/Constants.js";
import * as Requests from "../../Helpers/Requests.js";
import * as Utils from "../../Helpers/Utils.js";

const emptyBookComplaintForm = () => ({
    branch: null,
    identity_document_type: null,
    document_number: "",
    name: "",
    email: "",
    phone_number: "",
    type: null,
    description: "",
    request: "",
    evidence: "",
    website: ""
});

export default {
    components: {FgEmptyState, SearchButton, FgSelect},
    mixins: [InitialPageMixin],
    props: {formLimits: {type: Object, required: true}},
    data() {
        return {
            mode: "form",
            saving: false,
            consulting: false,
            trackingCode: "",
            statusResult: null,
            notFoundCode: null,
            attachments: [],
            form: emptyBookComplaintForm(),
            errors: {},
            options: {},
            captchaWidgetId: null,
            captchaRenderAttempts: 0,
            config: {
                ...Constants.generalConfig,
                entity: {
                    ...Requests.config({entity: "book_complaints"})
                }
            }
        };
    },
    async mounted() {

        await this.loadInitialParams(() => this.initParams());
        this.renderCaptcha();
    },
    methods: {
        emptyForm() {
            return emptyBookComplaintForm();
        },
        async initParams() {
            const initParams = await Requests.get({
                route: this.config.entity.routes.initParams,
                data: {page: "main"},
                showAlert: true
            });

            this.options.bookComplaints = initParams.data?.config?.bookComplaints || {};
            this.options.identityDocumentTypes = initParams.data?.config?.identityDocumentTypes || {records: []};
            this.options.branches = initParams.data?.config?.branches || {records: []};
            this.form.identity_document_type = this.identityDocumentTypes[0] || null;
            this.form.branch = this.branches[0] || null;
        },
        renderCaptcha() {
            this.$nextTick(() => {
                if(!this.captchaSiteKey || !this.$refs.turnstile) return;
                if(this.$refs.turnstile.dataset.rendered) return;

                if(!window.turnstile) {
                    if(this.captchaRenderAttempts < 10) {
                        this.captchaRenderAttempts++;
                        setTimeout(() => this.renderCaptcha(), 300);
                    }
                    return;
                }

                this.captchaWidgetId = window.turnstile.render(this.$refs.turnstile, {
                    sitekey: this.captchaSiteKey,
                    size: "flexible",
                    language: getAppLocale()
                });
                this.$refs.turnstile.dataset.rendered = "true";
            });
        },
        setAttachments(event) {
            this.attachments = Array.from(event.target.files || []).slice(0, this.formLimits.attachments.count);
        },
        async submit() {
            this.errors = {};
            const formData = new FormData();
            const payload = {
                ...this.form,
                branch_id: this.form.branch?.code || "",
                identity_document_type_id: this.form.identity_document_type?.code || ""
            };

            delete payload.branch;
            delete payload.identity_document_type;

            Object.keys(payload).forEach(key => {
                if(key === "website" && !payload[key]) return;
                formData.append(key, payload[key] ?? "");
            });
            this.attachments.forEach(file => formData.append("attachments[]", file));

            const captchaResponse = this.$refs.turnstile?.querySelector(`input[name="cf-turnstile-response"]`)?.value
                || document.querySelector(`input[name="cf-turnstile-response"]`)?.value
                || "";
            if(this.captchaSiteKey) formData.append("cf-turnstile-response", captchaResponse);

            this.saving = true;
            Alerts.swals({type: "saveForm"});
            const result = await Requests.post({
                route: this.config.entity.routes.store,
                formData
            });
            this.saving = false;

            if(Requests.valid({result})) {
                Alerts.swals({show: false});
                Alerts.generateAlert({
                    type: "success",
                    headerTitle: "Solicitud registrada",
                    msgContent: `<p class="mb-2">Guarda este código para consultar el estado:</p><strong class="">${result.data.tracking_code}</strong>`
                });
                this.trackingCode = result.data.tracking_code;
                this.form = this.emptyForm();
                this.form.identity_document_type = this.identityDocumentTypes[0] || null;
                this.form.branch = this.branches[0] || null;
                this.attachments = [];
                this.clearAttachmentInput();
                this.resetCaptcha();
            }else {
                Alerts.swals({show: false});
                this.errors = result.errors || {};
                Alerts.generateAlert({
                    type: "error",
                    msgContent: Object.keys(this.errors).length ? "Revisa los campos marcados e intenta nuevamente." : (result.data?.msg || "Revisa los datos ingresados.")
                });
            }
        },
        async consultStatus() {
            const code = this.normalizedTrackingCode;
            if(!code || this.consulting) return;

            this.statusResult = null;
            this.notFoundCode = null;
            this.consulting = true;
            const result = await Requests.get({
                route: this.config.entity.routes.status.replace(/__tracking_code__$/, encodeURIComponent(code))
            });
            this.consulting = false;

            if(Requests.valid({result})) {
                this.statusResult = result.data.data;
            }else if(result.status === 404 && result.data?.bool === false) {
                this.notFoundCode = code;
            }else {
                Alerts.generateAlert({
                    type: "warning",
                    msgContent: result.data?.msg || "No pudimos consultar la solicitud. Vuelve a intentarlo."
                });
            }
        },
        resetCaptcha() {
            if(!window.turnstile) return;

            if(this.captchaWidgetId !== null) {
                window.turnstile.reset(this.captchaWidgetId);
                return;
            }

            window.turnstile.reset();
        },
        clearAttachmentInput() {
            if(this.$refs.attachmentsInput) this.$refs.attachmentsInput.value = "";
        },
        firstError(key) {
            return this.errors?.[key]?.[0] || "";
        },
        formatDate(value) {
            return Utils.legibleFormatDate({dateString: value, type: "datetime"});
        }
    },
    computed: {
        attachmentAccept() {
            return this.formLimits.attachments.extensions.map(extension => `.${extension}`).join(",");
        },
        attachmentHelp() {
            const {count, extensions, sizeKb} = this.formLimits.attachments;
            const uniqueLabels = new Set(extensions.map(extension => extension === "jpeg" ? "JPG" : extension.toUpperCase()));
            const formats = new Intl.ListFormat(getAppLocale(), {type: "disjunction"}).format([...uniqueLabels]);
            const limit = sizeKb % 1024 === 0 ? `${sizeKb / 1024} MB` : `${sizeKb} KB`;
            return `Puedes adjuntar hasta ${count} archivos ${formats} de máximo ${limit} cada uno.`;
        },
        captchaSiteKey() {
            return this.config.essential.captchaSiteKey;
        },
        normalizedTrackingCode() {
            return this.trackingCode.trim().toUpperCase();
        },
        identityDocumentTypes() {
            return (this.options.identityDocumentTypes?.records || []).map(record => ({
                code: record.id,
                label: record.name
            }));
        },
        branches() {
            return (this.options.branches?.records || []).map(record => ({
                code: record.id,
                label: record.address ? `${record.name} - ${record.address}` : record.name
            }));
        },
        types() {
            return (this.options.bookComplaints?.types || []).map(record => ({
                code: record.code,
                label: record.label,
                data: record
            }));
        }
    },
    watch: {
        mode(value) {
            if(value === "form") this.renderCaptcha();
        }
    }
};
</script>
