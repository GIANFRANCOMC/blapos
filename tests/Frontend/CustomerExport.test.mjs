import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {getStatusLabel} from "../../resources/js/System/Helpers/ModuleConstants.js";
import {parse} from "@babel/parser";
import {customerFilters, customerSort} from "../../resources/js/System/Pages/Customers/customers/customerDirectory.js";

const read = path => readFileSync(new URL("../../" + path, import.meta.url), "utf8");
const downloadSource = read("resources/js/System/Components/Catalogs/downloadCatalogList.js");
const requestsSource = read("resources/js/System/Helpers/Requests.js");
const customerSource = read("resources/js/System/Pages/Customers/customers/main.vue");
const importSource = read("resources/js/System/Components/Generics/FileImportModal.vue");

function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => {resolve = yes; reject = no;});
    return {promise, resolve, reject};
}

function optionFunction(source, section, name, dependencies = {}) {
    const script = source.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];
    const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const methods = component.properties.find(node => node.key?.name === section).value.properties;
    const property = methods.find(node => node.key?.name === name);
    assert.ok(property, `${section}.${name} sigue disponible`);
    const node = property.value || property;
    const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
    return new Function(...Object.keys(dependencies), `return ${node.async ? "async " : ""}function(${params}) ${script.slice(node.body.start, node.body.end)}`)(...Object.values(dependencies));
}

function downloadHarness({confirm = async () => true, download = async () => ({bool: true}), acknowledge = async () => {}} = {}) {
    const events = [], requests = [];
    const Alerts = {
        confirmAction: options => {events.push({kind: "confirm", ...options}); return confirm(options);},
        loading: options => events.push({kind: "loading", ...options}),
        close: () => events.push({kind: "close"}),
        toastrs: options => events.push({kind: "toast", ...options}),
        showExportReady: ({format, text}) => {events.push({kind: "dialog", type: "success", title: `${format} generado correctamente`, text}); return acknowledge();}
    };
    const declaration = parse(requestsSource, {sourceType: "module"}).program.body
        .map(node => node.declaration).find(node => node?.id?.name === "downloadExport");
    const Requests = {downloadExport: new Function("Alerts", "download", `return ${requestsSource.slice(declaration.start, declaration.end)}`)(
        Alerts, options => {requests.push(options); return download(options);}
    )};
    const source = downloadSource.replace(/^import .*;\r?$/gm, "").replace("export async function", "return async function");
    return {events, requests, download: new Function("Alerts", "Requests", source)(Alerts, Requests)};
}

function customerHarness(downloadCatalogList) {
    const vm = {
        isExporting: false,
        hasActiveCustomerExport: false,
        exportProgress: {pending: "", task: null, sessionExpired: false, forbidden: false},
        exportStarts: [],
        async startCustomerExport(filters) {this.exportStarts.push({...filters}); return {id: "background-export", status: "queued"};},
        customerActions: {export: true, import: true},
        entityList: {
            extras: {loading: false},
            appliedFilters: {filter_by: {code: "name"}, word: " Ágata ", status: {code: "active"}},
            filters: {filter_by: {code: "email"}, word: "pendiente@example.test", status: {code: "inactive"}}
        },
        sortDirection: "desc",
        statuses: [{code: "active", label: "Activo"}, {code: "inactive", label: "Inactivo"}],
        filterByOptions: [{code: "all", label: "Todos los filtros"}, {code: "name", label: "Nombre"}],
        routeActions: {export: "/customers/export"}
    };
    const dependencies = {customerFilters, customerSort, downloadCatalogList, getStatusLabel};
    Object.defineProperty(vm, "customerExportScope", {get: () => optionFunction(customerSource, "computed", "customerExportScope", dependencies).call(vm)});
    vm.downloadRecords = optionFunction(customerSource, "methods", "downloadRecords", dependencies).bind(vm);
    return vm;
}

