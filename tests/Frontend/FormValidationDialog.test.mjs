import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {getValidationIssues} from "../../resources/js/Shared/ValidationFeedback.js";
import {escapeFeedbackText, feedbackIconHtml, feedbackOptions} from "../../resources/js/System/Helpers/Feedback.js";

const source = readFileSync(new URL("../../resources/js/System/Helpers/FormValidationDialog.js", import.meta.url), "utf8");
const declarations = parse(source, {sourceType: "module"}).program.body
    .filter(node => node.type !== "ImportDeclaration")
    .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node)
    .filter(Boolean).map(node => source.slice(node.start, node.end)).join("\n");

function environment({fonts} = {}) {
    let options, resolveFire, confirmCalls = 0, fireCalls = 0;
    let resolveOpened;
    const opened = new Promise(resolve => {resolveOpened = resolve;});
    const layoutChanges = [];
    const handlers = new Map(), classes = new Set(), attributes = new Map();
    const popup = {
        classList: {add: value => {layoutChanges.push({class: value}); classes.add(value);}},
        setAttribute: (name, value) => attributes.set(name, value),
        addEventListener: (event, callback) => handlers.set(event, callback),
        removeEventListener: (event, callback) => {if(handlers.get(event) === callback) handlers.delete(event);},
        contains: button => button.inside === true,
        style: {setProperty(name, value) {layoutChanges.push({property: name, value});}}
    };
    const Swal = {
        fire(value) {
            fireCalls++;
            options = feedbackOptions(value);
            // SweetAlert applies custom popup classes in renderPopup, before willOpen.
            classes.clear();
            options.customClass.popup.split(/\s+/).filter(Boolean).forEach(value => classes.add(value));
            options.willOpen(popup);
            resolveOpened();
            return new Promise(resolve => {resolveFire = resolve;});
        },
        clickConfirm() {confirmCalls++; resolveFire({isConfirmed: true}); options.didDestroy();}
    };
    const document = {body: {}, fonts};
    const showFormValidationDialog = new Function("getValidationIssues", "escapeFeedbackText", "feedbackIconHtml", "Swal", "document",
        `${declarations}\nreturn showFormValidationDialog;`)(getValidationIssues, escapeFeedbackText, feedbackIconHtml, Swal, document);
    return {
        showFormValidationDialog, handlers, classes, attributes, document, layoutChanges, opened,
        get options() {return options;},
        get confirmCalls() {return confirmCalls;},
        get fireCalls() {return fireCalls;},
        finish(result = {isConfirmed: true}) {resolveFire(result);},
        destroy() {options.didDestroy();},
        select(index, inside = true) {
            const button = {dataset: {fgValidationIndex: String(index)}, inside};
            handlers.get("click")?.({target: {closest: () => button}});
        }
    };
}

const errors = {document_number: ["Ingresa el número de documento."], name: ["Ingresa el nombre del cliente."]};
const labels = {document_number: "Número de documento", name: "Nombre del cliente"};

test("sin errores mostrables no abre un diálogo vacío", async () => {
    const env = environment();
    assert.deepEqual(await env.showFormValidationDialog({errors: {name: []}, labels}), {field: null});
    assert.equal(env.options, undefined);
});

test("el diálogo nombra campo y corrección sin tabla ni contador y reutiliza el tema FG", async () => {
    const env = environment();
    const pending = env.showFormValidationDialog({errors, labels});
    assert.equal(env.options.titleText, "Revisa los datos");
    assert.equal(env.options.confirmButtonText, "Corregir datos");
    assert.equal(env.options.closeButtonAriaLabel, "Cerrar validación");
    assert.match(env.options.html, /Número de documento/);
    assert.match(env.options.html, /Completa este dato\./);
    assert.match(env.options.html, /Nombre del cliente/);
    assert.doesNotMatch(env.options.html, /<table|N°|Hay \d+|document_number|Campo obligatorio/);
    assert.doesNotMatch(env.options.html, /Ingresa el número de documento|Ingresa el nombre del cliente/);
    assert.equal(env.options.returnFocus, false);
    assert.equal(env.options.allowOutsideClick, false);
    assert.equal(env.options.allowEscapeKey, true);
    assert.equal(env.options.keydownListenerCapture, true);
    assert.equal(env.options.formValidation, true);
    assert.equal(env.options.target, env.document.body);
    assert.ok(env.classes.has("fg-validation-dialog"));
    assert.equal(env.attributes.get("role"), "alertdialog");
    assert.match(env.options.iconHtml, /error/);
    assert.match(env.options.width, /calc\(100vw - 32px\)/);
    env.finish(); env.destroy();
    assert.deepEqual(await pending, {field: "document_number"});
    assert.equal(env.handlers.size, 0);
});

