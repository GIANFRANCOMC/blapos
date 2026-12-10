import assert from "node:assert/strict";
import {readFileSync, readdirSync} from "node:fs";
import {join} from "node:path";
import test from "node:test";
import {parse} from "@babel/parser";
import {requestErrorMessage} from "../../resources/js/Shared/RequestError.js";
import {escapeFeedbackText} from "../../resources/js/System/Helpers/Feedback.js";

const root = process.cwd();
const read = path => readFileSync(join(root, path), "utf8");

function systemScripts(directory) {
    return readdirSync(join(root, directory), {withFileTypes: true}).flatMap(entry => {
        const path = join(directory, entry.name);
        if(entry.isDirectory()) return systemScripts(path);
        return /\.(js|vue)$/.test(entry.name) ? [path] : [];
    });
}

function scriptTree(path) {
    const full = read(path);
    const source = path.endsWith(".vue") ? full.match(/<script[^>]*>([\s\S]*?)<\/script>/)?.[1] || "" : full;
    return {source, tree: parse(source, {sourceType: "module"})};
}

function walk(node, visit) {
    if(!node || typeof node !== "object") return;
    visit(node);
    for(const value of Object.values(node)) {
        if(Array.isArray(value)) value.forEach(child => walk(child, visit));
        else if(value && typeof value === "object") walk(value, visit);
    }
}

function properties(node) {
    return Object.fromEntries((node?.properties || []).filter(property => property.type === "ObjectProperty")
        .map(property => [property.key.name || property.key.value, property.value]));
}

function confirmationOptions() {
    const {source, tree} = scriptTree("resources/js/System/Helpers/Alerts.js");
    const node = tree.program.body.find(node => node.type === "FunctionDeclaration" && node.id.name === "actionConfirmation");
    const calls = [];
    const action = new Function("Swal", "document", "SWAL_INSTANT_TRANSITION", "feedbackIconHtml", "escapeFeedbackText", `return ${source.slice(node.start, node.end)};`)(
        {fire: options => {calls.push(options); return Promise.resolve({isConfirmed: true});}}, {body: {}}, {}, type => `<img data-icon="${type}">`, value => String(value)
    );
    return {action, calls};
}

test("las alertas ocultan las excepciones técnicas y conservan las explicaciones públicas", () => {
    const {source, tree} = scriptTree("resources/js/System/Helpers/Alerts.js");
    const functions = tree.program.body.map(node => node.declaration ?? node)
        .filter(node => ["generateAlert", "generateTableAlert"].includes(node.id?.name))
        .map(node => source.slice(node.start, node.end)).join("\n");
    const alert = new Function("Swal", "SWAL_INSTANT_TRANSITION", "feedbackIconHtml", "escapeFeedbackText", "requestErrorMessage", `${functions}\nreturn generateAlert;`)(
        {fire: options => options}, {}, () => "", escapeFeedbackText, requestErrorMessage
    );

    const unexpected = alert({messages: [new Error("Network Error")], msgContent: "Revisa la conexión."});
    assert.match(unexpected.html, /Revisa la conexión/);
    assert.doesNotMatch(unexpected.html, /Network Error|<table/);

    const known = Object.assign(new Error("Request failed"), {publicMessage: "Consulta <Detalle>."});
    const failure = alert({messages: [known], msgContent: "Revisa el registro."});
    assert.match(failure.html, /Consulta &lt;Detalle&gt;/);
    assert.doesNotMatch(failure.html, /Request failed|<Detalle>/);
});

