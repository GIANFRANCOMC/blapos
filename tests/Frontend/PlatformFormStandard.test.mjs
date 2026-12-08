import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {parse as parseSfc} from "@vue/compiler-sfc";
import {getValidationIssues, validationField} from "../../resources/js/Shared/ValidationFeedback.js";
import * as catalogImages from "../../resources/js/Shared/catalogImages.js";
import {splitSubscriptionText} from "../../resources/js/System/Pages/Catalogs/subscriptions/subscriptionValidation.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");
const helper = read("resources/js/System/Helpers/EntityFormFeedback.js");
function feedbackHelper(dependencies) {
    const code = helper.replace(/^import .*;\s*$/gm, "").replace(/export (async )?function /g, "$1function ").replace("export default", "const mixin =");
    return new Function(...Object.keys(dependencies), `${code}; return {presentFormErrors, formValidationLabels, mixin};`)(...Object.values(dependencies));
}
function deferred() {
    let resolve;
    const promise = new Promise(done => {resolve = done;});
    return {promise, resolve};
}

test("el diálogo conserva la sección y el scroll hasta cerrar; después abre el panel y el desplegable del campo elegido", async () => {
    const events = [], pending = deferred();
    const editor = {isConnected: true, querySelectorAll: () => [field]};
    const panel = {parentElement: editor, tagName: "SECTION", getAttribute: key => ({role: "tabpanel", "aria-labelledby": "configuration-trigger"})[key]};
    const disclosure = {parentElement: panel, tagName: "DETAILS", open: false, getAttribute: () => null};
    const field = {parentElement: disclosure, dataset: {validationField: "capacity_limit"}, getAttribute: () => null, querySelector: () => ({textContent: "Cupos *"})};
    const trigger = {getAttribute: () => "false", click: () => events.push("configuration")};
    let dialog;
    const api = feedbackHelper({getValidationIssues, validationField, createLatestRequest,
        nextTick: async () => events.push("render"),
        document: {getElementById: id => id === "editor" ? editor : trigger},
        showFormValidationDialog: options => {dialog = options; return pending.promise;},
        focusValidationField: (root, key) => events.push({root, key, open: disclosure.open})});
    const work = api.presentFormErrors({modalId: "editor", errors: {capacity_limit: ["Ingresa al menos 1 cupo."]}});
    assert.deepEqual(events, []);
    assert.equal(disclosure.open, false);
    assert.equal(dialog.labels.capacity_limit, "Cupos");
    pending.resolve({field: "capacity_limit"});
    await work;
    assert.deepEqual(events, ["render", "configuration", "render", {root: editor, key: "capacity_limit", open: true}]);
});

test("los alias del servidor y las filas indexadas conservan etiqueta, corrección y destino", async () => {
    const captured = [], focused = [];
    const fields = ["currency", "toppings.2.components.1.quantity", "branch_ids"].map((key, index) => ({dataset: {validationField: key}, getAttribute: () => null, querySelector: () => ({textContent: ["Moneda", "Cantidad de insumo", "Sucursales permitidas"][index]})}));
    const root = {isConnected: true, querySelectorAll: () => fields};
    const api = feedbackHelper({getValidationIssues, validationField, createLatestRequest, nextTick: async () => {},
        document: {getElementById: () => null},
        showFormValidationDialog: async options => {captured.push(getValidationIssues(options.errors, options.labels, options.aliases)); return {field: validationField(Object.keys(options.errors)[0], options.aliases)};},
        focusValidationField: (_root, field) => focused.push(field)});
    await api.presentFormErrors({root, errors: {currency_id: ["Selecciona una moneda disponible."]}});
    await api.presentFormErrors({root, errors: {"toppings.2.components.1.quantity": ["Ingresa una cantidad mayor que 0."]}});
    await api.presentFormErrors({root, errors: {"branch_ids.2": ["Selecciona una sucursal disponible."]}});
    assert.equal(captured[0][0].label, "Moneda");
    assert.equal(captured[1][0].label, "Cantidad de insumo · fila 3");
    assert.equal(captured[2][0].label, "Sucursales permitidas · fila 3");
    assert.deepEqual(focused, ["currency", "toppings.2.components.1.quantity", "branch_ids"]);
});

test("la etiqueta vinculada al input identifica el campo de una fila", async () => {
    const field = {dataset: {validationField: "contacts.1.name"}, labels: [{textContent: "Nombre*"}], querySelector: () => null};
    const root = {isConnected: true, querySelectorAll: () => [field]};
    const focused = [];
    const api = feedbackHelper({
        getValidationIssues, validationField, nextTick: async () => {},
        focusValidationField: (_root, key) => focused.push(key),
        showFormValidationDialog: async options => {
            assert.deepEqual(getValidationIssues(options.errors, options.labels), [
                {field: "contacts.1.name", label: "Nombre · fila 2", message: "Completa este dato."}
            ]);
            return {field: "contacts.1.name"};
        }
    });
    field.getAttribute = () => null;
    await api.presentFormErrors({root, errors: {"contacts.1.name": ["Completa este dato."]}});
    assert.deepEqual(focused, ["contacts.1.name"]);
});

