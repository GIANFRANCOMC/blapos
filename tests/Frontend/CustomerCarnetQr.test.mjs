import assert from "node:assert/strict";
import test from "node:test";
import qrcode from "qrcode-generator";
import {buildCustomerCarnetQrData, buildCustomerCarnetQrOptions, createCustomerCarnetQrBlob} from "../../resources/js/System/Components/Customers/customerCarnetQr.js";

const customer = {id: 31, document_number: "00000031", name: "Ana Flores"};
const png = () => new Blob([Uint8Array.of(137, 80, 78, 71, 13, 10, 26, 10)], {type: "image/png"});

function referenceLibrary() {
    const options = [];
    class ReferenceQr {
        constructor(config) {
            options.push(config);
            // The same installed encoder used by qr-code-styling, without its DOM renderer.
            const symbol = qrcode(config.qrOptions.typeNumber, config.qrOptions.errorCorrectionLevel);
            symbol.addData(config.data, config.qrOptions.mode);
            symbol.make();
            assert.equal(symbol.getModuleCount(), 17 + config.qrOptions.typeNumber * 4);
        }
        async getRawData(extension) {
            assert.equal(extension, "png");
            return png();
        }
    }
    return {options, loadLibrary: async () => ({default: ReferenceQr})};
}

test("el QR conserva las tres claves del lector y el DNI con ceros iniciales", () => {
    const data = buildCustomerCarnetQrData(customer);
    const payload = {bp: btoa(JSON.stringify({id: 31})), identificator: "00000031", name: "Ana Flores"};
    assert.equal(data, JSON.stringify(payload), "ASCII conserva también la serialización anterior");
    assert.deepEqual(Object.keys(JSON.parse(data)), ["bp", "identificator", "name"]);
    assert.deepEqual(JSON.parse(atob(JSON.parse(data).bp)), {id: 31});
    const ruc = JSON.parse(buildCustomerCarnetQrData({...customer, id: "41", document_number: "20999999998"}));
    assert.equal(ruc.identificator, "20999999998");
    assert.deepEqual(JSON.parse(atob(ruc.bp)), {id: "41"}, "no cambia el tipo de ID transportado");
});

test("el transporte ASCII restaura Unicode, combinaciones y pares surrogate exactamente", () => {
    for(const name of ["Á😀", "Jose\u0301 Muñoz", "王小明", "Línea\u2028Nueva", "A\ud800B\udfff"]) {
        const encoded = buildCustomerCarnetQrData({...customer, name});
        assert.match(encoded, /^[\x00-\x7f]+$/);
        assert.equal(JSON.parse(encoded).name, name);
        assert.deepEqual(qrcode.stringToBytes(encoded), [...new TextEncoder().encode(encoded)], "el encoder Latin-1 ya no destruye Unicode");
    }
});

test("el carnet no incluye salud, contacto, tenant ni campos de auditoría", () => {
    const data = buildCustomerCarnetQrData({...customer, medical_notes: "Salud privada", emergency_contact_phone: "999555444", email: "privado@example.test", tenant_id: "tenant-private", created_at: "2026-12-02", status: "inactive"});
    assert.deepEqual(JSON.parse(data), JSON.parse(buildCustomerCarnetQrData(customer)));
    assert.doesNotMatch(data, /Salud|999555444|privado|tenant-private|created_at|inactive/);
    assert.deepEqual(JSON.parse(buildCustomerCarnetQrData({id: 1})), {bp: btoa('{"id":1}'), identificator: "", name: ""});
});

test("una identidad inválida falla antes de cargar la biblioteca o generar un QR", async () => {
    let loads = 0;
    const loadLibrary = async () => {loads++;};
    for(const record of [undefined, {}, {id: 0}, {id: -1}, {id: 1.5}, {id: Infinity}, {id: NaN}, {id: "abc"}, {id: "0"}, {id: "9".repeat(21)}, {id: 1, name: {}}, {id: 1, document_number: {}}]) {
        await assert.rejects(createCustomerCarnetQrBlob(record, {loadLibrary}), /invalid_customer_qr/);
    }
    assert.equal(loads, 0);
});

test("cada versión tiene módulos enteros, quiet zone de cuatro módulos y núcleo sin logotipo", () => {
    for(let version = 1; version <= 40; version++) {
        const config = buildCustomerCarnetQrOptions(customer, version);
        const modules = 17 + version * 4;
        const pixels = (config.width - config.margin * 2) / modules;
        assert.ok(Number.isInteger(pixels));
        assert.equal(config.margin / pixels, 4);
        assert.equal(config.width, config.height);
        assert.ok(config.width >= 768 && config.width <= 1024);
        assert.deepEqual(config.qrOptions, {typeNumber: version, mode: "Byte", errorCorrectionLevel: "Q"});
        assert.deepEqual(config.dotsOptions, {type: "square", color: "#000000", roundSize: true});
        assert.equal(config.backgroundOptions.color, "#ffffff");
        assert.equal("image" in config, false);
        assert.equal("imageOptions" in config, false);
    }
    for(const version of [undefined, 0, 41, 1.5, "4", NaN]) assert.throws(() => buildCustomerCarnetQrOptions(customer, version), /invalid_customer_qr_version/);
});

