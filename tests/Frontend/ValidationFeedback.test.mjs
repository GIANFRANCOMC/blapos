import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse as parseJs} from "@babel/parser";
import {countTextLength} from "../../resources/js/Shared/TextLength.js";
import {
    focusValidationField, formatValidationDetail, getValidationIssues, isSafeValidationField,
    normalizeValidationErrors, normalizeValidationMessage, validationField
} from "../../resources/js/Shared/ValidationFeedback.js";

const read = file => readFileSync(new URL("../../" + file, import.meta.url), "utf8");
function moduleFunctions(file, dependencies, names) {
    const source = read(file);
    const declarations = parseJs(source, {sourceType: "module"}).program.body
        .filter(node => node.type !== "ImportDeclaration")
        .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node)
        .filter(Boolean).map(node => source.slice(node.start, node.end)).join("\n");
    return new Function(...Object.keys(dependencies), `${declarations}\nreturn {${names.join(",")}};`)(...Object.values(dependencies));
}

// Keep the predicates' existing behavior; this change concerns feedback, not validation rules.
const Utils = {
    isDefined: ({value}) => value != "" && value != null && value != undefined,
    isValidEmail: value => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value),
    isValidUrl: value => /^https?:\/\//.test(value),
    isValidIp: value => /^(\d{1,3}\.){3}\d{1,3}$/.test(value),
    isNumber: ({value, minValue}) => Number.isFinite(Number(value)) && Number(value) >= minValue
};
const validators = moduleFunctions("resources/js/System/Helpers/ValidationHelpers.js", {Utils, countTextLength}, ["validateField", "validateForm"]);
const alerts = [];
const Forms = moduleFunctions("resources/js/System/Helpers/Forms.js", {
    Utils, Alerts: {generateAlert: options => alerts.push(options)}, Requests: {},
    ...validators, getValidationIssues, normalizeValidationErrors, normalizeValidationMessage
}, ["normalizeFieldError", "getDescriptiveErrors", "handleFormErrors", "handleFormResponseErrors", "validateFormData"]);

test("el resumen conserva el campo y ofrece una corrección por dato, sin numerar mensajes genéricos", () => {
    assert.deepEqual(getValidationIssues({
        document_number: ["Número de documento: Ingresa el número de documento.", "Otro mensaje"],
        name: ["Ingresa el nombre del cliente."]
    }, {document_number: "Número de documento", name: "Nombre del cliente"}), [
        {field: "document_number", label: "Número de documento", message: "Ingresa el número de documento."},
        {field: "name", label: "Nombre del cliente", message: "Ingresa el nombre del cliente."}
    ]);
});

test("los alias llevan los errores del servidor al control y evitan repetir un campo", () => {
    const labels = {identity_document_type: "Tipo de documento"};
    const aliases = {identity_document_type_id: "identity_document_type"};
    assert.deepEqual(getValidationIssues({
        identity_document_type_id: ["Selecciona un tipo de documento."],
        identity_document_type: ["No está disponible."]
    }, labels, aliases), [{field: "identity_document_type", label: "Tipo de documento", message: "Selecciona un tipo de documento."}]);
    assert.equal(validationField("inventory.0.quantity", {inventory: "initial_stock"}), "initial_stock.0.quantity");
});

test("los errores anidados identifican la fila con una etiqueta de negocio", () => {
    assert.deepEqual(getValidationIssues({inventory: [{quantity: ["Ingresa una cantidad válida."]}]}, {"inventory.*.quantity": "Cantidad"}), [
        {field: "inventory.0.quantity", label: "Cantidad · fila 1", message: "Ingresa una cantidad válida."}
    ]);
    assert.deepEqual(getValidationIssues({"inventory.1.quantity": ["Revisa la cantidad."]}, {inventory: "Inventario"}), [
        {field: "inventory.1.quantity", label: "Inventario · fila 2", message: "Revisa la cantidad."}
    ]);
});

