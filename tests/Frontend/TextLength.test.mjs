import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {parse, compileScript} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import {parse as parseJs} from "@babel/parser";
import {countTextLength, truncateText} from "../../resources/js/Shared/TextLength.js";
import {textInputLengthMixin, limitTextEdit, writeTextInputValue} from "../../resources/js/Shared/TextInputLength.js";
import {formatValidationDetail} from "../../resources/js/Shared/ValidationFeedback.js";

const read = file => readFileSync(new URL("../../" + file, import.meta.url), "utf8");
const generalConfig = {forms: {inputs: {required: "*", maxlength: 999}, errors: {styles: {default: "text-danger"}}}};
const shared = {countTextLength, truncateText, textInputLengthMixin, limitTextEdit, writeTextInputValue, formatValidationDetail, generalConfig};

function component(file, dependencies = {}) {
    const {descriptor, errors} = parse(read("resources/js/System/Components/" + file), {filename: file});
    assert.deepEqual(errors, []);
    const compiled = descriptor.scriptSetup ? compileScript(descriptor, {id: file, inlineTemplate: true}) : descriptor.script;
    const scope = {...shared, ...dependencies};
    const script = compiled.content.replace(/import\s+([\s\S]*?)\s+from\s+["']([^"']+)["'];?/g, (_, bindings, module) => {
        if(module === "vue") for(const binding of bindings.replace(/[{}]/g, "").split(",")) {
            const [original, alias = original] = binding.trim().split(/\s+as\s+/);
            scope[alias] = Vue[original];
        }
        return "";
    }).replace(/^import\s+["'][^"']+["'];?\s*$/gm, "").replace("export default", "return");
    const result = new Function(...Object.keys(scope), script)(...Object.values(scope));
    if(!descriptor.scriptSetup) result.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return result;
}

const FgField = component("Figma/FgField.vue");
const InputBase = component("InputBase.vue", {FgField, LocalizedDateField: {}});
const InputText = component("InputText.vue", {InputBase});
const InputTextArea = component("InputTextArea.vue", {FgField});

function instance(component, props, emit) {
    const sources = [...(component.mixins || []), component];
    const vm = {$attrs: {}, $slots: {}, $refs: {}, $emit: emit};
    for(const source of sources) for(const [name, definition] of Object.entries(source.props || {})) {
        vm[name] = typeof definition.default === "function" && definition.type !== Function ? definition.default() : definition.default;
    }
    Object.assign(vm, props);
    for(const source of sources) {
        if(source.data) Object.assign(vm, source.data.call(vm));
        for(const [name, method] of Object.entries(source.methods || {})) vm[name] = method.bind(vm);
        for(const [name, method] of Object.entries(source.computed || {})) Object.defineProperty(vm, name, {get: method.bind(vm), configurable: true});
    }
    return vm;
}

function input(value, start = String(value).length, end = start) {
    let text = String(value);
    return {
        get value() {return text;},
        set value(value) {text = String(value); this.selectionStart = this.selectionEnd = text.length;},
        selectionStart: start, selectionEnd: end, selectionDirection: "none",
        setSelectionRange(start, end, direction = "none") {Object.assign(this, {selectionStart: start, selectionEnd: end, selectionDirection: direction});}
    };
}

function editor(props = {}, area = false) {
    const events = [];
    let field, control;
    const receive = (event, value) => {
        events.push([event, value]);
        if(event === "update:modelValue") field.modelValue = control.modelValue = value;
    };
    if(area) field = control = instance(InputTextArea, props, receive);
    else {
        field = instance(InputText, props, receive);
        control = instance(InputBase, {...props, maxlength: field.effectiveMaxlength}, (event, value) => {
            if(event === "update:modelValue") field.handleUpdate(value);
            else receive(event, value);
        });
    }
    const element = input(props.modelValue ?? "");
    return {field, control, element, events};
}

function replace(editor, {start, end = start, text, inputType = "insertFromPaste"}) {
    const {control, element} = editor;
    element.setSelectionRange(start, end);
    control.captureBeforeTextInput({target: element, inputType});
    const candidate = element.value.slice(0, start) + text + element.value.slice(end);
    element.value = candidate;
    element.setSelectionRange(start + text.length, start + text.length);
    control.handleTextInput({target: element, inputType, isComposing: false});
}

