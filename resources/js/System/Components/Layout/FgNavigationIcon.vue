<template>
    <span aria-hidden="true">
        <svg v-if="href" class="fg-submodule-icon" viewBox="0 0 24 24" focusable="false">
            <use :href="href"/>
        </svg>
        <i v-else :class="getNavigationFallbackIcon(icon, kind)"></i>
    </span>
</template>

<script setup>
import {computed} from "vue";
import {getNavigationFallbackIcon, getNavigationIconHref} from "@System/Layout/Menu.js";

const props = defineProps({
    navigationId: {type: [Number, String], required: true},
    kind: {type: String, default: "submodule"},
    icon: String,
});

const href = computed(() => getNavigationIconHref(props.navigationId, props.kind));
</script>
