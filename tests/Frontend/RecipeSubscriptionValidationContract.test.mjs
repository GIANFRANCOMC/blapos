import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {countTextLength} from "../../resources/js/Shared/TextLength.js";
import {recipeValidationProjection} from "../../resources/js/System/Pages/Catalogs/recipes/recipeValidation.js";
import {subscriptionValidationProjection} from "../../resources/js/System/Pages/Catalogs/subscriptions/subscriptionValidation.js";

const source = readFileSync(new URL("../../resources/js/System/Helpers/ValidationHelpers.js", import.meta.url), "utf8");
const validator = new Function("Utils", "countTextLength",
    source.replace(/^import .*;\s*$/gm, "").replace(/^export /gm, "") + "\nreturn validateField;");
const validateField = validator({isDefined: ({value}) => value !== undefined && value !== null && value !== ""}, countTextLength);

const field = (type, attrs = {}) => ({
    type, required: false, nullable: true,
    messages: {
        required: "Completa este dato.", requiredWith: "Selecciona un insumo o elimina su cantidad.", type: "Revisa el tipo.",
        maxLength: "Usa hasta :max caracteres.", maxItems: "Agrega hasta :max registros.",
        min: "El valor mínimo es :min.", max: "El valor máximo es :max."
    },
    ...attrs
});
const text = maxLength => field("string", {maxLength, lengthUnit: "codePoint"});
const count = maxItems => field("array", {maxItems});

function recipeContract() {
    const fields = {
        item_id: field("integer", {required: true, nullable: false}),
        yield_quantity: field("number", {required: true, nullable: false, min: 0.001, max: 80}),
        waste_percentage: field("number", {min: 0, max: 100}),
        preparation_notes: text(12), status: field("string"), components: count(1), toppings: count(2), options: count(3),
        "toppings.*.name": text(6), "toppings.*.description": text(9), "toppings.*.price": field("number", {max: 40}),
        "toppings.*.max_quantity": field("integer"), "toppings.*.currency_id": field("integer"),
        "toppings.*.components": count(1), "options.*.name": text(6), "options.*.description": text(7),
        "options.*.max_portions": field("integer"), "options.*.components": count(4)
    };
    for(const prefix of ["components.*", "toppings.*.components.*", "options.*.components.*"]) {
        fields[prefix + ".item_id"] = field("integer", {requiredWith: [prefix + ".quantity"]});
        fields[prefix + ".quantity"] = field("number", {requiredWith: [prefix + ".item_id"], min: 0.001});
        fields[prefix + ".waste_percentage"] = field("number", {max: 100});
    }
    return {version: 1, fields};
}

test("el editor de recetas aplica restricciones recibidas a cada renglón y su control exacto", () => {
    const payload = {item_id: 3, yield_quantity: 1, status: "active", preparation_notes: "🌱".repeat(12), components: [],
        toppings: [{name: "🌱".repeat(7), components: [{quantity: 2, item_id: null}]}],
        options: [{description: "🌱".repeat(7), components: [{quantity: 1, item_id: 4}]}]};
    const first = recipeValidationProjection(recipeContract(), payload);
    assert.equal(first.ready, true);
    assert.deepEqual(validateField(first.values.preparation_notes, first.rules.preparation_notes), []);
    assert.equal(first.fields["toppings.0.name"].attrs.maxlength, 6);
    assert.equal(first.fields["toppings.0.name"].attrs.lengthUnit, "codePoint");
    assert.deepEqual(validateField(first.values["toppings.0.name"], first.rules["toppings.0.name"]), ["Usa hasta 6 caracteres."]);
    assert.equal(first.fields["toppings.0.components.0.item_id"].required, true);
    assert.equal(first.fields["options.0.components.0.item_id"].required, true);
    assert.equal(first.rules["toppings.0.components.0.item_id"].messages.required, "Selecciona un insumo o elimina su cantidad.");
    assert.deepEqual(validateField(first.values["options.0.description"], first.rules["options.0.description"]), []);
    const updated = recipeContract();
    updated.fields["toppings.*.name"] = text(7);
    const second = recipeValidationProjection(updated, payload);
    assert.equal(second.fields["toppings.0.name"].attrs.maxlength, 7);
    assert.deepEqual(validateField(second.values["toppings.0.name"], second.rules["toppings.0.name"]), []);
    delete updated.fields["options.*.description"];
    assert.equal(recipeValidationProjection(updated).ready, false);
});

function subscriptionContract() {
    return {version: 1, fields: {
        internal_code: text(15), name: text(20), description: text(30), benefits: text(8), restrictions: text(10),
        duration_value: field("integer", {min: 1, max: 400}), duration_type: field("string"), price: field("number", {min: 0.01, max: 400}),
        min_price: field("number", {min: 0, max: 400}), max_price: field("number", {min: 0, max: 400}), price_includes_tax: field("boolean"),
        igv_exempt: field("boolean"), commission_type: field("string"), commission_value: field("number", {min: 0, max: 400}),
        currency_id: field("integer"), capacity_control_enabled: field("boolean"), capacity_limit: field("integer", {min: 1, max: 20}),
        expires_at: field("date"), attendance_limit_per_day: field("integer", {min: 1, max: 5}), status: field("string")
    }};
}

test("membresías valida beneficios con el separador del servidor y proyecta límites y cupos condicionales", () => {
    const form = {benefits_text: " ab,cdef, ", restrictions_text: "🌱".repeat(11), min_price: 3, max_price: 30, price: 31,
        capacity_control_enabled: true, attendance_limit_per_day: 6};
    const projection = subscriptionValidationProjection(subscriptionContract(), form);
    assert.equal(projection.ready, true);
    assert.equal(projection.fields.benefits.attrs.maxlength, 8);
    assert.equal(projection.values.benefits, "ab, cdef");
    assert.deepEqual(validateField(projection.values.benefits, projection.rules.benefits), []);
    assert.deepEqual(validateField(projection.values.restrictions, projection.rules.restrictions), ["Usa hasta 10 caracteres."]);
    assert.deepEqual(validateField(projection.values.price, projection.rules.price), ["El valor máximo es 30."]);
    assert.deepEqual(validateField(projection.values.attendance_limit_per_day, projection.rules.attendance_limit_per_day), ["El valor máximo es 5."]);
    assert.equal(projection.fields.capacity_limit.required, true);
    assert.equal(subscriptionValidationProjection(subscriptionContract(), {...form, capacity_control_enabled: false}).fields.capacity_limit.required, false);
    assert.equal(subscriptionValidationProjection(null, form).ready, false);
});