test("la unidad opt-in cuenta puntos Unicode, sin confundirlos con UTF-16 ni grafemas", () => {
    for(const [value, points, units] of [["José", 4, 4], ["😀", 1, 2], ["𠜎", 1, 2], ["e\u0301", 2, 2], ["👨‍👩‍👧‍👦", 7, 11], ["🇵🇪", 2, 4], ["✌️", 2, 2]]) {
        assert.equal(countTextLength(value, "codePoint"), points, value);
        assert.equal(countTextLength(value), units, value);
    }
    assert.equal(countTextLength(null, "codePoint"), 0);
    assert.equal(countTextLength(0, "codePoint"), 1);
    assert.equal(truncateText("A😀B", 2, "codePoint"), "A😀");
    assert.equal(truncateText("😀B", 1, "codePoint"), "😀");
    assert.equal(truncateText("👨‍👩‍👧‍👦", 2, "codePoint"), "👨‍");
    assert.equal(truncateText("😀", 1).length, 1, "el default conserva unidades UTF-16");
    assert.equal(truncateText("texto", null, "codePoint"), "texto");
    assert.equal(truncateText("texto", 0, "codePoint"), "");
});

test("SSR conserva cien emoji completos, cuenta su límite y no usa maxlength nativo en codePoint", async () => {
    for(const Control of [InputText, InputTextArea]) {
        const html = await renderToString(Vue.createSSRApp({render: () => Vue.h(Control, {title: "Nombre", modelValue: "😀".repeat(100), maxlength: 100, lengthUnit: "codePoint"})}));
        assert.doesNotMatch(html, /maxlength=/);
        assert.ok(html.includes("😀".repeat(100)));
        assert.match(html, /100(?:<\/span>)? \/ 100/);
        const over = await renderToString(Vue.createSSRApp({render: () => Vue.h(Control, {title: "Nombre", modelValue: "😀".repeat(101), maxlength: 100, lengthUnit: "codePoint"})}));
        assert.ok(over.includes("😀".repeat(101)), "no corta silenciosamente valores recibidos por props");
        assert.match(over, /101(?:<\/span>)? \/ 100/);
    }
});

test("los controles heredados mantienen maxlength UTF-16, prefijo de Productos y filtros sin contador", async () => {
    const product = await renderToString(Vue.createSSRApp({render: () => Vue.h(InputText, {title: "Código interno", modelValue: "ABCDEFG", maxlength: 45, counterOffset: 5})}));
    assert.match(product, /maxlength="45"/);
    assert.match(product, />12<\/span> \/ 50/);
    const legacy = await renderToString(Vue.createSSRApp({render: () => Vue.h(InputText, {modelValue: "😀", maxlength: 100})}));
    assert.match(legacy, /maxlength="100"/);
    assert.match(legacy, />2<\/span> \/ 100/);
    for(const Control of [InputText, InputTextArea]) {
        const filter = await renderToString(Vue.createSSRApp({render: () => Vue.h(Control, {title: "Búsqueda", modelValue: "Texto", maxlength: 100, lengthUnit: "codePoint", showCharCounter: false})}));
        assert.doesNotMatch(filter, /fg-field__counter/);
    }
});

test("maxlength null es un límite ausente explícito mientras omitirlo conserva el default heredado de Base", async () => {
    for(const [props, expected] of [[{maxlength: null, lengthUnit: "codePoint"}, null], [{}, 999]]) {
        const observed = [];
        const app = Vue.createSSRApp({render: () => Vue.h(InputText, {title: "Documento", modelValue: "Texto", ...props})});
        app.mixin({created() {if(this.$options.name === "InputBase") observed.push(this.maxlength);}});
        const html = await renderToString(app);
        assert.deepEqual(observed, [expected]);
        if(expected === null) assert.doesNotMatch(html, /maxlength=|fg-field__counter/);
        else assert.match(html, /maxlength="999"/);
    }
    const unlimited = editor({modelValue: "", maxlength: null, lengthUnit: "codePoint"});
    replace(unlimited, {start: 0, text: "😀".repeat(1000)});
    assert.equal(unlimited.element.value, "😀".repeat(1000));
    assert.equal(unlimited.field.currentLength, 1000);
    assert.equal(unlimited.field.shouldShowCharCounter, false);
    assert.ok(unlimited.events.every(([, value]) => value === "😀".repeat(1000)));
});

