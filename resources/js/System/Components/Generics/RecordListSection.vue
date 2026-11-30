<template>
    <section class="fg-record-list" :aria-labelledby="headingId">
        <header class="fg-list-heading fg-record-list__heading">
            <slot name="heading" :heading-id="headingId">
                <div>
                    <h2 :id="headingId" class="fg-section-title">{{ title }}</h2>
                    <p v-if="description" class="fg-help">{{ description }}</p>
                </div>
                <span v-if="showCount" class="fg-record-list__count">{{ formattedCount }} {{ countLabel }}</span>
            </slot>
        </header>
        <slot/>
        <div class="fg-record-list__surface">
            <slot name="table"/>
        </div>
        <div v-if="$slots.footer" class="fg-record-list__footer">
            <slot name="footer"/>
        </div>
    </section>
</template>

<script setup>
import {computed, useId} from "vue";
import {separatorNumber} from "@/Shared/Numbers.js";

const props = defineProps({
    title: {type: String, required: true},
    description: String,
    count: {type: [Number, String], default: null},
    singular: {type: String, default: "registro"},
    plural: {type: String, default: "registros"},
    loading: Boolean,
    failed: Boolean
});
const headingId = `record-list-${useId()}`;
const showCount = computed(() => props.count !== null && !props.loading && !props.failed);
const formattedCount = computed(() => separatorNumber(props.count, 0, "es-PE"));
const countLabel = computed(() => Number(props.count) === 1 ? props.singular : props.plural);
</script>

<style scoped>
.fg-record-list {
    display: grid;
    min-inline-size: 0;
    gap: var(--fg-space-4);
}
.fg-record-list__heading { padding: 0; }
.fg-record-list__heading .fg-help { margin-block-start: var(--fg-space-1); }
.fg-record-list__count {
    color: var(--fg-muted);
    font-size: var(--fg-help-size);
    font-variant-numeric: tabular-nums;
}
.fg-record-list__surface {
    min-inline-size: 0;
    overflow: hidden;
    border: 1px solid var(--fg-border);
    border-radius: var(--fg-radius);
    background: var(--fg-surface);
}
.fg-record-list__surface :deep(.fg-table-scroll) { border: 0; }
.fg-record-list__footer { min-inline-size: 0; }
.fg-record-list__footer :deep(.fg-pagination) { padding-block-start: 0; }
@media (max-width: 767.98px) {
    .fg-record-list :deep(.fg-record-list__surface:has(.fg-record-table)) {
        overflow: visible;
        border: 0;
        border-radius: 0;
        background: transparent;
    }
}
</style>