test("espera el cierre de la superposición antes de devolver el campo a la modal visible", async () => {
    const env = environment();
    const pending = env.showFormValidationDialog({errors, labels});
    let finished = false;
    pending.then(() => {finished = true;});
    env.finish();
    await Promise.resolve(); await Promise.resolve();
    assert.equal(finished, false);
    assert.equal(env.handlers.size, 1);
    env.destroy();
    assert.deepEqual(await pending, {field: "document_number"});
    assert.equal(finished, true);
    assert.equal(env.handlers.size, 0);
});

test("seleccionar una corrección cierra el diálogo y devuelve exactamente ese campo", async () => {
    const env = environment();
    const pending = env.showFormValidationDialog({errors, labels});
    env.select(1, false);
    env.select(99);
    env.select("not-a-number");
    assert.equal(env.confirmCalls, 0);
    env.select(1);
    assert.equal(env.confirmCalls, 1);
    assert.deepEqual(await pending, {field: "name"});
    assert.equal(env.handlers.size, 0);
});

test("cerrar con X o Escape conserva una recuperación al primer campo", async () => {
    for(const dismiss of ["close", "esc"]) {
        const env = environment();
        const pending = env.showFormValidationDialog({errors, labels});
        env.finish({isDismissed: true, dismiss}); env.destroy();
        assert.deepEqual(await pending, {field: "document_number"});
    }
});

test("el HTML escapa etiquetas y mensajes; las claves técnicas permanecen internas", async () => {
    const env = environment();
    const pending = env.showFormValidationDialog({
        errors: {identity_document_type_id: ['<img src=x onerror="alert(1)">'], internal_key: ["The internal_key is invalid."]},
        labels: {identity_document_type: '<Tipo & "documento">'},
        aliases: {identity_document_type_id: "identity_document_type"},
        title: "<Título>", description: "<Ayuda>"
    });
    assert.equal(env.options.titleText, "<Título>");
    assert.match(env.options.html, /&lt;Tipo &amp; &quot;documento&quot;&gt;/);
    assert.match(env.options.html, /&lt;img src=x onerror=&quot;alert\(1\)&quot;&gt;/);
    assert.match(env.options.html, /&lt;Ayuda&gt;/);
    assert.match(env.options.html, /Otro dato/);
    assert.doesNotMatch(env.options.html, /<img src=x|<Tipo|identity_document_type_id|internal_key/);
    env.finish(); env.destroy();
    assert.deepEqual(await pending, {field: "identity_document_type"});
});

test("los errores anidados identifican su fila y dirigen al campo indexado", async () => {
    const env = environment();
    const pending = env.showFormValidationDialog({errors: {inventory: [{quantity: ["Ingresa una cantidad válida."]}]}, labels: {"inventory.*.quantity": "Cantidad"}});
    assert.match(env.options.html, /Cantidad · fila 1/);
    assert.doesNotMatch(env.options.html, /inventory\.0\.quantity/);
    env.select(0);
    assert.deepEqual(await pending, {field: "inventory.0.quantity"});
});

test("el diálogo muestra una sola etiqueta con la longitud real y mantiene el error original", async () => {
    const env = environment();
    const errors = {document_number: ['Ingresa al menos 15 caracteres en «Número de documento».']};
    const before = structuredClone(errors);
    const pending = env.showFormValidationDialog({errors, labels: {document_number: "Número de documento"}});
    assert.equal((env.options.html.match(/Número de documento/g) || []).length, 1);
    assert.match(env.options.html, /Ingresa al menos 15 caracteres\./);
    assert.deepEqual(errors, before);
    env.finish(); env.destroy();
    assert.deepEqual(await pending, {field: "document_number"});
});

