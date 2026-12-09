import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {MODULE, CUSTOMER_FORM_TABS} from "../../resources/js/System/Pages/Customers/customers/customerForm.js";
import {CUSTOMER_ERROR_ALIASES, CUSTOMER_ERROR_LABELS, customerValidationProjection} from "../../resources/js/System/Components/Customers/customerValidation.js";
import {getValidationIssues, normalizeValidationErrors} from "../../resources/js/Shared/ValidationFeedback.js";

const validationContract = JSON.parse(readFileSync(new URL("../Fixtures/Customers/validation-contract.json", import.meta.url), "utf8"));

const source = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/main.vue", import.meta.url), "utf8");
const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
const methods = component.properties.find(node => node.key?.name === "methods").value.properties;

function method(name, dependencies) {
    const property = methods.find(node => node.key?.name === name);
    assert.ok(property, `El formulario conserva el método ${name}`);
    const node = property.value || property;
    const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
    return new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${params}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}

function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => {resolve = yes; reject = no;});
    return {promise, resolve, reject};
}

const documentOption = code => ({code: code === "dni" ? 2 : 3, label: code.toUpperCase(), data: {code, is_searchable: true}});
const success = data => ({bool: true, data: {bool: true, msg: "Documento encontrado", data}});
const person = name => success({first_name: name, last_name: "Flores", second_last_name: "Díaz"});

function harness(get = async () => person("Ana")) {
    const events = [], calls = [];
    const Requests = {
        config: options => {assert.deepEqual(options, {entity: "helpers", type: "searchDocumentNumber"}); return "/helpers/search-document-number";},
        get: options => {calls.push(options); return get(options);},
        valid: ({result}) => result?.bool === true && result?.data?.bool === true
    };
    const Alerts = {
        generateAlert: options => events.push({kind: "alert", ...options}),
        swals: options => events.push({kind: "loading", ...options}),
        toastrs: options => events.push({kind: "toast", ...options}),
        tooltips: () => {}
    };
    const data = {id: null, identity_document_type: documentOption("dni"), document_number: "12345678", name: "Nombre manual"};
    const form = {data, errors: {}};
    const vm = {
        entity: "customers", forms: {customers: {createUpdate: form}}, entityForms: form,
        isSaving: false, isSearchingDocument: false, isDocumentTypeSearchable: true,
        documentRequest: createLatestRequest(), detailAction: "edit", detailLoading: false,
        customerActions: {create: true, update: true},
        activeFormTab: "emergency", detailsOpen: false,
        isDefined: value => value !== undefined && value !== null && value !== ""
    };
    const dependencies = {Requests, Alerts, CUSTOMER_FORM_TABS};
    for(const name of ["searchDocumentNumber", "cancelDocumentSearch", "focusFirstTabWithErrors", "saveEntity"]) vm[name] = method(name, dependencies).bind(vm);
    return {vm, data, events, calls};
}

test("la búsqueda DNI conserva el endpoint y reúne los apellidos sin alterar el documento", async () => {
    const {vm, data, calls} = harness();
    await vm.searchDocumentNumber();
    assert.deepEqual(calls, [{route: "/helpers/search-document-number", data: {document_number: "12345678", type: "dni"}}]);
    assert.equal(data.name, "Ana Flores Díaz");
    assert.equal(data.document_number, "12345678");
    assert.equal(vm.isSearchingDocument, false);
});

test("la búsqueda RUC usa la razón social y conserva el documento", async () => {
    const {vm, data, calls} = harness(async () => success({legal_name: "Empresa de prueba SAC"}));
    data.identity_document_type = documentOption("ruc");
    data.document_number = "20999999998";
    await vm.searchDocumentNumber();
    assert.equal(calls[0].data.type, "ruc");
    assert.equal(data.name, "Empresa de prueba SAC");
    assert.equal(data.document_number, "20999999998");
});

