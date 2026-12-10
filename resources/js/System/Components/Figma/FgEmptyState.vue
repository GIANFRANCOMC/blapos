<template>
    <div class="fg-empty" role="status">
        <FgEmptyIllustration v-if="state === 'error'" state="error"/>
        <img
            v-else
            :src="illustrationSrc"
            class="fg-empty__illustration"
            width="160"
            height="112"
            alt=""
            decoding="async"/>
        <div class="fg-empty__content">
            <strong class="fg-section-title">{{ title }}</strong>
            <p v-if="description" class="fg-help">{{ description }}</p>
        </div>
        <slot/>
    </div>
</template>
<script setup>
import {computed} from "vue";
import FgEmptyIllustration from "./FgEmptyIllustration.vue";

const illustrations = new Set([
    "people", "catalog", "inventory", "finance", "activity",
    "devices", "locations", "documents", "operations", "search"
]);

const props = defineProps({
    title: {type: String, required: true},
    description: String,
    illustration: {type: String, default: "documents"},
    state: {type: String, default: "empty", validator: value => ["empty", "error"].includes(value)}
});

const illustrationSrc = computed(() => {
    const name = illustrations.has(props.illustration) ? props.illustration : "documents";
    return `/Shared/assets/empty-states/${name}.svg`;
});
</script>
