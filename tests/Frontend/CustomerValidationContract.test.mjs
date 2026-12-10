import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse as parseJs} from "@babel/parser";
import {parse, compileScript, compileTemplate} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {customerValidationProjection, requestCustomerValidation} from "../../resources/js/System/Components/Customers/customerValidation.js";
import {MODULE} from "../../resources/js/System/Pages/Customers/customers/customerForm.js";
import {countTextLength} from "../../resources/js/Shared/TextLength.js";
import {textInputLengthMixin, limitTextEdit, writeTextInputValue} from "../../resources/js/Shared/TextInputLength.js";
import {formatValidationDetail} from "../../resources/js/Shared/ValidationFeedback.js";

const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const fixture = () => JSON.parse(read("tests/Fixtures/Customers/validation-contract.json"));
const mainPath = "resources/js/System/Pages/Customers/customers/main.vue";
const quickPath = "resources/js/System/Components/Customers/AddCustomer.vue";
const values = () => ({...structuredClone(MODULE.formFields), identity_document_type: {code: 2, data: {min_length: 8, max_length: 8}}, document_number: "00001234", name: "Cliente Ñandú", status: {code: "active"}});

function member(path, group, name, dependencies = {}) {
    const script = parse(read(path)).descriptor.script.content;
    const component = parseJs(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const node = component.properties.find(node => node.key?.name === group).value.properties.find(node => node.key?.name === name);
    return new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${node.params.map(param => script.slice(param.start, param.end)).join(",")}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}

const validatorSource = read("resources/js/System/Helpers/ValidationHelpers.js");
const validatorBody = parseJs(validatorSource, {sourceType: "module"}).program.body.filter(node => node.type !== "ImportDeclaration")
    .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node).filter(Boolean).map(node => validatorSource.slice(node.start, node.end)).join("\n");
const validators = new Function("Utils", "countTextLength", `${validatorBody}\nreturn {validateField,validateForm};`)(
    {isDefined: ({value}) => value !== "" && value != null, isValidEmail: value => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value)}, countTextLength
);

function customerContext(path, contract = fixture()) {
    const data = values();
    const vm = {MODULE, entity: "customers", forms: {customers: {createUpdate: {data, errors: {}}}}, options: {validation: contract}, validationOverride: null, validationConfigError: "", validationRefreshEpoch: 0, isSaving: false, isRefreshingValidation: false};
    for(const name of ["customerValidation", "customerFields", "validationRules", "birthdateMaxDate"]) {
        const getter = member(path, "computed", name, {customerValidationProjection});
        Object.defineProperty(vm, name, {get: () => getter.call(vm)});
    }
    return {vm, data};
}

test("a DTO maxLength change updates both form attributes and actual Unicode validation without frontend rule edits", () => {
    for(const path of [mainPath, quickPath]) {
        const {vm, data} = customerContext(path);
        assert.equal(vm.customerFields.name.attrs.maxlength, fixture().fields.name.maxLength);
        vm.options.validation.fields.name.maxLength = 73;
        assert.equal(vm.customerFields.name.attrs.maxlength, 73);
        assert.equal(vm.validationRules.name.maxLength, 73);
        assert.equal(vm.customerFields.name.attrs.lengthUnit, "codePoint");
        const accepted = "😀".repeat(73);
        assert.equal(countTextLength(accepted, "codePoint"), 73);
        assert.deepEqual(validators.validateField(accepted, vm.validationRules.name), []);
        assert.match(validators.validateField(accepted + "😀", vm.validationRules.name)[0], /73/);
        assert.equal(data.name, "Cliente Ñandú");
    }
});

