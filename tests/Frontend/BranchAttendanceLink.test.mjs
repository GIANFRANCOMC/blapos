import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {compileTemplate, parse} from "@vue/compiler-sfc";
import {computed, nextTick, ref, shallowRef} from "vue";
import {formatAttendanceExpiry} from "../../resources/js/Shared/AttendanceExpiry.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";

const read = file => readFileSync(new URL(`../../resources/js/System/Pages/Organizations/branches/${file}`, import.meta.url), "utf8");
const filename = "BranchAttendanceLinkModal.vue";
const source = read(filename);
const {descriptor, errors} = parse(source, {filename});
const setup = descriptor.scriptSetup.content.replace(/^import .*;\r?$/gm, "");
const routeTemplate = "/branches/__branch__/public-attendance-link";
const validity = {
    defaultMinutes: 1440,
    options: [{minutes: 15, label: "15 minutos"}, {minutes: 1440, label: "24 horas"}],
};
const expiresAt = "2026-12-08T04:30:00+00:00";
const signedLink = id => `https://qa.blapos.test/tests/tracking-attendances/access/${id}?expires=1796704200&signature=test%2Bsignature`;
const response = id => ({data: {bool: true, data: {url: signedLink(id), expires_at: expiresAt}}});

function mount({get, clipboard}) {
    const bindings = {
        computed, nextTick, ref, shallowRef, formatAttendanceExpiry, createLatestRequest,
        onBeforeUnmount() {}, defineExpose() {}, modals() {},
        defineProps: () => ({routeTemplate, validity}),
        Requests: {get, valid: ({result}) => result.data.bool},
        writeClipboard: clipboard,
    };
    return new Function(...Object.keys(bindings), `${setup}\nreturn {open, generate, copy, closing, closed, branch, link, copied, validityMinutes};`)(...Object.values(bindings));
}

test("Sucursales usa el SVG del escáner al generar enlaces para una sucursal activa", () => {
    assert.deepEqual(errors, []);
    const compiled = compileTemplate({source: descriptor.template.content, filename, id: "branch-attendance-link"});
    assert.deepEqual(compiled.errors, []);
    assert.match(source, /import AttendanceScannerIcon from "@\/Shared\/AttendanceScannerIcon\.vue";/);
    assert.match(descriptor.template.content, /@click="generate">\s*<AttendanceScannerIcon\b[^>]*\/>/);
    assert.match(descriptor.template.content, /Vence en hora de Lima\s*<time\s+:datetime="link\.expiresAt"/);
    assert.match(descriptor.template.content, /Vigencia del enlace/);
    assert.match(descriptor.template.content, /v-model="validityMinutes"/);
    assert.match(read("main.vue"), /v-if="branchAttendanceLinkRoute && record\.status === 'active'"[^>]*>\s*<button\b[^>]*@click="\$refs\.attendanceLink\.open\(record, \$event\.currentTarget\)"/);
});

test("Abrir escáner usa el enlace firmado y el SVG compartido en otra pestaña", () => {
    const readyActions = descriptor.template.content.match(/<template #footer>\s*<div v-if="link"[^>]*>([\s\S]*?)<\/div>/)?.[1] ?? "";
    assert.match(readyActions, /@click="copy">Copiar enlace<\/FgButton>/);
    assert.match(readyActions, /<a\b(?=[^>]*:href="link\.url")(?=[^>]*target="_blank")(?=[^>]*rel="noopener noreferrer")[^>]*>\s*<AttendanceScannerIcon\s*\/>\s*<span>Abrir escáner<\/span>\s*<\/a>/);
});

test("la generación usa la sucursal elegida, 24 horas por defecto y copia el enlace firmado exacto", async () => {
    const requests = [];
    const copied = [];
    const vm = mount({
        get: async ({route, data}) => {requests.push({route, data}); return response(12);},
        clipboard: async value => {copied.push(value);},
    });
    vm.open({id: 9, name: "Sucursal inactiva", status: "inactive"}, null);
    await vm.generate();
    assert.deepEqual(requests, []);
    assert.equal(vm.link.value, null);

    vm.open({id: 12, name: "Sucursal elegida", status: "active"}, null);
    assert.equal(vm.validityMinutes.value, 1440);
    await vm.generate();
    await vm.copy();

    assert.deepEqual(requests, [{route: "/branches/12/public-attendance-link", data: {expires_in_minutes: 1440}}]);
    assert.deepEqual(copied, [signedLink(12)]);
    assert.equal(vm.branch.value.name, "Sucursal elegida");
    assert.equal(vm.link.value.url, signedLink(12));
    assert.equal(vm.link.value.expiresAt, expiresAt);
    assert.match(vm.link.value.expiryLabel, /^07\/12\/2026,?\s+23:30$/);
    assert.equal(vm.copied.value, true);
});

test("envía la vigencia elegida, repone el valor inicial al cambiar de sucursal e ignora respuestas atrasadas", async () => {
    let resolveOld;
    const oldResponse = new Promise(resolve => {resolveOld = resolve;});
    const copied = [];
    const requestedMinutes = [];
    const vm = mount({
        get: ({route, data}) => {
            requestedMinutes.push(data.expires_in_minutes);
            return route.startsWith("/branches/1/") ? oldResponse : Promise.resolve(response(2));
        },
        clipboard: async value => {copied.push(value);},
    });

    vm.open({id: 1, name: "Primera sucursal", status: "active"}, null);
    vm.validityMinutes.value = 15;
    const previous = vm.generate();
    vm.closing();
    vm.closed();
    vm.open({id: 2, name: "Segunda sucursal", status: "active"}, null);
    assert.equal(vm.validityMinutes.value, 1440);
    await vm.generate();
    resolveOld(response(1));
    await previous;
    await vm.copy();

    assert.equal(vm.branch.value.id, 2);
    assert.deepEqual(requestedMinutes, [15, 1440]);
    assert.equal(vm.link.value.url, signedLink(2));
    assert.deepEqual(copied, [signedLink(2)]);
});
