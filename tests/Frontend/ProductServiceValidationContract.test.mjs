import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {countTextLength} from "../../resources/js/Shared/TextLength.js";
import {numericInputValidation, productValidationProjection, serviceValidationProjection} from "../../resources/js/System/Components/Catalogs/productServiceValidation.js";

globalThis.window = {location: new URL("https://demo.blapos.test")};
const {validateField} = await import("../../resources/js/System/Helpers/ValidationHelpers.js");
delete globalThis.window;

const definition = (type, required = false, options = {}) => ({
    type, required, nullable: !required,
    messages: {required: "Completa este dato.", type: "Ingresa un valor válido.", min: "Ingresa :min o más.", max: "Ingresa :max o menos."},
    ...options,
});
const maxText = (length, required) => definition("string", required, {maxLength: length, lengthUnit: "codePoint", messages: {maxLength: "Usa :max caracteres o menos."}});
const common = {
    internal_code: maxText(50, true), name: maxText(100, true), description: maxText(100, false),
    price: definition("number", true, {min: 0.01, max: "999999999999.999"}),
    min_price: definition("number", false, {min: 0}), max_price: definition("number", false, {min: 0}),
    currency_id: definition("integer", true), price_includes_tax: definition("boolean"), igv_exempt: definition("boolean"),
    commission_type: definition("string", false, {allowedValues: ["none", "percentage", "fixed"]}), commission_value: definition("number"),
    expires_at: definition("date", false, {messages: {date: "Ingresa una fecha válida."}}), status: definition("string", true, {allowedValues: ["active", "inactive"]}),
};
const stock = definition("number", true, {min: 0, max: "456.789"});

test("el límite Unicode publicado controla el contador y la validación de Productos sin recortar el borrador", () => {
    const contract = {version: 1, fields: {...common, name: maxText(4, true),
        barcode: definition("string", true, {minLength: 13, maxLength: 13, lengthUnit: "codePoint"}),
        expires_at: definition("date", false, {minDate: "2026-12-06", messages: {minDate: "Elige hoy o una fecha futura."}}),
        brand_id: definition("integer"), categories: definition("array"), see_my_web: definition("boolean", true),
        see_my_web_price: definition("boolean", true), inventory: definition("array", true),
        "inventory.*.warehouse_id": definition("integer", true), "inventory.*.initial_stock": stock, "inventory.*.minimum_stock": stock}};
    const projection = productValidationProjection(contract, false);
    assert.equal(projection.ready, true);
    assert.equal(projection.fields.name.attrs.maxlength, 4);
    assert.equal(projection.fields.name.attrs.lengthUnit, "codePoint");
    assert.equal(projection.fields.name.attrs.showCharCounter, true);
    assert.deepEqual(validateField("🚀".repeat(4), projection.rules.name), []);
    assert.deepEqual(validateField("🚀".repeat(5), projection.rules.name), ["Usa 4 caracteres o menos."]);
    assert.equal(projection.fields.expires_at.attrs.min, "2026-12-06");
    assert.deepEqual(validateField("2026-12-05", projection.rules.expires_at), ["Elige hoy o una fecha futura."]);
    assert.deepEqual(validateField(false, projection.rules.see_my_web), []);
    assert.deepEqual(validateField(0, projection.rules["inventory.*.minimum_stock"]), []);
    assert.deepEqual(validateField([], projection.rules.inventory), ["Completa este dato."]);
    assert.deepEqual(validateField("456.790", projection.rules["inventory.*.minimum_stock"]), ["Ingresa 456.789 o menos."]);
    assert.deepEqual(numericInputValidation(projection.fields["inventory.*.minimum_stock"]), {isRequired: true, minValue: 0, maxValue: "456.789"});
    const {["inventory.*.initial_stock"]: _stock, ...update} = contract.fields;
    update.expires_at = common.expires_at;
    const updating = productValidationProjection({...contract, fields: update}, true);
    assert.equal(updating.ready, true);
    assert.deepEqual(validateField("2026-12-05", updating.rules.expires_at), []);
});

test("los máximos numéricos de Servicios permanecen en el control y en la corrección", () => {
    const contract = {version: 1, fields: {...common, estimated_duration_minutes: definition("integer", false, {min: 1, max: 240}),
        capacity_control_enabled: definition("boolean"), capacity_limit: definition("integer", false, {min: 1, max: 333})}};
    const projection = serviceValidationProjection(contract);
    assert.equal(projection.ready, true);
    for(const [field, maximum] of [["estimated_duration_minutes", 240], ["capacity_limit", 333]]) {
        assert.equal(numericInputValidation(projection.fields[field]).maxValue, maximum);
        assert.deepEqual(validateField(maximum, projection.rules[field]), []);
        assert.deepEqual(validateField(maximum + 1, projection.rules[field]), ["Ingresa " + maximum + " o menos."]);
        assert.deepEqual(validateField("1.5", projection.rules[field]), ["Ingresa un valor válido."]);
    }
    assert.equal(serviceValidationProjection({...contract, fields: {...contract.fields, name: undefined}}).ready, false);
});

function readComponent(file, dependencies) {
    const source = parse(readFileSync(file, "utf8")).descriptor.script.content;
    const body = source.replace(/^import .+;$/gm, "").replace("export default", "return");
    return new Function(...Object.keys(dependencies), body)(...Object.values(dependencies));
}

test("el prefijo cuenta dentro de la longitud de código publicada", () => {
    const control = readComponent("resources/js/System/Components/Catalogs/InternalCodeInput.vue", {InputText: {}, countTextLength});
    const context = {maxlength: 11, prefix: "PRD-", usePrefix: true, lengthUnit: "codePoint"};
    context.prefixLength = control.computed.prefixLength.call(context);
    assert.equal(context.prefixLength, 4);
    assert.equal(control.computed.editableLimit.call(context), 7);
    context.maxlength = null;
    assert.equal(control.computed.editableLimit.call(context), null);
});

test("la importación del catálogo usa el tamaño publicado antes de enviar", async () => {
    const fileValidation = {extensions: ["csv"], maxSizeKb: 20, messages: {"file.max": "Hasta 20 KB.", "file.mimes": "Usa CSV."}};
    const component = readComponent("resources/js/System/Components/Generics/FileImportModal.vue", {FormModal: {}});
    const context = {busy: false, fileValidation, requiredFields: {}, $refs: {fileInput: {focus() {}}}, file: {name: "servicio.csv", size: 20481}};
    await component.methods.importRecords.call(context);
    assert.deepEqual(context.errors, {file: "Hasta 20 KB."});
    context.file = {name: "servicio.pdf", size: 10};
    await component.methods.importRecords.call(context);
    assert.deepEqual(context.errors, {file: "Usa CSV."});
    assert.equal(component.computed.acceptedExtensions.call(context), ".csv");
});