test("volver al inicio conserva filtros y orden y recupera el foco al desaparecer su botón", async () => {
    const request = deferred(), calls = [];
    const filters = {word: "Ágata", status: "active"};
    const vm = {
        entityList: {appliedFilters: filters}, sortDirection: "desc",
        listEntity: (...args) => {calls.push({kind: "list", args}); return request.promise;},
        focusCustomerDirectory: () => calls.push({kind: "focus"})
    };
    const pending = optionFunction(customerSource, "methods", "resetCustomerCursor").call(vm);
    assert.deepEqual(calls, [{kind: "list", args: []}]);
    assert.equal(vm.entityList.appliedFilters, filters);
    assert.equal(vm.sortDirection, "desc");
    request.resolve(); await pending;
    assert.deepEqual(calls, [{kind: "list", args: []}, {kind: "focus"}]);
});

test("Productos conserva el alcance de la exportación y muestra un diálogo después de cerrar la carga", async () => {
    for(const word of ["", "  Arroz  "]) {
        const harness = downloadHarness();
        await harness.download({resource: "productos", route: "/products/export", filters: {word}, fileName: "productos.xlsx", total: 24});
        const confirmation = harness.events[0];
        assert.equal(confirmation.title, "Exportar productos");
        assert.equal(confirmation.confirmButtonText, "Exportar productos");
        assert.equal(confirmation.actionIcon, "export");
        assert.equal(confirmation.scope, undefined);
        assert.equal(confirmation.showConfirmIcon, false);
        assert.equal(confirmation.text, word ? "El Excel incluye todos los resultados de la búsqueda «Arroz»." : "El Excel incluye el listado completo de productos.");
        assert.deepEqual(harness.requests, [{route: "/products/export", data: {word}, fileName: "productos.xlsx", showAlert: true, expectedFormat: "Excel"}]);
        assert.deepEqual(harness.events.map(event => event.kind), ["confirm", "loading", "close", "dialog"]);
        assert.deepEqual(harness.events.at(-1), {kind: "dialog", type: "success", title: "Excel generado correctamente",
            text: "Consulta el Excel de productos en las descargas del navegador."});
    }
});

test("la exportación espera el cierre del diálogo de éxito y Colaboradores usa el mismo mensaje", async () => {
    const presented = deferred(), closed = deferred();
    const harness = downloadHarness({acknowledge: () => {presented.resolve(); return closed.promise;}});
    let finished = false;
    const pending = harness.download({resource: "marcas", filters: {}}).then(() => {finished = true;});
    await presented.promise;
    assert.equal(finished, false);
    closed.resolve();
    await pending;
    assert.equal(finished, true);

    const other = downloadHarness();
    await other.download({resource: "colaboradores", filters: {}});
    assert.deepEqual(other.events.map(event => event.kind), ["confirm", "loading", "close", "dialog"]);
    assert.equal(other.events.at(-1).title, "Excel generado correctamente");
});

test("el alcance explícito comunica filtros sin llamar listado completo a un estado filtrado", async () => {
    const harness = downloadHarness();
    const scope = {label: "Filtros aplicados", description: "Clientes activos. Orden: Nombre Z–A."};
    await harness.download({resource: "clientes", route: "/customers/export", filters: {word: "", status: "active"}, fileName: "clientes.xlsx", scope});
    assert.equal(harness.events[0].text, scope.description);
    assert.equal(harness.events[0].scope, undefined);
    assert.deepEqual(harness.requests[0].data, {word: "", status: "active"});
});

test("el Excel del catálogo anuncia el estado aplicado con y sin texto de búsqueda", async () => {
    for(const [word, status, text] of [
        ["", "inactive", "El Excel incluye los registros con estado «Inactivo»."],
        ["Arroz", "active", "El Excel incluye los resultados de la búsqueda «Arroz» con estado «Activo»."],
    ]) {
        const harness = downloadHarness();
        await harness.download({resource: "productos", route: "/products/export", filters: {word, status}, fileName: "productos.xlsx"});
        assert.equal(harness.events[0].text, text);
        assert.deepEqual(harness.requests[0].data, {word, status});
    }
});

