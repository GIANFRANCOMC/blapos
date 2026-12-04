import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {getValidationIssues} from "../../resources/js/Shared/ValidationFeedback.js";
import {escapeFeedbackText, feedbackIconHtml, feedbackOptions} from "../../resources/js/System/Helpers/Feedback.js";

const source = readFileSync(new URL("../../resources/js/System/Helpers/FormValidationDialog.js", import.meta.url), "utf8");
const declarations = parse(source, {sourceType: "module"}).program.body.filter(node => node.type !== "ImportDeclaration")
    .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node).filter(Boolean).map(node => source.slice(node.start, node.end)).join("\n");
const errors = {name: ["Ingresa el nombre del cliente."], document: ["Ingresa el número de documento."], email: ["Ingresa un correo válido."]};
const labels = {name: "Nombre del cliente", document: "Número de documento", email: "Correo electrónico"};

function environment({fonts} = {}) {
    const calls = [], frames = new Map(), waiters = [];
    let current = null, frameId = 0, closes = 0;
    const dispose = (popup, result) => {
        popup.isConnected = false;
        popup.options.didDestroy?.();
        popup.resolve(result);
    };
    const Swal = {
        getPopup: () => current,
        close() {
            if(!current) return;
            const closing = current;
            current = null; closes++;
            dispose(closing, {isDismissed: true});
        },
        clickConfirm() {
            const closing = current;
            current = null;
            dispose(closing, {isConfirmed: true});
        },
        fire(value) {
            const options = feedbackOptions(value);
            if(current) dispose(current, {isDismissed: true});
            let resolve;
            const done = new Promise(yes => {resolve = yes;});
            const popup = {options, resolve, isConnected: true, opacity: "1", style: {setProperty() {}}, setAttribute() {}, addEventListener() {}, removeEventListener() {}, contains: () => true};
            current = popup;
            calls.push(options);
            options.willOpen?.(popup);
            options.didOpen?.(popup);
            for(const waiter of waiters) if(calls.length >= waiter.count) waiter.resolve();
            return done;
        }
    };
    const Alerts = {swals: options => Swal.fire({...options, showConfirmButton: false, customClass: {popup: "fg-swal--loading"}})};
    const document = {body: {}, documentElement: {}, fonts};
    const requestAnimationFrame = callback => {const id = ++frameId; frames.set(id, callback); return id;};
    const cancelAnimationFrame = id => frames.delete(id);
    const getComputedStyle = popup => ({display: "grid", visibility: "visible", opacity: popup.opacity || "1", getPropertyValue: () => '"Source Sans 3", sans-serif'});
    const api = new Function("getValidationIssues", "escapeFeedbackText", "feedbackIconHtml", "Alerts", "Swal", "document", "requestAnimationFrame", "cancelAnimationFrame", "getComputedStyle",
        `${declarations}\nreturn {beginFormValidation, showFormValidationDialog};`)(getValidationIssues, escapeFeedbackText, feedbackIconHtml, Alerts, Swal, document, requestAnimationFrame, cancelAnimationFrame, getComputedStyle);
    return {...api, calls, Swal,
        get popup() {return current;}, get closes() {return closes;},
        frame() {const pending = [...frames.values()]; frames.clear(); pending.forEach(callback => callback());},
        waitForFire(count) {return calls.length >= count ? Promise.resolve() : new Promise(resolve => waiters.push({count, resolve}));}
    };
}

async function painted(env, options) {
    const ready = env.beginFormValidation(options);
    env.frame(); env.frame();
    return ready;
}

test("el cómputo espera un frame pintado del loader después de didOpen, incluso si empieza con opacidad cero", async () => {
    const env = environment();
    let computed = false;
    const ready = env.beginFormValidation({title: "Validando cliente…"}).then(feedback => {if(feedback.active) computed = true; return feedback;});
    assert.equal(env.calls[0].title, "Validando cliente…");
    assert.equal(env.calls[0].formValidation, true);
    assert.equal(env.calls[0].returnFocus, false);
    env.popup.opacity = "0";
    env.frame(); env.frame(); await Promise.resolve();
    assert.equal(computed, false);
    env.popup.opacity = "1";
    env.frame(); await Promise.resolve();
    assert.equal(computed, false, "un rAF visible todavía corre antes de su paint");
    env.frame();
    const feedback = await ready;
    assert.equal(computed, true);
    await feedback.close();
});

