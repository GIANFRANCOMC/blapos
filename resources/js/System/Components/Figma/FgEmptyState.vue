<template>
    <div class="fg-empty" role="status">
        <FgEmptyIllustration :state="state"/>
        <div class="fg-empty__content">
            <strong class="fg-section-title">{{ title }}</strong>
            <p v-if="description" class="fg-help">{{ description }}</p>
        </div>
        <slot/>
    </div>
</template>
<script setup>
import FgEmptyIllustration from "./FgEmptyIllustration.vue";

defineProps({
    title: {type: String, required: true},
    description: String,
    state: {type: String, default: "empty", validator: value => ["empty", "error"].includes(value)}
});
</script>
