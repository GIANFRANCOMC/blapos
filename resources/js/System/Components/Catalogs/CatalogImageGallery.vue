<template>
    <section v-if="images.length || kind" class="fg-catalog-gallery" aria-label="Imágenes del catálogo">
        <div class="fg-catalog-gallery__image">
            <CatalogImage :src="images[current]" :kind="kind" :alt="imageAlt" fit="contain"/>
        </div>
        <div v-if="images.length > 1" class="fg-catalog-gallery__controls">
            <button type="button" class="fg-button fg-button--icon fg-button--secondary" aria-label="Imagen anterior" :disabled="current === 0" @click="index = current - 1">
                <i class="fa-solid fa-chevron-left" aria-hidden="true"/>
            </button>
            <small class="fg-help" aria-live="polite">Imagen {{ current + 1 }} de {{ images.length }}</small>
            <button type="button" class="fg-button fg-button--icon fg-button--secondary" aria-label="Imagen siguiente" :disabled="current === images.length - 1" @click="index = current + 1">
                <i class="fa-solid fa-chevron-right" aria-hidden="true"/>
            </button>
        </div>
    </section>
</template>

<script setup>
import {computed, ref, watch} from "vue";
import CatalogImage from "./CatalogImage.vue";
import {isCatalogImageUrl} from "@/Shared/catalogImages.js";

const props = defineProps({urls: Array, name: String, kind: String});
const images = computed(() => Array.isArray(props.urls) ? props.urls.filter(isCatalogImageUrl) : []);
const index = ref(0);
const current = computed(() => Math.min(index.value, Math.max(0, images.value.length - 1)));
const imageAlt = computed(() => {
    const name = props.name || "Ítem del catálogo";
    return images.value.length > 1 ? `${name} · imagen ${current.value + 1}` : name;
});
watch(() => props.urls, () => { index.value = 0; });
</script>
