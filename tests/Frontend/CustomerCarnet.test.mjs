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
    let resolve, reject;
    const promise = new Promise((done, fail) => {resolve = done; reject = fail;});
    return {promise, resolve, reject};
}

function fixture({renderer = async () => canvas, importer, navigator = {}, generateQr = async () => png} = {}) {
    const connected = new Set();
    const clones = [];
    const downloads = [];
    const revoked = [];
    const urls = new Map();
    const timers = [];
    const qrCalls = [];
    const repaints = [];
    let imports = 0;
    const document = {
        fonts: {ready: Promise.resolve()},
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
        const image = {complete: true, naturalWidth: 980, naturalHeight: 980, getBoundingClientRect: () => ({left: -9944, top: 80, width: 288, height: 288})};
        const clone = {
            removed: false, style: {}, attributes: {},
            setAttribute(name, value) {this.attributes[name] = String(value); if(name === "inert") this.inert = true;},
            querySelectorAll: () => [image],
            querySelector: selector => selector === ".carnet-qr-entity img" ? image : null,
            getBoundingClientRect: () => ({left: -10000, top: 0, width: 400, height: 506}),
            remove() {this.removed = true; connected.delete(this);}
        };
        clones.push(clone);
        return clone;
    }};
    const URL = {
        createObjectURL(blob) {const url = "blob:card-" + (urls.size + 1); urls.set(url, blob); return url;},
        revokeObjectURL(url) {revoked.push(url); urls.delete(url);}
    };
    const script = descriptor.script.content.replace(/^import\s[\s\S]*?;[ \t]*\r?$/gm, "")
        .replace('import("html2canvas")', "importCapture()")
        .replace("export default", "return");
    const dependencies = {
        QRCodeStyling: {}, FgButton: {}, FgListLoading: {}, encodeBase64UTF8: () => {},
        createCustomerCarnetQrBlob: (customer, options) => {
            qrCalls.push(structuredClone(customer));
            options?.onGenerated?.({totalModules: 49});
            return generateQr(customer, options);
        },
        repaintCarnetQr: (canvas, image, bounds) => repaints.push({canvas, image, bounds}),
        importCapture: async () => {
            imports++;
            const module = importer ? await importer() : {default: renderer};
            return {default: (clone, options) => {options?.onclone?.(document, clone); return module.default(clone, options);}};
        },
        document, URL, navigator, File, window: {company: {commercial_name: "Empresa de prueba"}},
        setTimeout: (callback, delay) => {timers.push({callback, delay});}
    };
    const component = new Function(...Object.keys(dependencies), script)(...Object.values(dependencies));
    const state = {...component.data(), customer: {id: 9, name: "Ana", document_number: "12345678"}, $refs: {carnet: original}, qrImage: "blob:qr", qrRaster: {totalModules: 49}, isLoading: false};
    for(const [name, method] of Object.entries(component.methods)) state[name] = method.bind(state);
    for(const [name, computed] of Object.entries(component.computed || {})) Object.defineProperty(state, name, {get: () => computed.call(state)});
    return {state, connected, clones, downloads, revoked, urls, timers, qrCalls, repaints, unmount: () => component.beforeUnmount.call(state), imports: () => imports};
}

