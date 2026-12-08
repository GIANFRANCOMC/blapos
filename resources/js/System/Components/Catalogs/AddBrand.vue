<template>
    <QuickCreateCatalogEntity
        entity="brands"
        resource-key="brand"
        singular-label="Marca"
        trigger-mode="icon"
        trigger-class="fg-quick-create-trigger--field-label"
        v-bind="$attrs"
        @created="$emit('created', $event)"
        @postAction="$emit('postAction', $event)"/>
</template>

<script>
import QuickCreateCatalogEntity from "@System/Components/Catalogs/QuickCreateCatalogEntity.vue";

export default {
    name: "AddBrand",
    components: {
        QuickCreateCatalogEntity
    },
    inheritAttrs: false,
    emits: ["created", "postAction"]
};
</script>
