<template>
    <InputText
        ref="input"
        v-bind="$attrs"
        :show-char-counter="false"
        :model-value="modelValue"
        :disabled="disabled"
        @update:model-value="$emit('update:modelValue', $event)"
        @enterKeyPressed="$emit('search')">
        <template #inputGroupPrepend>
            <i v-if="icon" :class="['fg-field__prefix', icon]" aria-hidden="true"></i>
        </template>
        <template #inputGroupAppend>
            <button
                v-if="String(modelValue ?? '').length > 0"
                type="button"
                class="fg-button fg-button--icon fg-field__action"
                title="Limpiar búsqueda"
                aria-label="Limpiar búsqueda"
                :disabled="disabled"
                @click="clear">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </template>
    </InputText>
</template>

<script>
import InputText from "@System/Components/InputText.vue";

export default {
    name: "SearchInput",
    components: {InputText},
    inheritAttrs: false,
    emits: ["update:modelValue", "search", "clear"],
    props: {
        modelValue: {type: [String, Number], default: ""},
        disabled: {type: Boolean, default: false},
        icon: {type: String, default: ""}
    },
    methods: {
        clear() {

            this.$emit("update:modelValue", "");
            this.$emit("clear");
            this.focus();

        },
        focus() {

            this.$refs.input?.focus();

        }
    }
};
</script>
