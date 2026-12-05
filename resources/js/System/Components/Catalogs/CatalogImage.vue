<template>
    <span class="fg-catalog-image" :class="{'fg-catalog-image--contain': fit === 'contain'}" :aria-hidden="alt ? undefined : 'true'">
        <img v-if="url && failedUrl !== url" :key="url" :src="url" :alt="alt" loading="lazy" decoding="async" referrerpolicy="no-referrer" @error="onError"/>
        <span v-else class="fg-catalog-image__fallback" :role="alt ? 'img' : undefined" :aria-label="alt ? `Imagen no disponible: ${alt}` : undefined">
            <i class="fa-regular fa-image" aria-hidden="true"/>
        </span>
    </span>
</template>

<script setup>
import {computed, ref} from "vue";
import {isCatalogImageUrl} from "@/Shared/catalogImages.js";

const props = defineProps({src: String, alt: {type: String, default: ""}, fit: {type: String, default: "cover"}});
const url = computed(() => isCatalogImageUrl(props.src) ? props.src : "");
const failedUrl = ref("");

function onError(event) {
    const attemptedUrl = event.currentTarget.getAttribute("src");
    if(attemptedUrl === url.value) failedUrl.value = attemptedUrl;
}
</script>
