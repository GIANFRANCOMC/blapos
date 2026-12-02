import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {CUSTOMER_FORM_TABS} from "../../resources/js/System/Pages/Customers/customers/customerForm.js";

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
        config: options => {assert.deepEqual(options, {entity: "helpers", type: "searchDocumentNumber"}); return "/helpers/searchDocumentNumber";},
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
    assert.deepEqual(calls, [{route: "/helpers/searchDocumentNumber", data: {document_number: "12345678", type: "dni"}}]);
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
    const profile = button("ver ficha");
    const menuItem = button("visualizar carnet");
    const dropdown = {querySelector(selector) {assert.equal(selector, '[data-bs-toggle="dropdown"]'); return toggle;}};
    menuItem.closest = selector => selector === ".dropdown" ? dropdown : null;
    const modalItem = button("dentro del modal");
    modalItem.closest = selector => selector === ".modal" ? {} : null;
    const vm = {
        customerDetailOpener: null, detailAction: "carnet", detailLoading: true,
        detailError: "", detailRecord: {id: 9}, detailId: 9,
        detailRequest: {cancel: () => cancellations.push(true)},
        $nextTick: callback => pendingTicks.push(callback),
        focusCustomerDirectory() {throw new Error("El origen sigue disponible");}
    };
    for(const name of ["rememberCustomerOpener", "closeCustomerDetail"]) vm[name] = method(name, {document}).bind(vm);
    return {vm, document, toggle, profile, menuItem, modalItem, focused, cancellations, flush: () => pendingTicks.splice(0).forEach(callback => callback())};
}

test("cerrar el carnet devuelve el foco al disparador visible cuando el menú ya se ocultó", () => {
    const state = focusHarness();
    state.document.activeElement = state.menuItem;
    state.vm.rememberCustomerOpener();
    assert.equal(state.vm.customerDetailOpener, state.toggle);
    // El botón del menú permanece conectado, pero el navegador no puede enfocarlo oculto.
    state.menuItem.visible = false;
    state.document.activeElement = {tagName: "BODY"};
    state.vm.closeCustomerDetail("carnet");
    assert.equal(state.vm.detailAction, null);
    assert.equal(state.vm.customerDetailOpener, null);
    assert.equal(state.cancellations.length, 1);
    assert.equal(state.focused.length, 0, "el foco se restaura después de desmontar el contenido");
    state.flush();
    assert.equal(state.document.activeElement, state.toggle);
    assert.deepEqual(state.focused, [{name: "acciones", options: {preventScroll: true}}]);
});

test("el acceso directo Ver ficha conserva su botón como origen del foco", () => {
    const state = focusHarness();
    state.vm.detailAction = "view";
    state.document.activeElement = state.profile;
    state.vm.rememberCustomerOpener();
    assert.equal(state.vm.customerDetailOpener, state.profile);
    state.document.activeElement = {tagName: "BODY"};
    state.vm.closeCustomerDetail("view");
    state.flush();
    assert.equal(state.document.activeElement, state.profile);
    assert.deepEqual(state.focused, [{name: "ver ficha", options: {preventScroll: true}}]);
});

test("una acción dentro de un modal no reemplaza el origen externo del foco", () => {
    const state = focusHarness();
    state.vm.customerDetailOpener = state.toggle;
    state.document.activeElement = state.modalItem;
    state.vm.rememberCustomerOpener();
    assert.equal(state.vm.customerDetailOpener, state.toggle);
    assert.deepEqual(state.focused, []);
});
