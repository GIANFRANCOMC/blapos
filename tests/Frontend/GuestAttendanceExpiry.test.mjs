import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {compile} from "@vue/compiler-dom";
import {compileScript, parse} from "@vue/compiler-sfc";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {formatAttendanceExpiry} from "../../resources/js/Shared/AttendanceExpiry.js";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";

const readResource = name => readFileSync(new URL(`../../resources/js/${name}`, import.meta.url), "utf8");
const readGuest = name => readResource(`Guest/${name}`);
const {descriptor} = parse(readGuest("Pages/tracking_attendances/main.vue"));
const script = descriptor.script.content.replace(/^import .*;\r?$/gm, "").replace("export default", "return");
const component = new Function("InitialPageMixin", "CodeScanner", "AttendanceScannerIcon", "formatAttendanceExpiry", script)({}, {}, {}, formatAttendanceExpiry);

const expiryLabel = expiresAt => component.computed.expiresAtLabel.call({access: {expires_at: expiresAt}});
const unixSeconds = iso => Date.parse(iso) / 1000;

test("la asistencia muestra el vencimiento en hora de Lima incluso si cambia el día", () => {
    assert.match(expiryLabel(unixSeconds("2026-12-08T18:46:00Z")), /^08\/12\/2026,?\s+13:46$/);
    assert.match(expiryLabel(unixSeconds("2026-12-08T04:30:00Z")), /^07\/12\/2026,?\s+23:30$/);
    assert.match(expiryLabel(unixSeconds("2026-12-08T05:15:00Z")), /^08\/12\/2026,?\s+00:15$/);
    assert.match(descriptor.template.content, /Enlace vigente hasta \(hora de Lima\)/);
    assert.equal(expiryLabel(unixSeconds("2026-12-08T04:30:00Z")), formatAttendanceExpiry(new Date("2026-12-07T23:30:00-05:00")));
});

test("la asistencia omite el vencimiento si el valor no representa una fecha", () => {
    for(const value of [undefined, null, 0, -1, NaN, Infinity, 123.45, "sin fecha", Number.MAX_SAFE_INTEGER]) {
        assert.equal(expiryLabel(value), "");
    }
    assert.match(descriptor.template.content, /class="fg-guest-attendance__expires" v-if="expiresAtLabel"/);
});

test("la página carga sus datos sin iniciar el escáner antes de que se detecte la cámara", async () => {
    let loaded = false;
    await component.mounted.call({
        loadInitialParams: callback => callback(),
        initParams: () => { loaded = true; },
        $nextTick: callback => callback(),
        $refs: {scannerQr: {startScanner: () => assert.fail("El lector debe esperar la acción Escanear QR")}}
    });

    assert.equal(loaded, true);
});

test("el catálogo y el Libro de Reclamaciones referencian sus símbolos públicos", async () => {
    const name = "GuestNavigationIcon.vue";
    const {descriptor: icon, errors} = parse(readGuest(`Components/${name}`), {filename: name});
    assert.deepEqual(errors, []);
    const {content, bindings} = compileScript(icon, {id: name, genDefaultAs: "icon"});
    const {code} = compile(icon.template.content, {mode: "function", prefixIdentifiers: true, bindingMetadata: bindings});
    const Icon = new Function(`${content}\nreturn icon;`)();
    Icon.render = new Function("Vue", code)(Vue);

    for(const symbol of ["catalog", "complaints"]) {
        const markup = await renderToString(Vue.h(Icon, {name: symbol}));
        assert.match(markup, /<svg[^>]*class="fg-guest-navigation-icon"[^>]*aria-hidden="true"[^>]*focusable="false"/);
        assert.ok(markup.includes(`href="#fg-guest-icon-${symbol}"`));
    }

    assert.match(readGuest("Pages/home/main.vue"), /href="#catalogo">\s*<GuestNavigationIcon name="catalog"\s*\/>/);
});

