import assert from "node:assert/strict";
import {existsSync, readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";

const file = path => new URL(`../../${path}`, import.meta.url);
const read = path => readFileSync(file(path), "utf8");

test("Loader y Swal conservan carga animada accesible sin GIF", () => {

 const loader=read("resources/js/System/Components/Loader.vue"),alerts=read("resources/js/System/Helpers/Alerts.js");
 assert.match(loader,/fa-solid fa-circle-notch/);
 assert.match(alerts,/fg-swal__loading[\s\S]*?feedbackIconHtml\("loading", true\)/);
 assert.match(alerts,/role="status" aria-live="polite" aria-busy="true"/);
 assert.doesNotMatch(alerts,/loader\.gif|loading\.gif/);

});

test("el loader conserva la devolución de foco por defecto y permite que el formulario controle su recuperación", () => {
    const source = read("resources/js/System/Helpers/Alerts.js");
    const functions = new Set(["buildSwalLoadingHtml", "resolveSwalLoadingTitle", "swals", "loading"]);
    const declarations = parse(source, {sourceType: "module"}).program.body
        .map(node => node.type === "ExportNamedDeclaration" ? node.declaration : node)
        .filter(node => node?.type === "FunctionDeclaration" && functions.has(node.id.name))
        .map(node => source.slice(node.start, node.end)).join("\n");
    const calls = [];
    let closed = 0;
    const Swal = {fire: options => calls.push(options), close: () => closed++};
    const {swals, loading} = new Function("Swal", "document", "feedbackIconHtml", "SWAL_INSTANT_TRANSITION",
        `${declarations}\nreturn {swals, loading};`)(Swal, {body: {}}, () => "", {});

    swals({show: true});
    swals({show: true, returnFocus: false});
    loading();
    loading({message: "Guardando cliente", returnFocus: false});
    assert.deepEqual(calls.map(options => options.returnFocus), [true, false, true, false]);
    assert.ok(calls.every(options => options.showConfirmButton === false && options.allowOutsideClick === false));
    swals({show: false});
    assert.equal(closed, 1);
    assert.equal(calls.length, 4);
    const lifecycle = {willOpen() {}, didOpen() {}, didDestroy() {}};
    swals({formValidation: true, returnFocus: false, ...lifecycle});
    assert.equal(calls[4].formValidation, true);
    for(const hook of Object.keys(lifecycle)) assert.equal(calls[4][hook], lifecycle[hook]);
    assert.equal(Object.hasOwn(calls[0], "formValidation"), false, "los loaders heredados mantienen su contexto");
});