test("desmontar durante la validación impide cambiar pestañas o enfocar una vista posterior", async () => {
    const pending = deferred(), controller = new AbortController(), events = [];
    const api = feedbackHelper({getValidationIssues, validationField, createLatestRequest, nextTick: async () => {},
        document: {}, showFormValidationDialog: () => pending.promise,
        focusValidationField: () => events.push("focus")});
    const work = api.presentFormErrors({errors: {name: ["Completa este dato."]}, signal: controller.signal, reveal: () => events.push("reveal")});
    controller.abort(); pending.resolve({field: "name"}); await work;
    assert.deepEqual(events, []);
});

function saveMethod(path, dependencies) {
    const script = parseSfc(read(path)).descriptor.script.content;
    const options = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const method = options.properties.find(node => node.key?.name === "methods").value.properties.find(node => node.key?.name === "saveEntity");
    return new Function(...Object.keys(dependencies), `return async function() ${script.slice(method.body.start, method.body.end)}`)(...Object.values(dependencies));
}
const modules = ["Catalogs/services", "Catalogs/subscriptions", "Catalogs/categories", "Catalogs/brands", "Organizations/branches", "Organizations/users", "Assets/assets", "Devices/biometric_devices", "Organizations/book_complaints"];
for(const module of modules) {
    test(`${module}: validación local, 422, permisos, fallo operativo y éxito conservan el ciclo del editor`, async () => {
        for(const scenario of ["local", "422", "403", "500", "success"]) {
            const calls = [], data = {id: null, name: "Borrador sin perder", inventory: []};
            const form = {data, errors: {old: ["Anterior"]}, extras: {modals: {default: {id: "editor"}}}};
            let active = true;
            const feedback = {get active() {return active;}, async close() {if(active) {active = false; calls.push("close");}}};
            const result = scenario === "success" ? {bool: true, data: {msg: "Guardado"}} : {bool: false, code: Number(scenario), errors: scenario === "422" ? {name: ["Usa otro nombre."]} : {}, data: {msg: "No guardado"}};
            const validation = {bool: scenario !== "local", errors: scenario === "local" ? {name: ["Completa este dato."]} : {}};
            const MODULE = {errorLabels: {name: "Nombre"}, formFields: {}, validationRules: {}, fieldConfig: {}};
            const Forms = {validateFormData: () => validation, prepareFormData: structuredClone, clearFormData() {}, handleFormResponseErrors(options) {calls.push({response: options.showAlert}); Object.assign(options.formErrorsObject, result.errors);}};
            const Requests = {valid: ({result}) => result.bool, post: async () => {calls.push("request"); return result;}, patch: async () => {calls.push("request"); return result;}};
            const Alerts = {modals: () => calls.push("hide"), showMessage: () => calls.push("success"), generateAlert: options => calls.push(options.type === "success" ? "success" : "alert")};
            const context = {
                entity: "entity", forms: {entity: {createUpdate: form}}, brandForm: form, MODULE, config: {messages: {catchError: "Error"}},
                entityList: {records: {current_page: 1}, extras: {route: "/list"}}, branchActions: {create: true, update: true}, isUpdate: false,
                routeActions: {store: "/store", update: "/update"}, isSaving: false, isDefined: value => value != null,
                validateFormData: () => validation, internalCodePayload: () => ({}),
                ...(module === "Catalogs/subscriptions" ? {planValidation: {ready: true}, planErrorAliases: () => ({})} : {}),
                ...(module === "Catalogs/brands" ? {referenceValidation: {normalize: structuredClone, rules: {}}} : {}),
                textToArray: () => [],
                async beginEntityFeedback() {assert.equal(this.isSaving, true); assert.ok(form.errors.old); calls.push("paint"); return feedback;},
                async presentEntityErrors(errors, options) {assert.equal(this.isSaving, false); assert.equal(options.feedback, feedback); calls.push({dialog: errors}); await feedback.close();},
                listEntity: async () => calls.push("reload"), $nextTick: async () => {}
            };
            const save = saveMethod(`resources/js/System/Pages/${module}/main.vue`, {...catalogImages, splitSubscriptionText, Forms, Requests, Alerts, MODULE, getValidationIssues, Utils: {cloneJson: structuredClone},
                systemFormRules: (_form, rules) => rules,
                systemFormLimitErrors: () => ({})
            });
            await save.call(context);
            assert.equal(context.isSaving, false);
            assert.equal(calls[0], "paint", `${scenario}: la carga debe pintarse antes de limpiar errores`);
            assert.equal(calls.filter(call => call === "close").length, 1);
            assert.equal(calls.includes("request"), scenario !== "local");
            assert.equal(calls.some(call => call.dialog), ["local", "422"].includes(scenario), `${scenario}: se esperaba feedback de campos`);
            assert.equal(calls.includes("alert"), false, `${scenario}: no debe caer en catch`);
            if(scenario !== "success") {
                assert.equal(form.data, data);
                assert.equal(calls.includes("hide"), false);
            } else {
                assert.ok(calls.indexOf("hide") > calls.indexOf("close"));
                assert.ok(calls.includes("reload"));
            }
        }
    });
}