test("la confirmación compacta presenta acción y alcance una vez, sin panel ni icono en el botón", async () => {
    const harness = downloadHarness();
    const scope = {label: "Todos los clientes", description: "El Excel incluye todos los clientes. Orden: Nombre A–Z."};
    await harness.download({resource: "clientes", route: "/customers/export", filters: {sort_by: "name", sort_direction: "asc"}, fileName: "clientes.xlsx", scope, compactConfirmation: true});
    const confirmation = harness.events[0];
    assert.equal(confirmation.title, "Exportar clientes");
    assert.equal(confirmation.text, scope.description);
    assert.equal(confirmation.confirmButtonText, "Exportar clientes");
    assert.equal(confirmation.showConfirmIcon, false);
    assert.equal(confirmation.actionIcon, "export", "el distintivo de cabecera conserva la identidad de descarga");
    assert.equal("scope" in confirmation, false, "no se crea un segundo panel con Todos los clientes");
    assert.deepEqual(harness.requests[0].data, {sort_by: "name", sort_direction: "asc"});
});

test("el botón de exportación compacto conserva texto escapado y no cambia otras confirmaciones", async () => {
    const source = read("resources/js/System/Helpers/Alerts.js");
    const declaration = parse(source, {sourceType: "module"}).program.body.find(node => node.type === "FunctionDeclaration" && node.id.name === "actionConfirmation");
    const calls = [];
    const confirm = new Function("Swal", "SWAL_INSTANT_TRANSITION", "feedbackIconHtml", "escapeFeedbackText", "document", `return ${source.slice(declaration.start, declaration.end)};`)(
        {fire: options => {calls.push(options); return Promise.resolve({isConfirmed: true});}},
        {}, type => `<img data-icon="${type}">`, value => String(value).replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;"), {body: {}}
    );
    await confirm({actionIcon: "export", confirmButtonText: "Exportar <clientes>", showConfirmIcon: false});
    assert.equal(calls[0].confirmButtonText, "Exportar &lt;clientes&gt;");
    assert.equal("footer" in calls[0], false);
    assert.equal(calls[0].showCloseButton, true);
    assert.equal(calls[0].focusCancel, true);
    await confirm({actionIcon: "export", confirmButtonText: "Exportar productos", scope: "24 productos"});
    assert.match(calls[1].confirmButtonText, /data-icon="exportWhite"/);
    assert.equal(calls[1].footer, "24 productos");
    await confirm({confirmButtonText: "Guardar cambios"});
    assert.equal(calls[2].confirmButtonText, "Guardar cambios");
});

test("una exportación en segundo plano conserva el snapshot y gestiona su propio progreso sin éxito falso", async () => {
    const confirmation = deferred(), operation = deferred(), calls = [];
    const harness = downloadHarness({confirm: () => confirmation.promise});
    const filters = {word: "Ágata", status: "active", sort_direction: "desc"};
    const pending = harness.download({resource: "clientes", route: "/customers/export", filters, fileName: "clientes.xlsx", compactConfirmation: true,
        performDownload: options => {calls.push(options); return operation.promise;}});
    filters.word = "nuevo";
    confirmation.resolve(true);
    await Promise.resolve();
    await Promise.resolve();
    assert.deepEqual(calls, [{route: "/customers/export", data: {word: "Ágata", status: "active", sort_direction: "desc"}, fileName: "clientes.xlsx", showAlert: true}]);
    assert.equal(harness.requests.length, 0);
    assert.deepEqual(harness.events.map(event => event.kind), ["confirm"], "el helper no bloquea la pantalla ni anuncia que un trabajo en cola fue descargado");
    operation.resolve({bool: true, pending: true, id: "job-1"});
    assert.deepEqual(await pending, {bool: true, pending: true, id: "job-1"});
});

