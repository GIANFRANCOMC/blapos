import * as LocalizedDate from "../../resources/js/Shared/LocalizedDate.js";
import {getAppLocale} from "../../resources/js/Shared/Locale.js";
import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse as parseScript} from "@babel/parser";
import {parse, compileScript, compileTemplate} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {CUSTOMER_BIRTHDATE_HELP, customerBirthdateMaxDate, validateCustomerBirthdate} from "../../resources/js/System/Components/Customers/customerBirthdate.js";
import {customerValidationProjection} from "../../resources/js/System/Components/Customers/customerValidation.js";
import {formatValidationDetail} from "../../resources/js/Shared/ValidationFeedback.js";
import * as TextLength from "../../resources/js/Shared/TextLength.js";
import * as TextInputLength from "../../resources/js/Shared/TextInputLength.js";

const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const customerFiles = ["resources/js/System/Pages/Customers/customers/main.vue", "resources/js/System/Components/Customers/AddCustomer.vue"];
const validationContract = JSON.parse(read("tests/Fixtures/Customers/validation-contract.json"));

function componentMember(path, group, name, dependencies = {}) {
    const script = parse(read(path)).descriptor.script.content;
    const component = parseScript(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const nodes = component.properties.find(node => node.key?.name === group).value.properties;
    const node = nodes.find(node => node.key?.name === name);
    return new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${node.params.map(param => script.slice(param.start, param.end)).join(",")}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}

test("birthdate is optional and allows today, recent dates and any past date while rejecting tomorrow or later", () => {
    const policy = {today: "2026-12-02", beforeDate: "2026-12-03", maxDate: "2026-12-02", timeZone: "America/Lima"};
    for(const value of [null, undefined, ""]) assert.equal(validateCustomerBirthdate(value, policy), null);
    for(const value of ["0001-01-01", "1900-01-01", "2025-12-02", "2026-12-01", "2026-12-02"]) assert.equal(validateCustomerBirthdate(value, policy), null, value);
    for(const value of ["2026-12-03", "2026-12-04", "2030-01-01"]) assert.equal(validateCustomerBirthdate(value, policy), "La fecha no puede ser futura.", value);
});

test("calendar limits preserve today at leap days, month ends, year ends and DST transition dates", () => {
    for(const [today, tomorrow, timeZone] of [
        ["2028-02-29", "2028-03-01", "America/Lima"], ["2025-02-28", "2025-03-01", "America/Lima"],
        ["2026-12-31", "2027-01-01", "America/Lima"], ["2026-04-30", "2026-05-01", "America/Lima"],
        ["2026-03-08", "2026-03-09", "America/New_York"], ["2026-11-01", "2026-11-02", "America/New_York"]
    ]) {
        const policy = {today, timeZone};
        assert.equal(customerBirthdateMaxDate(policy), today);
        assert.equal(validateCustomerBirthdate(today, policy), null);
        assert.equal(validateCustomerBirthdate(tomorrow, policy), "La fecha no puede ser futura.");
    }
    assert.equal(validateCustomerBirthdate("2000-02-29", {today: "2026-12-02"}), null);
});

test("the server calendar remains authoritative across business timezone and browser midnight boundaries", () => {
    const beforeMidnight = {today: "2026-01-01", maxDate: "2026-01-01", timeZone: "Pacific/Kiritimati"};
    const otherBusinessDay = {today: "2025-12-31", maxDate: "2025-12-31", timeZone: "Pacific/Honolulu"};
    assert.equal(validateCustomerBirthdate("2026-01-01", beforeMidnight), null);
    assert.equal(validateCustomerBirthdate("2026-01-01", otherBusinessDay), "La fecha no puede ser futura.");
    assert.equal(customerBirthdateMaxDate({today: "2026-01-01", beforeDate: "2025-12-31", maxDate: "2026-01-01"}), "2026-01-01", "a valid maximum is authoritative");
    assert.equal(customerBirthdateMaxDate({today: "2026-01-01", beforeDate: "2025-12-31"}), "2026-01-01", "today takes priority over the compatibility cutoff");
    assert.equal(customerBirthdateMaxDate({beforeDate: "2025-03-01"}), "2025-02-28");
    assert.equal(customerBirthdateMaxDate({beforeDate: "2024-03-01"}), "2024-02-29");
});

test("malformed, normalized-overflow and non-calendar values fail before checking for a future date", () => {
    for(const value of ["2025-02-29", "1900-02-29", "2100-02-29", "2024-04-31", "2024-00-12", "2024-13-01", "2024-01-00", "2024-1-01", "01/01/2024", "2024-01-01T00:00:00Z", "2024-01-01 ", "0000-01-01", " ", false, 20240101]) {
        assert.equal(validateCustomerBirthdate(value, {today: "2026-12-02"}), "Ingresa una fecha válida.", String(value));
    }
    assert.equal(validateCustomerBirthdate("2000-02-29", {today: "2026-12-02"}), null);
});

test("missing policy does not invent browser UTC limits and the server still decides the calendar limit", () => {
    for(const policy of [undefined, null, {}, {today: "not-a-date"}, {maxDate: "2025-02-29"}]) assert.equal(customerBirthdateMaxDate(policy), "");
    assert.equal(validateCustomerBirthdate("2024-04-31"), "Ingresa una fecha válida.");
    assert.equal(validateCustomerBirthdate("2030-01-01"), null, "without server policy only format can be checked locally");
});

test("create and edit project the backend date rule and native maximum without mutating the contract or form values", () => {
    for(const path of customerFiles) {
        for(const id of [null, 31]) {
            const data = {id, birthdate: "2025-12-02", identity_document_type: {code: 2, data: {min_length: 8, max_length: 8}}};
            const form = {data, errors: {}};
            const context = {entity: "customers", forms: {customers: {createUpdate: form}}, entityForms: form, options: {validation: structuredClone(validationContract)}};
            const beforeData = structuredClone(data), beforeContract = structuredClone(context.options.validation);
            context.customerValidation = componentMember(path, "computed", "customerValidation", {customerValidationProjection}).call(context);
            context.customerFields = componentMember(path, "computed", "customerFields").call(context);
            const rules = componentMember(path, "computed", "validationRules").call(context);
            assert.equal(context.customerValidation.ready, true, path);
            assert.equal(rules.birthdate.required, false);
            assert.equal(rules.birthdate.custom(""), null);
            assert.equal(rules.birthdate.custom(null), null);
            assert.equal(rules.birthdate.custom("2026-12-03"), validationContract.fields.birthdate.messages.maxDate);
            assert.equal(rules.birthdate.custom("2026-12-02"), null);
            assert.equal(rules.birthdate.custom("2025-12-02"), null, "no minimum age remains");
            assert.equal(rules.birthdate.custom("2025-02-29"), validationContract.fields.birthdate.messages.date);
            assert.equal(context.customerFields.birthdate.attrs.max, validationContract.fields.birthdate.maxDate);
            assert.equal(componentMember(path, "computed", "birthdateMaxDate").call(context), validationContract.fields.birthdate.maxDate);
            assert.deepEqual(data, beforeData);
            assert.deepEqual(context.options.validation, beforeContract);
        }
    }
});

test("both date controls have the same native maximum and FG help and keep the shared validation submit flow", () => {
    assert.equal(CUSTOMER_BIRTHDATE_HELP, "Opcional. Hoy o una fecha anterior.");
    for(const path of customerFiles) {
        const source = read(path);
        const dateField = source.match(/<InputDate\b[^>]*data-validation-field="birthdate"[^>]*>/s)?.[0];
        assert.ok(dateField, path);
        assert.match(dateField, /v-bind="customerFields\.birthdate\.attrs"|:max="birthdateMaxDate \|\| undefined"/);
        assert.match(dateField, /:help="birthdateHelp"/);
        assert.doesNotMatch(dateField, /\bis-required\b|\bisRequired\b/);
        assert.match(source, /<form\b[^>]*\bnovalidate\b/);
        const {descriptor, errors} = parse(source);
        assert.deepEqual(errors, []);
        assert.deepEqual(compileTemplate({source: descriptor.template.content, filename: path, id: path}).errors, []);
    }
});

function actualVueComponent(path, dependencies = {}) {
    const {descriptor, errors} = parse(read(path), {filename: path});
    assert.deepEqual(errors, []);
    const compiled = descriptor.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}) : descriptor.script;
    const scope = {...dependencies};
    const source = compiled.content.replace(/import\s+([\s\S]*?)\s+from\s+['"]([^'"]+)['"];?/g, (_import, bindings, module) => {
        if(module === "vue") {
            for(const binding of bindings.replace(/[{}]/g, "").split(",")) {
                const [original, alias = original] = binding.trim().split(/\s+as\s+/);
                scope[alias] = Vue[original];
            }
        }
        return "";
    }).replace("export default", "return");
    const component = new Function(...Object.keys(scope), source)(...Object.values(scope));
    if(!descriptor.scriptSetup) component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return component;
}