test("canonical selection fields accept option objects and use server enums, including nullable gender", () => {
    const data = values();
    data.gender = {code: "female"};
    let projection = customerValidationProjection(fixture(), data);
    assert.deepEqual(validators.validateField(data.identity_document_type, projection.rules.identity_document_type), []);
    assert.deepEqual(validators.validateField(data.status, projection.rules.status), []);
    assert.deepEqual(validators.validateField(data.gender, projection.rules.gender), []);
    data.gender = null;
    projection = customerValidationProjection(fixture(), data);
    assert.deepEqual(validators.validateField(data.gender, projection.rules.gender), []);
    assert.deepEqual(validators.validateField({code: "unknown"}, projection.rules.status), [fixture().fields.status.messages.allowedValues]);
    assert.deepEqual(validators.validateField({code: null}, projection.rules.identity_document_type), [fixture().fields.identity_document_type_id.messages.required]);
});

test("requiredWith uses canonical related fields and the same requirement in labels and rules", () => {
    const data = values();
    let projection = customerValidationProjection(fixture(), data);
    assert.equal(projection.fields.emergency_contact_name.required, false);
    data.emergency_contact_phone = "900111222";
    projection = customerValidationProjection(fixture(), data);
    assert.equal(projection.fields.emergency_contact_name.attrs.isRequired, true);
    assert.equal(projection.rules.emergency_contact_name.required, true);
    assert.deepEqual(validators.validateField("", projection.rules.emergency_contact_name), [fixture().fields.emergency_contact_name.messages.requiredWith]);
    data.emergency_contact_phone = "";
    projection = customerValidationProjection(fixture(), data);
    assert.equal(projection.fields.emergency_contact_name.required, false);
    assert.deepEqual(validators.validateField("", projection.rules.emergency_contact_name), []);
});

test("validation normalizes a copy like HTTP trim/null middleware without changing the draft or inventing related requirements", () => {
    const data = values();
    data.email = "   ";
    data.emergency_contact_phone = " \t ";
    const before = structuredClone(data);
    let projection = customerValidationProjection(fixture(), data);
    let normalized = projection.normalize(data);
    assert.equal(normalized.email, null);
    assert.equal(normalized.emergency_contact_phone, null);
    assert.equal(projection.fields.emergency_contact_name.required, false);
    assert.equal(validators.validateForm(normalized, projection.rules).bool, true);
    assert.deepEqual(data, before);

    data.emergency_contact_name = "  Contacto  ";
    projection = customerValidationProjection(fixture(), data);
    normalized = projection.normalize(data);
    assert.equal(normalized.emergency_contact_name, "Contacto");
    assert.equal(projection.fields.emergency_contact_phone.required, true);
    assert.deepEqual(validators.validateForm(normalized, projection.rules).errors.emergency_contact_phone, [fixture().fields.emergency_contact_phone.messages.requiredWith]);
    assert.equal(data.emergency_contact_name, "  Contacto  ");
});

test("missing, incomplete and unsupported contracts fail closed without numeric fallbacks", () => {
    const broken = fixture(); delete broken.fields.name;
    for(const contract of [undefined, null, {...fixture(), version: 2}, broken]) {
        const projection = customerValidationProjection(contract, values());
        assert.equal(projection.ready, false);
        assert.deepEqual(projection.rules, {});
        assert.equal(projection.fields.name.attrs.maxlength, null);
        assert.equal(projection.fields.name.attrs.showCharCounter, false);
        assert.equal(projection.fields.name.attrs.disabled, true);
        assert.match(projection.error, /Actualiza la configuración/);
    }
    const data = values(); data.identity_document_type = null;
    const withoutDocumentType = customerValidationProjection(fixture(), data);
    assert.equal(withoutDocumentType.ready, true);
    assert.equal(withoutDocumentType.fields.document_number.attrs.maxlength, null);
    assert.equal(withoutDocumentType.rules.document_number.maxLength, undefined);
});

test("Clientes initParams response is projected into all field attributes and validation", async () => {
    const {vm, data} = customerContext(mainPath, null);
    const returned = fixture(); returned.fields.name.maxLength = 73;
    const calls = [];
    const Requests = {async get(options) {calls.push(options); return {bool: true, data: {config: {validation: returned, genders: [], statuses: []}}};}, valid: ({result}) => result.bool};
    Object.assign(vm, {routeActions: {initParams: "/customers/init-params"}, customerActions: {view: true}});
    assert.equal(await member(mainPath, "methods", "initParams", {Requests}).call(vm), true);
    assert.equal(vm.options.validation, returned);
    assert.equal(vm.customerFields.name.attrs.maxlength, 73);
    assert.equal(vm.validationRules.name.maxLength, 73);
    assert.equal(vm.customerFields.birthdate.attrs.max, returned.fields.birthdate.maxDate);
    assert.deepEqual(data, values());
    assert.deepEqual(calls, [{route: "/customers/init-params", data: {page: "main"}, showAlert: false}]);
});