test("selecciona la primera versión válida usando la capacidad real, sin truncar identidades extensas", async () => {
    for(const name of ["Ana Flores", "Á".repeat(100), "王".repeat(100), "😀".repeat(100)]) {
        const library = referenceLibrary();
        const record = {...customer, name};
        const result = await createCustomerCarnetQrBlob(record, library);
        assert.equal(result.type, "image/png");
        assert.ok(result.size > 0);
        assert.deepEqual(library.options.map(config => config.qrOptions.typeNumber), Array.from({length: library.options.length}, (_, index) => index + 1));
        assert.equal(JSON.parse(library.options.at(-1).data).name, name);
        assert.ok(library.options.length <= 40);
    }
});

test("sólo el desborde de capacidad permite probar otra versión", async () => {
    let attempts = 0;
    const failure = new Error("DOM renderer unavailable");
    class BrokenQr {constructor() {attempts++; throw failure;}}
    await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary: async () => BrokenQr}), error => error === failure);
    assert.equal(attempts, 1);
    let overflows = 0;
    class OverflowQr {constructor() {overflows++; throw "code length overflow. (99999>1234)";}}
    await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary: async () => OverflowQr}), /customer_qr_capacity_exceeded/);
    assert.equal(overflows, 40);
});

test("un PNG vacío, nulo, de otro tipo o un fallo al dibujar permite reintentar", async () => {
    for(const value of [null, new Blob([], {type: "image/png"}), new Blob(["svg"], {type: "image/svg+xml"}), new Uint8Array([1])]) {
        class EmptyQr {async getRawData() {return value;}}
        await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary: async () => EmptyQr}), /empty_customer_qr_png/);
    }
    let draws = 0;
    class RetryQr {async getRawData() {if(++draws === 1) throw new Error("canvas failed"); return png();}}
    const loadLibrary = async () => RetryQr;
    await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary}), /canvas failed/);
    assert.equal((await createCustomerCarnetQrBlob(customer, {loadLibrary})).type, "image/png");
});

test("comparte la carga pendiente de la biblioteca y reintenta una importación fallida", async () => {
    let loads = 0;
    let resolveLibrary;
    const library = new Promise(resolve => {resolveLibrary = resolve;});
    const loadLibrary = () => {loads++; return library;};
    const first = createCustomerCarnetQrBlob(customer, {loadLibrary});
    const second = createCustomerCarnetQrBlob({...customer, id: 32}, {loadLibrary});
    await Promise.resolve();
    assert.equal(loads, 1);
    class ReadyQr {async getRawData() {return png();}}
    resolveLibrary({default: ReadyQr});
    await Promise.all([first, second]);
    await createCustomerCarnetQrBlob(customer, {loadLibrary});
    assert.equal(loads, 1);

    let retries = 0;
    const failingLoader = async () => {if(++retries === 1) throw new Error("chunk offline"); return ReadyQr;};
    await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary: failingLoader}), /chunk offline/);
    await createCustomerCarnetQrBlob(customer, {loadLibrary: failingLoader});
    assert.equal(retries, 2);
});

test("una carga diferida captura los valores solicitados y no los de una identidad reemplazada", async () => {
    const record = {...customer};
    let options;
    let resolveLibrary;
    const pendingLibrary = new Promise(resolve => {resolveLibrary = resolve;});
    const result = createCustomerCarnetQrBlob(record, {loadLibrary: () => pendingLibrary});
    record.name = "Otro cliente";
    record.document_number = "87654321";
    class SnapshotQr {constructor(config) {options = config;} async getRawData() {return png();}}
    resolveLibrary(SnapshotQr);
    await result;
    assert.equal(JSON.parse(options.data).name, customer.name);
    assert.equal(JSON.parse(options.data).identificator, customer.document_number);
});

test("publica geometría exacta una sola vez tras obtener el PNG válido, conservando el Blob", async () => {
    const library = referenceLibrary();
    const generated = [];
    const result = await createCustomerCarnetQrBlob(customer, {...library, onGenerated: metadata => generated.push(metadata)});
    assert.ok(result instanceof Blob);
    assert.equal(result.type, "image/png");
    assert.deepEqual(generated, [{version: 6, moduleCount: 41, totalModules: 49, size: 980, pixelsPerModule: 20, quietZoneModules: 4}]);
    assert.equal(library.options.length, 6, "los intentos con desborde no publican geometría");
});

test("no publica geometría para PNG inválido, error de render, importación o identidad", async () => {
    let generated = 0;
    const onGenerated = () => {generated++;};
    class EmptyQr {async getRawData() {return null;}}
    class BrokenQr {async getRawData() {throw new Error("draw failed");}}
    for(const loadLibrary of [async () => EmptyQr, async () => BrokenQr, async () => {throw new Error("chunk offline");}]) {
        await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary, onGenerated}));
    }
    await assert.rejects(createCustomerCarnetQrBlob({id: 0}, {onGenerated}));
    assert.equal(generated, 0);
});

test("un callback de geometría inválido falla antes de cargar la biblioteca", async () => {
    let loaded = 0;
    for(const onGenerated of [null, false, "metadata", {}]) {
        await assert.rejects(createCustomerCarnetQrBlob(customer, {loadLibrary: async () => {loaded++;}, onGenerated}), /invalid_customer_qr_callback/);
    }
    assert.equal(loaded, 0);
});