test("real InputDate SSR receives the backend contract maximum and FG help and associates projected errors", async () => {
    const projection = customerValidationProjection(validationContract);
    assert.equal(projection.ready, true);
    const date = projection.fields.birthdate;
    const FgField = actualVueComponent("resources/js/System/Components/Figma/FgField.vue", {formatValidationDetail});
    const generalConfig = {forms: {inputs: {required: "*", maxlength: 999}, errors: {styles: {default: "text-danger"}}}};
    const LocalizedDateField = actualVueComponent("resources/js/Shared/LocalizedDateField.vue", {...LocalizedDate, getAppLocale});
    const InputBase = actualVueComponent("resources/js/System/Components/InputBase.vue", {FgField, LocalizedDateField, generalConfig, ...TextLength, ...TextInputLength});
    const InputDate = actualVueComponent("resources/js/System/Components/InputDate.vue", {InputBase});
    const render = (value, errors = []) => renderToString(Vue.createSSRApp({
        render: () => Vue.h(InputDate, {id: "customer-birthdate", title: "Fecha de nacimiento", modelValue: value, ...date.attrs, help: CUSTOMER_BIRTHDATE_HELP, hasTextBottom: true, textBottomInfo: errors})
    }));

    const html = await render(date.attrs.max);
    const input = html.match(/<input\b[^>]*>/)?.[0];
    assert.ok(input);
    assert.match(input, /type="text"/);
    assert.match(html, /aria-label="Calendario"/);
    assert.match(input, /value="02\/12\/2026"/);
    assert.match(input, /aria-describedby="customer-birthdate-help"/);
    assert.doesNotMatch(input, /\srequired(?:[\s=>])/);
    assert.match(html, /id="customer-birthdate-help"[^>]*>Opcional\. Hoy o una fecha anterior\./);
    assert.doesNotMatch(html, /mayor de 1 año/);

    const future = await render("2026-12-03", [date.rule.custom("2026-12-03")]);
    assert.match(future, /La fecha no puede ser futura\./);
    assert.match(future, /aria-invalid="true"/);
    assert.match(future, /aria-describedby="customer-birthdate-error customer-birthdate-help"/);
});
