import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {validateExportFile} from "../../resources/js/System/Helpers/ExportFile.js";
import {requestErrorMessage} from "../../resources/js/Shared/RequestError.js";

const xlsxMime = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";
const xlsx = () => new Blob([Uint8Array.of(0x50, 0x4b, 0x03, 0x04, 0x14)], {type: xlsxMime});
const csv = () => new Blob(["\uFEFFNombre,Fecha\nDemo,2026-12-07"], {type: "text/csv;charset=utf-8"});
const pdf = () => new Blob(["%PDF-1.7\n"], {type: "application/pdf"});

test("el transporte distingue las respuestas de Excel, CSV y PDF", async () => {
    await validateExportFile(xlsx(), "Excel");
    await validateExportFile(xlsx(), "Excel", "application/zip");
    await validateExportFile(csv(), "CSV");
    await validateExportFile(pdf(), "PDF");

    for(const [blob, format] of [
        [new Blob(["<!doctype html><title>Login</title>"], {type: "text/html"}), "Excel"],
        [new Blob(['{"bool":false}'], {type: xlsxMime}), "Excel"],
        [new Blob([], {type: xlsxMime}), "Excel"],
        [new Blob(["<!DOCTYPE html>"], {type: "text/csv"}), "CSV"],
        [new Blob([" \n"], {type: "text/csv"}), "CSV"],
        [xlsx(), "CSV"],
        [new Blob(["Sin acceso"], {type: "application/pdf"}), "PDF"]
    ]) {
        await assert.rejects(validateExportFile(blob, format), {message: `No se recibió un archivo ${format} válido. Vuelve a intentar la descarga.`});
    }
});

function downloadHarness(get) {
    const source = readFileSync(new URL("../../resources/js/System/Helpers/Requests.js", import.meta.url), "utf8");
    const functions = ["download", "downloadExport", "resolveDownloadFileName", "resolveBlobErrorMessage"];
    const script = parse(source, {sourceType: "module"}).program.body
        .map(node => node.declaration || node)
        .filter(node => functions.includes(node.id?.name))
        .map(node => source.slice(node.start, node.end)).join("\n");
    const events = [];
    const alerts = {
        loading: () => events.push("loading"), close: () => events.push("close"), tooltips() {},
        toastrs: ({type}) => events.push(type), showExportReady: ({format}) => events.push(`ready:${format}`)
    };
    const anchor = {click: () => events.push("download"), remove() {}};
    const browser = {URL: {createObjectURL: () => "blob:result", revokeObjectURL() {}}};
    const document = {createElement: () => anchor, body: {appendChild() {}}};
    const run = new Function("axios", "Alerts", "window", "document", "validateExportFile", "requestErrorMessage", script + "\nreturn downloadExport;")(
        {get}, alerts, browser, document, validateExportFile, requestErrorMessage
    );
    return {run, events};
}

test("el diálogo espera el archivo, el inicio de la descarga y el cierre de la carga", async () => {
    let finishResponse;
    const {run, events} = downloadHarness(() => new Promise(resolve => {finishResponse = resolve;}));
    const pending = run({route: "/inventory/export", fileName: "inventario.xlsx"});
    assert.deepEqual(events, ["loading"]);
    finishResponse({data: xlsx(), headers: {"content-type": xlsxMime}});
    assert.equal((await pending).bool, true);
    assert.deepEqual(events, ["loading", "download", "close", "ready:Excel"]);
});

test("una página HTML con HTTP 200 cierra la carga y muestra error sin descargar el contenido", async () => {
    const {run, events} = downloadHarness(async () => ({data: new Blob(["<html>Iniciar sesión</html>"], {type: "text/html"})}));
    const result = await run({route: "/reports/users", fileName: "usuarios.xlsx"});
    assert.equal(result.bool, false);
    assert.equal(result.data.msg, "No se recibió un archivo Excel válido. Vuelve a intentar la descarga.");
    assert.deepEqual(events, ["loading", "error", "close"]);
});

test("la descarga conserva el error público del servidor y localiza los fallos de conexión", async () => {
    const message = "Reduce el intervalo del reporte.";
    const response = {status: 422, data: new Blob([JSON.stringify({message})])};
    const networkError = new Error("Network Error");

    for(const [error, expected] of [[{response}, message], [networkError, "No fue posible descargar el archivo."]]) {
        const {run, events} = downloadHarness(async () => {throw error;});
        assert.deepEqual(await run({route: "/inventory/export"}), {bool: false, data: {msg: expected}, code: error.response?.status});
        assert.deepEqual(events, ["loading", "error", "close"]);
    }
});