test("cancelar no crea un trabajo en segundo plano y una acción inválida no inicia otra descarga", async () => {
    const harness = downloadHarness({confirm: async () => false});
    let calls = 0;
    await harness.download({resource: "clientes", filters: {}, performDownload: async () => {calls++;}});
    assert.equal(calls, 0);
    assert.equal(harness.requests.length, 0);
    await assert.rejects(harness.download({resource: "clientes", filters: {}, performDownload: {}}), /invalid_catalog_download_action/);
    assert.equal(harness.requests.length, 0);
});

test("el helper conserva los parámetros ofrecidos aunque cambien mientras se confirma", async () => {
    const confirmation = deferred();
    const harness = downloadHarness({confirm: () => confirmation.promise});
    const filters = {filter_by: "name", word: "Ágata", status: "active", sort_by: "name", sort_direction: "desc"};
    const pending = harness.download({resource: "clientes", route: "/customers/export", filters, fileName: "clientes.xlsx"});
    filters.word = "otro";
    filters.status = "inactive";
    filters.sort_direction = "asc";
    confirmation.resolve(true);
    await pending;
    assert.deepEqual(harness.requests[0].data, {filter_by: "name", word: "Ágata", status: "active", sort_by: "name", sort_direction: "desc"});
    assert.match(harness.events[0].text, /«Ágata»/);
});

test("cancelar la exportación no inicia descarga, loader ni mensaje de éxito", async () => {
    const harness = downloadHarness({confirm: async () => false});
    await harness.download({resource: "productos", route: "/products/export", filters: {}, fileName: "productos.xlsx"});
    assert.equal(harness.requests.length, 0);
    assert.deepEqual(harness.events.map(event => event.kind), ["confirm"]);
});

test("una descarga rechazada o interrumpida cierra el loader sin anunciar un éxito falso", async () => {
    for(const reject of [false, true]) {
        const harness = downloadHarness({download: async () => {if(reject) throw new Error("network"); return {bool: false, code: 403};}});
        await harness.download({resource: "servicios", route: "/services/export", filters: {}, fileName: "servicios.xlsx"});
        assert.equal(harness.events.filter(event => event.kind === "close").length, 1);
        assert.equal(harness.events.filter(event => event.type === "success").length, 0);
        assert.equal(harness.events.filter(event => event.type === "error").length, reject ? 1 : 0, "Requests informa por sí mismo el rechazo HTTP");
    }
});

test("Clientes bloquea doble clic desde la confirmación y mantiene filtros aplicados y orden sin cursor", async () => {
    const confirmation = deferred();
    const harness = downloadHarness({confirm: () => confirmation.promise});
    const vm = customerHarness(harness.download);
    const pending = vm.downloadRecords();
    assert.equal(vm.isExporting, true);
    await vm.downloadRecords();
    assert.equal(harness.events.filter(event => event.kind === "confirm").length, 1);
    vm.entityList.appliedFilters.word = "cambió después";
    vm.entityList.appliedFilters.status = {code: "inactive"};
    vm.sortDirection = "asc";
    confirmation.resolve(true);
    await pending;
    assert.deepEqual(vm.exportStarts, [{filter_by: "name", word: "Ágata", status: "active", sort_by: "name", sort_direction: "desc"}]);
    assert.deepEqual(harness.requests, [], "la preparación no descarga JSON como si fuera un archivo");
    assert.deepEqual(harness.events.map(event => event.kind), ["confirm"]);
    assert.equal(harness.events[0].title, "Exportar clientes");
    assert.equal(harness.events[0].showConfirmIcon, false);
    assert.equal("scope" in harness.events[0], false);
    assert.match(harness.events[0].text, /Nombre: «Ágata»/);
    assert.match(harness.events[0].text, /Estado: Activo/);
    assert.match(harness.events[0].text, /Nombre Z–A/);
    assert.equal(vm.isExporting, false);
});