test("una clave desconocida nunca se usa como etiqueta visible", () => {
    assert.deepEqual(getValidationIssues({private_field: ["The private_field is invalid."]}), [
        {field: "private_field", label: "Otro dato", message: "Revisa este dato e intenta nuevamente."}
    ]);
    assert.deepEqual(getValidationIssues({other: ["Revisa este dato."]}, null, null), [
        {field: "other", label: "Otro dato", message: "Revisa este dato."}
    ]);
    assert.deepEqual(Forms.getDescriptiveErrors({internal_id: ["Selecciona una opción."]}), ["Otro dato: Selecciona una opción."]);
});

test("normalizar prefijos conocidos conserva direcciones, horarios y referencias con dos puntos", () => {
    for(const text of ["https://blapos.test", "09:30 es la hora de inicio.", "Referencia: ABC", "Nombre comercial: conserva el texto"]) {
        assert.equal(Forms.normalizeFieldError(text), text);
    }
    assert.equal(Forms.normalizeFieldError("Nombre del cliente: Ingresa el nombre.", ["Nombre del cliente"]), "Ingresa el nombre.");
    assert.equal(normalizeValidationMessage("NOMBRE: Completa este dato.", {name: "Nombre"}), "Completa este dato.");
});

test("el mapeo conserva arrays completos y deduplicados sin permitir contaminación del prototipo", () => {
    const raw = JSON.parse('{"name":["Nombre: Primero","Primero","Segundo"],"__proto__.polluted":["Error"],"constructor.prototype.polluted":["Error"]}');
    assert.deepEqual(normalizeValidationErrors(raw, {name: "Nombre"}), {name: ["Primero", "Segundo"]});
    assert.equal({}.polluted, undefined);
    assert.equal(isSafeValidationField("__proto__.polluted"), false);
    assert.deepEqual(getValidationIssues({name: [null, {}, "Nombre:", "Ingresa el nombre."]}, {name: "Nombre"}), [
        {field: "name", label: "Nombre", message: "Ingresa el nombre."}
    ]);
    assert.deepEqual(getValidationIssues(null), []);
    assert.deepEqual(getValidationIssues("Error"), []);
});

test("el contrato de errores con field o key sigue funcionando", () => {
    const errors = [
        {field: "name", message: "Nombre: Ingresa el nombre."},
        {key: "identity_document_type_id", message: ["Selecciona el tipo."]}
    ];
    const target = {};
    Forms.handleFormErrors(errors, target, {errorLabels: {name: "Nombre"}, errorAliases: {identity_document_type_id: "identity_document_type"}});
    assert.deepEqual(target, {name: ["Ingresa el nombre."], identity_document_type: ["Selecciona el tipo."]});
});

test("showAlert:false mapea el rechazo 422 con alias sin abrir otra modal", () => {
    alerts.length = 0;
    const target = {};
    Forms.handleFormResponseErrors({
        result: {code: 422, errors: {identity_document_type_id: ["Tipo de documento: Selecciona una opción."]}},
        formErrorsObject: target, errorLabels: {identity_document_type: "Tipo de documento"},
        errorAliases: {identity_document_type_id: "identity_document_type"}, showAlert: false
    });
    assert.deepEqual(target, {identity_document_type: ["Selecciona una opción."]});
    assert.equal(alerts.length, 0);
});

test("el consumidor heredado mantiene su alerta con etiquetas comprensibles", () => {
    alerts.length = 0;
    Forms.handleFormResponseErrors({result: {code: 422, errors: {name: ["Ingresa el nombre."]}}, errorLabels: {name: "Nombre del cliente"}});
    assert.equal(alerts.length, 1);
    assert.deepEqual(alerts[0].messages, ["Nombre del cliente: Ingresa el nombre."]);
    assert.equal(alerts[0].type, "error");
});

