<template>
    <form class="fg-filter-bar fg-filter-bar--compact fg-customer-related__filters" @submit.prevent="$emit('search')">
        <FgField label="Estado" :input-id="idPrefix + '-status'"><FgSelect :input-id="idPrefix + '-status'" v-model="draft.status" :options="statuses" :reduce="option => option.code" :clearable="false" :searchable="false"/></FgField>
        <FgField v-if="showBranch" label="Sucursal" :input-id="idPrefix + '-branch'"><FgSelect :input-id="idPrefix + '-branch'" v-model="draft.branch_id" :options="branchOptions" :reduce="option => option.code" :clearable="false" :searchable="false"/></FgField>
        <FgField v-else label="Tipo" :input-id="idPrefix + '-type'"><FgSelect :input-id="idPrefix + '-type'" v-model="draft.type" :options="types" :reduce="option => option.code" :clearable="false" :searchable="false"/></FgField>
        <FgField data-validation-field="start_date" :label="dateLabelPrefix ? dateLabelPrefix + ' desde' : 'Desde'" :input-id="idPrefix + '-from'" :error="errors.start_date"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.start_date" type="date" class="fg-input" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
        <FgField data-validation-field="end_date" :label="dateLabelPrefix ? dateLabelPrefix + ' hasta' : 'Hasta'" :input-id="idPrefix + '-to'" :error="errors.end_date"><template #default="{id, describedBy, invalid}"><div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}"><LocalizedDateField :id="id" v-model="draft.end_date" type="date" class="fg-input" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/></div></template></FgField>
        <div class="fg-filter-bar__actions"><SearchButton type="submit" :loading="loading"/><FgButton tone="secondary" @click="$emit('clear')">Limpiar filtros</FgButton></div>
    </form>
</template>
<script setup>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import {computed} from "vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import SearchButton from "@/Shared/SearchButton.vue";
const props = defineProps({idPrefix: {type: String, required: true}, draft: {type: Object, required: true}, errors: {type: Object, default: () => ({})}, statuses: Array, types: Array, branches: Array, showBranch: Boolean, loading: Boolean, dateLabelPrefix: {type: String, default: ""}});
defineEmits(["search", "clear"]);
const branchOptions = computed(() => [{code: "all", label: "Todas las sucursales"}, ...(props.branches || []).filter(branch => branch.id != null).map(branch => ({code: String(branch.id), label: branch.name}))]);
</script>
