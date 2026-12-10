<template>
    <FgEmptyState
        v-if="type === 'image'"
        :title="text"
        :description="description"
        :illustration="illustration"/>
    <span v-else-if="type === 'text'" class="fg-help" v-text="text"></span>
</template>

<script setup>
import * as Constants from "../Helpers/Constants.js";
import FgEmptyState from "./Figma/FgEmptyState.vue";

defineProps({
    type: {type: String, default: "image"},
    text: {type: String, default: Constants.generalConfig.messages.withoutResults},
    description: {type: String, default: "Aún no hay información para mostrar."},
    illustration: String
});
</script>
