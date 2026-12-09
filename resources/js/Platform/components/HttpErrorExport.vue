<template>
    <section class="platform-error-export" aria-label="Exportación de errores HTTP">
        <div class="platform-error-export__toolbar">
            <FgButton ref="exportButton" class="platform-error-export__button" tone="secondary" icon="fa-solid fa-file-csv" :disabled="disabled || exporting || Boolean(progress.pending) || progress.sessionExpired" :loading="progress.pending === 'starting'" @click="startExport">Exportar CSV</FgButton>
            <p class="fg-help">Todos los resultados de los filtros aplicados.<template v-if="pendingFilters"> Hay cambios sin aplicar.</template></p>
        </div>
        <div v-if="showStatus" ref="status" tabindex="-1" :class="['fg-notice', 'platform-error-export__status', {'fg-notice--danger': progress.error || progress.job?.status === 'failed'}]">
            <div class="platform-error-export__summary">
                <p class="platform-error-export__title" role="status" aria-live="polite" aria-atomic="true"><i :class="statusIcon" aria-hidden="true"></i><strong>{{ statusTitle }}</strong></p>
                <p v-if="progress.snapshot" class="platform-error-export__scope"><strong>{{ progress.snapshot.context.label }}</strong><span>{{ filterSummary }}</span></p>
                <p v-if="progress.job" class="fg-help platform-error-export__count">{{ formattedRows }} {{ progress.job.rows === '1' ? 'error procesado' : 'errores procesados' }}<span v-if="progress.job.status === 'ready'"> · {{ expiryLabel }}</span></p>
                <p v-if="progress.conflict" class="fg-help">Se recuperó la exportación que ya estaba en preparación.</p>
                <p v-if="feedback" class="platform-error-export__feedback" role="status">{{ feedback }}</p>
                <HttpErrorReference v-if="errorReference" :uuid="errorReference"/>
            </div>
            <div class="platform-error-export__actions">
                <a v-if="progress.sessionExpired" class="fg-button fg-button--secondary" :href="loginUrl">Volver a ingresar</a>
                <a v-else-if="downloadUrl" ref="downloadLink" class="fg-button platform-error-export__download" :href="downloadUrl"><i class="fa-solid fa-download" aria-hidden="true"></i>Descargar CSV</a>
                <FgButton v-if="exporting && !progress.sessionExpired" tone="secondary" icon="fa-solid fa-xmark" :loading="progress.pending === 'cancelling'" :disabled="progress.pending === 'cancelling'" @click="runAction('cancel', $event)">Cancelar</FgButton>
                <FgButton v-if="canRetry" tone="secondary" icon="fa-solid fa-rotate-right" :disabled="Boolean(progress.pending)" @click="runAction('retry', $event)">{{ retryLabel }}</FgButton>
            </div>
        </div>
    </section>
</template>

<script>
import api from "../api";
import {showExportReady} from "../../Shared/feedback.js";
import FgButton from "@System/Components/Figma/FgButton.vue";
import HttpErrorReference from "./HttpErrorReference.vue";
import {createErrorExportWorkflow, errorExportSnapshot, isErrorExportActive, isErrorExportReady, errorExportFailure} from "../httpErrorExports.js";
import {formatErrorDate} from "../httpErrors.js";

const numberFormat = new Intl.NumberFormat("es-PE");