test("pegar y reemplazar conservan la cola del nombre y los tres eventos contienen el mismo texto", () => {
    for(const area of [false, true]) {
        const edit = editor({modelValue: "ABCD", maxlength: 6, lengthUnit: "codePoint"}, area);
        replace(edit, {start: 2, text: "😀😎🌟Z"});
        assert.equal(edit.element.value, "AB😀😎CD");
        assert.equal(edit.element.selectionStart, 6);
        assert.deepEqual(edit.events, [["update:modelValue", "AB😀😎CD"], ["input", "AB😀😎CD"], ["change", "AB😀😎CD"]]);
        assert.equal(edit.field.currentLength, 6);
        const selected = editor({modelValue: "A😀B", maxlength: 3, lengthUnit: "codePoint"}, area);
        replace(selected, {start: 1, end: 3, text: "👩‍🚀ZZ"});
        assert.equal(selected.element.value, "A👩B");
        assert.equal(selected.element.selectionStart, 3);
        const beginning = editor({modelValue: "Tail", maxlength: 6, lengthUnit: "codePoint"}, area);
        replace(beginning, {start: 0, text: "😀😀😀"});
        assert.equal(beginning.element.value, "😀😀Tail");
    }
});

test("paste sin beforeinput conserva la cola y limita sólo la inserción al reemplazar cinco caracteres", () => {
    const original = "ABCDE" + "x".repeat(90) + "TAILZ";
    for(const area of [false, true]) {
        const edit = editor({modelValue: original, maxlength: 100, lengthUnit: "codePoint"}, area);
        edit.element.setSelectionRange(5, 10);
        edit.control.captureTextPaste({target: edit.element});
        edit.element.value = original.slice(0, 5) + "😀".repeat(20) + original.slice(10);
        edit.element.setSelectionRange(45, 45);
        edit.control.handleTextInput({target: edit.element, data: null, inputType: "insertFromPaste"});
        const expected = "ABCDE" + "😀".repeat(5) + original.slice(10);
        assert.equal(edit.element.value, expected);
        assert.equal(edit.field.currentLength, 100);
        assert.equal(edit.element.selectionStart, 15);
        assert.ok(edit.element.value.endsWith("TAILZ"));
        assert.deepEqual(edit.events, [["update:modelValue", expected], ["input", expected], ["change", expected]]);
    }
});

test("input con datos y caret exactos reconstruye una inserción sin inventar rangos cuando faltan datos", () => {
    const original = "ABCDE" + "x".repeat(90) + "TAILZ";
    for(const area of [false, true]) {
        const edit = editor({modelValue: original, maxlength: 100, lengthUnit: "codePoint"}, area);
        edit.element.value = original.slice(0, 5) + "😀".repeat(20) + original.slice(10);
        edit.element.setSelectionRange(45, 45);
        edit.control.handleTextInput({target: edit.element, data: "😀".repeat(20), inputType: "insertText"});
        assert.equal(edit.element.value, "ABCDE" + "😀".repeat(5) + original.slice(10));
        assert.equal(edit.element.selectionStart, 15);
        assert.equal(edit.field.currentLength, 100);
    }
    const unknown = editor({modelValue: original, maxlength: 100, lengthUnit: "codePoint"});
    unknown.element.value = "😀".repeat(101);
    unknown.control.handleTextInput({target: unknown.element, data: null, inputType: "insertFromPaste"});
    assert.equal(unknown.element.value, "😀".repeat(100));
});

test("borrar en un valor inicialmente sobre el límite no elimina silenciosamente el resto", () => {
    const edit = editor({modelValue: "ABCDE", maxlength: 3, lengthUnit: "codePoint"});
    replace(edit, {start: 1, end: 2, text: "", inputType: "deleteContentBackward"});
    assert.equal(edit.element.value, "ACDE");
    assert.equal(edit.element.selectionStart, 1);
    assert.equal(edit.field.currentLength, 4);
});

test("el fallback sin beforeinput corta por puntos completos y conserva el rango de selección", () => {
    const edit = editor({modelValue: "", maxlength: 3, lengthUnit: "codePoint"});
    edit.element.value = "A😀BC";
    edit.element.setSelectionRange(1, 3, "backward");
    edit.control.handleTextInput({target: edit.element});
    assert.equal(edit.element.value, "A😀B");
    assert.deepEqual([edit.element.selectionStart, edit.element.selectionEnd, edit.element.selectionDirection], [1, 3, "backward"]);
});