test("both save actions fail closed before changing the draft or issuing requests when metadata is unavailable", async () => {
    for(const path of [mainPath, quickPath]) {
        const {vm, data} = customerContext(path, null);
        vm.customerActions = {create: true, update: true};
        const before = structuredClone(data);
        let posted = 0;
        await member(path, "methods", "saveEntity", {Requests: {async post() {posted++;}}}).call(vm);
        assert.equal(posted, 0);
        assert.deepEqual(data, before);
        assert.equal(vm.isSaving, false);
    }
});

test("the main configuration retry refreshes metadata without reloading the listing or resetting the open draft", async () => {
    const {vm, data} = customerContext(mainPath, null);
    const before = structuredClone(data);
    const Requests = {async get() {return {bool: true, data: {config: {validation: fixture()}}};}, valid: ({result}) => result.bool};
    Object.assign(vm, {
        routeActions: {initParams: "/customers/init-params"}, customerActions: {view: true},
        listEntity() {throw new Error("Metadata retry must not reload the list");},
        initializeCustomers() {throw new Error("Metadata retry must not restart the page");}
    });
    vm.initParams = member(mainPath, "methods", "initParams", {Requests}).bind(vm);
    await member(mainPath, "methods", "refreshCustomerValidation").call(vm);
    assert.equal(vm.customerValidation.ready, true);
    assert.equal(vm.isRefreshingValidation, false);
    assert.deepEqual(data, before);
});

test("a creator without Customers viewing permission retries through its parent endpoint and preserves both drafts", async () => {
    for(const [path, route, page, context] of [
        ["resources/js/System/Pages/Sales/sales/main.vue", "/sales/init-params", "main", {config: {entity: {routes: {initParams: "/sales/init-params"}}}}],
        ["resources/js/System/Pages/Sales/quotations/main.vue", "/quotations/init-params", "main", {config: {routes: {initParams: "/quotations/init-params"}}}],
        ["resources/js/System/Pages/Sales/pos/main.vue", "/sales/init-params", "pos", {config: {routes: {initParams: "/sales/init-params"}}}]
    ]) {
        const parentDraft = {holder: 31, payments: [{amount: "30.00"}], currency: 2};
        const parentBefore = structuredClone(parentDraft);
        context.form = parentDraft;
        context.initParams = () => {throw new Error("Retry must not reset the parent's form");};
        const calls = [];
        const Requests = {async get(options) {assert.notEqual(options.route, "/customers/init-params"); calls.push(options); return {bool: true, data: {config: {customers: {validation: fixture()}}}};}, valid: ({result}) => result.bool};
        const {vm, data} = customerContext(quickPath, null);
        vm.loadValidation = member(path, "methods", "loadCustomerValidation", {Requests, requestCustomerValidation}).bind(context);
        await member(quickPath, "methods", "refreshCustomerValidation", {customerValidationProjection}).call(vm);
        assert.equal(vm.customerValidation.ready, true);
        assert.equal(vm.customerFields.name.attrs.maxlength, fixture().fields.name.maxLength);
        assert.deepEqual(data, values());
        assert.deepEqual(context.form, parentBefore);
        assert.deepEqual(calls, [{route, data: {page}, showAlert: false}]);
    }
});

