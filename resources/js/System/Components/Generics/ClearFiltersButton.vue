<template>
    <button
        ref="button"
        type="button"
        :class="buttonClass"
        :disabled="disabled"
        aria-label="Limpiar filtros"
        @click="clear">
        <slot>Limpiar filtros</slot>
    </button>
</template>

<script>
export default {
    name: "ClearFiltersButton",
    props: {
        disabled: Boolean,
        buttonClass: {
            type: String,
            default: "fg-button fg-button--secondary"
        }
    },
    emits: ["clear"],
    methods: {
        clear() {
            this.$emit("clear");
        }
    }
};
</script>
