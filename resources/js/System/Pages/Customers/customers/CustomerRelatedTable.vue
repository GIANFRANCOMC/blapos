<template>
    <ResponsiveTable :aria-busy="loading">
        <table class="fg-table fg-record-table fg-customer-related__table" :class="{'fg-customer-related__table--state': loading || failed || !records.length}" role="table">
            <thead role="rowgroup"><tr role="row"><th v-for="(column, index) in columns" :key="index" scope="col"><span v-if="!column" class="visually-hidden">Acciones</span><template v-else>{{ column }}</template></th></tr></thead>
            <tbody role="rowgroup">
                <RecordListStateRow v-if="loading || failed || !records.length" :illustration="!hasCursor && hasFilters ? 'search' : illustration" :column-count="columns.length" :loading="loading" :failed="failed" :loading-label="loadingLabel" :error-title="errorTitle" :error-description="error" :empty-title="hasCursor ? 'No hay registros en esta página' : hasFilters ? filteredTitle : emptyTitle" :empty-description="hasCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar.' : hasFilters ? 'Prueba con otros filtros o fechas.' : emptyDescription" @retry="$emit('retry')">
                    <template v-if="hasCursor" #default><FgButton tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                    <template #error-actions><FgButton v-if="hasCursor" tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                </RecordListStateRow>
                <slot v-else/>
            </tbody>
        </table>
    </ResponsiveTable>
</template>
<script setup>
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
defineProps({
    illustration: {type: String, required: true},records: {type: Array, default: () => []}, columns: {type: Array, required: true}, loading: Boolean, failed: Boolean, error: String, hasCursor: Boolean, hasFilters: Boolean, loadingLabel: {type: String, required: true}, errorTitle: String, emptyTitle: String, filteredTitle: String, emptyDescription: String});
defineEmits(["retry", "reset"]);
</script>
