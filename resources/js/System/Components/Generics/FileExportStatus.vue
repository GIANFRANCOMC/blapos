<template>
    <section v-if="visible" class="fg-notice fg-file-export" :class="{'fg-notice--danger': progress.error || progress.task?.status === 'failed'}" :aria-label="`Exportación de ${resource}`">
        <p class="fg-file-export__message" role="status" aria-live="polite" aria-atomic="true"><strong>{{ title }}</strong><span v-if="details">{{ details }}</span></p>
        <div class="fg-file-export__actions">
            <a v-if="progress.sessionExpired" class="fg-button fg-button--secondary" href="/login">Volver a ingresar</a>
            <a v-else-if="downloadUrl" ref="downloadLink" class="fg-button" :href="downloadUrl">Descargar {{ format }}</a>
            <FgButton v-if="active && !progress.sessionExpired && !progress.forbidden" tone="secondary" :disabled="progress.pending === 'cancelling'" @click="$emit('cancel')">{{ progress.pending === 'cancelling' ? 'Cancelando…' : 'Cancelar' }}</FgButton>
            <FgButton v-if="canRetry" tone="secondary" :disabled="Boolean(progress.pending)" @click="$emit('retry')">{{ progress.task ? 'Consultar estado' : 'Reintentar' }}</FgButton>
            <FgButton v-else-if="restartable" tone="secondary" @click="$emit('restart')">Exportar de nuevo</FgButton>
            <FgButton v-if="!active && !progress.pending && !progress.sessionExpired" tone="secondary" @click="$emit('dismiss')">Ocultar</FgButton>
        </div>
    </section>
</template>
<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import {isFileExportActive, isFileExportReady} from "@System/Helpers/FileExportTask.js";

const numbers = new Intl.NumberFormat("es-PE");
export default {
    name: "FileExportStatus",
    components: {FgButton},
    props: {progress: {type: Object, required: true}, resource: {type: String, default: "registros"}, singular: {type: String, default: "registro"}, plural: {type: String, default: "registros"}, format: {type: String, default: "Excel"}},
    emits: ["cancel", "retry", "restart", "dismiss"],
    computed: {
        visible() {return Boolean(this.progress.task || this.progress.pending || this.progress.error);},
        active() {return isFileExportActive(this.progress.task);},
        downloadUrl() {return isFileExportReady(this.progress) ? this.progress.task.download_url : null;},
        canRetry() {return Boolean(this.progress.error && (this.progress.task || this.progress.filters)) && !this.progress.sessionExpired && !this.progress.forbidden;},
        restartable() {return !this.progress.forbidden && !this.progress.sessionExpired && ((!this.progress.error && ["failed", "cancelled", "expired"].includes(this.progress.task?.status)) || (this.progress.error && !this.canRetry));},
        title() {
            if(this.progress.sessionExpired) return "Sesión terminada";
            if(this.progress.forbidden) return "Exportación no disponible";
            if(this.progress.error) return "Preparación sin confirmar";
            if(this.progress.pending === "starting") return `Preparando ${this.format}…`;
            if(this.progress.pending === "restoring" || this.progress.pending === "checking") return "Consultando la exportación…";
            if(this.progress.pending === "cancelling") return "Cancelando preparación…";
            return {queued: `Preparando ${this.format}…`, processing: `Preparando ${this.format}…`, finalizing: `Terminando el ${this.format}…`, ready: `${this.format} listo`, failed: `No se pudo preparar el ${this.format}`, cancelled: "Exportación cancelada", expired: "El archivo venció"}[this.progress.task?.status] || `Preparando ${this.format}…`;
        },
        details() {
            if(this.progress.error) return this.progress.error;
            if(this.progress.conflict && this.active) return "Se retomó la exportación que ya estaba en preparación.";
            if(["failed", "cancelled", "expired"].includes(this.progress.task?.status)) return this.progress.task.message || "Puedes generar el archivo nuevamente.";
            let rows = "0";
            try {rows = numbers.format(BigInt(this.progress.task?.rows || "0"));} catch { /* A missing count is zero, never a fabricated percentage. */ }
            const noun = String(this.progress.task?.rows) === "1" ? this.singular : this.plural;
            const processed = String(this.progress.task?.rows) === "1" ? " procesado" : " procesados";
            return this.progress.task ? `${rows} ${noun}${this.progress.task.status === "ready" ? "" : processed}` : "Puedes seguir trabajando en esta página.";
        }
    },
    methods: {
        focusDownload(taskId) {
            if(this.progress.task?.id !== taskId || !this.downloadUrl) return false;
            const link = this.$refs.downloadLink;
            if(!link) return false;
            link.focus({preventScroll: true});
            return true;
        }
    }
};
</script>
<style scoped>
.fg-file-export { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: var(--fg-space-3); padding: var(--fg-space-3) var(--fg-space-4); }
.fg-file-export__message { display: flex; align-items: baseline; flex-wrap: wrap; gap: var(--fg-space-2); min-inline-size: 0; margin: 0; font-size: var(--fg-body-size); overflow-wrap: anywhere; }
.fg-file-export__message strong { font-weight: var(--fg-label-weight); }
.fg-file-export__message span { color: var(--fg-muted); }
.fg-file-export__actions { display: flex; align-items: center; flex-wrap: wrap; gap: var(--fg-space-2); }
.fg-file-export__actions .fg-button { flex: 0 0 auto; white-space: nowrap; }
</style>
