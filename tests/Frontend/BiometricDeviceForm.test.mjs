import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {parse as parseSfc} from "@vue/compiler-sfc";

const source = readFileSync(new URL("../../resources/js/System/Pages/Devices/biometric_devices/main.vue", import.meta.url), "utf8");
const script = parseSfc(source).descriptor.script.content;
const imports = parse(script, {sourceType: "module"}).program.body
    .filter(statement => statement.type === "ImportDeclaration")
    .flatMap(statement => statement.specifiers.map(specifier => specifier.local.name));
const pageDefinition = new Function(...imports, script.replace(/^import .*;\s*$/gm, "").replace("export default {", "return {MODULE,"));

test("Dispositivos biométricos edita los modelos del catálogo y guarda usando sus identificadores", async () => {
    const previousWindow = globalThis.window;
    globalThis.window = {location: {origin: "https://demo.example"}, systemFormLimits: {biometricDevices: {version: 1, fields: {
        port: {type: "integer", required: false, nullable: true, reflectRequired: true, min: 1, max: 9000,
            messages: {max: "Ingresa un valor de :max o menos."}}
    }}}};
    try {
        const Forms = await import("../../resources/js/System/Helpers/Forms.js");
        const {systemFieldAttrs, systemFormRules} = await import("../../resources/js/System/Helpers/SystemFormLimits.js");
        const payloads = [];
        const bindings = {
            Forms, systemFieldAttrs, systemFormRules,
            Utils: {cloneJson: structuredClone},
            Alerts: {modals() {}, tooltips() {}, generateAlert() {}},
            Requests: {valid: ({result}) => result.bool, post: async ({data}) => {
                payloads.push(data);
                return {bool: true, data: {msg: "Guardado"}};
            }}
        };
        const page = pageDefinition(...imports.map(name => bindings[name]));
        const data = {id: null, branch_id: null, brand: null, biometric_device_model_id: null, name: "", description: "",
            serial_number: "", ip_address: "", port: null, device_id: "", status: null};
        const form = {data, errors: {}, extras: {modals: {default: {id: "editor"}}}};
        const context = {
            entity: "biometric_devices", MODULE: page.MODULE,
            forms: {biometric_devices: {createUpdate: form}},
            options: {
                branches: {records: [{id: 1, name: "Sucursal demo"}]},
                brands: {records: [{id: 2, name: "ZKTeco"}, {id: 3, name: "Suprema"}]},
                models: {records: [{id: 21, biometric_device_brand_id: 2, name: "Modelo A"}, {id: 31, biometric_device_brand_id: 3, name: "Modelo B"}]},
                statuses: [{code: "active", label: "Activo"}]
            },
            routeActions: {store: "/biometric-devices"}, isDefined: value => value != null,
            async beginEntityFeedback() {return {active: true, async close() {}};},
            async presentEntityErrors() {}, async $nextTick() {}, listEntity() {}
        };
        for(const member of ["branches", "brands", "modelsByBrand", "statuses"]) {
            Object.defineProperty(context, member, {get: page.computed[member].bind(context)});
        }

        page.methods.openModal.call(context, {id: 4, branch_id: 1, biometric_device_model_id: 31, port: 4370,
            status: "active", model: {id: 31, name: "Modelo B", brand: {id: 3, name: "Suprema"}}});
        assert.deepEqual(data.biometric_device_model_id, {code: 31, label: "Modelo B"});
        page.methods.selectBrand.call(context, context.brands[1]);
        assert.equal(data.biometric_device_model_id.code, 31);
        page.methods.selectBrand.call(context, context.brands[0]);
        assert.equal(data.biometric_device_model_id, null);
        assert.deepEqual(context.modelsByBrand, [{code: 21, label: "Modelo A"}]);

        page.methods.openModal.call(context);
        assert.equal(data.port, 4370);
        Object.assign(data, {name: "Equipo de prueba", ip_address: "192.0.2.23", port: 9001});
        await page.methods.saveEntity.call(context);
        assert.deepEqual(form.errors.port, ["Ingresa un valor de 9000 o menos."]);
        assert.equal(payloads.length, 0);

        data.port = null;
        await page.methods.saveEntity.call(context);
        assert.equal(payloads[0].branch_id, 1);
        assert.equal(payloads[0].biometric_device_model_id, 21);
        assert.equal(payloads[0].port, null);
        assert.equal("brand" in payloads[0], false);
    } finally {
        globalThis.window = previousWindow;
    }
});
