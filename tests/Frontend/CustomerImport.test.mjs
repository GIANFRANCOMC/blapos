import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";

const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const source = read("resources/js/System/Components/Generics/FileImportModal.vue");
const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
const requestsSource = read("resources/js/System/Helpers/Requests.js");
const validNode = parse(requestsSource, {sourceType: "module"}).program.body
    .find(node => node.type === "ExportNamedDeclaration" && node.declaration?.id?.name === "valid").declaration;
const valid = new Function(`return ${requestsSource.slice(validNode.start, validNode.end)}`)();

const csvContents = read("tests/Fixtures/Customers/customer-import-ui.csv");
const csvFile = () => new File([csvContents], "clientes-Ágata.csv", {type: "text/csv"});
const success = {bool: true, data: {bool: true, msg: "Se importó 1 cliente.", data: {imported: 1}}};

function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => {resolve = yes; reject = no;});
    return {promise, resolve, reject};
}

function harness({post = async () => success, download = async () => ({bool: true}), additionalData = {}, requiredFields = {}} = {}) {
    const events = [], posts = [], downloads = [], listeners = new Map();
    const Alerts = Object.fromEntries(["modals", "loading", "showMessage", "generateAlert"]
        .map(name => [name, options => {events.push({kind: name, ...options});}]));
    Alerts.close = () => events.push({kind: "close"});
    const Requests = {
        post: options => {posts.push(options); return post(options);},
        download: options => {downloads.push(options); return download(options);},
        valid
    };
    const document = {getElementById: id => {
        assert.equal(id, "customerImportModal");
        return {
            addEventListener(name, listener) {listeners.set(name, listener);},
            removeEventListener(name, listener) {if(listeners.get(name) === listener) listeners.delete(name);}
        };
    }};
    const component = new Function("Alerts", "Requests", "FormModal", "document", script
        .replace(/^import .*;\r?$/gm, "").replace("export default", "return"))(Alerts, Requests, {}, document);
    const vm = {
        modalId: "customerImportModal", resource: "clientes", actionLabel: "Importar cliente",
        importRoute: "/customers/import", templateFileName: "plantilla_clientes.xlsx",
        additionalData, requiredFields,
        ...component.data(),
        $refs: {fileInput: {value: "", focus: () => events.push({kind: "focus"})}},
        $emit: (name, value) => events.push({kind: "emit", name, value})
    };
    for(const [name, getter] of Object.entries(component.computed)) Object.defineProperty(vm, name, {get: () => getter.call(vm)});
    for(const [name, method] of Object.entries(component.methods)) vm[name] = method.bind(vm);
    return {vm, events, posts, downloads, listeners, mount: () => component.mounted.call(vm), unmount: () => component.beforeUnmount.call(vm)};
}

test("no envía una importación sin archivo y dirige el foco a la selección", async () => {
    const {vm, events, posts} = harness();
    await vm.importRecords();
    assert.equal(posts.length, 0);
    assert.deepEqual(vm.errors, {file: "Selecciona el archivo que completaste."});
    assert.deepEqual(events, [{kind: "focus"}]);
    assert.equal(vm.busy, false);
});

test("el archivo CSV llega intacto al multipart con Unicode, ceros iniciales y opcionales vacíos", async () => {
    const {vm, posts, events} = harness();
    const file = csvFile();
    vm.errors.file = "Archivo anterior no válido";
    vm.selectFile({target: {files: [file]}});
    assert.equal(vm.errors.file, undefined);
    assert.equal(vm.file, file);
    await vm.importRecords();
    assert.equal(posts.length, 1);
    assert.equal(posts[0].route, "/customers/import");
    const form = posts[0].formData;
    assert.ok(form instanceof FormData);
    assert.deepEqual([...form.keys()], ["file"], "la importación de clientes no envía filtros, cursor ni un tenant elegido por el archivo");
    assert.equal(form.get("file").name, file.name);
    assert.equal(await form.get("file").text(), csvContents);
    const request = new Request("http://127.0.0.1/customers/import", {method: "POST", body: form});
    assert.match(request.headers.get("content-type"), /^multipart\/form-data; boundary=/);
    const body = await request.text();
    assert.ok(body.includes('name="file"; filename="clientes-Ágata.csv"'));
    assert.ok(body.includes("dni,00000031,"));
    assert.ok(body.includes("Ágata Ñandú 李 😀"));
    assert.deepEqual(events.filter(event => event.kind === "emit"), [{kind: "emit", name: "imported", value: {imported: 1}}]);
    assert.equal(events.filter(event => event.type === "success").length, 1);
    assert.equal(vm.busy, false);
});