test("documento o tipo ausentes no disparan una consulta ni vacían el nombre", async () => {
    for(const field of ["document_number", "identity_document_type"]) {
        const {vm, data, calls} = harness();
        data[field] = field === "document_number" ? "" : null;
        await vm.searchDocumentNumber();
        assert.equal(calls.length, 0, field);
        assert.equal(data.name, "Nombre manual");
        assert.equal(vm.isSearchingDocument, false);
    }
});

test("una búsqueda en curso o un guardado bloquean consultas duplicadas", async () => {
    const request = deferred();
    const {vm, calls} = harness(() => request.promise);
    const first = vm.searchDocumentNumber();
    assert.equal(vm.isSearchingDocument, true);
    await vm.searchDocumentNumber();
    assert.equal(calls.length, 1);
    request.resolve(person("Ana"));
    await first;
    vm.isSaving = true;
    await vm.searchDocumentNumber();
    assert.equal(calls.length, 1);
});

test("guardar durante la búsqueda no envía ni modifica el formulario", async () => {
    const {vm, data, events, calls} = harness();
    vm.isSearchingDocument = true;
    const before = structuredClone(data);
    await vm.saveEntity();
    assert.equal(calls.length, 0);
    assert.deepEqual(events, []);
    assert.deepEqual(data, before);
    assert.equal(vm.isSaving, false);
});

test("una respuesta fallida o una excepción liberan el estado ocupado y conservan los datos", async () => {
    for(const get of [async () => ({bool: false, data: {bool: false, msg: "No encontrado"}}), async () => {throw new Error("Transport unavailable");}]) {
        const {vm, data, events} = harness(get);
        await vm.searchDocumentNumber();
        assert.equal(vm.isSearchingDocument, false);
        assert.equal(data.name, "Nombre manual");
        assert.ok(events.some(event => event.kind === "loading" && event.show === false));
    }
});

test("una respuesta tardía no reemplaza un documento, cliente o nombre que ya cambió", async () => {
    const changes = [
        data => {data.document_number = "87654321";},
        data => {data.identity_document_type = documentOption("ruc");},
        data => {data.id = 90;},
        data => {data.name = "Nombre corregido";}
    ];
    for(const change of changes) {
        const request = deferred();
        const {vm, data, events} = harness(() => request.promise);
        const pending = vm.searchDocumentNumber();
        change(data);
        const expected = data.name;
        request.resolve(person("Respuesta antigua"));
        await pending;
        assert.equal(data.name, expected);
        assert.equal(vm.isSearchingDocument, false);
        assert.equal(events.filter(event => event.kind === "toast" && event.type === "success").length, 0);
    }
});

test("cancelar al cerrar el editor descarta la respuesta y no finaliza una búsqueda nueva", async () => {
    const firstRequest = deferred(), secondRequest = deferred();
    let attempt = 0;
    const {vm, data} = harness(() => ++attempt === 1 ? firstRequest.promise : secondRequest.promise);
    const first = vm.searchDocumentNumber();
    vm.cancelDocumentSearch();
    assert.equal(vm.isSearchingDocument, false);
    data.document_number = "87654321";
    const second = vm.searchDocumentNumber();
    firstRequest.resolve(person("Vieja"));
    await first;
    assert.equal(vm.isSearchingDocument, true);
    assert.equal(data.name, "Nombre manual");
    secondRequest.resolve(person("Nueva"));
    await second;
    assert.equal(data.name, "Nueva Flores Díaz");
    assert.equal(vm.isSearchingDocument, false);
});

test("una búsqueda pendiente tampoco publica datos si el editor ya no está activo", async () => {
    const request = deferred();
    const {vm, data} = harness(() => request.promise);
    const pending = vm.searchDocumentNumber();
    vm.detailAction = null;
    request.resolve(person("Antigua"));
    await pending;
    assert.equal(data.name, "Nombre manual");
    assert.equal(vm.isSearchingDocument, false);
});

test("errores en género o nacimiento revelan los campos plegados y seleccionan Cliente", () => {
    for(const field of ["gender", "birthdate"]) {
        const {vm} = harness();
        vm.focusFirstTabWithErrors({[field]: ["Revisa este dato"]});
        assert.equal(vm.activeFormTab, "client");
        assert.equal(vm.detailsOpen, true);
    }
});

