<template>
    <span class="fg-restaurant-item-option">
        <span class="fg-restaurant-item-option__cover">
            <CatalogImage :src="item.image_urls?.[0]" :kind="item.is_dish ? 'recipe' : item.type"/>
        </span>
        <span>{{ item.label }}</span>
    </span>
</template>

<script setup>
import CatalogImage from "@System/Components/Catalogs/CatalogImage.vue";

defineProps({item: {type: Object, required: true}});
</script>