test("envíos concurrentes comparten loader y cerrar un token no cierra un resultado ajeno", async () => {
    const env = environment();
    const first = env.beginFormValidation();
    const second = env.beginFormValidation();
    assert.equal(first, second);
    assert.equal(env.calls.length, 1);
    env.frame(); env.frame();
    const feedback = await first;
    env.Swal.fire({titleText: "Respuesta operativa", icon: "error"});
    const operational = env.popup;
    await feedback.close();
    assert.equal(env.popup, operational);
    assert.equal(env.closes, 0);
    env.Swal.close();
});

test("un 422 mantiene el loader mientras prepara fuente y HTML completo antes de sustituirlo", async () => {
    let resolveFont, fontReady = false;
    const font = new Promise(resolve => {resolveFont = resolve;});
    const env = environment({fonts: {check: () => fontReady, load: () => font}});
    const feedback = await painted(env);
    const snapshot = structuredClone(errors);
    const detail = feedback.showErrors({errors: snapshot, labels});
    snapshot.email = [];
    assert.equal(env.calls.length, 1);
    assert.equal(env.popup.options.showConfirmButton, false);
    fontReady = true; resolveFont([]);
    await env.waitForFire(2);
    assert.equal((env.calls[1].html.match(/data-fg-validation-index=/g) || []).length, 3);
    assert.equal(env.calls[1].width, "min(520px, calc(100vw - 32px))");
    assert.equal(feedback.active, true);
    env.Swal.clickConfirm();
    assert.deepEqual(await detail, {field: "name"});
    assert.equal(feedback.active, false);
    await feedback.close();
});

test("cada guardado prepara una lista nueva: tres errores y después dos sin actualizar un Swal visible", async () => {
    const env = environment();
    const first = await painted(env);
    const initial = first.showErrors({errors, labels});
    assert.equal((env.calls[1].html.match(/data-fg-validation-index=/g) || []).length, 3);
    env.Swal.clickConfirm(); await initial;
    const second = await painted(env);
    const next = second.showErrors({errors: {name: errors.name, document: errors.document}, labels});
    assert.equal(env.calls.length, 4, "cada ciclo crea loader y detalle");
    assert.equal((env.calls[3].html.match(/data-fg-validation-index=/g) || []).length, 2);
    assert.doesNotMatch(env.calls[3].html, /Correo electrónico/);
    assert.equal(env.calls[3].width, env.calls[1].width);
    env.Swal.clickConfirm(); await next;
});

test("abortar antes del paint evita el cómputo y libera el ciclo para el siguiente intento", async () => {
    const env = environment();
    const signal = new AbortController();
    const ready = env.beginFormValidation({signal: signal.signal});
    signal.abort();
    const feedback = await ready;
    assert.equal(feedback.active, false);
    assert.equal(env.popup, null);
    env.frame(); env.frame();
    const next = await painted(env);
    assert.equal(next.active, true);
    await next.close();
});

test("cancelar durante la preparación no muestra errores tardíos ni espera indefinidamente una fuente", async () => {
    let resolveFont;
    const font = new Promise(resolve => {resolveFont = resolve;});
    const env = environment({fonts: {check: () => false, load: () => font}});
    const signal = new AbortController();
    const feedback = await painted(env, {signal: signal.signal});
    const detail = feedback.showErrors({errors, labels});
    signal.abort();
    await feedback.close();
    assert.deepEqual(await detail, {field: null});
    assert.equal(env.calls.length, 1);
    resolveFont([]); await Promise.resolve();
    assert.equal(env.calls.length, 1);
});

test("abortar un detalle visible libera el editor sin solicitar foco en un formulario cancelado", async () => {
    const env = environment();
    const signal = new AbortController();
    const feedback = await painted(env, {signal: signal.signal});
    const detail = feedback.showErrors({errors, labels});
    assert.equal(env.calls.length, 2);
    signal.abort();
    assert.deepEqual(await detail, {field: null});
    assert.equal(feedback.active, false);
    assert.equal(env.popup, null);
    await feedback.close();
});