test("Escape conserva las decisiones y sólo cierra el diálogo recuperable de validación", () => {
    const scripts = [
        ...systemScripts("resources/js/System"),
        ...systemScripts("resources/js/Guest"),
        "resources/views/system/auth/login.blade.php"
    ];
    let dialogs = 0;

    for(const path of scripts) {
        const source = read(path);
        for(const block of source.split(/(?:window\.)?Swal\.fire\(\{/).slice(1)) {
            const validationDialog = path.replaceAll("\\", "/") === "resources/js/System/Helpers/FormValidationDialog.js";
            assert.match(block.slice(0, 10000), validationDialog ? /\ballowEscapeKey\s*:\s*true\b/ : /\ballowEscapeKey\s*:\s*false\b/, path);
            if(validationDialog) {
                assert.match(block, /allowOutsideClick:\s*false/);
                assert.match(block, /returnFocus:\s*false/);
                assert.doesNotMatch(block, /showCancelButton:\s*true/);
            }
            dialogs++;
        }
    }

    assert.ok(dialogs > 0, "La comprobación debe encontrar los diálogos directos");
});

test("todas las confirmaciones System muestran cierre accesible y evitan respuestas sí/no", () => {
    let confirmations = 0;
    let sharedIntents = 0;

    for(const path of systemScripts("resources/js/System")) {
        const {tree} = scriptTree(path);
        walk(tree, node => {
            if(node.type === "CallExpression" && node.callee?.object?.name === "Alerts" && ["confirmAction", "confirmActionWithReason"].includes(node.callee.property?.name)) sharedIntents++;
            if(node.type !== "ObjectExpression") return;
            const values = properties(node);
            if(values.showCancelButton?.value === true) {
                confirmations++;
                assert.equal(values.showCloseButton?.value, true, path);
                assert.equal(values.closeButtonAriaLabel?.value, "Cerrar confirmación", path);
            }
            if(values.confirmButtonText?.type === "StringLiteral") assert.doesNotMatch(values.confirmButtonText.value, /^Sí(?:,|$)/, path);
            const cancel = values.cancelButtonText;
            assert.ok(!(cancel?.type === "MemberExpression" && cancel.object?.name === "TEXT" && ["YES", "NO"].includes(cancel.property?.name)), path);
        });
    }

    assert.ok(confirmations > 0, "inspecciona todas las confirmaciones directas vigentes, sin fijar la cantidad de módulos");
    assert.ok(sharedIntents > 0, "también encuentra las intenciones que reutilizan la confirmación compartida");
    const shared = confirmationOptions(); shared.action({});
    assert.equal(shared.calls[0].showCloseButton, true);
    assert.equal(shared.calls[0].closeButtonAriaLabel, "Cerrar confirmación");
});

test("los títulos de confirmación formulan preguntas con verbo y sustantivo", () => {
    let confirmations = 0;
    let sharedConfirmations = 0;
    const scripts = [...systemScripts("resources/js/System/Pages"), "resources/js/System/Layout/Menu.js"];

    for(const path of scripts) {
        const {source, tree} = scriptTree(path);
        const question = title => {
            if(title?.type === "ConditionalExpression") {question(title.consequent); question(title.alternate); return;}
            if(title?.type === "MemberExpression" && title.object?.name === "confirmation" && title.property?.name === "title") {
                const favoriteTitles = [];
                walk(tree, node => {if(node.type === "ObjectProperty" && node.key?.name === "title" && node.value?.type === "StringLiteral" && /favorito/.test(node.value.value)) favoriteTitles.push(node.value.value);});
                assert.deepEqual(favoriteTitles.sort(), ["¿Agregar favorito?", "¿Quitar favorito?"].sort(), path);
                return;
            }
            assert.equal(title?.type, "StringLiteral", `${path}: título no verificable ${title ? source.slice(title.start, title.end) : "ausente"}`);
            assert.match(title.value, /^¿[^?\s]+\s+[^?]+\?$/, path);
        };
        walk(tree, node => {
            if(node.type !== "CallExpression" || node.arguments[0]?.type !== "ObjectExpression") return;
            const values = properties(node.arguments[0]), callee = node.callee;
            const direct = callee?.type === "MemberExpression" && callee.property?.name === "fire"
                && (callee.object?.name === "Swal" || (callee.object?.object?.name === "window" && callee.object?.property?.name === "Swal"));
            if(direct && values.showCancelButton?.value === true) {question(values.title); confirmations++;}
            if(callee?.object?.name === "Alerts" && ["confirmAction", "confirmActionWithReason"].includes(callee.property?.name)) {question(values.title); sharedConfirmations++;}
        });
    }

    assert.ok(confirmations > 0, "La comprobación debe encontrar las confirmaciones directas");
    assert.ok(sharedConfirmations > 0, "La comprobación debe encontrar las confirmaciones compartidas");
    assert.match(read("resources/js/System/Helpers/Alerts.js"), /title = "¿Confirmar operación\?"/);
    assert.match(read("resources/js/System/Helpers/Alerts.js"), /title: `¿Descargar \$\{resource\}\?`/);
});

test("las confirmaciones comparten presentación sin icono por defecto y admiten peligro explícito sin afectar descargas", async () => {

 const alerts=read("resources/js/System/Helpers/Alerts.js"),css=read("resources/css/Shared/feedback.css");
 const {action, calls} = confirmationOptions();
 await action({confirmButtonText: "Guardar cambios"});
 const ordinary = calls[0];
 assert.equal(ordinary.showCancelButton, true); assert.equal(ordinary.showCloseButton, true);
 assert.equal(ordinary.closeButtonAriaLabel, "Cerrar confirmación"); assert.equal(ordinary.allowEscapeKey, false); assert.equal(ordinary.allowOutsideClick, false);
 assert.equal(ordinary.customClass.cancelButton, "fg-button fg-button--secondary");
 assert.equal(ordinary.customClass.confirmButton, "fg-button"); assert.equal(ordinary.customClass.popup, "fg-swal");
 assert.equal(ordinary.icon, undefined); assert.equal(ordinary.iconHtml, undefined); assert.equal(ordinary.confirmButtonText, "Guardar cambios");
 await action({confirmButtonText: "Registrar reembolso", actionIcon: "warning", confirmTone: "danger"});
 assert.equal(calls[1].customClass.confirmButton, "fg-button fg-button--danger"); assert.match(calls[1].iconHtml, /warning/);
 await action({confirmButtonText: "Exportar clientes", actionIcon: "export", showConfirmIcon: false});
 assert.equal(calls[2].customClass.confirmButton, "fg-button"); assert.equal(calls[2].confirmButtonText, "Exportar clientes");
 assert.match(read("docs/frontend/patrones/INTERACTION_PATTERNS.md"), /confirmTone: "danger"/);
 assert.match(css,/font-family: var\(--fg-font\)/);
 assert.ok(alerts.includes("¿Descargar"));

});

test("todos los mensajes de estado usan iconos completos y ancho ampliable sin afectar confirmaciones", () => {

 const alerts=read("resources/js/System/Helpers/Alerts.js"),css=read("resources/css/Shared/feedback.css");
 const feedback=read("resources/js/Shared/feedback.js");
 assert.match(feedback,/--fg-swal-width/);
 assert.match(alerts,/Number.isFinite\(width\)[\s\S]*?--fg-swal-width/);
 assert.match(alerts,/icon: type/);
 assert.match(alerts,/iconHtml: feedbackIconHtml\(type\)/);
 assert.match(feedback,/success.svg/);
 assert.match(css,/fg-feedback-icon/);

});

test("limpiar filtros muestra el aviso informativo de Toastr y usa el botón compartido", () => {
    const alerts = read("resources/js/System/Helpers/Alerts.js");
    const button = read("resources/js/System/Components/Generics/ClearFiltersButton.vue");

    assert.match(alerts, /export function showFiltersCleared\(\) \{\s*toastrs\(\{type: "info", title: "Se limpiaron los filtros correctamente\."\}\);\s*\}/);
    assert.match(button, /default: "fg-button fg-button--secondary"/);
    assert.match(button, /<slot>Limpiar filtros<\/slot>/);
    const fgFilters = read("resources/js/System/Components/Figma/FgResponsiveFilters.vue");
    const actions = read("resources/js/System/Components/Figma/FgFilterActions.vue");
    assert.match(fgFilters, /<FgFilterActions[^>]*@clear="\$emit\('clear'\)"/);
    assert.match(actions, /<FgButton[^>]*v-if="showClear"[^>]*@click="\$emit\('clear'\)"/);
    for(const page of ["Sales/sales/list.vue", "Sales/sales/deliveries.vue", "Sales/quotations/main.vue", "Finance/accounts_receivable/main.vue", "Finance/accounts_payable/main.vue"]) {
        const source = read(`resources/js/System/Pages/${page}`);
        assert.match(source, /<FgResponsiveFilters[^>]*@clear="clearFilters"/);
        if(page.startsWith("Finance/")) assert.match(source, /mixins: \[CreditAccountListMixin,/);
        else assert.match(source, /Alerts\.showFiltersCleared\(\)/);
    }
    assert.match(read("resources/js/System/Pages/Finance/CreditAccountListMixin.js"), /Alerts\.showFiltersCleared\(\)/);
});