test("los otros errores seleccionan su pestaña sin desplegar datos personales innecesarios", () => {
    for(const [field, tab] of [["name", "client"], ["medical_notes", "emergency"]]) {
        const {vm} = harness();
        vm.focusFirstTabWithErrors({[field]: ["Revisa este dato"]});
        assert.equal(vm.activeFormTab, tab);
        assert.equal(vm.detailsOpen, false);
    }
});

function optionalGenderHarness() {
    const submissions = [];
    const saveEvents = [], validationPaint = {wait: null};
    const genders = [{code: "male", label: "Masculino"}, {code: "female", label: "Femenino"}, {code: "other", label: "Otro"}];
    const data = {id: null, ...structuredClone(MODULE.formFields)};
    const form = {data, errors: {}, extras: {modals: {default: {id: "customer-editor"}}}};
    const Utils = {cloneJson: structuredClone, normalizeOptional: value => value === "" || value === undefined ? null : value};
    // Execute the shared serializer instead of replacing its null/getCode behavior.
    const formsSource = readFileSync(new URL("../../resources/js/System/Helpers/Forms.js", import.meta.url), "utf8");
    const prepare = parse(formsSource, {sourceType: "module"}).program.body.find(node => node.type === "ExportNamedDeclaration" && node.declaration?.id?.name === "prepareFormData").declaration;
    const prepareFormData = new Function("Utils", `return ${formsSource.slice(prepare.start, prepare.end)}`)(Utils);
    const Forms = {
        prepareFormData,
        validateFormData(_data, rules) {assert.equal(rules.gender.required, false); return {bool: true};},
        clearFormData: () => {}
    };
    const Requests = {valid: () => true};
    for(const verb of ["post", "patch"]) Requests[verb] = async request => {submissions.push({verb, ...request}); return {data: {msg: "Guardado"}};};
    const Alerts = {swals: () => {}, modals: () => {}, generateAlert: () => {}};
    const vm = {
        entity: "customers", forms: {customers: {createUpdate: form}}, genders,
        identityDocumentTypes: [{code: 1}, {code: 2}], statuses: [{code: "active"}],
        MODULE, customerValidation: customerValidationProjection(validationContract, data), validationRules: customerValidationProjection(validationContract, data).rules, customerActions: {create: true, update: true},
        config: {messages: {catchError: "No se pudo guardar"}}, routeActions: {store: "/customers", update: "/customers/{id}"},
        isDefined: value => value !== undefined && value !== null && value !== "",
        listEntity: async () => {}, focusCustomerDirectory: () => {}
    };
    const dependencies = {Utils, Forms, Requests, Alerts};
    dependencies.beginFormValidation = async ({title, signal}) => {
        saveEvents.push({type: "loading", title});
        let active = !signal.aborted;
        const close = async () => {
            if(!active) return;
            active = false;
            signal.removeEventListener("abort", close);
            saveEvents.push({type: "validation-close"});
        };
        const feedback = {
            get active() {return active;}, close,
            async showErrors(options) {
                if(!active) return {field: null};
                const result = await dependencies.showFormValidationDialog(options);
                await close();
                return result;
            }
        };
        signal.addEventListener("abort", close, {once: true});
        if(validationPaint.wait) await validationPaint.wait;
        return feedback;
    };
    for(const name of ["fillCustomerForm", "saveEntity"]) vm[name] = method(name, dependencies).bind(vm);
    return {vm, data, genders, submissions, dependencies, saveEvents, validationPaint};
}

test("agregar cliente inicia género nulo incluso después de editar una selección anterior", () => {
    const {vm, data, genders} = optionalGenderHarness();
    data.gender = genders[1];
    vm.fillCustomerForm();
    assert.equal(data.gender, null);
    assert.equal(data.id, null);
    assert.equal(data.status.code, "active");
});

test("editar cliente conserva cada género explícito y la ausencia de selección", () => {
    const {vm, data, genders} = optionalGenderHarness();
    for(const gender of ["male", "female", "other", null]) {
        vm.fillCustomerForm({id: 31, identity_document_type_id: 2, gender, status: "active", name: "Cliente de prueba"});
        assert.equal(data.gender, genders.find(option => option.code === gender) || null);
        assert.equal(data.name, "Cliente de prueba");
        assert.equal(data.id, 31);
    }
});

