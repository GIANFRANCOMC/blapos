import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {customerValidationProjection} from "../../resources/js/System/Components/Customers/customerValidation.js";

const contract = JSON.parse(readFileSync(new URL("../Fixtures/Customers/validation-contract.json", import.meta.url), "utf8"));
const project = data => customerValidationProjection(contract, {identity_document_type: data === null ? null : {code: 7, data}});

test("exact document messages use the server template and active master's digit count", () => {
    for(const length of [1, 8, 11, 15, 37]) {
        const projection = project({min_length: length, max_length: length});
        assert.equal(projection.ready, true);
        const {rule, attrs} = projection.fields.document_number;
        assert.equal(rule.required, true);
        assert.equal(rule.minLength, length);
        assert.equal(rule.maxLength, length);
        assert.equal(attrs.maxlength, length);
        assert.equal(rule.messages.minLength, `Ingresa ${length} dígitos.`);
        assert.equal(rule.messages.maxLength, rule.messages.minLength);
        assert.equal(rule.custom("invalid"), contract.fields.document_number.messages.digits);
        assert.doesNotMatch(rule.messages.minLength, /Número de documento|en «/);
    }
});

test("different document limits describe the master's real range for either length failure", () => {
    for(const [minimum, maximum] of [[1, 15], [8, 11], [19, 45]]) {
        const {fields} = project({min_length: minimum, max_length: maximum});
        const rule = fields.document_number.rule;
        assert.equal(rule.messages.minLength, `Usa entre ${minimum} y ${maximum} dígitos.`);
        assert.equal(rule.messages.maxLength, rule.messages.minLength);
        assert.equal(fields.document_number.attrs.maxlength, maximum);
    }
    assert.equal(project({min_length: "8", max_length: "8"}).rules.document_number.messages.minLength, "Ingresa 8 dígitos.");
});

test("a missing selection does not invent a document length and inconsistent masters cannot enable saving", () => {
    const unselected = project(null);
    assert.equal(unselected.ready, true);
    assert.equal(unselected.rules.document_number.minLength, undefined);
    assert.equal(unselected.rules.document_number.maxLength, undefined);
    for(const invalid of [null, undefined, "", "incorrect", true, false, 0, -1, 2.5, Infinity, NaN]) {
        assert.equal(project({min_length: invalid, max_length: invalid}).ready, false, String(invalid));
    }
    assert.equal(project({min_length: 15, max_length: 8}).ready, false);
    assert.equal(project({min_length: 8}).ready, false);
    assert.equal(project({max_length: 8}).ready, false);
});

test("the response owns copy and limits; another master preserves the DTO and first snapshot", () => {
    const input = structuredClone(contract);
    input.fields.document_number.messages.exactLength = "Documento de :length posiciones.";
    input.fields.document_number.messages.digits = "Revisa los dígitos indicados por el servidor.";
    const before = structuredClone(input);
    const values = {identity_document_type: {code: 1, data: {min_length: 15, max_length: 15}}};
    const first = customerValidationProjection(input, values);
    assert.equal(first.rules.document_number.messages.maxLength, "Documento de 15 posiciones.");
    assert.equal(first.rules.document_number.custom("abc"), "Revisa los dígitos indicados por el servidor.");
    values.identity_document_type = {code: 2, data: {min_length: 8, max_length: 11}};
    const next = customerValidationProjection(input, values);
    assert.equal(next.fields.document_number.attrs.maxlength, 11);
    assert.equal(next.rules.document_number.messages.minLength, "Usa entre 8 y 11 dígitos.");
    assert.equal(first.fields.document_number.attrs.maxlength, 15);
    assert.deepEqual(input, before);
});

test("changing the received text maximum updates the input, counter limit and validation copy together", () => {
    const input = structuredClone(contract);
    input.fields.name.maxLength = 73;
    const projection = customerValidationProjection(input, {identity_document_type: null});
    assert.equal(projection.ready, true);
    const field = projection.fields.name;
    assert.equal(field.attrs.maxlength, 73);
    assert.equal(field.attrs.showCharCounter, true);
    assert.equal(field.rule.maxLength, 73);
    assert.match(field.rule.messages.maxLength, /73 caracteres/);
    assert.doesNotMatch(field.rule.messages.maxLength, /100/);
});
