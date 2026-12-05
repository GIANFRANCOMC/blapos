<template>
    <button
        ref="button"
        :type="type"
        :class="buttonClass"
        :title="label"
        :aria-label="label"
        :disabled="disabled || loading"
        :aria-busy="loading || undefined"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        @click="search">
        <i v-if="loading" class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i>
        <i v-else class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <span>{{ label }}</span>
    </button>
</template>

<script>
import {tooltipOptionsFor} from "@System/Helpers/TooltipOptions.js";

export default {
    name: "SearchButton",
    props: {
        type: {type: String, default: "button"},
        buttonClass: {type: String, default: "fg-button"},
        label: {type: String, default: "Buscar"},
        disabled: Boolean,
        loading: Boolean
    },
    emits: ["click"],
    mounted() {
        const button = this.$refs.button;
        window.bootstrap?.Tooltip?.getOrCreateInstance(button, tooltipOptionsFor(button));
    },
    beforeUnmount() {
        window.bootstrap?.Tooltip?.getInstance(this.$refs.button)?.dispose();
    },
    methods: {
        search(event) {
            window.bootstrap?.Tooltip?.getInstance(event.currentTarget)?.hide();
            this.$emit("click", event);
        }
    }
};
</script>
