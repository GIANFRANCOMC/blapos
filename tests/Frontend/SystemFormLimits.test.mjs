import assert from "node:assert/strict";
import test from "node:test";

globalThis.window = {location: new URL("http://demo.blapos.test")};
const {systemFieldAttrs, systemFormBound, systemFormLimitErrors, systemFormReady, systemFormRules, bindSystemTextLimit} =
    await import("../../resources/js/System/Helpers/SystemFormLimits.js");
const {validateField} = await import("../../resources/js/System/Helpers/ValidationHelpers.js");

const text = (maxLength, extra = {}) => ({
    type: "string", required: false, nullable: true, lengthUnit: "codePoint", maxLength,
    messages: {maxLength: "Usa :max caracteres o menos."}, ...extra
});
function set(fields) {
    window.systemFormLimits = {example: {version: 1, fields}};
}

test("a limit from the server reaches the control, legacy rule composition and Unicode validation", () => {
    set({reason: text(3)});
    assert.equal(systemFormReady("example"), true);
    assert.equal(systemFormBound("example", "reason"), 3);
    assert.equal(systemFieldAttrs("example", "reason").maxlength, 3);
    assert.equal(systemFieldAttrs("example", "reason").lengthUnit, "codePoint");

    const view = systemFormRules("example", {reason: {required: true, custom: value => value === "x" ? "Motivo no disponible." : null}});
    assert.deepEqual(validateField("", view.reason), ["Completa este campo."]);
    assert.deepEqual(validateField("x", view.reason), ["Motivo no disponible."]);
    assert.deepEqual(systemFormLimitErrors("example", {reason: "🙂🙂🙂"}), {});
    const draft = {reason: "🙂🙂🙂🙂 "};
    assert.deepEqual(systemFormLimitErrors("example", draft), {reason: ["Usa 3 caracteres o menos."]});
    assert.equal(draft.reason, "🙂🙂🙂🙂 ");
});

test("nested row keys, aliases, and collection limits retain precise error destinations", () => {
    set({
        "details": {type: "array", nullable: true, required: false, maxItems: 2, messages: {maxItems: "Selecciona :max filas o menos."}},
        "details.*.reason": text(3)
    });
    const aliases = {details: "rows"};
    assert.deepEqual(systemFormLimitErrors("example", {rows: []}, {aliases}), {});
    assert.equal(systemFieldAttrs("example", "details.0.reason").maxlength, 3);
    assert.deepEqual(systemFormLimitErrors("example", {rows: [{reason: "abcd"}, {reason: "ok"}, {}]}, {aliases}), {
        rows: ["Selecciona 2 filas o menos."], "rows.0.reason": ["Usa 3 caracteres o menos."]
    });
});

test("calendar constraints adjust the end control and reject one day past its inclusive bound", () => {
    set({
        from: {type: "date", required: true, nullable: false},
        to: {type: "date", required: true, nullable: false, afterOrEqual: "from", maxSpanDays: 366,
            messages: {afterOrEqual: "La fecha final debe ser igual o posterior a la inicial.", maxDate: "Selecciona un periodo de hasta :max días."}}
    });
    const values = {from: "2024-02-29", to: "2025-02-28"};
    const attr = systemFieldAttrs("example", "to", {values});
    assert.equal(attr.min, values.from);
    assert.equal(attr.max, values.to);
    assert.deepEqual(systemFormLimitErrors("example", values), {});
    assert.deepEqual(systemFormLimitErrors("example", {...values, to: "2025-03-01"}), {to: ["Selecciona un periodo de hasta 366 días."]});
});

test("an optional local end time must be strictly after the scheduled time", () => {
    const dateTime = {type: "date", dateTime: true, required: false, nullable: true};
    const message = "El fin esperado debe ser posterior a la fecha programada.";
    set({
        scheduled_at: dateTime,
        expected_end_at: {...dateTime, after: "scheduled_at", messages: {after: message}}
    });

    const start = {scheduled_at: "2026-12-31T23:59"};
    const nextMinute = "2027-01-01T00:00";
    assert.equal(systemFieldAttrs("example", "expected_end_at", {values: start}).min, nextMinute);
    assert.deepEqual(systemFormLimitErrors("example", {...start, expected_end_at: start.scheduled_at}), {expected_end_at: [message]});
    assert.deepEqual(systemFormLimitErrors("example", {...start, expected_end_at: "2026-12-31T23:58"}), {expected_end_at: [message]});
    assert.deepEqual(systemFormLimitErrors("example", {...start, expected_end_at: nextMinute}), {});
    assert.deepEqual(systemFormLimitErrors("example", {...start, expected_end_at: ""}), {});
});

test("native controls retain the surrounding text and IME until composition ends", () => {
    set({reason: text(3)});
    const handlers = {};
    const input = {
        value: "ab", selectionStart: 1, selectionEnd: 1,
        removeAttribute(name) { assert.equal(name, "maxlength"); },
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; },
        addEventListener(name, handle) { handlers[name] = handle; }
    };
    bindSystemTextLimit(input, "example", "reason");
    handlers.beforeinput({inputType: "insertText"});
    input.value = "a🙂🙂b";
    handlers.input({isComposing: false});
    assert.equal(input.value, "a🙂b");

    handlers.compositionstart();
    input.value = "a🙂漢b";
    handlers.input({isComposing: true});
    assert.equal(input.value, "a🙂漢b");
    handlers.compositionend();
    assert.equal(input.value, "a🙂b");
});

test("missing contract leaves fields disabled and rejects a draft without fabricated defaults", () => {
    window.systemFormLimits = {};
    assert.equal(systemFormReady("example"), false);
    assert.equal(systemFieldAttrs("example", "reason").disabled, true);
    assert.match(systemFormLimitErrors("example", {reason: "texto"})._form[0], /preparar la validación/);
});