test("los validadores usan etiquetas y permiten mensajes concretos sin cambiar las reglas", () => {
    assert.deepEqual(validators.validateField("", {required: true}, "Nombre del cliente"), ["Completa «Nombre del cliente»."]);
    assert.deepEqual(validators.validateField("", {required: true, messages: {required: "Ingresa el nombre del cliente."}}, "Nombre"), ["Ingresa el nombre del cliente."]);
    assert.deepEqual(validators.validateField("correo", {email: true}, "Correo electrónico"), ["Ingresa un correo electrónico válido en «Correo electrónico»."]);
    assert.deepEqual(validators.validateField("abc", {minLength: 4, messages: {minLength: "Usa cuatro caracteres."}}), ["Usa cuatro caracteres."]);
    assert.deepEqual(validators.validateField("correo@example.test", {email: true}), []);
    assert.deepEqual(validators.validateField("", {email: true}), []);
    assert.deepEqual(validators.validateField("abcd", {custom: () => "Sólo dígitos.", maxLength: 2}), ["Sólo dígitos."]);
    assert.deepEqual(validators.validateField("", {required: true, custom: () => "Mensaje de formato."}), ["Completa este campo.", "Mensaje de formato."]);
});

test("ambos validadores de formulario conservan bool/errors y no publican claves sin etiqueta", () => {
    for(const validate of [Forms.validateFormData, validators.validateForm]) {
        assert.deepEqual(validate({name: "", internal_id: null}, {name: {required: true}, internal_id: {required: true}}, {
            isDescriptive: true, errorLabels: {name: "Nombre del cliente"}
        }), {bool: false, errors: {name: ["Completa «Nombre del cliente»."], internal_id: ["Completa este campo."]}});
    }
});

function control(options = {}) {
    return {
        type: "text", disabled: false, dataset: {}, matches: () => false,
        closest: () => null, getAttribute: () => null, getClientRects: () => [{}],
        querySelectorAll: () => [], focus(options) {this.focused = options;},
        scrollIntoView(options) {this.scrolled = options;}, ...options
    };
}

test("el foco prefiere el control a las acciones auxiliares y respeta campos ocultos o deshabilitados", () => {
    const addButton = control(), hiddenInput = control({type: "hidden"}), disabledInput = control({disabled: true}), input = control();
    const wrapper = control({dataset: {validationField: "inventory.0.quantity"}, querySelectorAll: selector => selector.startsWith("input") ? [hiddenInput, disabledInput, input] : [addButton]});
    const root = {querySelectorAll: selector => {assert.equal(selector, "[data-validation-field]"); return [wrapper];}};
    assert.equal(focusValidationField({$el: root}, "inventory.0.quantity"), true);
    assert.deepEqual(input.focused, {preventScroll: true});
    assert.deepEqual(input.scrolled, {block: "nearest", inline: "nearest"});
    assert.equal(addButton.focused, undefined);
    input.closest = () => ({});
    assert.equal(focusValidationField(root, "inventory.0.quantity"), true, "el botón disponible es la alternativa del control oculto");
    addButton.disabled = true;
    assert.equal(focusValidationField(root, "inventory.0.quantity"), false);
    assert.equal(focusValidationField(root, "name\"][disabled]"), false);
    assert.equal(focusValidationField(root, "constructor.prototype.name"), false);
});

test("una referencia de sólo lectura acepta foco programático sin añadir una parada Tab", () => {
    const reference = control({
        dataset: {validationField: "inventory.0.warehouse_id"},
        hasAttribute: name => name === "tabindex", getAttribute: name => name === "tabindex" ? "-1" : null
    });
    const root = {querySelectorAll: () => [reference]};
    assert.equal(focusValidationField(root, "inventory.0.warehouse_id"), true);
    assert.deepEqual(reference.focused, {preventScroll: true});
    assert.equal(reference.getAttribute("tabindex"), "-1");
});

