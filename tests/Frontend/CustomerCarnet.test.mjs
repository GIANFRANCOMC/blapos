import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse, compileScript, compileTemplate} from "@vue/compiler-sfc";

const filename = "resources/js/System/Components/Customers/CarnetCustomer.vue";
const source = readFileSync(new URL("../../" + filename, import.meta.url), "utf8");
const {descriptor} = parse(source, {filename});
const png = new Blob(["PNG test bytes"], {type: "image/png"});
const canvas = {toBlob: callback => callback(png)};

function deferred() {
    let resolve;
    const promise = new Promise(done => {resolve = done;});
    return {promise, resolve};
}

function fixture({renderer = async () => canvas, importer, navigator = {}} = {}) {
    const connected = new Set();
    const clones = [];
    const downloads = [];
    const revoked = [];
    const urls = new Map();
    const timers = [];
    let imports = 0;
    const document = {
        body: {appendChild(node) {connected.add(node); return node;}},
        createElement(tag) {
            assert.equal(tag, "a");
            return {
                click() {
                    assert.equal(connected.has(this), true, "el enlace se adjunta antes de activar la descarga");
                    downloads.push({href: this.href, filename: this.download, blob: urls.get(this.href)});
                },
                remove() {connected.delete(this);}
            };
        }
    };
    const original = {cloneNode(deep) {
        assert.equal(deep, true);
        const clone = {removed: false, querySelectorAll: () => [], remove() {this.removed = true; connected.delete(this);}};
        clones.push(clone);
        return clone;
    }};
    const URL = {
        createObjectURL(blob) {const url = "blob:card-" + (urls.size + 1); urls.set(url, blob); return url;},
        revokeObjectURL(url) {revoked.push(url); urls.delete(url);}
    };
    const script = descriptor.script.content.replace(/^import .*;\r?$/gm, "")
        .replace('import("html2canvas")', "importCapture()")
        .replace("export default", "return");
    const component = new Function("QRCodeStyling", "FgButton", "FgListLoading", "encodeBase64UTF8", "importCapture", "document", "URL", "navigator", "File", "setTimeout", script)(
        {}, {}, {}, () => {}, () => {imports++; return importer ? importer() : Promise.resolve({default: renderer});},
        document, URL, navigator, File, (callback, delay) => {timers.push({callback, delay});}
    );
    const state = {...component.data(), customer: {id: 9, name: "Ana", document_number: "12345678"}, $refs: {carnet: original}, qrImage: "blob:qr", isLoading: false};
    for(const [name, method] of Object.entries(component.methods)) state[name] = method.bind(state);
    return {state, connected, clones, downloads, revoked, urls, timers, imports: () => imports};
}

test("carnet bloquea el doble clic hasta obtener el Blob y descarga con enlace adjunto y revocación diferida", async () => {
    const started = deferred();
    const rendering = deferred();
    const result = fixture({renderer: async () => {started.resolve(); return rendering.promise;}});
    const pending = result.state.descargarCarnet();
    assert.equal(result.state.captureLoading, true);
    await result.state.descargarCarnet();
    await started.promise;
    assert.equal(result.clones.length, 1);
    assert.equal(result.connected.has(result.clones[0]), true);
    assert.equal(result.downloads.length, 0);
    rendering.resolve(canvas);
    await pending;
    assert.equal(result.state.captureLoading, false);
    assert.equal(result.clones[0].removed, true);
    assert.equal(result.connected.size, 0);
    assert.equal(result.downloads.length, 1);
    assert.equal(result.downloads[0].filename, "carnet_12345678.png");
    assert.equal(result.downloads[0].blob, png);
    assert.equal(result.downloads[0].blob.type, "image/png");
    assert.equal(result.revoked.length, 0, "el navegador conserva la URL al iniciar la lectura");
    assert.equal(result.timers[0].delay, 30000);
    result.timers[0].callback();
    assert.deepEqual(result.revoked, [result.downloads[0].href]);
});

