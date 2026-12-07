<template>
    <span class="fg-catalog-image" :class="{'fg-catalog-image--contain': fit === 'contain'}" :aria-hidden="alt ? undefined : 'true'">
        <img v-if="displayUrl" :key="displayUrl" :src="displayUrl" :alt="displayAlt" loading="lazy" decoding="async" referrerpolicy="no-referrer" @error="onError"/>
        <span v-else class="fg-catalog-image__fallback" :role="alt ? 'img' : undefined" :aria-label="alt ? `Imagen no disponible: ${alt}` : undefined">
            <i class="fa-regular fa-image" aria-hidden="true"/>
        </span>
    </span>
</template>

<script setup>
import {computed, ref} from "vue";
import {isCatalogImageUrl} from "@/Shared/catalogImages.js";

const defaultKinds = ["product", "service", "subscription", "recipe", "category", "brand"];
const props = defineProps({src: String, kind: String, alt: {type: String, default: ""}, fit: {type: String, default: "cover"}});
const url = computed(() => isCatalogImageUrl(props.src) ? props.src : "");
const defaultUrl = computed(() => defaultKinds.includes(props.kind) ? `/System/assets/img/catalog-defaults/${props.kind}.webp` : "");
const failedUrls = ref(new Set());
const displayUrl = computed(() => [url.value, defaultUrl.value].find(src => src && !failedUrls.value.has(src)));
const displayAlt = computed(() => props.alt && displayUrl.value === defaultUrl.value ? `Imagen de referencia: ${props.alt}` : props.alt);

function onError(event) {
    const attemptedUrl = event.currentTarget.getAttribute("src");
    if(attemptedUrl === displayUrl.value) failedUrls.value.add(attemptedUrl);
}
</script>