test("guardar un alta sin seleccionar género envía null y no la primera opción del catálogo", async () => {
    const {vm, data, submissions} = optionalGenderHarness();
    vm.fillCustomerForm();
    Object.assign(data, {document_number: "12345678", name: "Cliente de prueba"});
    await vm.saveEntity();
    assert.equal(submissions.length, 1);
    assert.equal(submissions[0].verb, "post");
    assert.equal(submissions[0].data.gender, null);
    assert.equal(submissions[0].data.identity_document_type_id, 2);
    assert.equal(vm.isSaving, false);
});

test("guardar una edición envía el código seleccionado o null cuando se limpia género", async () => {
    for(const gender of ["male", "female", "other", null]) {
        const {vm, data, submissions} = optionalGenderHarness();
        vm.fillCustomerForm({id: 31, identity_document_type_id: 2, gender: "female", status: "active", document_number: "12345678", name: "Cliente de prueba"});
        data.gender = vm.genders.find(option => option.code === gender) || null;
        vm.isUpdate = true;
        await vm.saveEntity();
        assert.equal(submissions.length, 1);
        assert.equal(submissions[0].verb, "patch");
        assert.equal(submissions[0].id, 31);
        assert.equal(submissions[0].data.gender, gender);
    }
});

function quickCustomerHarness() {
    const state = optionalGenderHarness();
    const source = readFileSync(new URL("../../resources/js/System/Components/Customers/AddCustomer.vue", import.meta.url), "utf8").match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
    const program = parse(source, {sourceType: "module"}).program;
    const constants = program.body.filter(node => node.type === "VariableDeclaration").map(node => source.slice(node.start, node.end)).join("\n");
    const importedConstants = {CUSTOMER_ERROR_ALIASES, CUSTOMER_ERROR_LABELS};
    const module = new Function(...Object.keys(importedConstants), `${constants}\nreturn MODULE;`)(...Object.values(importedConstants));
    const component = program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const methods = component.properties.find(node => node.key?.name === "methods").value.properties;
    const feedback = state.saveEvents, postActions = [], focusEvents = [], responseHandlers = [];
    state.vm.MODULE = module;
    state.vm.$refs = {
        trigger: {closest: () => null},
        editorForm: {}
    };
    state.vm.$nextTick = async () => {focusEvents.push({type: "tick", isSaving: state.vm.isSaving});};
    state.vm.validateFormData = () => ({bool: true});
    state.vm.handlePostAction = action => postActions.push(action);
    state.dependencies.Alerts.generateAlert = options => feedback.push({type: "alert", ...options});
    state.dependencies.Alerts.swals = options => feedback.push({type: "loading", ...options});
    state.dependencies.Alerts.tooltips = () => {};
    state.dependencies.getValidationIssues = getValidationIssues;
    state.dependencies.showFormValidationDialog = async options => {
        focusEvents.push({type: "dialog", isSaving: state.vm.isSaving});
        const issues = getValidationIssues(options.errors, options.labels, options.aliases);
        return {field: state.vm.validationDialogTarget ?? issues[0]?.field ?? null};
    };
    state.dependencies.focusValidationField = (root, field) => focusEvents.push({type: "field", root, field, isSaving: state.vm.isSaving});
    // Exercise the response mapper itself, including API aliases and the default operational alert.
    const formsSource = readFileSync(new URL("../../resources/js/System/Helpers/Forms.js", import.meta.url), "utf8");
    const declarations = parse(formsSource, {sourceType: "module"}).program.body.filter(node => node.type === "ExportNamedDeclaration").map(node => node.declaration).filter(Boolean);
    const formFunction = (name, dependencies) => {
        const node = declarations.find(node => node.id?.name === name);
        return new Function(...Object.keys(dependencies), `return ${formsSource.slice(node.start, node.end)}`)(...Object.values(dependencies));
    };
    const handleFormErrors = formFunction("handleFormErrors", {normalizeValidationErrors});
    const responseHandler = formFunction("handleFormResponseErrors", {handleFormErrors, getValidationIssues, Alerts: state.dependencies.Alerts});
    state.dependencies.Forms.handleFormResponseErrors = options => {responseHandlers.push(options); return responseHandler(options);};
    for(const name of ["openModal", "closeModal", "saveEntity", "focusCustomerValidationField", "revealCustomerValidationErrors"]) {
        const node = methods.find(node => node.key?.name === name);
        const params = node.params.map(param => source.slice(param.start, param.end)).join(",");
        state.vm[name] = new Function(...Object.keys(state.dependencies), `return ${node.async ? "async " : ""}function(${params}) ${source.slice(node.body.start, node.body.end)}`)(...Object.values(state.dependencies)).bind(state.vm);
    }
    return {...state, feedback, postActions, focusEvents, responseHandlers};
}

