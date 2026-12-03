import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";

const source = readFileSync(new URL("../../resources/js/System/Helpers/Constants.js", import.meta.url), "utf8");
const declaration = parse(source, {sourceType: "module"}).program.body
    .flatMap(node => node.type === "ExportNamedDeclaration" ? node.declaration?.declarations || [] : [])
    .find(node => node.id.name === "requestRoute");
const originFor = new Function("window", `return ${source.slice(declaration.init.start, declaration.init.end)};`);

test("las solicitudes permanecen en el origen del tenant, incluido protocolo y puerto", () => {
    for(const address of [
        "http://alpha.localhost:57751/customers", "http://beta.localhost:57751/customers",
        "https://alpha.blapos.test/customers", "https://alpha.blapos.test:8443/customers",
        "http://alpha.blapos.test:8080/customers"
    ]) {
        const location = new URL(address);
        assert.equal(originFor({location}), location.origin);
        assert.equal(new URL("/customers/import", originFor({location})).origin, location.origin);
        assert.equal(new URL("/customers/export", originFor({location})).origin, location.origin);
    }
    assert.notEqual(originFor({location: new URL("http://alpha.localhost:57751")}), originFor({location: new URL("http://beta.localhost:57751")}));
});