export default {
    name: "HttpErrorExport",
    components: {FgButton, HttpErrorReference},
    props: {
        apiBase: {type: String, required: true}, tenantErrorApi: {type: String, required: true}, endpoint: {type: String, required: true},
        context: {type: Object, required: true}, filters: {type: Object, required: true},
        loginUrl: {type: String, default: "/login"}, disabled: Boolean, pendingFilters: Boolean, sessionExpired: Boolean, dialogBlocked: Boolean
    },
    emits: ["session-expired"],
    data() {
        return {
            workflow: null, readyJobId: null, readyPopup: null,
            progress: {job: null, snapshot: null, pending: "", error: "", errorReference: null, conflict: false, sessionExpired: false}
        };
    },
    computed: {
        exporting() { return isErrorExportActive(this.progress.job); },
        showStatus() { return Boolean(this.progress.job || this.progress.pending || this.progress.error); },
        downloadUrl() { return this.sessionExpired || !isErrorExportReady(this.progress) ? null : this.progress.job.download_url; },
        canRetry() { return !this.progress.sessionExpired && Boolean(this.progress.snapshot || this.progress.recoverable) && (Boolean(this.progress.error) || ["failed", "cancelled", "expired"].includes(this.progress.job?.status)); },
        retryLabel() { return this.exporting ? "Continuar preparación" : this.progress.error && (this.progress.job || !this.progress.snapshot) ? "Consultar estado" : "Generar otra vez"; },
        feedback() {
            if(this.progress.error) return this.progress.error;
            return ["failed", "cancelled", "expired"].includes(this.progress.job?.status) ? errorExportFailure(this.progress.job) : "";
        },
        errorReference() { return this.progress.errorReference || this.progress.job?.error_id || null; },
        statusTitle() {
            if(this.progress.sessionExpired) return "Sesión terminada";
            if(this.progress.error) return "Preparación sin confirmar";
            if(this.progress.pending === "restoring") return "Consultando la exportación anterior…";
            if(this.progress.pending === "starting") return "Preparando archivo…";
            if(this.progress.pending === "cancelling") return "Cancelando preparación…";
            return {queued: "Preparando archivo…", processing: "Preparando archivo…", ready: "Archivo listo", failed: "No se pudo completar el archivo", cancelled: "Exportación cancelada", expired: "Archivo vencido"}[this.progress.job?.status] || "Consultando la exportación…";
        },
        statusIcon() {
            if(this.progress.error || ["failed", "expired"].includes(this.progress.job?.status)) return "fa-solid fa-circle-exclamation";
            if(this.progress.job?.status === "ready") return "fa-solid fa-circle-check";
            return this.exporting || this.progress.pending ? "fa-solid fa-circle-notch fa-spin" : "fa-solid fa-file-csv";
        },
        filterSummary() {
            const filters = this.progress.snapshot?.filters;
            if(!filters) return "";
            const parts = [];
            if(filters.uuid) parts.push(`UUID: ${filters.uuid}`);
            if(filters.code) parts.push(`HTTP ${filters.code}`);
            if(filters.date_from || filters.date_to) parts.push(`${filters.date_from ? this.displayDay(filters.date_from) : 'Sin fecha inicial'} → ${filters.date_to ? this.displayDay(filters.date_to) : 'Sin fecha final'}`);
            if(!parts.length) parts.push("Todos los códigos y fechas");
            parts.push(filters.sort_direction === "asc" ? "Más antiguos primero" : "Más recientes primero");
            return parts.join(" · ");
        },
        formattedRows() { try { return numberFormat.format(BigInt(this.progress.job?.rows || "0")); } catch { return "0"; } },
        expiryLabel() {
            const value = formatErrorDate(this.progress.job?.expires_at);
            return `Disponible hasta el ${value.date}, ${value.time} (Lima)`;
        }
    },
    watch: {
        sessionExpired(value) { if(value) this.workflow?.expireSession(); },
        dialogBlocked(value) { if(!value) void this.announceReadyExport(); }
    },
    mounted() {
        let storage;
        try { storage = window.sessionStorage; } catch { storage = null; }
        this.workflow = createErrorExportWorkflow({
            client: api, baseUrl: `${this.apiBase.replace(/\/$/, "")}/exports`, tenantErrorApi: this.tenantErrorApi,
            origin: window.location.origin, storage,
            onChange: state => {
                this.progress = state;
                if(this.downloadUrl) return;
                this.readyJobId = null;
                this.closeReadyExport();
            },
            onReady: job => {
                this.readyJobId = job.id;
                void this.announceReadyExport();
            },
            onSessionExpired: () => this.$emit("session-expired")
        });
        if(this.sessionExpired) this.workflow.expireSession();
        else this.workflow.restore();
    },
    beforeUnmount() {
        this.workflow?.dispose();
        this.readyJobId = null;
        this.closeReadyExport();
    },
    methods: {
        async announceReadyExport() {
            if(!this.readyJobId || this.dialogBlocked) return;
            await this.$nextTick();
            const id = this.readyJobId;
            if(!id || this.dialogBlocked) return;
            this.readyJobId = null;
            if(this.sessionExpired || !isErrorExportReady(this.progress) || this.progress.job.id !== id || !this.$refs.downloadLink) return;
            try {
                await showExportReady(window.Swal, {
                    format: "CSV",
                    text: "El archivo de errores HTTP está listo. Usa Descargar CSV para iniciar la descarga.",
                    returnFocus: false,
                    willOpen: popup => { this.readyPopup = popup; },
                    didDestroy: () => {
                        this.readyPopup = null;
                        if(!this.dialogBlocked && !this.sessionExpired && isErrorExportReady(this.progress) && this.progress.job.id === id) {
                            this.$refs.downloadLink?.focus({preventScroll: true});
                        }
                    }
                });
            } catch { /* El enlace nativo sigue disponible. */ }
        },
        closeReadyExport() {
            if(this.readyPopup && window.Swal?.getPopup() === this.readyPopup) window.Swal.close();
        },
        startExport() {
            if(this.disabled || !this.workflow) return;
            this.workflow.start(errorExportSnapshot(this.context, this.filters, this.endpoint));
        },
        async runAction(action, event) {
            const button = event?.currentTarget;
            await this.workflow[action]();
            this.$nextTick(() => {
                if(button && !button.isConnected && document.activeElement === document.body) this.$refs.status?.focus({preventScroll: true});
            });
        },
        displayDay(value) { const [year, month, day] = value.split("-"); return `${day}/${month}/${year}`; }
    }
};
</script>