test("el alta rápida de cliente tampoco preselecciona género al abrir desde otro módulo", () => {
    const {vm, data, genders} = quickCustomerHarness();
    data.gender = genders[0];
    vm.openModal();
    assert.equal(data.gender, null);
    assert.equal(data.status.code, "active");
    assert.equal(data.identity_document_type.code, 2);
});

test("el alta rápida conserva null y las selecciones explícitas en el envío real del formulario", async () => {
    for(const gender of [null, "male", "female", "other"]) {
        const {vm, data, submissions} = quickCustomerHarness();
        vm.openModal();
        data.gender = vm.genders.find(option => option.code === gender) || null;
        Object.assign(data, {document_number: "12345678", name: "Cliente de prueba"});
        await vm.saveEntity();
        assert.equal(submissions.length, 1);
        assert.equal(submissions[0].verb, "post");
        assert.equal(submissions[0].data.gender, gender);
        assert.equal(submissions[0].data.identity_document_type_id, 2);
        assert.equal(vm.isSaving, false);
    }
});

test("el alta rápida muestra el detalle en el diálogo y conserva datos y postAction", async () => {
    const {vm, data, submissions, feedback, postActions, focusEvents} = quickCustomerHarness();
    const errors = {document_number: ["Ingresa el número de documento."], name: ["Ingresa el nombre del cliente."]};
    const validation = {bool: false, errors};
    vm.validateFormData = () => validation;
    data.email = "sin alterar";
    const before = structuredClone(data);
    await vm.saveEntity();
    assert.deepEqual(vm.forms.customers.createUpdate.errors, errors);
    assert.deepEqual(data, before);
    assert.equal(submissions.length, 0);
    assert.deepEqual(feedback, [{type: "loading", title: "Validando cliente…"}, {type: "validation-close"}], "la carga precede al detalle de campos y se cierra una sola vez");
    assert.deepEqual(postActions, [{response: validation}]);
    assert.deepEqual(focusEvents, [{type: "dialog", isSaving: false}, {type: "tick", isSaving: false}, {type: "field", root: vm.$refs.editorForm, field: "document_number", isSaving: false}]);
});

test("un 422 del alta rápida conserva los alias y enfoca el campo seleccionado al cerrar el diálogo", async () => {
    const {vm, data, dependencies, feedback, postActions, focusEvents, responseHandlers} = quickCustomerHarness();
    const result = {bool: false, code: 422, errors: {identity_document_type_id: ["Selecciona un tipo de documento disponible."], emergency_contact_phone: ["Ingresa el celular del contacto de emergencia o borra su nombre."]}};
    dependencies.Requests.post = async () => result;
    dependencies.Requests.valid = () => false;
    vm.validationDialogTarget = "emergency_contact_phone";
    const before = structuredClone(data);
    await vm.saveEntity();
    assert.deepEqual(data, before);
    assert.deepEqual(vm.forms.customers.createUpdate.errors.identity_document_type, ["Selecciona un tipo de documento disponible."]);
    assert.equal(responseHandlers[0].showAlert, false);
    assert.equal(responseHandlers[0].errorAliases, CUSTOMER_ERROR_ALIASES);
    assert.equal(feedback.filter(event => event.type === "alert").length, 0);
    assert.deepEqual(feedback, [{type: "loading", title: "Validando cliente…"}, {type: "validation-close"}]);
    assert.deepEqual(postActions, [{response: result}]);
    assert.deepEqual(focusEvents, [{type: "dialog", isSaving: false}, {type: "tick", isSaving: false}, {type: "field", root: vm.$refs.editorForm, field: "emergency_contact_phone", isSaving: false}]);
    await vm.focusCustomerValidationField("identity_document_type_id");
    assert.deepEqual(focusEvents.at(-1), {type: "field", root: vm.$refs.editorForm, field: "identity_document_type", isSaving: false});
});

