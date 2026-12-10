<template>
    <tr role="row" class="fg-table__state">
        <td role="cell" :colspan="columnCount">
            <FgListLoading v-if="loading" :label="loadingLabel"/>
            <FgEmptyState
                v-else
                :state="failed ? 'error' : 'empty'"
                :illustration="illustration"
                :title="failed ? errorTitle : emptyTitle"
                :description="failed ? errorDescription : emptyDescription">
                <div v-if="failed || $slots.default" class="fg-empty__actions">
                    <template v-if="failed">
                        <FgButton tone="secondary" @click="$emit('retry')">Volver a intentar</FgButton>
                        <slot name="error-actions"/>
                    </template>
                    <slot v-else/>
                </div>
            </FgEmptyState>
        </td>
    </tr>
</template>

<script setup>
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";

defineEmits(["retry"]);
defineProps({
    columnCount: {type: Number, required: true},
    loading: Boolean,
    failed: Boolean,
    loadingLabel: {type: String, required: true},
    errorTitle: {type: String, default: "No se pudo cargar el listado"},
    errorDescription: {type: String, default: "Revisa tu conexión y vuelve a intentar la consulta."},
    emptyTitle: {type: String, required: true},
    emptyDescription: String,
    illustration: String
});
</script>
