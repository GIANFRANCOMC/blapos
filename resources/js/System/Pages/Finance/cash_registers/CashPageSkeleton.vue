<template>
    <section class="fg-cash fg-skeleton" role="status" aria-live="polite" aria-busy="true" aria-label="Preparando Caja">
        <span class="fg-sr-only">Preparando Caja</span>
        <span class="fg-catalog-skeleton__label" aria-hidden="true"><span class="fg-skeleton-line"/></span>
        <div class="fg-responsive-filters fg-cash-filters" :class="{'fg-cash-filters--registers': view === 'registers'}" aria-hidden="true">
            <div class="fg-responsive-filters__fields">
                <div v-for="field in fieldCount" :key="field" :class="view === 'registers' ? 'fg-field-cell' : 'fg-catalog-skeleton__field'">
                    <span class="fg-catalog-skeleton__label"><span class="fg-skeleton-line"/></span>
                    <span class="fg-skeleton-control"><span class="fg-skeleton-line fg-catalog-skeleton__value"/></span>
                </div>
                <div class="fg-responsive-filters__actions"><FgSkeletonFilterActions/></div>
            </div>
        </div>
        <div class="fg-table-scroll" aria-hidden="true">
            <table class="fg-table mb-0">
                <thead><tr><th v-for="column in columnCount" :key="column"><span class="fg-skeleton-line"/></th></tr></thead>
                <tbody><tr class="fg-table__state"><td :colspan="columnCount"><FgListLoading label="Preparando Caja…"/></td></tr></tbody>
            </table>
        </div>
    </section>
</template>
<script setup>
import {computed} from "vue";
import FgSkeletonFilterActions from "@System/Components/Figma/FgSkeletonFilterActions.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
const props = defineProps({view: String});
const fieldCount = computed(() => props.view === "registers" ? 1 : props.view === "summary" ? 5 : 6);
const columnCount = computed(() => props.view === "summary" ? 2 : props.view === "sessions" ? 7 : 6);
</script>