test("a failed config retry leaves the quick draft intact and exposes a brief operational error", async () => {
    for(const load of [async () => null, async () => ({version: 2}), async () => {throw new Error("Forbidden or disconnected");}]) {
        const {vm, data} = customerContext(quickPath, null);
        vm.loadValidation = load;
        await member(quickPath, "methods", "refreshCustomerValidation", {customerValidationProjection}).call(vm);
        assert.equal(vm.customerValidation.ready, false);
        assert.equal(vm.isRefreshingValidation, false);
        assert.equal(vm.validationOverride, null);
        assert.match(vm.validationConfigError, /No se pudo actualizar/);
        assert.deepEqual(data, values());
    }
});

test("late overrides are discarded when the options context changes", async () => {
    const {vm} = customerContext(quickPath, null);
    let finish;
    vm.loadValidation = () => new Promise(resolve => {finish = resolve;});
    const pending = member(quickPath, "methods", "refreshCustomerValidation", {customerValidationProjection}).call(vm);
    member(quickPath, "methods", "invalidateValidationOverride").call(vm);
    finish(fixture());
    await pending;
    assert.equal(vm.validationOverride, null);
    assert.equal(vm.isRefreshingValidation, false);
});

function actualComponent(path, dependencies = {}) {
    const {descriptor, errors} = parse(read(path), {filename: path}); assert.deepEqual(errors, []);
    const compiled = descriptor.scriptSetup ? compileScript(descriptor, {id: path, inlineTemplate: true}) : descriptor.script;
    const scope = {...dependencies};
    const code = compiled.content.replace(/import\s+([\s\S]*?)\s+from\s+['"]([^'"]+)['"];?/g, (_match, bindings, module) => {
        if(module === "vue") for(const binding of bindings.replace(/[{}]/g, "").split(",")) {const [original, alias = original] = binding.trim().split(/\s+as\s+/); scope[alias] = Vue[original];}
        return "";
    }).replace("export default", "return");
    const component = new Function(...Object.keys(scope), code)(...Object.values(scope));
    if(!descriptor.scriptSetup) component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return component;
}

test("real input counter follows the DTO and filter inputs never inherit a character counter", async () => {
    const FgField = actualComponent("resources/js/System/Components/Figma/FgField.vue", {formatValidationDetail});
    const generalConfig = {forms: {inputs: {required: "*", maxlength: 999}, errors: {styles: {default: "text-danger"}}}};
    const InputBase = actualComponent("resources/js/System/Components/InputBase.vue", {FgField, LocalizedDateField: {}, generalConfig, textInputLengthMixin, limitTextEdit, writeTextInputValue});
    const InputText = actualComponent("resources/js/System/Components/InputText.vue", {InputBase, countTextLength});
    const SearchInput = actualComponent("resources/js/System/Components/Generics/SearchInput.vue", {InputText});
    const contract = fixture(); contract.fields.name.maxLength = 73;
    const projection = customerValidationProjection(contract, values());
    const inputHtml = await renderToString(Vue.createSSRApp({render: () => Vue.h(InputText, {...projection.fields.name.attrs, title: "Nombre del cliente", modelValue: "😀".repeat(73)})}));
    assert.match(inputHtml, /73<\/span> \/ 73/);
    assert.doesNotMatch(inputHtml.match(/<input\b[^>]*>/)?.[0] ?? "", /maxlength=/);
    const filterHtml = await renderToString(Vue.createSSRApp({render: () => Vue.h(SearchInput, {title: "Búsqueda", modelValue: "Cliente", maxlength: 255})}));
    assert.doesNotMatch(filterHtml, /fg-field__counter/);
});

test("customer templates bind projected field attributes and contain no duplicated business length limits", () => {
    for(const path of [mainPath, quickPath]) {
        const source = read(path);
        const form = source.match(/<form\b[\s\S]*?<\/form>/)?.[0];
        assert.doesNotMatch(form, /\bmaxlength="\d+"/);
        for(const field of ["document_number", "name", "email", "phone_number", "birthdate", "emergency_contact_name", "emergency_contact_phone", "medical_notes"]) assert.ok(form.includes(`v-bind="customerFields.${field}.attrs"`), field);
        const {descriptor, errors} = parse(source); assert.deepEqual(errors, []);
        assert.deepEqual(compileTemplate({source: descriptor.template.content, filename: path, id: path}).errors, []);
    }
});
