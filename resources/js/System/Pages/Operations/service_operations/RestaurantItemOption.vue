<template>
    <span class="fg-restaurant-item-option">
        <span v-if="item.image_urls?.[0]" class="fg-restaurant-item-option__cover">
            <CatalogImage :src="item.image_urls[0]"/>
        </span>
        <span>{{ item.label }}</span>
    </span>
</template>

<script setup>
import CatalogImage from "@System/Components/Catalogs/CatalogImage.vue";

defineProps({item: {type: Object, required: true}});
</script>