test("un XLSX real se transporta completo sin convertir celdas, documentos o caracteres a texto", async () => {
    const bytes = readFileSync(new URL("../Fixtures/Customers/customer-import-ui.xlsx", import.meta.url));
    assert.equal(bytes.subarray(0, 4).toString("hex"), "504b0304");
    const file = new File([bytes], "clientes-prueba.xlsx", {type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"});
    const {vm, posts, events} = harness();
    vm.selectFile({target: {files: [file]}});
    await vm.importRecords();
    const form = posts[0].formData;
    const uploaded = form.get("file");
    assert.equal(uploaded.name, file.name);
    assert.equal(uploaded.type, file.type);
    assert.deepEqual(Buffer.from(await uploaded.arrayBuffer()), bytes);
    const request = new Request("http://127.0.0.1/customers/import", {method: "POST", body: form});
    const multipart = Buffer.from(await request.arrayBuffer());
    assert.ok(multipart.includes(bytes), "el multipart conserva el archivo ZIP original íntegro");
    assert.equal(events.filter(event => event.kind === "emit").length, 1);
});

test("una petición pendiente bloquea doble envío, plantilla, reapertura y cierre hasta terminar", async () => {
    const request = deferred();
    const {vm, posts, downloads, events, listeners, mount, unmount} = harness({post: () => request.promise});
    const file = csvFile(); vm.selectFile({target: {files: [file]}}); vm.$refs.fileInput.value = "seleccionado.csv";
    mount();
    const pending = vm.importRecords();
    assert.equal(vm.importing, true);
    assert.equal(vm.busy, true);
    await vm.importRecords(); await vm.downloadTemplate(); vm.open();
    let prevented = false;
    listeners.get("hide.bs.modal")({preventDefault() {prevented = true;}});
    assert.equal(prevented, true);
    assert.equal(posts.length, 1);
    assert.equal(downloads.length, 0);
    assert.equal(events.filter(event => event.kind === "modals").length, 0);
    assert.equal(vm.file, file);
    assert.equal(vm.$refs.fileInput.value, "seleccionado.csv");
    request.resolve(success); await pending;
    prevented = false;
    listeners.get("hide.bs.modal")({preventDefault() {prevented = true;}});
    assert.equal(prevented, false);
    assert.equal(vm.busy, false);
    assert.equal(events.filter(event => event.kind === "emit").length, 1);
    unmount(); assert.equal(listeners.size, 0);
});

test("los errores de filas se conservan para corregir el archivo y no anuncian una importación parcial", async () => {
    for(const result of [
        {bool: false, code: 422, errors: {"2.name": ["Nombre inválido <script>&\"", "Otra observación"], file: ["La fila 2 tiene errores."]}},
        {bool: false, code: 422, data: {errors: {"2.name": ["Nombre inválido <script>&\""]}}}
    ]) {
        const {vm, events} = harness({post: async () => result});
        const file = csvFile(); vm.selectFile({target: {files: [file]}});
        await vm.importRecords();
        assert.equal(vm.errors["2.name"], "Nombre inválido <script>&\"");
        assert.equal(vm.file, file);
        assert.equal(events.filter(event => event.kind === "emit" || event.type === "success").length, 0);
        const alert = events.find(event => event.kind === "generateAlert");
        assert.equal(alert.headerTitle, "Revisa los datos de la importación");
        assert.equal(alert.messages[0], "Nombre inválido &lt;script&gt;&amp;\"");
        assert.equal(vm.importing, false);
    }
});

test("un permiso rechazado mantiene el archivo y comunica el rechazo sin emitir éxito", async () => {
    const {vm, events} = harness({post: async () => ({bool: false, code: 403, data: {msg: "Tu perfil no puede importar clientes."}})});
    const file = csvFile(); vm.selectFile({target: {files: [file]}});
    await vm.importRecords();
    assert.deepEqual(events.find(event => event.kind === "showMessage"), {
        kind: "showMessage", type: "error", title: "No se pudo importar el archivo", text: "Tu perfil no puede importar clientes."
    });
    assert.equal(events.filter(event => event.kind === "emit").length, 0);
    assert.equal(vm.file, file); assert.equal(vm.busy, false);
});

test("un resultado incierto exige comprobar el listado y sólo reenvía si se intenta expresamente", async () => {
    for(const response of [null, {bool: false, code: 500}]) {
        let attempts = 0;
        const {vm, events, posts} = harness({post: async () => {
            attempts++;
            if(attempts === 1) {if(response === null) throw new Error("network"); return response;}
            return success;
        }});
        vm.selectFile({target: {files: [csvFile()]}});
        await vm.importRecords();
        assert.equal(posts.length, 1);
        assert.deepEqual(events.find(event => event.kind === "showMessage"), {
            kind: "showMessage", type: "error", title: "No pudimos confirmar la importación", text: "Comprueba el listado antes de volver a importar el archivo."
        });
        assert.equal(events.filter(event => event.kind === "emit").length, 0);
        assert.equal(vm.busy, false);
        await vm.importRecords();
        assert.equal(posts.length, 2);
        assert.equal(events.filter(event => event.kind === "emit").length, 1);
    }
});

test("reabrir limpia archivo, input y errores; cancelar la selección no conserva un archivo anterior", () => {
    const {vm, events} = harness();
    vm.selectFile({target: {files: [csvFile()]}});
    vm.$refs.fileInput.value = "seleccionado.csv";
    vm.errors = {file: "Archivo rechazado", "2.name": "Dato inválido"};
    vm.open();
    assert.equal(vm.file, null); assert.equal(vm.$refs.fileInput.value, "");
    assert.deepEqual(vm.errors, {});
    assert.deepEqual(events, [{kind: "modals", id: "customerImportModal"}]);
    vm.selectFile({target: {files: [csvFile()]}});
    vm.selectFile({target: {files: []}});
    assert.equal(vm.file, null);
});

test("la plantilla bloquea la importación mientras se descarga y libera el estado después de un fallo", async () => {
    const request = deferred();
    const {vm, posts, downloads, events} = harness({download: () => request.promise});
    vm.selectFile({target: {files: [csvFile()]}});
    const pending = vm.downloadTemplate();
    assert.equal(vm.busy, true);
    await vm.importRecords(); await vm.downloadTemplate();
    assert.equal(posts.length, 0); assert.equal(downloads.length, 1);
    assert.deepEqual(downloads[0], {route: "/customers/import", fileName: "plantilla_clientes.xlsx", showAlert: true});
    request.resolve({bool: false, code: 403}); await pending;
    assert.equal(vm.busy, false);
    assert.equal(events.filter(event => event.kind === "close").length, 1);
    assert.equal(events.filter(event => event.kind === "emit" || event.type === "success").length, 0);
});

test("el componente compartido conserva la validación de campos adicionales de Productos", async () => {
    const {vm, posts} = harness({additionalData: {warehouse_id: null}, requiredFields: {warehouse_id: "Selecciona el almacén para el stock inicial."}});
    vm.selectFile({target: {files: [csvFile()]}});
    await vm.importRecords();
    assert.equal(posts.length, 0);
    assert.equal(vm.errors.warehouse_id, "Selecciona el almacén para el stock inicial.");
    vm.additionalData.warehouse_id = 7;
    await vm.importRecords();
    assert.equal(posts.length, 1);
    assert.deepEqual([...posts[0].formData.keys()], ["file", "warehouse_id"]);
    assert.equal(posts[0].formData.get("warehouse_id"), "7");
});
