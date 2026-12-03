<template>
    <FgField  class="fg-field--textarea" :label="title" :required="isRequired" :input-id="controlId" :error="hasTextBottom ? textBottomInfo : null" :help="help">
        <template #action><slot name="default"/></template>
        <template #default="{describedBy}">
            <div :class="['fg-field__control', {'fg-field__control--invalid': hasError}]">
                <textarea :id="controlId" :value="displayValue" class="fg-input" :placeholder="placeholder" :disabled="disabled" :maxlength="nativeMaxlength" :rows="rows"
                    :aria-required="isRequired || undefined" :aria-invalid="hasError || undefined" :aria-describedby="describedBy" @paste="captureTextPaste" @beforeinput="captureBeforeTextInput" @input="handleTextInput" @compositionstart="startTextComposition" @compositionend="endTextComposition" @keyup.enter="handleEnterKey"/>
                <span v-if="maxlength && showCharCounter" class="fg-field__counter">{{ currentLength }} / {{ maxlength }}</span>
            </div>
        </template>
    </FgField>


</template>

<script>
import FgField from "./Figma/FgField.vue";
import {useId} from "vue";
import { generalConfig } from "../Helpers/Constants.js";
import {countTextLength} from "../../Shared/TextLength.js";
import {textInputLengthMixin, limitTextEdit, writeTextInputValue} from "../../Shared/TextInputLength.js";

export default {
    name: "InputTextArea",
    components: {FgField},
    mixins: [textInputLengthMixin],
    setup() {
        return {controlId: useId()};
    },
    emits: ["enterKeyPressed", "update:modelValue", "input", "change"],
    props: {
        help: {type: String, default: ""},
        lengthUnit: {type: String, default: "utf16", validator: value => ["utf16", "codePoint"].includes(value)},
        showCharCounter: {type: Boolean, default: true},
        modelValue: {
            type: [String, Number],
            default: ""
        },
        // Div - Show
        hasDiv: {
            type: Boolean,
            required: false,
            default: false
        },
        divClass: {
            type: Array,
            required: false,
            default: []
        },
        // Div - Title
        title: {
            type: String,
            required: false,
            default: ""
        },
        titleClass: {
            type: Array,
            required: false,
            default: ["fg-field__label"]
        },
        // Input - Required
        isRequired: {
            type: Boolean,
            required: false,
            default: false
        },
        requiredLabel: {
            type: String,
            required: false,
            default: generalConfig.forms.inputs.required
        },
        requiredClass: {
            type: Array,
            required: false,
            default: ["fg-required"]
        },
        // Input - Props
        inputClass:{
            type: Array,
            required: false,
            default: ["form-control", "no-resize"]
        },
        placeholder: {
            type: String,
            required: false,
            default: ""
        },
        disabled: {
            type: Boolean,
            required: false,
            default: false
        },
        maxlength: {
            type: [String, Number],
            required: false,
            default: generalConfig.forms.inputs.maxlength
        },
        rows: {
            type: [String, Number],
            required: false,
            default: 4
        },
        // Text Bottom
        hasTextBottom: {
            type: Boolean,
            required: false,
            default: false
        },
        textBottomType: {
            type: String,
            required: false,
            default: "first"
        },
        textBottomClass: {
            type: Array,
            required: false,
            default: [generalConfig.forms.errors.styles.default]
        },
        textBottomInfo: {
            type: Array,
            required: false,
            default: []
        },
        // Sizes
        xl: {
            type: [String, Number],
            required: false,
            default: "12"
        },
        lg: {
            type: [String, Number],
            required: false,
            default: "12"
        },
        md: {
            type: [String, Number],
            required: false,
            default: "12"
        },
        sm: {
            type: [String, Number],
            required: false,
            default: "12"
        }
    },
    computed: {
        currentLength() {
            return countTextLength(this.lengthUnit === "codePoint" ? this.modelValue : this.modelValue || "", this.lengthUnit);
        },
        hasError() {

            return Boolean(this.textBottom);

        },
        textBottom() {

            try {

                return this.textBottomInfo.length > 0 ? this.textBottomInfo[0] : "";

            }catch(e) {

                return e;

            }

        },
        divSizeClass() {

            return `form-group col-xl-${this.xl} col-lg-${this.lg} col-md-${this.md} col-sm-${this.sm}`;

        }
    },
    methods: {
        updateValue(input, before = null) {

            const raw = typeof input === "object" && input !== null ? input.value : input;
            const limited = this.lengthUnit === "codePoint" ? limitTextEdit(raw, this.maxlength, this.lengthUnit, before) : {value: raw};
            const value = limited.value;
            if(this.lengthUnit === "codePoint" && typeof input === "object" && input !== null) writeTextInputValue(input, value, limited.caret);

            this.$emit("update:modelValue", value);
            this.$emit("input", value);
            this.$emit("change", value);

        },
        handleEnterKey(event) {

            if(this.lengthUnit === "codePoint" && (this.isTextComposing || event?.isComposing)) return;

            this.$emit("enterKeyPressed");

        }
    }
};
</script>