test("un fallo del renderer retira el clon, informa y permite reintentar con la biblioteca cargada", async () => {
    let renderings = 0;
    const result = fixture({renderer: async () => {if(++renderings === 1) throw new Error("capture failed"); return canvas;}});
    await result.state.descargarCarnet();
    assert.equal(result.state.captureLoading, false);
    assert.match(result.state.captureError, /Vuelve a pulsar/);
    assert.equal(result.clones[0].removed, true);
    assert.equal(result.connected.size, 0);
    assert.equal(result.downloads.length, 0);
    await result.state.descargarCarnet();
    assert.equal(result.state.captureError, "");
    assert.equal(result.downloads.length, 1);
    assert.equal(result.imports(), 1);
    assert.equal(result.clones[1].removed, true);
});

test("un canvas sin Blob no inicia una descarga falsa y libera el clon y los controles", async () => {
    const result = fixture({renderer: async () => ({toBlob: callback => callback(null)})});
    await result.state.descargarCarnet();
    assert.match(result.state.captureError, /No se pudo preparar/);
    assert.equal(result.state.captureLoading, false);
    assert.equal(result.connected.size, 0);
    assert.equal(result.clones[0].removed, true);
    assert.equal(result.downloads.length, 0);
    assert.equal(result.timers.length, 0);
});

test("un chunk no disponible muestra error, libera busy y reintenta la carga en la siguiente acción", async () => {
    let attempts = 0;
    const result = fixture({importer: () => ++attempts === 1 ? Promise.reject(new Error("offline")) : Promise.resolve({default: async () => canvas})});
    await result.state.descargarCarnet();
    assert.match(result.state.captureError, /Vuelve a pulsar/);
    assert.equal(result.state.captureLoading, false);
    assert.equal(result.clones.length, 0);
    await result.state.descargarCarnet();
    assert.equal(result.imports(), 2);
    assert.equal(result.downloads.length, 1);
    assert.equal(result.state.captureError, "");
});

test("compartir conserva PNG y payload, ofrece Descargar sin soporte e ignora la cancelación nativa", async () => {
    const unavailable = fixture();
    await unavailable.state.compartirCarnet();
    assert.match(unavailable.state.captureError, /Usa Descargar/);
    assert.equal(unavailable.state.captureLoading, false);
    assert.equal(unavailable.connected.size, 0);
    let payload;
    const cancelled = fixture({navigator: {canShare: () => true, share: async data => {payload = data; throw Object.assign(new Error("cancelled"), {name: "AbortError"});}}});
    await cancelled.state.compartirCarnet();
    assert.equal(payload.title, "Carnet Digital");
    assert.equal(payload.text, "Ana");
    assert.equal(payload.files[0].name, "carnet.png");
    assert.equal(payload.files[0].type, "image/png");
    assert.equal(cancelled.state.captureError, "");
    assert.equal(cancelled.state.captureLoading, false);
    assert.equal(cancelled.connected.size, 0);
    assert.equal(cancelled.downloads.length, 0);
});

test("el resultado de una captura anterior no descarga el carnet de otro cliente", async () => {
    const started = deferred();
    const rendering = deferred();
    const result = fixture({renderer: async () => {started.resolve(); return rendering.promise;}});
    const pending = result.state.descargarCarnet();
    await started.promise;
    result.state.customer = {id: 10, name: "Otro", document_number: "87654321"};
    result.state.qrVersion++;
    rendering.resolve(canvas);
    await pending;
    assert.equal(result.downloads.length, 0);
    assert.equal(result.connected.size, 0);
    assert.equal(result.state.captureLoading, false);
    assert.equal(result.state.captureError, "");
    const compiled = compileScript(descriptor, {id: "card-capture"});
    assert.deepEqual(compileTemplate({source: descriptor.template.content, filename, id: "card-capture", compilerOptions: {bindingMetadata: compiled.bindings}}).errors, []);
});
