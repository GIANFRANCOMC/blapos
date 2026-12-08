import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {referenceValidationProjection} from "../../resources/js/System/Components/Catalogs/References/referenceValidation.js";
import {countTextLength} from "../../resources/js/Shared/TextLength.js";

const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const validator = read("resources/js/System/Helpers/ValidationHelpers.js")
    .replace(/^import .*;\s*$/gm, "")
    .replace(/\bexport\s+/g, "");
const validateField = new Function("Utils", "countTextLength", validator + "\nreturn validateField;")(
    {isDefined: ({value}) => value !== "" && value != null}, countTextLength
);

function textField(maxLength, required = false, extra = {}) {
    return {
        required, nullable: !required, type: "string", maxLength, lengthUnit: "codePoint",
        messages: {required: "Campo obligatorio.", maxLength: "Debe tener como máximo :max caracteres."}, ...extra
    };
}

function contract(entity) {
    const brand = entity === "brand";
    const fields = {
        internal_code: textField(50, true, {trim: false, regex: brand ? "^[A-Za-z0-9._-]+$" : "^[^\\s\\p{Z}]+$",
            messages: {regex: "Revisa el formato del código.", maxLength: "Debe tener como máximo :max caracteres."}}),
        name: textField(brand ? 100 : 50, true),
        description: textField(brand ? 250 : 100),
        status: {required: true, nullable: false, type: "string", allowedValues: ["active", "inactive"], messages: {allowedValues: "Selecciona una opción válida."}}
    };
    if(brand) fields.website_url = textField(500, false, {format: "url", messages: {url: "Ingresa una URL válida.", maxLength: "Debe tener como máximo :max caracteres."}});
    return {version: 1, fields};
}

for(const entity of ["brand", "category"]) {
    test(entity + " aplica en el editor y el alta rápida el límite y el mensaje Unicode recibidos del servidor", () => {
        for(const quick of [false, true]) {
            const configuration = contract(entity);
            configuration.fields.name.maxLength = 17;
            const projection = referenceValidationProjection(configuration, entity, {}, quick);
            assert.equal(projection.ready, true);
            assert.equal(projection.fields.name.attrs.maxlength, 17);
            assert.equal(projection.fields.name.attrs.lengthUnit, "codePoint");
            assert.equal(projection.fields.name.attrs.isRequired, true);
            assert.equal(projection.fields.name.attrs.showCharCounter, true);
            assert.deepEqual(validateField("😀".repeat(17), projection.rules.name), []);
            assert.deepEqual(validateField("😀".repeat(18), projection.rules.name), ["Debe tener como máximo 17 caracteres."]);
            assert.deepEqual(validateField(null, projection.rules.description), []);
            assert.deepEqual(validateField({code: "inactive"}, projection.rules.status), []);
            assert.deepEqual(validateField({code: "unknown"}, projection.rules.status), ["Selecciona una opción válida."]);
        }
    });
}

test("el código incluye el prefijo en el conteo; la marca acepta también sitios no HTTP admitidos en el servidor", () => {
    const brand = referenceValidationProjection(contract("brand"), "brand");
    const category = referenceValidationProjection(contract("category"), "category");
    assert.deepEqual(validateField("MAR-" + "A".repeat(46), brand.rules.internal_code), []);
    assert.deepEqual(validateField("MAR-" + "A".repeat(47), brand.rules.internal_code), ["Debe tener como máximo 50 caracteres."]);
    assert.deepEqual(validateField("MAR-ñ", brand.rules.internal_code), ["Revisa el formato del código."]);
    assert.deepEqual(validateField("CAT-ñ", category.rules.internal_code), []);
    assert.deepEqual(validateField("CAT-uno dos", category.rules.internal_code), ["Revisa el formato del código."]);
    assert.deepEqual(validateField("ftp://marca.example.test/info", brand.rules.website_url), []);
    assert.deepEqual(validateField("https://", brand.rules.website_url), ["Ingresa una URL válida."]);
    assert.deepEqual(validateField("https://marca.example.test/" + "x".repeat(501), brand.rules.website_url), ["Debe tener como máximo 500 caracteres."]);
});

test("un contrato incompleto deshabilita la edición y el guardado sin límite local alternativo", () => {
    for(const quick of [false, true]) {
        const invalid = contract("brand");
        delete invalid.fields.name;
        const form = referenceValidationProjection(invalid, "brand", {name: "Borrador"}, quick);
        assert.equal(form.ready, false);
        assert.equal(form.fields.name.attrs.disabled, true);
        assert.equal(form.fields.name.attrs.maxlength, null);
        assert.deepEqual(form.rules, {});
    }
});
