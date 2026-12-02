<template>
    <div class="platform-error-reference">
        <code ref="reference" tabindex="0" aria-label="UUID del error">{{ uuid }}</code>
        <FgButton class="platform-error-reference__copy" tone="secondary" :loading="copying" :aria-label="`Copiar UUID ${uuid}`" @click="copy">
            <i v-if="!copying" class="fa-regular fa-copy" aria-hidden="true"></i>
            <span>{{ copiedUuid === uuid ? 'Copiado' : 'Copiar' }}</span>
        </FgButton>
        <span class="fg-sr-only" role="status" aria-live="polite">{{ feedback }}</span>
    </div>
</template>

<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import {copyErrorReference} from "../httpErrors.js";

export default {
    name: "HttpErrorReference",
    components: {FgButton},
    props: {uuid: {type: String, required: true}},
    data() { return {copying: false, copiedUuid: null, feedback: ""}; },
    watch: {uuid() { this.copiedUuid = null; this.feedback = ""; }},
    methods: {
        async copy() {
            if(this.copying) return;
            this.copying = true;
            const value = this.uuid;
            const result = await copyErrorReference(value, this.$refs.reference, globalThis.navigator?.clipboard);
            this.copiedUuid = result.copied ? value : null;
            if(this.uuid === value) this.feedback = result.copied ? "Referencia copiada." : result.selected ? "Referencia lista para copiar." : "No se pudo copiar.";
            this.copying = false;
        }
    }
};
</script>
