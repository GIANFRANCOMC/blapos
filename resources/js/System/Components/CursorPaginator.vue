<template>
    <div v-if="!loading && (visibleCount > 0 || showReset)" class="fg-pagination fg-cursor-pagination">
        <p v-if="visibleCount > 0" class="fg-help fg-result-count" aria-live="polite" aria-atomic="true">
            <template v-if="failed">No se pudo consultar esta página.</template>
            <template v-else>Mostrando {{ formattedCount }} {{ visibleCount === 1 ? singular : plural }} en esta página.</template>
        </p>
        <nav ref="navigation" :aria-label="$attrs['aria-label'] || 'Navegación de registros'" class="fg-cursor-pagination__actions">
            <FgButton v-if="showReset" tone="secondary" data-cursor-action="reset" @click="reset">Volver al inicio</FgButton>
            <FgButton
                v-if="visibleCount > 0 && !failed"
                tone="secondary"
                data-cursor-action="previous"
                :disabled="failed || !pagination.prev_page_url"
                @click="navigate(pagination.prev_page_url)">
                Anterior
            </FgButton>
            <FgButton
                v-if="visibleCount > 0 && !failed"
                tone="secondary"
                data-cursor-action="next"
                :disabled="failed || !pagination.next_page_url"
                @click="navigate(pagination.next_page_url)">
                Siguiente
            </FgButton>
        </nav>
    </div>
</template>

<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import {separatorNumber} from "@/Shared/Numbers.js";

export default {
    name: "CursorPaginator",
    inheritAttrs: false,
    components: {FgButton},
    emits: ["navigate", "reset"],
    data() { return {pendingFocus: null}; },
    props: {
        pagination: {type: Object, required: true},
        loading: Boolean,
        failed: Boolean,
        hasCursor: Boolean,
        singular: {type: String, default: "registro"},
        plural: {type: String, default: "registros"}
    },
    computed: {
        visibleCount() { return this.pagination.data?.length || 0; },
        formattedCount() { return separatorNumber(this.visibleCount, 0, "es-PE"); },
        showReset() { return this.hasCursor && (this.failed || this.visibleCount === 0); }
    },
    watch: {
        loading(value) {
            if(value || !this.pendingFocus) return;
            this.$nextTick(() => {
                const navigation = this.$refs.navigation;
                const target = navigation?.querySelector(`[data-cursor-action="${this.pendingFocus}"]:not(:disabled)`)
                    || navigation?.querySelector("button:not(:disabled)");
                target?.focus({preventScroll: true});
                target?.scrollIntoView?.({block: "nearest", inline: "nearest", behavior: "auto"});
                this.pendingFocus = null;
            });
        }
    },
    methods: {
        navigate(url) {
            if(this.loading || this.failed || !url) return;
            this.pendingFocus = url === this.pagination.prev_page_url ? "previous" : "next";
            this.$emit("navigate", url);
        },
        reset() {
            if(this.loading) return;
            this.pendingFocus = "reset";
            this.$emit("reset");
        }
    }
};
</script>

<style scoped>
.fg-cursor-pagination__actions { display: flex; flex-wrap: wrap; gap: var(--fg-space-2); }
.fg-cursor-pagination__actions .fg-button { flex: 0 0 auto; white-space: nowrap; }
</style>