test("la variante y el ancho finales están definidos antes de willOpen sin cambiar geometría en ese hook", async () => {
    const env = environment();
    const pending = env.showFormValidationDialog({errors, labels});
    assert.match(env.options.customClass.popup, /\bfg-validation-dialog\b/);
    assert.equal(env.options.width, "min(520px, calc(100vw - 32px))");
    assert.deepEqual(env.layoutChanges, []);
    env.finish(); env.destroy();
    await pending;
});

test("al pasar de tres errores a dos genera el HTML completo de cada diálogo con la misma geometría inicial", async () => {
    const env = environment();
    const withEmail = {...errors, email: ["Ingresa un correo válido."]};
    const extendedLabels = {...labels, email: "Correo electrónico"};
    const first = env.showFormValidationDialog({errors: withEmail, labels: extendedLabels});
    const initial = env.options;
    assert.equal((initial.html.match(/data-fg-validation-index=/g) || []).length, 3);
    env.finish(); env.destroy(); await first;
    const second = env.showFormValidationDialog({errors, labels: extendedLabels});
    assert.equal((env.options.html.match(/data-fg-validation-index=/g) || []).length, 2);
    assert.doesNotMatch(env.options.html, /Correo electrónico/);
    assert.equal(env.options.width, initial.width);
    assert.deepEqual(env.options.customClass, initial.customClass);
    assert.deepEqual(env.layoutChanges, []);
    env.finish(); env.destroy(); await second;
});

test("sólo espera los pesos pendientes de la fuente de Blapos antes de construir el diálogo", async () => {
    let resolveFont;
    const font = new Promise(resolve => {resolveFont = resolve;});
    const requested = [];
    const env = environment({fonts: {
        check: descriptor => !descriptor.startsWith("500 "),
        load: descriptor => {requested.push(descriptor); return font;}
    }});
    const pending = env.showFormValidationDialog({errors, labels});
    assert.equal(env.options, undefined);
    await Promise.resolve();
    assert.equal(requested.length, 1);
    assert.match(requested[0], /^500 14px "Source Sans 3", sans-serif$/);
    resolveFont([]);
    await env.opened;
    assert.equal(env.options.width, "min(520px, calc(100vw - 32px))");
    env.finish(); env.destroy(); await pending;
});

test("fuente ya disponible no pospone el aviso y un fallo de fuente conserva la corrección accesible", async () => {
    const loaded = environment({fonts: {check: () => true, load() {throw new Error("No additional request expected");}}});
    const immediate = loaded.showFormValidationDialog({errors, labels});
    assert.ok(loaded.options);
    loaded.finish(); loaded.destroy(); await immediate;
    const unavailable = environment({fonts: {check: () => false, load: () => Promise.reject(new Error("Font unavailable"))}});
    const pending = unavailable.showFormValidationDialog({errors, labels});
    await unavailable.opened;
    assert.match(unavailable.options.html, /Número de documento/);
    unavailable.finish(); unavailable.destroy(); await pending;
});

test("dos envíos mientras se prepara la fuente comparten el primer aviso y liberan la guarda al cerrarse", async () => {
    let resolveFont;
    const font = new Promise(resolve => {resolveFont = resolve;});
    let ready = false;
    const env = environment({fonts: {check: () => ready, load: () => font}});
    const first = env.showFormValidationDialog({errors, labels});
    const second = env.showFormValidationDialog({errors: {email: ["Ingresa un correo válido."]}, labels: {email: "Correo electrónico"}});
    assert.equal(first, second);
    assert.equal(env.fireCalls, 0);
    ready = true; resolveFont([]);
    await env.opened;
    assert.equal(env.fireCalls, 1);
    assert.match(env.options.html, /Número de documento/);
    assert.doesNotMatch(env.options.html, /Correo electrónico/);
    env.finish(); env.destroy();
    assert.deepEqual(await first, {field: "document_number"});
    assert.deepEqual(await second, {field: "document_number"});
    const third = env.showFormValidationDialog({errors: {email: ["Ingresa un correo válido."]}, labels: {email: "Correo electrónico"}});
    assert.equal(env.fireCalls, 2);
    assert.match(env.options.html, /Correo electrónico/);
    assert.doesNotMatch(env.options.html, /Número de documento/);
    env.finish(); env.destroy(); await third;
});