test("IME conserva el borrador completo hasta terminar y sólo confirma una vez sin perder el sufijo", () => {
    for(const area of [false, true]) {
        const edit = editor({modelValue: "ABCD", maxlength: 6, lengthUnit: "codePoint"}, area);
        edit.element.setSelectionRange(2, 2);
        edit.control.startTextComposition({target: edit.element});
        edit.element.value = "AB漢字語CD";
        edit.element.setSelectionRange(5, 5);
        edit.control.handleTextInput({target: edit.element, isComposing: true});
        edit.control.handleEnterKey({isComposing: true});
        assert.deepEqual(edit.events, []);
        assert.equal(edit.control.displayValue, "AB漢字語CD");
        assert.equal(edit.element.value, "AB漢字語CD");
        edit.control.endTextComposition({target: edit.element});
        assert.equal(edit.element.value, "AB漢字CD");
        assert.equal(edit.element.selectionStart, 4);
        assert.equal(edit.field.currentLength, 6);
        assert.equal(edit.events.length, 3);
        edit.control.handleTextInput({target: edit.element, isComposing: false, inputType: "insertCompositionText"});
        assert.equal(edit.events.length, 3, "el input posterior del navegador no duplica el commit");
    }
});

test("la transformación y eliminación de espacios se ejecutan una vez al confirmar", () => {
    let transforms = 0;
    const edit = editor({modelValue: "AB", maxlength: 4, lengthUnit: "codePoint", noWhitespace: true, transformValue: value => {transforms++; return value.toUpperCase();}});
    replace(edit, {start: 1, text: " \t😀"});
    assert.equal(transforms, 1);
    assert.equal(edit.element.value, "A😀B");
    assert.equal(edit.element.selectionStart, 3);
    assert.equal(edit.events.length, 3);
    assert.ok(edit.events.every(([, value]) => value === "A😀B"));
});

test("cambiar el límite de cien a setenta y tres actualiza el contador y la siguiente edición", () => {
    const edit = editor({modelValue: "😀".repeat(74), maxlength: 100, lengthUnit: "codePoint"});
    edit.field.maxlength = edit.control.maxlength = 73;
    assert.equal(edit.field.currentLength, 74);
    assert.equal(edit.field.maxlengthValue, 73);
    assert.equal(edit.control.nativeMaxlength, undefined);
    edit.element.value = "😀".repeat(75);
    edit.control.handleTextInput({target: edit.element});
    assert.equal(edit.element.value, "😀".repeat(73));
    assert.equal(edit.field.currentLength, 73);
});

test("las reglas min/max opt-in usan la misma longitud y mantienen el contrato heredado", () => {
    const source = read("resources/js/System/Helpers/ValidationHelpers.js");
    const declarations = parseJs(source, {sourceType: "module"}).program.body.filter(node => node.type !== "ImportDeclaration")
        .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node).filter(Boolean).map(node => source.slice(node.start, node.end)).join("\n");
    const Utils = {isDefined: ({value}) => value !== "" && value != null};
    const validateField = new Function("Utils", "countTextLength", `${declarations}\nreturn validateField;`)(Utils, countTextLength);
    assert.deepEqual(validateField("😀".repeat(100), {maxLength: 100, lengthUnit: "codePoint"}), []);
    assert.equal(validateField("😀".repeat(100), {maxLength: 100}).length, 1);
    assert.equal(validateField("😀".repeat(99), {minLength: 100, lengthUnit: "codePoint"}).length, 1);
    assert.deepEqual(validateField("😀".repeat(73), {maxLength: 73, lengthUnit: "codePoint"}), []);
    assert.equal(validateField("😀".repeat(74), {maxLength: 73, lengthUnit: "codePoint"}).length, 1);
    assert.equal(validateField("e\u0301", {maxLength: 1, lengthUnit: "codePoint"}).length, 1);
    assert.equal(validateField("👨‍👩‍👧‍👦", {maxLength: 6, lengthUnit: "codePoint"}).length, 1);
    assert.deepEqual(validateField("", {maxLength: 1, lengthUnit: "codePoint"}), []);
    assert.deepEqual(validateField("", {required: true, custom: () => "Relación pendiente.", lengthUnit: "codePoint"}), ["Completa este campo.", "Relación pendiente."]);
});