test("el alta rápida conserva las alertas de permisos, red y 422 sin errores de campo", async () => {
    for(const result of [
        {bool: false, code: 403, data: {msg: "No tienes permiso para agregar clientes."}},
        {bool: false, code: undefined, data: {msg: "Sin conexión"}},
        {bool: false, code: 422, errors: {}, data: {msg: "No fue posible validar esta operación."}}
    ]) {
        const {vm, data, dependencies, feedback, postActions, focusEvents, responseHandlers} = quickCustomerHarness();
        dependencies.Requests.post = async () => result;
        dependencies.Requests.valid = () => false;
        const before = structuredClone(data);
        await vm.saveEntity();
        assert.deepEqual(data, before);
        assert.equal(responseHandlers[0].showAlert, true);
        assert.equal(feedback.filter(event => event.type === "error").length, 1);
        assert.deepEqual(postActions, [{response: result}]);
        assert.deepEqual(focusEvents, []);
        assert.equal(vm.isSaving, false);
    }
});

test("el alta rápida mantiene el bloqueo de guardado duplicado y libera el estado tras una excepción", async () => {
    const {vm, data, dependencies, feedback, postActions} = quickCustomerHarness();
    const pending = deferred();
    let calls = 0;
    dependencies.Requests.post = async () => {calls++; return pending.promise;};
    const before = structuredClone(data);
    const first = vm.saveEntity();
    await Promise.resolve();
    await vm.saveEntity();
    assert.equal(calls, 1);
    assert.equal(vm.isSaving, true);
    pending.reject(new Error("Transport unavailable"));
    await first;
    assert.equal(vm.isSaving, false);
    assert.deepEqual(data, before);
    assert.equal(feedback.filter(event => event.type === "error").length, 1);
    assert.deepEqual(postActions, []);
});

test("el guardado espera la carga visible antes de borrar errores, validar o enviar y bloquea llamadas simultáneas", async () => {
    for(const quick of [false, true]) {
        const state = quick ? quickCustomerHarness() : optionalGenderHarness();
        const paint = deferred();
        state.validationPaint.wait = paint.promise;
        const errors = {name: ["Error conservado hasta iniciar la validación"]};
        state.vm.forms.customers.createUpdate.errors = errors;
        let validations = 0;
        const validate = () => {validations++; assert.equal(state.saveEvents[0].title, "Validando cliente…"); return {bool: true};};
        if(quick) state.vm.validateFormData = validate;
        else state.dependencies.Forms.validateFormData = validate;
        const first = state.vm.saveEntity();
        const second = state.vm.saveEntity();
        await second;
        assert.equal(state.vm.isSaving, true);
        assert.equal(validations, 0);
        assert.equal(state.submissions.length, 0);
        assert.equal(state.vm.forms.customers.createUpdate.errors, errors);
        paint.resolve(); await first;
        assert.equal(validations, 1);
        assert.equal(state.submissions.length, 1);
        assert.equal(state.saveEvents.filter(event => event.type === "validation-close").length, 1);
        assert.equal(state.vm.isSaving, false);
        assert.equal(state.vm.customerSaveAbort, null);
    }
});