test("la presentación compacta retira sólo las plantillas del mismo dato y conserva la acción", () => {
    const cases = [
        ["Completa «Nombre del cliente».", "Nombre del cliente", "Completa este dato."],
        ["Ingresa el nombre del cliente.", "Nombre del cliente", "Completa este dato."],
        ["Ingresa la descripción.", "Descripción", "Completa este dato."],
        ["Ingresa el código interno o usa Generar.", "Código interno", "Completa este dato o usa Generar."],
        ["Selecciona el tipo de documento.", "Tipo de documento", "Selecciona una opción."],
        ["Ingresa una fecha de nacimiento válida.", "Fecha de nacimiento", "Ingresa un valor válido."],
        ["Ingresa un nombre del cliente válido.", "Nombre del cliente", "Ingresa un valor válido."],
        ["Selecciona un género disponible o deja el campo sin seleccionar.", "Género", "Selecciona una opción disponible o deja el campo sin seleccionar."],
        ["El campo número de documento debe contener solo números.", "Número de documento", "Debe contener solo números."],
        ["El campo número de documento ya está en uso.", "Número de documento", "Ya está en uso."],
        ["El correo electrónico debe tener como máximo 100 caracteres.", "Correo electrónico", "Debe tener como máximo 100 caracteres."],
        ["Las observaciones médicas deben tener como máximo 5000 caracteres.", "Observaciones médicas", "Deben tener como máximo 5000 caracteres."],
        ["Los valores no deben superar el precio máximo.", "Valores", "No deben superar el precio máximo."],
        ["Las categorías requieren al menos un producto.", "Categorías", "Requieren al menos un producto."],
        ["Los datos no son compatibles con la moneda.", "Datos", "No son compatibles con la moneda."],
        ["Número de documento: Debe contener solo números.", "Número de documento", "Debe contener solo números."]
    ];
    for(const [message, label, expected] of cases) assert.equal(formatValidationDetail(message, label), expected, message);
});

test("las correcciones de formato y límites conservan los valores exactos sin repetir la etiqueta", () => {
    const cases = [
        ["Ingresa al menos 15 caracteres en «Número de documento».", "Número de documento", "Ingresa al menos 15 caracteres."],
        ["Usa 100 caracteres o menos en «Nombre del cliente».", "Nombre del cliente", "Usa 100 caracteres o menos."],
        ["Ingresa un correo electrónico válido en «Correo electrónico».", "Correo electrónico", "Ingresa un correo electrónico válido."],
        ["Ingresa una dirección web válida en «Sitio web».", "Sitio web", "Ingresa una dirección web válida."],
        ["Ingresa una dirección IP válida en «IP de acceso».", "IP de acceso", "Ingresa una dirección IP válida."],
        ["Ingresa un número válido en «Precio».", "Precio", "Ingresa un número válido."],
        ["Ingresa -0.25 o más en «Descuento».", "Descuento", "Ingresa -0.25 o más."],
        ["Ingresa 1e+21 o menos en «Precio».", "Precio", "Ingresa 1e+21 o menos."]
    ];
    for(const [message, label, expected] of cases) assert.equal(formatValidationDetail(message, label), expected);
});

test("Unicode y los signos de una etiqueta se comparan literalmente y sin alterar mensajes desconocidos", () => {
    const label = "Código (SKU) [A+B]*?";
    assert.equal(formatValidationDetail(`Ingresa al menos 4 caracteres en «${label}».`.normalize("NFD"), label.toUpperCase()), "Ingresa al menos 4 caracteres.");
    assert.equal(formatValidationDetail(`El campo ${label} debe ser único.`, label), "Debe ser único.");
    assert.equal(normalizeValidationMessage("CÓDIGO: Usa otro valor.".normalize("NFD"), ["Código"]), "Usa otro valor.");
    const unknown = "Información de Ñandú: conserva este texto.".normalize("NFD");
    assert.equal(formatValidationDetail(unknown, "Código"), unknown);
    assert.equal(formatValidationDetail("Completa «Nombre del cliente»."), "Completa «Nombre del cliente».");
});

test("las referencias a otros campos, URLs, ejemplos y relaciones se conservan literalmente", () => {
    const cases = [
        ["Precio mínimo: Debe ser menor al precio máximo.", "Precio máximo"],
        ["El nombre del cliente debe tener como máximo 100 caracteres.", "Nombre"],
        ["Ingresa el nombre del cliente.", "Nombre"],
        ["Ingresa el contacto de emergencia o borra su celular.", "Contacto de emergencia"],
        ["Selecciona un género disponible o deja el campo sin seleccionar.", "Estado"],
        ["Ingresa una fecha de nacimiento válida.", "Fecha de emisión"],
        ["Ingresa al menos 15 caracteres en «Celular».", "Número de documento"],
        ["Ingresa https://blapos.test?field=doc en «Número de documento».", "Número de documento"],
        ["Ejemplo: Número de documento: 00001889.", "Número de documento"],
        ["Consulta https://blapos.test y el campo «Número de documento».", "Número de documento"],
        ["Ingresa al menos 15 caracteres en «Número de documento». Revisa también el tipo.", "Número de documento"],
        ["09:30 es el horario del cliente.", "Horario"]
    ];
    for(const [message, label] of cases) assert.equal(formatValidationDetail(message, label), message);
});

