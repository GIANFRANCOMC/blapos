import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {getValidationIssues} from "../../resources/js/Shared/ValidationFeedback.js";
import {MODULE, CUSTOMER_FORM_TABS} from "../../resources/js/System/Pages/Customers/customers/customerForm.js";
import {customerValidationProjection} from "../../resources/js/System/Components/Customers/customerValidation.js";

const contract = JSON.parse(readFileSync(new URL("../Fixtures/Customers/validation-contract.json", import.meta.url), "utf8"));

const source = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/main.vue", import.meta.url), "utf8");
const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
const methods = component.properties.find(node => node.key?.name === "methods").value.properties;

function harness({validation = {bool: true}, response = {code: 422, errors: {identity_document_type_id: ["Selecciona un tipo de documento disponible."]}}, selectedField, loadingReady = Promise.resolve(), transport} = {}) {
    const events = [], requests = [];
    const data = {document_number: "12345678", name: "Nombre conservado", email: "nombre@ejemplo.com", identity_document_type: {code: 2}, status: {code: "active"}};
    const form = {data, errors: {}, extras: {modals: {default: {id: "editor"}}}};
    const dependencies = {
        MODULE, CUSTOMER_FORM_TABS, getValidationIssues,
        beginFormValidation: async options => {
            assert.equal(vm.isSaving, true);
            events.push({kind: "loading", options});
            await loadingReady;
            const feedback = {
                active: !options.signal.aborted,
                async close() {
                    if(!this.active) return;
                    this.active = false;
                    events.push({kind: "loading-closed"});
                },
                showErrors: async options => {
                    const result = await dependencies.showFormValidationDialog(options);
                    await feedback.close();
                    return result;
                }
            };
            options.signal.addEventListener("abort", () => {feedback.active = false;}, {once: true});
            return feedback;
        },
        showFormValidationDialog: async options => {
            assert.equal(vm.isSaving, false);
            events.push({kind: "validation-dialog", options});
            return {field: selectedField ?? getValidationIssues(options.errors, options.labels, options.aliases)[0]?.field ?? null};
        },
        Utils: {cloneJson: structuredClone},
        Forms: {
            validateFormData: () => {events.push({kind: "validated"}); return validation;},
            prepareFormData: value => ({...value, identity_document_type: value.identity_document_type.code}),
            handleFormResponseErrors: options => {
                events.push({kind: "server-errors", options});
                for(const [field, errors] of Object.entries(options.result.errors ?? {})) options.formErrorsObject[options.errorAliases[field] ?? field] = errors;
                if(options.showAlert) events.push({kind: "operational-alert"});
            }
        },
        Alerts: {swals: options => events.push({kind: "loading", options}), generateAlert: options => events.push({kind: "alert", options})},
        Requests: {valid: () => false, post: async options => {requests.push(options); return transport ? transport(options) : response;}},
        focusValidationField: (root, field) => events.push({kind: "control-focus", root, field})
    };
    const vm = {
        MODULE, forms: {customers: {createUpdate: form}}, entity: "customers", customerValidation: customerValidationProjection(contract, data), validationRules: customerValidationProjection(contract, data).rules,
        customerActions: {create: true, update: true}, config: {messages: {}}, routeActions: {store: "/customers"},
        activeFormTab: "emergency", detailsOpen: false, isSaving: false,
        isDefined: value => value !== undefined && value !== null && value !== "",
        $refs: {customerEditor: {}},
        $nextTick: async () => events.push({kind: "render"})
    };
    for(const name of ["saveEntity", "focusFirstTabWithErrors", "focusCustomerValidationField", "revealCustomerValidationErrors"]) {
        const node = methods.find(node => node.key?.name === name);
        const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
        vm[name] = new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${params}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies)).bind(vm);
    }
    return {vm, form, data, events, requests};
}

test("el editor presenta un diálogo con campo y corrección sin petición y conserva los datos", async () => {
    const errors = {document_number: ["Ingresa el número de documento."], name: ["Ingresa el nombre del cliente."]};
    const {vm, form, data, events, requests} = harness({validation: {bool: false, errors}});
    const before = structuredClone(data);
    await vm.saveEntity();
    assert.deepEqual(form.errors, errors);
    assert.deepEqual(data, before);
    assert.equal(requests.length, 0);
    assert.equal(events.filter(event => event.kind === "alert").length, 0);
    assert.ok(events.findIndex(event => event.kind === "loading") < events.findIndex(event => event.kind === "validated"));
    assert.ok(events.findIndex(event => event.kind === "validated") < events.findIndex(event => event.kind === "validation-dialog"));
    assert.deepEqual(events.find(event => event.kind === "validation-dialog").options.errors, errors);
    assert.equal(events.find(event => event.kind === "control-focus").field, "document_number");
    assert.equal(vm.activeFormTab, "client");
    assert.equal(vm.isSaving, false);
});