test("Clientes no exporta sin permiso ni mientras consulta y libera busy al cancelar o fallar", async () => {
    let calls = 0;
    const vm = customerHarness(async () => {calls++;});
    vm.customerActions.export = false;
    await vm.downloadRecords();
    vm.customerActions.export = true;
    vm.entityList.extras.loading = true;
    await vm.downloadRecords();
    assert.equal(calls, 0);
    assert.equal(vm.isExporting, false);
    vm.entityList.extras.loading = false;
    vm.hasActiveCustomerExport = true;
    await vm.downloadRecords();
    vm.hasActiveCustomerExport = false;
    vm.exportProgress.sessionExpired = true;
    await vm.downloadRecords();
    vm.exportProgress.sessionExpired = false;
    vm.exportProgress.forbidden = true;
    await vm.downloadRecords();
    assert.equal(calls, 0, "no crea otro trabajo activo ni permite una sesión o permiso revocados");
    const cancelled = customerHarness(downloadHarness({confirm: async () => false}).download);
    await cancelled.downloadRecords();
    assert.equal(cancelled.isExporting, false);
    const failure = new Error("confirm unavailable");
    const failed = customerHarness(async () => {throw failure;});
    await assert.rejects(failed.downloadRecords(), error => error === failure);
    assert.equal(failed.isExporting, false);
});

test("el resumen de exportación distingue todos, estado, búsqueda Unicode y orden aplicado", () => {
    const vm = customerHarness(async () => {});
    vm.entityList.appliedFilters = null;
    vm.sortDirection = "asc";
    assert.deepEqual(vm.customerExportScope, {label: "Todos los clientes", description: "El Excel incluye todos los clientes. Orden: Nombre A–Z."});
    vm.entityList.appliedFilters = {status: {code: "inactive"}};
    assert.equal(vm.customerExportScope.label, "Filtros aplicados");
    assert.match(vm.customerExportScope.description, /Estado: Inactivo/);
    assert.doesNotMatch(vm.customerExportScope.description, /listado completo|todos los clientes\./);
    vm.entityList.appliedFilters = {filter_by: {code: "all"}, word: "  李 😀  "};
    assert.equal(vm.customerExportScope.description, "El Excel incluye los clientes filtrados. Búsqueda: «李 😀». Orden: Nombre A–Z.");
});

test("Importar cliente personaliza título y acción sin cambiar plural, plantilla ni Productos", () => {
    const resolvedActionLabel = optionFunction(importSource, "computed", "resolvedActionLabel");
    assert.equal(resolvedActionLabel.call({resource: "clientes", actionLabel: "Importar cliente"}), "Importar cliente");
    assert.equal(resolvedActionLabel.call({resource: "productos", actionLabel: ""}), "Importar productos");
    assert.match(importSource, /:title="resolvedActionLabel"/);
    assert.match(importSource, /importing \? 'Importando ' \+ resource \+ '…' : resolvedActionLabel/);
    assert.match(customerSource, /resource="clientes" action-label="Importar cliente"/);
    const product = read("resources/js/System/Components/Catalogs/Products/ProductImportModal.vue");
    assert.match(product, /<FileImportModal/);
    assert.match(product, /warehouse_id/);
    assert.doesNotMatch(product, /action-label/);
});

test("la plantilla mantiene su ruta y nombre y no comparte la etiqueta singular con el loader", async () => {
    const events = [], calls = [];
    const downloadTemplate = optionFunction(importSource, "methods", "downloadTemplate", {
        Alerts: {loading: options => events.push(options), close: () => events.push({closed: true})},
        Requests: {download: async options => {calls.push(options); return {bool: true};}}
    });
    const vm = {busy: false, resource: "clientes", importRoute: "/customers/import", templateFileName: "plantilla_clientes.xlsx", actionLabel: "Importar cliente", downloadingTemplate: false};
    await downloadTemplate.call(vm);
    assert.deepEqual(calls, [{route: "/customers/import", fileName: "plantilla_clientes.xlsx", showAlert: true}]);
    assert.deepEqual(events, [{title: "Preparando la plantilla de clientes"}, {closed: true}]);
    assert.equal(vm.downloadingTemplate, false);
});