test("normalizar errores no borra el nombre de otro campo del módulo", () => {
    const errors = {max_price: ["Precio mínimo: Debe ser menor al precio máximo."]};
    const labels = {min_price: "Precio mínimo", max_price: "Precio máximo"};
    const before = structuredClone(errors);
    assert.deepEqual(normalizeValidationErrors(errors, labels), errors);
    for(const compact of [false, true]) assert.deepEqual(getValidationIssues(errors, labels, {}, {compact}), [
        {field: "max_price", label: "Precio máximo", message: errors.max_price[0]}
    ]);
    assert.deepEqual(errors, before);
});

test("el diálogo compacto conserva alias, filas y prioridad sin cambiar mensajes originales ni el consumidor legacy", () => {
    const raw = {
        identity_document_type_id: ["Tipo de documento: Selecciona el tipo de documento."],
        "inventory.10.minimum_stock": ["El campo stock mínimo debe ser mayor o igual a 0."]
    };
    const labels = {identity_document_type: "Tipo de documento", "inventory.*.minimum_stock": "Stock mínimo"};
    const aliases = {identity_document_type_id: "identity_document_type"};
    const before = structuredClone(raw);
    assert.deepEqual(getValidationIssues(raw, labels, aliases, {compact: true}), [
        {field: "identity_document_type", label: "Tipo de documento", message: "Selecciona una opción."},
        {field: "inventory.10.minimum_stock", label: "Stock mínimo · fila 11", message: "Debe ser mayor o igual a 0."}
    ]);
    assert.equal(getValidationIssues(raw, labels, aliases)[1].message, raw["inventory.10.minimum_stock"][0]);
    assert.deepEqual(Forms.getDescriptiveErrors(raw, labels, aliases), [
        "Tipo de documento: Selecciona el tipo de documento.",
        "Stock mínimo · fila 11: El campo stock mínimo debe ser mayor o igual a 0."
    ]);
    assert.deepEqual(raw, before);
    assert.equal(getValidationIssues({name: ["Nombre del cliente:", "Ingresa el nombre del cliente."]}, {name: "Nombre del cliente"}, {}, {compact: true})[0].message, "Completa este dato.");
    assert.equal(getValidationIssues({name: ["La ficha está bloqueada por revisión.", "Ingresa el nombre del cliente."]}, {name: "Nombre del cliente"}, {}, {compact: true})[0].message, "La ficha está bloqueada por revisión.");
});

test("el contacto incompleto conserva ambas acciones sin repetir sólo su propia etiqueta", () => {
    const message = "Ingresa el nombre del contacto de emergencia o borra su celular.";
    assert.equal(formatValidationDetail(message, "Contacto de emergencia"), "Completa el nombre o borra su celular.");
    assert.equal(formatValidationDetail("Ingresa el nombre de la persona de contacto o borra su celular.", "Persona de contacto"), "Completa el nombre o borra su celular.");
    assert.equal(formatValidationDetail(message, "Celular de emergencia"), message);
    assert.equal(formatValidationDetail("Ingresa el nombre del contacto de emergencia o revisa su celular.", "Contacto de emergencia"), "Ingresa el nombre del contacto de emergencia o revisa su celular.");
    const raw = {emergency_contact_name: [message]};
    const before = structuredClone(raw);
    const labels = {emergency_contact_name: "Contacto de emergencia"};
    assert.equal(getValidationIssues(raw, labels)[0].message, message);
    assert.equal(getValidationIssues(raw, labels, {}, {compact: true})[0].message, "Completa el nombre o borra su celular.");
    assert.deepEqual(raw, before);
});