test("cancelar el editor antes del primer frame no valida ni publica datos y conserva el borrador", async () => {
    for(const quick of [false, true]) {
        const state = quick ? quickCustomerHarness() : optionalGenderHarness();
        const paint = deferred(); state.validationPaint.wait = paint.promise;
        const before = structuredClone(state.data);
        let validations = 0;
        if(quick) state.vm.validateFormData = () => {validations++; return {bool: true};};
        else state.dependencies.Forms.validateFormData = () => {validations++; return {bool: true};};
        const pending = state.vm.saveEntity();
        state.vm.customerSaveAbort.abort(); paint.resolve(); await pending;
        assert.equal(validations, 0); assert.equal(state.submissions.length, 0);
        assert.deepEqual(state.data, before);
        assert.equal(state.vm.isSaving, false);
        assert.equal(state.saveEvents.filter(event => event.type === "validation-close").length, 1);
    }
});

function focusHarness() {
    const pendingTicks = [], focused = [], cancellations = [];
    const document = {activeElement: null, querySelector: () => null};
    const button = name => ({
        name, isConnected: true, disabled: false, visible: true,
        closest: () => null,
        focus(options) {
            focused.push({name, options});
            if(this.visible) document.activeElement = this;
        }
    });
    const toggle = button("acciones");
    const profile = button("editar cliente");
    const menuItem = button("editar cliente del menú");
    const dropdown = {querySelector(selector) {assert.equal(selector, '[data-bs-toggle="dropdown"]'); return toggle;}};
    menuItem.closest = selector => selector === ".dropdown" ? dropdown : null;
    const modalItem = button("dentro del modal");
    modalItem.closest = selector => selector === ".modal" ? {} : null;
    const vm = {
        customerDetailOpener: null, detailAction: "edit", detailLoading: true,
        detailError: "", detailRecord: {id: 9}, detailId: 9,
        detailRequest: {cancel: () => cancellations.push(true)},
        cancelDocumentSearch() {},
        $nextTick: callback => pendingTicks.push(callback),
        focusCustomerDirectory() {throw new Error("El origen sigue disponible");}
    };
    for(const name of ["rememberCustomerOpener", "closeCustomerDetail"]) vm[name] = method(name, {document}).bind(vm);
    return {vm, document, toggle, profile, menuItem, modalItem, focused, cancellations, flush: () => pendingTicks.splice(0).forEach(callback => callback())};
}

test("cerrar el editor devuelve el foco al disparador visible cuando el menú ya se ocultó", () => {
    const state = focusHarness();
    state.document.activeElement = state.menuItem;
    state.vm.rememberCustomerOpener();
    assert.equal(state.vm.customerDetailOpener, state.toggle);
    // El botón del menú permanece conectado, pero el navegador no puede enfocarlo oculto.
    state.menuItem.visible = false;
    state.document.activeElement = {tagName: "BODY"};
    state.vm.closeCustomerDetail("edit");
    assert.equal(state.vm.detailAction, null);
    assert.equal(state.vm.customerDetailOpener, null);
    assert.equal(state.cancellations.length, 1);
    assert.equal(state.focused.length, 0, "el foco se restaura después de desmontar el contenido");
    state.flush();
    assert.equal(state.document.activeElement, state.toggle);
    assert.deepEqual(state.focused, [{name: "acciones", options: {preventScroll: true}}]);
});

test("el editor conserva un disparador directo como origen del foco", () => {
    const state = focusHarness();
    state.vm.detailAction = "edit";
    state.document.activeElement = state.profile;
    state.vm.rememberCustomerOpener();
    assert.equal(state.vm.customerDetailOpener, state.profile);
    state.document.activeElement = {tagName: "BODY"};
    state.vm.closeCustomerDetail("edit");
    state.flush();
    assert.equal(state.document.activeElement, state.profile);
    assert.deepEqual(state.focused, [{name: "editar cliente", options: {preventScroll: true}}]);
});

test("una acción dentro de un modal no reemplaza el origen externo del foco", () => {
    const state = focusHarness();
    state.vm.customerDetailOpener = state.toggle;
    state.document.activeElement = state.modalItem;
    state.vm.rememberCustomerOpener();
    assert.equal(state.vm.customerDetailOpener, state.toggle);
    assert.deepEqual(state.focused, []);
});
