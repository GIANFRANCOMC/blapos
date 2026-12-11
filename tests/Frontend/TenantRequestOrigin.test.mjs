import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import {execFileSync} from "node:child_process";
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
        assert.equal(new URL("/customers/exports", originFor({location})).origin, location.origin);
    }
    assert.notEqual(originFor({location: new URL("http://alpha.localhost:57751")}), originFor({location: new URL("http://beta.localhost:57751")}));
});

test("Guest importa su helper real y conserva origen, puerto y empresa en consultas públicas", () => {
    const helperUrl = new URL("../../resources/js/Guest/Helpers/Requests.js", import.meta.url).href;
    // Constants captures the page origin at module initialization, as in a new browser page.
    const program = `
        import assert from "node:assert/strict";
        import axios from "axios";
        const location = new URL(process.argv[1]);
        const companyPath = location.pathname.split("/").slice(0, 2).join("/");
        const complaintsPath = companyPath + "/book-complaints";
        globalThis.window = {location, guestRoutes: {book_complaints: {
            initParams: complaintsPath + "/init-params",
            status: complaintsPath + "/status/__tracking_code__"
        }}};
        const Requests = await import(process.argv[2]);
        const {routes} = Requests.config({entity: "book_complaints"});
        const expectedBase = location.origin + complaintsPath;
        assert.equal(Requests.route(), location.origin);
        assert.equal(Requests.config({entity: "book_complaints", onlyBase: true}), location.origin);
        assert.equal(routes.initParams, expectedBase + "/init-params");
        assert.equal(routes.status, expectedBase + "/status/__tracking_code__");
        const seen = [];
        axios.defaults.adapter = async config => {
            seen.push({url: config.url, params: config.params});
            return {data: {bool: true, data: {}}, status: 200, statusText: "OK", headers: {}, config};
        };
        assert.equal((await Requests.get({route: routes.initParams})).bool, true);
        assert.equal((await Requests.get({route: routes.status.replace("__tracking_code__", "QANOEXISTE12")})).bool, true);
        assert.deepEqual(seen.map(request => request.url), [expectedBase + "/init-params", expectedBase + "/status/QANOEXISTE12"]);
        assert.ok(seen.every(request => new URL(request.url).origin === location.origin));
    `;
    for(const address of [
        "http://alpha.localhost:57763/tests/book-complaints",
        "http://beta.localhost:57763/empresa-beta/book-complaints",
        "http://alpha.blapos.test/tests/book-complaints",
        "https://alpha.blapos.test/tests/book-complaints",
        "https://beta.blapos.test:8443/empresa-beta/book-complaints"
    ]) {
        assert.doesNotThrow(() => execFileSync(process.execPath, ["--input-type=module", "--eval", program, address, helperUrl], {encoding: "utf8"}), address);
    }
});
