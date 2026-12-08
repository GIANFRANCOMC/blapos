<template>
    <div class="fg-editor">
        <slot name="feedback"/>
        <SectionNavigation v-model="tab" :tabs="tabs" :has-errors="hasTabErrors"
            :id-prefix="idPrefix" :controls-prefix="idPrefix" :label="label"/>
        <form class="fg-editor__panel" novalidate @submit.prevent="$emit('submit')">
            <section v-show="tab === 'general'" :id="`${idPrefix}-tab-general`"
                :aria-labelledby="`${idPrefix}-tab-trigger-general`" role="tabpanel" class="fg-stack">
                <slot/>
            </section>
            <section v-show="tab === 'images'" :id="`${idPrefix}-tab-images`"
                :aria-labelledby="`${idPrefix}-tab-trigger-images`" role="tabpanel" class="fg-stack">
                <slot name="images"/>
            </section>
        </form>
    </div>
</template>

<script setup>
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";

const props = defineProps({
    idPrefix: {type: String, required: true},
    label: {type: String, required: true},
    errors: Object
});
const tab = defineModel("tab", {type: String, required: true});
defineEmits(["submit"]);

const tabs = [{id: "general", label: "Datos"}, {id: "images", label: "Imágenes"}];

function hasTabErrors(tabId) {
    return getValidationIssues(props.errors).some(({field}) => {
        const fieldTab = field.split(".")[0] === "image_urls" ? "images" : "general";
        return tabId === fieldTab;
    });
}
</script>