test("carnet bloquea el doble clic hasta obtener el Blob y descarga con enlace adjunto y revocación diferida", async () => {
    const started = deferred();
    const rendering = deferred();
    const result = fixture({renderer: async (clone, options) => {
        assert.equal(clone.style.width || clone.style.inlineSize, "400px", "el export no hereda el ancho del dispositivo");
        assert.equal(clone.style.position, "fixed");
        assert.equal(clone.style.left || clone.style.insetInlineStart, "-10000px");
        assert.equal(clone.attributes["aria-hidden"], "true");
        assert.equal(clone.inert, true);
        assert.equal(options.scale, 3);
        assert.ok(["#ffffff", "#fff", "white", "rgb(255, 255, 255)"].includes(options.backgroundColor), "el PNG conserva fondo blanco opaco");
        started.resolve();
        return rendering.promise;
    }});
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
    assert.equal(result.repaints.length, 1);
    assert.deepEqual(result.repaints[0].bounds, {left: 168, top: 240, width: 864, height: 864, totalModules: 49});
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

test("compartir entrega el File PNG intacto, bloquea doble activación y termina sin descarga ni envío de prueba externo", async () => {
    const sharing = deferred(), started = deferred(); let calls = 0, payload;
    const result = fixture({navigator: {canShare: ({files}) => files.length === 1 && files[0] instanceof File && files[0].type === "image/png", share: value => {calls++; payload = value; started.resolve(); return sharing.promise;}}});
    const pending = result.state.compartirCarnet(); await started.promise;
    assert.equal(result.state.captureLoading, true);
    await result.state.compartirCarnet(); assert.equal(calls, 1);
    assert.equal(payload.title, "Carnet Digital"); assert.equal(payload.text, "Ana");
    assert.equal(payload.files[0].name, "carnet.png");
    assert.deepEqual(new Uint8Array(await payload.files[0].arrayBuffer()), new Uint8Array(await png.arrayBuffer()));
    sharing.resolve(); await pending;
    assert.equal(result.state.captureLoading, false); assert.equal(result.state.captureError, "");
    assert.equal(result.connected.size, 0); assert.equal(result.downloads.length, 0);
    assert.equal(result.clones.length, 1);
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

test("generar QR sustituye la URL anterior y sólo publica un PNG cuando termina", async () => {
    const request = deferred();
    const result = fixture({generateQr: () => request.promise});
    result.state.qrError = "Error anterior";
    const pending = result.state.generarQR();
    assert.equal(result.state.isLoading, true);
    assert.equal(result.state.qrImage, "");
    assert.equal(result.state.qrError, "");
    assert.deepEqual(result.revoked, ["blob:qr"]);
    assert.equal(result.qrCalls.length, 1);
    request.resolve(png);
    await pending;
    assert.equal(result.state.isLoading, false);
    assert.equal(result.urls.get(result.state.qrImage), png);
    assert.equal(result.state.qrError, "");
});

test("un cliente ausente termina la carga sin invocar el generador ni dejar un QR anterior", async () => {
    const result = fixture();
    result.state.customer = null;
    await result.state.generarQR();
    assert.equal(result.state.isLoading, false);
    assert.equal(result.state.qrImage, "");
    assert.equal(result.qrCalls.length, 0);
    assert.ok(result.state.qrError.length > 0);
    assert.deepEqual(result.revoked, ["blob:qr"]);
});

test("un fallo al generar QR libera carga y permite reintentar para el mismo cliente", async () => {
    let attempts = 0;
    const result = fixture({generateQr: () => ++attempts === 1 ? Promise.reject(new Error("render failed")) : Promise.resolve(png)});
    await result.state.generarQR();
    assert.equal(result.state.isLoading, false);
    assert.equal(result.state.qrImage, "");
    assert.ok(result.state.qrError.length > 0);
    await result.state.generarQR();
    assert.equal(result.qrCalls.length, 2);
    assert.equal(result.state.isLoading, false);
    assert.equal(result.state.qrError, "");
    assert.equal(result.urls.get(result.state.qrImage), png);
});

test("una generación reemplazada no publica su imagen ni apaga la carga de la nueva", async () => {
    const first = deferred(), second = deferred();
    let calls = 0;
    const result = fixture({generateQr: () => ++calls === 1 ? first.promise : second.promise});
    const old = result.state.generarQR();
    result.state.customer = {id: 10, name: "Otra persona", document_number: "87654321"};
    const current = result.state.generarQR();
    first.resolve(png);
    await old;
    assert.equal(result.state.qrImage, "");
    assert.equal(result.state.isLoading, true);
    assert.equal(result.urls.size, 0);
    second.resolve(png);
    await current;
    assert.equal(result.state.isLoading, false);
    assert.equal(result.urls.get(result.state.qrImage), png);
});

test("cerrar el componente invalida la generación pendiente y libera su URL", async () => {
    const request = deferred();
    const result = fixture({generateQr: () => request.promise});
    const pending = result.state.generarQR();
    result.unmount();
    request.resolve(png);
    await pending;
    assert.equal(result.urls.size, 0);
    assert.equal(result.state.qrImage, "");
    assert.deepEqual(result.revoked, ["blob:qr"]);
});

test("cambiar nombre o documento durante la captura no descarga una credencial desactualizada", async () => {
    for(const change of [customer => {customer.name = "Nombre corregido";}, customer => {customer.document_number = "87654321";}]) {
        const started = deferred(), rendering = deferred();
        const result = fixture({renderer: async () => {started.resolve(); return rendering.promise;}});
        const pending = result.state.descargarCarnet();
        await started.promise;
        change(result.state.customer);
        rendering.resolve(canvas);
        await pending;
        assert.equal(result.downloads.length, 0);
        assert.equal(result.connected.size, 0);
        assert.equal(result.state.captureLoading, false);
    }
});
