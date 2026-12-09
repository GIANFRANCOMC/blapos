import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

const read = path => readFileSync(new URL(`../../resources/js/Guest/${path}`, import.meta.url), "utf8");
const withoutImports = script => script.replace(/^import .*;\r?$/gm, "");

test("el selector y la ayuda de adjuntos usan los límites recibidos del servidor", () => {
    const {descriptor} = parse(read("Pages/book_complaints/main.vue"));
    const script = withoutImports(descriptor.script.content).replace("export default", "return");
    const component = new Function("VueSelect", "SearchButton", "InitialPageMixin", script)({}, {}, {});
    const context = {formLimits: {attachments: {count: 2, extensions: ["pdf", "jpg", "jpeg", "png"], sizeKb: 3072}}};

    assert.equal(component.computed.attachmentAccept.call(context), ".pdf,.jpg,.jpeg,.png");
    assert.equal(component.computed.attachmentHelp.call(context), "Puedes adjuntar hasta 2 archivos PDF, JPG o PNG de máximo 3 MB cada uno.");
    const files = [{name: "a.pdf"}, {name: "b.jpg"}, {name: "c.png"}];
    component.methods.setAttachments.call(context, {target: {files}});
    assert.deepEqual(context.attachments, files.slice(0, 2));
    context.formLimits.attachments.sizeKb = 1025;
    assert.match(component.computed.attachmentHelp.call(context), /1025 KB/);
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
    const {post, patch} = new Function("axios", "Utils", "Alerts", `${script}\nreturn {post, patch};`)(axios, utils, {tooltips() {}});

    assert.deepEqual(await post({route: "/solicitud", formData: body}), {data: {bool: true}, bool: true});
    assert.deepEqual(await patch({route: "/solicitud", id: 7, data: {description: ""}}), {
        data: {...validationError, msg: "Revisa los datos (Code 422)"}, errors: validationError.errors, bool: false
    });
    assert.deepEqual(calls, [["/solicitud", body], ["/solicitud/7", {description: "", id: 7}]]);
});
