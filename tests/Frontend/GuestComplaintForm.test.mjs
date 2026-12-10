import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {requestErrorMessage} from "../../resources/js/Shared/RequestError.js";
import {getAppLocale} from "../../resources/js/Shared/Locale.js";

const read = path => readFileSync(new URL(`../../resources/js/Guest/${path}`, import.meta.url), "utf8");
const withoutImports = script => script.replace(/^import .*;\r?$/gm, "");

function complaintComponent(requests, alerts) {
    const {descriptor} = parse(read("Pages/book_complaints/main.vue"));
    const script = withoutImports(descriptor.script.content).replace("export default", "return");
    return new Function("FgSelect", "SearchButton", "FgEmptyState", "InitialPageMixin", "Requests", "Alerts", "getAppLocale", script)({}, {}, {}, {}, requests, alerts, getAppLocale);
}

test("el selector y la ayuda de adjuntos usan los límites recibidos del servidor", () => {
    const component = complaintComponent();
    const context = {formLimits: {attachments: {count: 2, extensions: ["pdf", "jpg", "jpeg", "png"], sizeKb: 3072}}};

    assert.match(read("Pages/book_complaints/main.vue"), /type="file"[^>]*\bhidden\b[\s\S]*?>Seleccionar archivos<\/button>/);
    assert.equal(component.computed.attachmentAccept.call(context), ".pdf,.jpg,.jpeg,.png");
    assert.equal(component.computed.attachmentHelp.call(context), "Puedes adjuntar hasta 2 archivos PDF, JPG o PNG de máximo 3 MB cada uno.");
    const files = [{name: "a.pdf"}, {name: "b.jpg"}, {name: "c.png"}];
    component.methods.setAttachments.call(context, {target: {files}});
    assert.deepEqual(context.attachments, files.slice(0, 2));
    context.formLimits.attachments.sizeKb = 1025;
    assert.match(component.computed.attachmentHelp.call(context), /1025 KB/);
});

test("el CAPTCHA usa el idioma del documento y conserva un solo verificador por elemento", () => {
    const previous = {window: globalThis.window, document: globalThis.document};
    const turnstile = {dataset: {}};
    const rendered = [];
    globalThis.document = {documentElement: {lang: "es"}};
    globalThis.window = {turnstile: {render(target, options) {rendered.push({target, options}); return "verificador";}}};

    try {
        const context = {$refs: {turnstile}, $nextTick: callback => callback(), captchaSiteKey: "demo"};
        const {renderCaptcha} = complaintComponent().methods;
        renderCaptcha.call(context);
        renderCaptcha.call(context);
        assert.deepEqual(rendered, [{target: turnstile, options: {sitekey: "demo", size: "flexible", language: "es"}}]);
        assert.equal(context.captchaWidgetId, "verificador");
        globalThis.document.documentElement.lang = "es-MX";
        assert.equal(getAppLocale(), "es-MX");
        globalThis.document.documentElement.lang = "";
        assert.equal(getAppLocale(), "es");
    } finally {
        Object.assign(globalThis, previous);
    }
});

test("las escrituras de Guest conservan el cuerpo multipart y los errores de campos", async () => {
    const script = withoutImports(read("Helpers/Requests.js")).replace(/^export /gm, "");
    const body = new FormData();
    body.append("description", "Borrador de prueba");
    const calls = [];
    const validationError = {bool: false, message: "Revisa los datos", errors: {description: ["Ingresa una descripción."]}};
    const axios = {
        post: async (url, data) => {calls.push([url, data]); return {data: {bool: true}};},
        patch: async (url, data) => {calls.push([url, data]); throw {response: {status: 422, data: validationError}};}
    };
    const utils = {isDefined: ({value}) => value != null && value !== ""};
    const {post, patch} = new Function("axios", "Utils", "Alerts", "requestErrorMessage", `${script}\nreturn {post, patch};`)(
        axios, utils, {tooltips() {}}, requestErrorMessage
    );

    assert.deepEqual(await post({route: "/solicitud", formData: body}), {data: {bool: true}, bool: true});
    assert.deepEqual(await patch({route: "/solicitud", id: 7, data: {description: ""}}), {
        data: {...validationError, msg: "Revisa los datos (Código 422)"}, errors: validationError.errors, bool: false
    });
    assert.deepEqual(calls, [["/solicitud", body], ["/solicitud/7", {description: "", id: 7}]]);
});

test("la consulta pública distingue un código inexistente de un fallo y de una solicitud pendiente", async () => {
    const requestScript = withoutImports(read("Helpers/Requests.js")).replace(/^export /gm, "");
    const responseQueue = [
        {status: 404, data: {bool: false, msg: "No encontramos una solicitud con ese código."}},
        {status: 503, data: {msg: "Servicio temporalmente no disponible."}},
        {status: 200, data: {bool: true, data: {tracking_code: "PENDIENTE", public_response: null}}}
    ];
    const urls = [];
    const axios = {async get(url) {
        urls.push(url);
        const response = responseQueue.shift();
        if(!response) throw new Error("Network Error");
        if(response.status !== 200) throw {response};
        return response;
    }};
    const warnings = [];
    const alerts = {tooltips() {}, generateAlert: message => warnings.push(message), toastrs: message => warnings.push(message)};
    const requests = new Function("axios", "Alerts", "requestErrorMessage", `${requestScript}\nreturn {get, valid};`)(
        axios, alerts, requestErrorMessage
    );
    const {methods} = complaintComponent(requests, alerts);
    const context = {
        config: {entity: {routes: {status: "/solicitudes/status/__tracking_code__"}}},
        normalizedTrackingCode: "INEXISTENTE",
        consulting: false
    };

    await methods.consultStatus.call(context);
    assert.equal(context.notFoundCode, "INEXISTENTE");
    assert.equal(context.statusResult, null);
    assert.equal(warnings.length, 0);

    context.normalizedTrackingCode = "FALLO";
    await methods.consultStatus.call(context);
    assert.equal(context.notFoundCode, null);
    assert.equal(warnings[0].msgContent, "Servicio temporalmente no disponible.");

    context.normalizedTrackingCode = "PENDIENTE";
    await methods.consultStatus.call(context);
    assert.deepEqual(context.statusResult, {tracking_code: "PENDIENTE", public_response: null});
    assert.equal(context.notFoundCode, null);
    assert.deepEqual(urls, ["/solicitudes/status/INEXISTENTE", "/solicitudes/status/FALLO", "/solicitudes/status/PENDIENTE"]);

    const offline = await requests.get({route: "/solicitudes/status/FALLO", showAlert: true});
    assert.equal(offline.data.msg, "No se pudo completar la consulta.");
    assert.deepEqual(warnings.at(-1), {type: "error", subtitle: offline.data.msg});
});
