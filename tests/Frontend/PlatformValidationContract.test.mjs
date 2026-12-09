import assert from "node:assert/strict";
import test from "node:test";
import {readFileSync} from "node:fs";
import {formatValidationDetail, getValidationIssues} from "../../resources/js/Shared/ValidationFeedback.js";

globalThis.window = {location: new URL("http://app.blapos.test")};
const {platformProjection, platformValidation, platformServerErrors, platformLabels, passwordHelp} = await import("../../resources/js/Platform/formValidation.js");
const {initializePlatformLoginValidation} = await import("../../resources/js/Platform/loginValidation.js");

const text = (maxLength, required = true, extra = {}) => ({
    type: "string", maxLength, required, nullable: !required, lengthUnit: "codePoint",
    messages: {required: "Completa este dato.", maxLength: "Usa :max caracteres o menos.", minLength: "Ingresa al menos :min caracteres.", sameAs: "Las contraseñas deben coincidir."},
    ...extra
});
const profile = () => ({version: 1, fields: {
    name: text(150), email: text(190, true, {format: "email"}), current_password: text(255, true, {trim: false, showCharCounter: false}),
    password: text(255, false, {minLength: 12, trim: false, showCharCounter: false}),
    password_confirmation: text(255, false, {minLength: 12, trim: false, requiredWith: ["password"], sameAs: "password"})
}});
const validProfile = {name: "Operadora", email: "persona@example.test", current_password: "Clave actual", password: "", password_confirmation: ""};

test("el límite de Unicode y la corrección de Platform leen el mismo metadato", () => {
    const contract = profile();
    contract.fields.name.maxLength = 3;
    const limit = platformProjection(contract, "profile", validProfile).fields.name.attrs;
    assert.equal(limit.maxlength, 3);
    assert.equal(limit.lengthUnit, "codePoint");
    const exact = {...validProfile, name: "😀😀😀"};
    assert.deepEqual(platformValidation(contract, "profile", exact).errors, {});
    const rejected = platformValidation(contract, "profile", {...exact, name: exact.name + "😀"}).errors;
    const saved = platformServerErrors({response: {status: 422, data: {errors: {name: ["Usa 3 caracteres o menos."]}}}}, "profile");
    assert.deepEqual(rejected, saved);
    assert.equal(getValidationIssues(rejected, platformLabels.profile, {}, {compact: true})[0].message, formatValidationDetail(saved.name[0], "Nombre"));
});

test("la confirmación se vuelve obligatoria sólo cuando existe la nueva contraseña y no muestra contador", () => {
    const contract = profile();
    let fields = platformProjection(contract, "profile", validProfile).fields;
    assert.equal(fields.password_confirmation.required, false);
    assert.equal(fields.current_password.attrs.showCharCounter, false);
    assert.match(passwordHelp(fields.password), /^Mínimo 12/);
    const values = {...validProfile, password: "Password@123"};
    fields = platformProjection(contract, "profile", values).fields;
    assert.equal(fields.password_confirmation.required, true);
    assert.deepEqual(platformValidation(contract, "profile", values).errors.password_confirmation, ["Completa este dato."]);
    assert.deepEqual(platformValidation(contract, "profile", {...values, password_confirmation: "Diferente@123"}).errors.password_confirmation, ["Las contraseñas deben coincidir."]);
    assert.equal(values.current_password, "Clave actual");
});

test("el acceso aplica el límite publicado al terminar de componer y conserva el texto fuera de la selección", () => {
    const events = new Map();
    const input = {
        value: "ABZ", selectionStart: 1, selectionEnd: 2,
        addEventListener(name, handler) { events.set(name, handler); },
        removeAttribute(name) { assert.equal(name, "maxlength"); },
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; }
    };
    const contract = {version: 1, fields: {email: text(190), password: text(3, true, {trim: false})}};
    const form = {
        dataset: {validation: JSON.stringify(contract)},
        elements: {namedItem: name => name === "password" ? input : {...input, addEventListener() {}}},
        addEventListener() {}
    };

    initializePlatformLoginValidation(form);
    assert.equal(form.noValidate, true);
    events.get("compositionstart")({});
    input.value = "A😀😃Z";
    events.get("input")({isComposing: true});
    assert.equal(input.value, "A😀😃Z");
    events.get("compositionend")({});
    assert.equal(input.value, "A😀Z");
    assert.equal(input.selectionStart, "A😀".length);
});

test("el intervalo y la comparación de fechas proyectan tanto atributos como errores", () => {
    const contract = {version: 1, fields: {
        uuid: text(36, false, {format: "uuid"}),
        code: {type: "integer", required: false, nullable: true, min: 400, max: 599, maxLength: 3, messages: {min: "El código debe estar entre :min y :max.", max: "El código debe estar entre :min y :max."}},
        date_from: {type: "date", required: false, nullable: true},
        date_to: {type: "date", required: false, nullable: true, afterOrEqual: "date_from", messages: {afterOrEqual: "La fecha final debe ser igual o posterior a la inicial."}},
        sort_direction: {type: "string", required: false, nullable: true, allowedValues: ["asc", "desc"]}
    }};
    const values = {code: "399", date_from: "2026-12-07", date_to: "2026-12-06"};
    const fields = platformProjection(contract, "httpFilters", values).fields;
    assert.equal(fields.code.attrs.maxlength, 3);
    assert.equal(fields.date_to.attrs.min, values.date_from);
    const {errors} = platformValidation(contract, "httpFilters", values);
    assert.deepEqual(errors, {code: ["El código debe estar entre 400 y 599."], date_to: ["La fecha final debe ser igual o posterior a la inicial."]});
    assert.deepEqual(platformValidation(contract, "httpFilters", {...values, code: "599", date_to: values.date_from}).errors, {});
});

test("los formularios Platform leen la proyección sin longitudes locales duplicadas", () => {
    const fileNames = ["App.vue", "pages/TenantIndex.vue", "pages/TenantDetail.vue", "pages/HttpErrorIndex.vue"];
    for(const file of fileNames) {
        const source = readFileSync(new URL("../../resources/js/Platform/" + file, import.meta.url), "utf8");
        assert.match(source, /platformProjection/);
        assert.doesNotMatch(source, /\s(?:max|min)length="\d+"/);
    }
});
