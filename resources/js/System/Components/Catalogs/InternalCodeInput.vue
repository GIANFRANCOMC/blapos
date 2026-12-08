<template>
    <InputText v-bind="$attrs" no-whitespace :maxlength="editableLimit" :length-unit="lengthUnit" :counter-offset="prefixLength" :transform-value="transformValue">
        <template #default>
            <button v-if="prefix" type="button" class="fg-link" :aria-pressed="usePrefix" @click="$emit('togglePrefix')">{{ usePrefix ? 'Sin prefijo' : 'Usar prefijo' }}</button>
            <slot name="action"/><slot name="default"/>

        </template>
        <template #inputGroupPrepend>
            <span v-if="usePrefix" :class="'fg-field__prefix'" v-text="prefix"></span>
        </template>
        <template #defaultAppend>
            <slot name="defaultAppend"></slot>
        </template>
        <template #inputGroupAppend>
            <slot name="inputGroupAppend"></slot>
        </template>
    </InputText>
</template>

<script>
import InputText from "@System/Components/InputText.vue";
import {countTextLength} from "@/Shared/TextLength.js";

export default {
    name: "InternalCodeInput",
    components: {InputText},
    inheritAttrs: false,
    emits: ["togglePrefix"],
    props: {
        prefix: {type: String, default: ""},
        usePrefix: Boolean,
        maxlength: {type: [String, Number], default: 50},
        lengthUnit: {type: String, default: "utf16"},
        transformValue: {type: Function, required: true}
    },
    computed: {
        prefixLength() {
            return this.usePrefix ? countTextLength(this.prefix, this.lengthUnit) : 0;
        },
        editableLimit() {
            return this.maxlength === null ? null : Math.max(1, Number(this.maxlength) - this.prefixLength);
        }
    }
};
</script>
