import {countTextLength, truncateText} from "./TextLength.js";

function editSnapshot(input, inputType = "") {
    return {value: input.value, start: input.selectionStart, end: input.selectionEnd, inputType};
}

/** Some editing tools emit input only; accept a reconstruction only when all text matches exactly. */
function snapshotFromInputData(input, event, previousValue) {
    if(typeof event.data !== "string" || !event.inputType?.startsWith("insert")
        || !Number.isInteger(input.selectionStart) || input.selectionStart !== input.selectionEnd) return null;
    const previous = String(previousValue ?? "");
    const start = input.selectionStart - event.data.length;
    const removed = previous.length + event.data.length - input.value.length;
    const end = start + removed;
    if(start < 0 || removed < 0 || end > previous.length || previous.slice(0, start) + event.data + previous.slice(end) !== input.value) return null;
    return {value: previous, start, end, inputType: event.inputType};
}

/** Preserve unselected text when a browser beforeinput snapshot identifies the insertion. */
export function limitTextEdit(value, maximum, unit = "utf16", before = null) {
    const text = String(value ?? "");
    const numericLimit = maximum == null || maximum === "" ? NaN : Number(maximum);
    if(!Number.isFinite(numericLimit) || numericLimit < 0) return {value: text, caret: null};
    if(unit === "codePoint" && before?.inputType?.startsWith("delete")) return {value: text, caret: null};
    if(unit === "codePoint" && before && Number.isInteger(before.start) && Number.isInteger(before.end)) {
        const prefix = before.value.slice(0, before.start);
        const suffix = before.value.slice(before.end);
        if(text.length >= prefix.length + suffix.length && text.startsWith(prefix) && text.endsWith(suffix)) {
            const insertion = text.slice(prefix.length, text.length - suffix.length);
            const capacity = Math.max(0, Math.floor(numericLimit) - countTextLength(prefix + suffix, unit));
            const accepted = truncateText(insertion, capacity, unit);
            return {value: prefix + accepted + suffix, caret: prefix.length + accepted.length};
        }
    }
    return {value: truncateText(text, numericLimit, unit), caret: null};
}

export function writeTextInputValue(input, value, caret = null) {
    if(input.value === value) return;
    const start = input.selectionStart, end = input.selectionEnd, direction = input.selectionDirection;
    input.value = value;
    if(typeof start === "number" && typeof end === "number" && typeof input.setSelectionRange === "function") {
        input.setSelectionRange(Math.min(caret ?? start, value.length), Math.min(caret ?? end, value.length), direction || "none");
    }
}

/** Apply the editor's text policy to native inputs in a confirmation dialog. */
export function bindTextLength(input, maximum, unit = "codePoint") {
    if(!input || !Number.isInteger(Number(maximum)) || Number(maximum) < 1) return;
    if(unit !== "codePoint") {
        input.maxLength = Number(maximum);
        return;
    }

    input.removeAttribute("maxlength");
    let before = null;
    let composing = false;
    const accept = () => {
        const {value, caret} = limitTextEdit(input.value, maximum, unit, before);
        writeTextInputValue(input, value, caret);
        before = null;
    };
    input.addEventListener("beforeinput", event => { if(!composing) before = editSnapshot(input, event.inputType); });
    input.addEventListener("paste", () => { if(!composing) before = editSnapshot(input, "insertFromPaste"); });
    input.addEventListener("compositionstart", () => { composing = true; before = editSnapshot(input, "insertCompositionText"); });
    input.addEventListener("compositionend", () => { composing = false; accept(); });
    input.addEventListener("input", event => { if(!composing && !event.isComposing) accept(); });
}

/** Shared IME lifecycle; legacy UTF-16 controls keep their existing event behavior. */
export const textInputLengthMixin = {
    data() {
        return {isTextComposing: false, compositionDraft: "", compositionSnapshot: null, beforeTextInput: null, committedComposition: null};
    },
    computed: {
        nativeMaxlength() {return this.lengthUnit === "codePoint" ? undefined : this.maxlength;},
        displayValue() {return this.lengthUnit === "codePoint" && this.isTextComposing ? this.compositionDraft : this.modelValue;}
    },
    methods: {
        captureBeforeTextInput(event) {
            if(this.lengthUnit === "codePoint" && !this.isTextComposing) this.beforeTextInput = editSnapshot(event.target, event.inputType);
        },
        captureTextPaste(event) {
            if(this.lengthUnit === "codePoint" && !this.isTextComposing) this.beforeTextInput = editSnapshot(event.target, "insertFromPaste");
        },
        handleTextInput(event) {
            const input = event.target;
            if(this.lengthUnit === "codePoint") {
                if(this.isTextComposing || event.isComposing) {
                    this.isTextComposing = true;
                    this.compositionSnapshot ||= this.beforeTextInput;
                    this.compositionDraft = input.value;
                    return;
                }
                const committed = this.committedComposition;
                this.committedComposition = null;
                if(committed !== null && committed === input.value) {
                    this.beforeTextInput = null;
                    return;
                }
            }
            const before = this.beforeTextInput || (this.lengthUnit === "codePoint" ? snapshotFromInputData(input, event, this.modelValue) : null);
            this.beforeTextInput = null;
            this.updateValue(input, before);
        },
        startTextComposition(event) {
            if(this.lengthUnit !== "codePoint") return;
            this.isTextComposing = true;
            this.compositionDraft = event.target.value;
            this.compositionSnapshot = editSnapshot(event.target, "insertCompositionText");
            this.beforeTextInput = null;
            this.committedComposition = null;
        },
        endTextComposition(event) {
            if(this.lengthUnit !== "codePoint" || !this.isTextComposing) return;
            this.isTextComposing = false;
            const before = this.compositionSnapshot;
            this.compositionSnapshot = null;
            this.beforeTextInput = null;
            this.updateValue(event.target, before);
            this.committedComposition = event.target.value;
            this.compositionDraft = "";
        }
    }
};