test("un 422 del contrato Requests mapea el tipo de documento y abre un único diálogo de detalle", async () => {
    const {vm, form, data, events, requests} = harness();
    const before = structuredClone(data);
    await vm.saveEntity();
    assert.equal(requests.length, 1);
    assert.deepEqual(form.errors.identity_document_type, ["Selecciona un tipo de documento disponible."]);
    assert.deepEqual(data, before);
    assert.equal(events.find(event => event.kind === "server-errors").options.showAlert, false);
    assert.equal(events.filter(event => event.kind === "validation-dialog").length, 1);
    assert.equal(events.find(event => event.kind === "control-focus").field, "identity_document_type");
    assert.ok(events.some(event => event.kind === "loading" && event.options.title === "Validando cliente…"));
    assert.ok(events.some(event => event.kind === "loading-closed"));
    assert.equal(vm.isSaving, false);
});

test("los errores operativos y un 422 sin campos conservan su aviso", async () => {
    for(const response of [{code: 403}, {code: 500}, {code: 422, errors: {}}]) {
        const {vm, events} = harness({response});
        await vm.saveEntity();
        assert.equal(events.find(event => event.kind === "server-errors").options.showAlert, true);
        assert.ok(events.some(event => event.kind === "operational-alert"));
        assert.equal(events.some(event => event.kind === "validation-dialog"), false);
        assert.equal(vm.isSaving, false);
    }
});

test("seleccionar un error abre su pestaña o desplegable antes de enfocar el control concreto", async () => {
    for(const [field, expected, tab, details] of [["identity_document_type_id", "identity_document_type", "client", false], ["birthdate", "birthdate", "client", true], ["emergency_contact_phone", "emergency_contact_phone", "emergency", false]]) {
        const {vm, events} = harness();
        await vm.focusCustomerValidationField(field);
        assert.equal(vm.activeFormTab, tab);
        assert.equal(vm.detailsOpen, details);
        assert.deepEqual(events.map(event => event.kind), ["render", "control-focus"]);
        assert.equal(events[1].field, expected);
    }
});

test("el campo elegido en el diálogo se revela y enfoca después de cerrar", async () => {
    const errors = {name: ["Ingresa el nombre del cliente."], birthdate: ["Ingresa una fecha válida."]};
    const {vm, events} = harness({validation: {bool: false, errors}, selectedField: "birthdate"});
    await vm.saveEntity();
    assert.equal(vm.detailsOpen, true);
    assert.equal(vm.activeFormTab, "client");
    assert.deepEqual(events.filter(event => ["validation-dialog", "render", "control-focus"].includes(event.kind)).map(event => event.kind), ["validation-dialog", "render", "control-focus"]);
    assert.equal(events.find(event => event.kind === "control-focus").field, "birthdate");
});

test("el loader queda listo antes de borrar errores anteriores o calcular los nuevos", async () => {
    let release;
    const loadingReady = new Promise(resolve => {release = resolve;});
    const {vm, form, events} = harness({loadingReady, validation: {bool: false, errors: {name: ["Ingresa el nombre del cliente."]}}});
    form.errors = {email: ["Error anterior"]};
    const pending = vm.saveEntity();
    await vm.saveEntity();
    assert.deepEqual(form.errors, {email: ["Error anterior"]});
    assert.deepEqual(events.map(event => event.kind), ["loading"]);
    release();
    await pending;
    assert.deepEqual(form.errors, {name: ["Ingresa el nombre del cliente."]});
    assert.equal(events.filter(event => event.kind === "loading").length, 1);
    assert.equal(vm.customerSaveAbort, null);
});

test("un guardado cancelado mientras prepara el loader no valida ni envía datos", async () => {
    let release;
    const loadingReady = new Promise(resolve => {release = resolve;});
    const {vm, events, requests} = harness({loadingReady});
    const pending = vm.saveEntity();
    vm.customerSaveAbort.abort();
    release();
    await pending;
    assert.equal(events.some(event => event.kind === "validated" || event.kind === "validation-dialog"), false);
    assert.deepEqual(requests, []);
    assert.equal(vm.isSaving, false);
});

test("una respuesta tardía no reabre un diálogo después de abandonar el editor", async () => {
    let deliver;
    const response = new Promise(resolve => {deliver = resolve;});
    const {vm, events, requests} = harness({transport: () => response});
    const pending = vm.saveEntity();
    await Promise.resolve();
    await Promise.resolve();
    assert.equal(requests.length, 1);
    vm.customerSaveAbort.abort();
    deliver({code: 422, errors: {name: ["Nombre rechazado"]}});
    await pending;
    assert.equal(events.some(event => event.kind === "validation-dialog" || event.kind === "operational-alert"), false);
    assert.equal(vm.isSaving, false);
});

test("validación respeta guardas de permiso y evita envíos mientras ya se guarda", async () => {
    for(const change of [vm => {vm.isSaving = true;}, vm => {vm.customerActions.create = false;}]) {
        const {vm, events, requests} = harness();
        change(vm);
        await vm.saveEntity();
        assert.deepEqual(events, []);
        assert.deepEqual(requests, []);
    }
});