test("System y Guest comparten el SVG del escáner de asistencia", async () => {
    const path = "Shared/AttendanceScannerIcon.vue";
    const {descriptor: icon, errors} = parse(readResource(path), {filename: path});
    assert.deepEqual(errors, []);
    const {code} = compile(icon.template.content, {mode: "function", prefixIdentifiers: true});
    const render = new Function("Vue", code)(Vue);
    const markup = await renderToString(Vue.h({render}));
    assert.match(markup, /<svg(?=[^>]*viewBox="0 0 24 24")(?=[^>]*aria-hidden="true")(?=[^>]*focusable="false")/);
    assert.equal((markup.match(/<path [^>]*d="[^"]+"/g) || []).length, 2);

    const guestPage = readGuest("Pages/tracking_attendances/main.vue");
    const guestScanner = readGuest("Components/CodeScanner.vue");
    const systemPage = readResource("System/Pages/Customers/tracking_attendances/main.vue");
    for(const consumer of [guestPage, guestScanner, systemPage]) {
        assert.match(consumer, /import AttendanceScannerIcon from "@\/Shared\/AttendanceScannerIcon\.vue";/);
    }

    assert.match(descriptor.template.content, /fg-guest-attendance__location" aria-current="page">\s*<span[^>]*><AttendanceScannerIcon\s*\/>/);
    assert.match(guestScanner, /@click="startScanner\(\)"[^>]*>\s*<AttendanceScannerIcon\s*\/>\s*<span[^>]*>Escanear QR<\/span>/);
    assert.match(systemPage, /<a(?=[^>]*:href="publicAttendanceHref\(record\.code\)")(?=[^>]*:aria-label="[^"]*Iniciar escaneo en \$\{record\.label\}[^"]*")(?=[^>]*target="_blank")(?=[^>]*rel="noopener noreferrer")[^>]*>\s*<AttendanceScannerIcon\s*\/>\s*<span>Iniciar escaneo<\/span>/);
});

test("Modo público restablece la vigencia predeterminada y envía la elección con cada sucursal", () => {
    const path = "System/Pages/Customers/tracking_attendances";
    const page = readResource(`${path}/main.vue`);
    const {descriptor: view, errors} = parse(page);
    assert.deepEqual(errors, []);
    assert.doesNotThrow(() => compile(view.template.content));
    assert.match(view.template.content, /<FgField[^>]*label="Vigencia del enlace"[^>]*>\s*<FgSelect\b[^>]*v-model="publicAttendanceMinutes"[^>]*:options="publicAttendanceValidity\.options"/);
    assert.match(readResource(`${path}/main.js`), /publicAttendanceValidity: JSON\.parse\(root\.dataset\.publicAttendanceValidity \|\| "null"\)/);

    const sources = view.script.content.match(/^ {8}(?:openPublicAttendanceModal|publicAttendanceHref)\([^\r\n]*\) \{[\s\S]*?^ {8}\},\r?$/gm);
    assert.equal(sources?.length, 2);
    const modalCalls = [];
    const methods = new Function("Alerts", `return {\n${sources.join("\n")}\n};`)({modals: options => modalCalls.push(options)});
    const context = {
        publicAttendanceUrl: "/tracking-attendances/public-access/__branch__",
        publicAttendanceValidity: {defaultMinutes: 1440, options: [{minutes: 15, label: "15 minutos"}, {minutes: 1440, label: "24 horas"}]},
        publicAttendanceModalId: "asistencia-publica",
        publicAttendanceMinutes: 15,
    };

    methods.openPublicAttendanceModal.call(context);
    assert.deepEqual(modalCalls, [{type: "show", id: "asistencia-publica"}]);
    assert.equal(context.publicAttendanceMinutes, 1440);
    assert.equal(methods.publicAttendanceHref.call(context, 12), "/tracking-attendances/public-access/12?expires_in_minutes=1440");

    context.publicAttendanceMinutes = 15;
    assert.equal(methods.publicAttendanceHref.call(context, 8), "/tracking-attendances/public-access/8?expires_in_minutes=15");
    methods.openPublicAttendanceModal.call(context);
    assert.equal(methods.publicAttendanceHref.call(context, 8), "/tracking-attendances/public-access/8?expires_in_minutes=1440");
});

function mountPublicModeCopy({get, clipboard}) {
    const page = readResource("System/Pages/Customers/tracking_attendances/main.vue");
    const {descriptor: view} = parse(page);
    const sources = view.script.content.match(/^ {8}(?:async )?(?:publicAttendanceHref|resetPublicAttendanceCopy|copyPublicAttendanceLink)\([^\r\n]*\) \{[\s\S]*?^ {8}\},\r?$/gm);
    assert.equal(sources?.length, 3);
    const methods = new Function("Requests", "writeClipboard", "createLatestRequest", `return {\n${sources.join("\n")}\n};`)(
        {get, valid: ({result}) => result.bool && result.data.bool}, clipboard, createLatestRequest
    );
    return {
        publicAttendanceUrl: "/tracking-attendances/public-access/__branch__",
        publicAttendanceMinutes: 1440,
        publicAttendanceCopyRequest: null,
        publicAttendanceCopyBranch: null,
        publicAttendanceCopyMessage: "",
        publicAttendanceCopyFailed: false,
        ...methods,
    };
}

test("Modo público ofrece Copiar enlace junto a Iniciar escaneo para cada sucursal", () => {
    const view = readResource("System/Pages/Customers/tracking_attendances/main.vue");
    const row = view.match(/<li v-for="record in branches"[^>]*>([\s\S]*?)<\/li>/)?.[1] ?? "";
    assert.match(row, /<FgButton(?=[^>]*:aria-label="`Copiar enlace de \$\{record\.label\}`")(?=[^>]*@click="copyPublicAttendanceLink\(record\)")[^>]*>Copiar enlace<\/FgButton>\s*<a[^>]*:href="publicAttendanceHref\(record\.code\)"/);
    assert.match(view, /@hide="resetPublicAttendanceCopy"/);
});

test("Modo público copia la URL exacta de la sucursal con la vigencia elegida y descarta una solicitud cerrada", async () => {
    const requests = [];
    const clipboard = [];
    const signed = "https://qa.blapos.test/tests/tracking-attendances/access/8?expires=1796688000&signature=fixture%2Bsignature";
    let resolveOld;
    const oldResponse = new Promise(resolve => {resolveOld = resolve;});
    const context = mountPublicModeCopy({
        get: request => {
            requests.push(request);
            if(requests.length === 1) return oldResponse;
            return Promise.resolve({bool: true, data: {bool: true, data: {url: signed}}});
        },
        clipboard: async url => {clipboard.push(url);},
    });

    const previous = context.copyPublicAttendanceLink({code: 12, label: "Primera sede"});
    assert.equal(context.publicAttendanceCopyBranch, 12);
    await context.copyPublicAttendanceLink({code: 8, label: "Segunda sede"});
    assert.equal(requests.length, 1);
    context.resetPublicAttendanceCopy();
    context.publicAttendanceMinutes = 15;
    await context.copyPublicAttendanceLink({code: 8, label: "Segunda sede"});
    resolveOld({bool: true, data: {bool: true, data: {url: "https://qa.blapos.test/enlace-anterior"}}});
    await previous;

    assert.deepEqual(requests.map(({route, data}) => ({route, data})), [
        {route: "/tracking-attendances/public-access/12?expires_in_minutes=1440", data: {format: "json"}},
        {route: "/tracking-attendances/public-access/8?expires_in_minutes=15", data: {format: "json"}},
    ]);
    assert.equal(requests[0].signal.aborted, true);
    assert.deepEqual(clipboard, [signed]);
    assert.equal(context.publicAttendanceCopyBranch, null);
    assert.equal(context.publicAttendanceCopyMessage, "Enlace copiado para Segunda sede.");
    assert.equal(context.publicAttendanceCopyFailed, false);
});

test("Modo público informa el fallo si el servidor no devuelve un enlace firmado", async () => {
    const clipboard = [];
    const context = mountPublicModeCopy({
        get: async () => ({bool: false, data: {bool: false}}),
        clipboard: async url => {clipboard.push(url);},
    });

    await context.copyPublicAttendanceLink({code: 8, label: "Segunda sede"});

    assert.deepEqual(clipboard, []);
    assert.equal(context.publicAttendanceCopyFailed, true);
    assert.match(context.publicAttendanceCopyMessage, /No se pudo copiar el enlace de Segunda sede/);
    assert.equal(context.publicAttendanceCopyBranch, null);
});
