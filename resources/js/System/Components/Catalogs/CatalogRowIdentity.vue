<template>
    <td role="cell" class="fg-record-table__identity">
        <div class="fg-catalog-row-item">
            <CatalogImage :kind="kind" :src="cover" class="fg-catalog-cover"/>
            <div class="fg-catalog-row-item__text">
                <span class="fg-product-name">{{ name }}</span>
                <ExpandableText v-if="description?.trim()" :text="description"/>
                <slot/>
            </div>
        </div>
    </td>
</template>

<script setup>
import CatalogImage from "./CatalogImage.vue";
import ExpandableText from "@System/Components/Generics/ExpandableText.vue";

defineProps({kind: String, cover: String, name: String, description: String});
</script>
