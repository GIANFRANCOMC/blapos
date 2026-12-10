<template>
    <FgField :label="label" :required="Boolean(field?.required)" :error="error" :help="help" :data-validation-field="name">
        <template #default="{id, invalid, describedBy}">
            <div v-if="type === 'select'">
                <select :id="id" class="form-select" :class="{'is-invalid': invalid}" :value="modelValue"
                    :name="name" :disabled="unavailable" :required="field?.required" :aria-invalid="invalid || undefined"
                    :aria-describedby="describedBy" @change="$emit('update:modelValue', $event.target.value)">
                    <option v-for="option in options" :key="option" :value="option">{{ optionLabels[option] || option }}</option>
                </select>
            </div>
            <div v-else :class="['fg-field__control', {'fg-field__control--invalid': invalid}]">
                <textarea v-if="type === 'textarea'" :id="id" class="fg-input platform-announcement-message" :value="displayValue"
                    :name="name" :rows="rows" :placeholder="placeholder" :maxlength="nativeMaxlength" :disabled="unavailable"
                    :required="field?.required" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"
                    @paste="captureTextPaste" @beforeinput="captureBeforeTextInput" @input="handleTextInput"
                    @compositionstart="startTextComposition" @compositionend="endTextComposition"/>
                <LocalizedDateField v-else-if="isDateField" :id="id" class="fg-input" :model-value="modelValue" :type="type"
                    :name="name" :placeholder="placeholder" :min="field?.attrs.min" :max="field?.attrs.max"
                    :disabled="unavailable" :required="field?.required" :aria-invalid="invalid || undefined"
                    :aria-describedby="describedBy" @update:modelValue="$emit('update:modelValue', $event)"/>
                <input v-else :id="id" class="fg-input" :value="displayValue" :type="type" :name="name" :autocomplete="autocomplete"
                    :placeholder="placeholder" :maxlength="nativeMaxlength" :minlength="field?.attrs.minlength" :min="field?.attrs.min" :max="field?.attrs.max"
                    :disabled="unavailable" :required="field?.required" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"
                    @paste="captureTextPaste" @beforeinput="captureBeforeTextInput" @input="handleTextInput"
                    @compositionstart="startTextComposition" @compositionend="endTextComposition"/>
                <span v-if="suffix" class="fg-field__counter">{{ suffix }}</span>
                <span v-if="field?.attrs.showCharCounter" class="fg-field__counter">{{ usedLength }} / {{ maxlength }}</span>
            </div>
        </template>
    </FgField>
</template>

<script>
import FgField from "../../System/Components/Figma/FgField.vue";
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import {countTextLength} from "../../Shared/TextLength.js";
import {limitTextEdit, textInputLengthMixin, writeTextInputValue} from "../../Shared/TextInputLength.js";

export default {
    name: "PlatformFormField",
    components: {FgField, LocalizedDateField},
    mixins: [textInputLengthMixin],
    emits: ["update:modelValue"],
    props: {
        name: String, label: String, field: Object, error: [String, Array], help: String,
        modelValue: [String, Number], type: {type: String, default: "text"}, rows: {type: Number, default: 4},
        disabled: Boolean, placeholder: String, suffix: String, autocomplete: String,
        options: {type: Array, default: () => []}, optionLabels: {type: Object, default: () => ({})}
    },
    computed: {
        isDateField() { return ["date", "datetime-local", "month"].includes(this.type); },
        unavailable() { return this.disabled || !this.field || this.field.attrs.disabled; },
        maxlength() { return this.field?.attrs.maxlength ?? undefined; },
        lengthUnit() { return this.field?.attrs.lengthUnit || "utf16"; },
        usedLength() { return countTextLength(this.modelValue, this.lengthUnit); }
    },
    methods: {
        updateValue(input, before) {
            if(this.lengthUnit === "codePoint" && this.maxlength) {
                const {value, caret} = limitTextEdit(input.value, this.maxlength, this.lengthUnit, before);
                writeTextInputValue(input, value, caret);
            }
            this.$emit("update:modelValue", input.value);
        }
    }
};
</script>
