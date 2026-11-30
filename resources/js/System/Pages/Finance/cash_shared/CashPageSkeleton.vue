<template>
    <section
        class="fg-cash fg-skeleton"
        role="status"
        aria-live="polite"
        aria-busy="true"
        aria-label="Preparando Caja">
        <span class="fg-sr-only">Preparando Caja</span>
        <CashOverviewSkeleton v-if="view === 'registers'"/>
        <div
            class="fg-responsive-filters fg-cash-filters"
            :class="{'fg-cash-filters--registers': view === 'registers'}"
            aria-hidden="true">
            <div class="fg-responsive-filters__fields">
                <div
                    v-for="field in fieldCount"
                    :key="field"
                    :class="view === 'registers' ? 'fg-field-cell' : 'fg-catalog-skeleton__field'">
                    <span class="fg-catalog-skeleton__label">
                        <span class="fg-skeleton-line"/>
                    </span>
                    <span class="fg-skeleton-control">
                        <span class="fg-skeleton-line fg-catalog-skeleton__value"/>
                    </span>
                </div>
                <div class="fg-responsive-filters__actions">
                    <FgSkeletonFilterActions/>
                </div>
            </div>
        </div>
        <RecordListSection title="Preparando Caja" loading>
            <template #heading="{headingId}">
                <div>
                    <h2 :id="headingId" class="fg-catalog-skeleton__label">
                        <span class="fg-skeleton-line"/>
                    </h2>
                    <span class="fg-catalog-skeleton__label" aria-hidden="true">
                        <span class="fg-skeleton-line"/>
                    </span>
                </div>
                <span class="fg-catalog-skeleton__label" aria-hidden="true">
                    <span class="fg-skeleton-line"/>
                </span>
            </template>
            <template #table>
                <ResponsiveTable class="fg-cash-table-scroll" aria-hidden="true">
                    <table class="fg-table fg-cash-table mb-0" :class="'fg-cash-table--' + view">
                        <thead>
                            <tr>
                                <th v-for="column in columnCount" :key="column">
                                    <span class="fg-skeleton-line"/>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <RecordListStateRow
                                :column-count="columnCount"
                                loading
                                loading-label="Preparando Caja…"
                                empty-title="Preparando Caja"/>
                        </tbody>
                    </table>
                </ResponsiveTable>
            </template>
        </RecordListSection>
    </section>
</template>
<script setup>
import {computed} from "vue";
import FgSkeletonFilterActions from "@System/Components/Figma/FgSkeletonFilterActions.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import CashOverviewSkeleton from "./CashOverviewSkeleton.vue";
const props = defineProps({view: String});
const fieldCount = computed(() => props.view === "registers" ? 1 : ["summary", "expenses"].includes(props.view) ? 5 : 6);
const columnCount = computed(() => props.view === "summary" ? 2 : ["sessions", "expenses"].includes(props.view) ? 7 : 6);
</script>
