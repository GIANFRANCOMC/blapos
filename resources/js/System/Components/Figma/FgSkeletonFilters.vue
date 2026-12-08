<template>
    <div class="fg-filters" :class="{'fg-catalog-filters--status': showStatus}" aria-hidden="true">
        <div v-for="field in (showStatus ? 3 : 2)" :key="field" class="fg-catalog-skeleton__field">
            <span class="fg-catalog-skeleton__label"><span class="fg-skeleton-line"/></span>
            <span class="fg-skeleton-control"><span class="fg-skeleton-line fg-catalog-skeleton__value"/></span>
        </div>
        <div v-if="showStatus" class="fg-filter-bar__actions"><FgSkeletonFilterActions/></div>
        <FgSkeletonFilterActions v-else/>
    </div>
</template>

<script setup>
import FgSkeletonFilterActions from "./FgSkeletonFilterActions.vue";

defineProps({showStatus: Boolean});
</script>
