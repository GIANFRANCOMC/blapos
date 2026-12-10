import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@babel/parser";
import {parse as parseSfc} from "@vue/compiler-sfc";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {tenantStatusLabel} from "../../resources/js/Platform/tenantStatus.js";
import {
    centralErrorContext, emptyErrorFilters, normalizeErrorFilters, errorEndpoint, errorLocationState, errorLocationUrl,
    resolvePlatformPage, ensureErrorResponse, isExpiredPlatformSession,
    errorQueryMessage, errorReferenceFrom, formatErrorDate, copyErrorReference
} from "../../resources/js/Platform/httpErrors.js";

const tenantA = {type: "tenant", id: "2945c2a1-a32c-459d-b586-dbdc5da8b759", label: "Cliente A", status: "active"};
const tenantB = {type: "tenant", id: "4c1d8dd1-cffe-4ab8-b393-3a1c77db81a7", label: "Cliente B", status: "suspended"};
const errorUuid = "ce18e8da-5305-4a88-920a-c61d0e22b512";
const row = {uuid: errorUuid, status: 500, occurred_at: "2026-12-01T17:00:00.123456Z", method: "GET", route_name: "sales.index", route_template: "sales"};
const list = context => ({data: [row], context, meta: {next_cursor: "opaque-next", previous_cursor: null, per_page: 25, has_more: true, timezone: "America/Lima"}});
const response = data => ({data, headers: {"content-type": "application/json"}});

function loadPageWith(api) {
    const source = readFileSync(new URL("../../resources/js/Platform/pages/HttpErrorIndex.vue", import.meta.url), "utf8");
    const script = parseSfc(source).descriptor.script.content;
    const component = parse(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const method = component.properties.find(node => node.key?.name === "methods").value.properties.find(node => node.key?.name === "loadPage");
    return new Function("api", "emptyMeta", "ensureErrorResponse", "isExpiredPlatformSession", "errorQueryMessage", "errorReferenceFrom", "platformServerErrors",
        `return async function(cursor = null, remember = true) ${script.slice(method.body.start, method.body.end)}`)(api,
        () => ({timezone: "America/Lima", previous_cursor: null, next_cursor: null}), ensureErrorResponse, isExpiredPlatformSession, errorQueryMessage, errorReferenceFrom, () => ({}));
}

test("navegar entre lista, detalle y errores usa el pathname sin restaurar un tenant inicial obsoleto", () => {
    const routes = {
        tenants: "https://platform.blapos.test/tenants",
        httpErrors: "https://platform.blapos.test/http-errors",
        legacyHttpErrors: "https://platform.blapos.test/httpErrors"
    };
    assert.deepEqual(resolvePlatformPage(`/tenants/${tenantA.id}`, routes), {section: "tenants", tenantId: tenantA.id});
    assert.deepEqual(resolvePlatformPage("/tenants", routes), {section: "tenants", tenantId: null});
    assert.deepEqual(resolvePlatformPage("/http-errors", routes), {section: "httpErrors", tenantId: null});
    assert.deepEqual(resolvePlatformPage("/httpErrors", routes), {section: "httpErrors", tenantId: null});
    assert.deepEqual(resolvePlatformPage("/tenants/%invalid", routes), {section: "tenants", tenantId: null});
});

test("el listado toma las URLs de consulta de la configuración de Platform", () => {
    const centralApi = "/api/http-errors";
    const tenantErrorApi = "/api/tenants/__tenant__/eventos";

    assert.equal(errorEndpoint(centralErrorContext(), centralApi, tenantErrorApi), centralApi);
    assert.equal(centralErrorContext().label, "Plataforma central");
    assert.equal(tenantStatusLabel("maintenance"), "Mantenimiento");
    assert.equal(tenantStatusLabel("pending"), "Estado desconocido");
    assert.equal(errorEndpoint(tenantA, centralApi, tenantErrorApi), `/api/tenants/${tenantA.id}/eventos`);
});

test("la referencia antigua no recibe un rango de fechas implícito al abrir su enlace", () => {
    const state = errorLocationState({search: `?tenant=${tenantA.id}&uuid=${errorUuid}`}, tenantA);
    assert.equal(state.context.id, tenantA.id);
    assert.equal(state.context.label, tenantA.label);
    assert.equal(state.filters.uuid, errorUuid);
    assert.equal(state.filters.date_from, "");
    assert.equal(state.filters.date_to, "");
    assert.equal(state.cursor, null);
    assert.deepEqual(emptyErrorFilters(), {uuid: "", code: "", date_from: "", date_to: "", per_page: 25});
});

test("Back y Forward conservan el contexto correcto sin heredar el nombre de otro tenant", () => {
    const state = errorLocationState({search: `?tenant=${tenantB.id}&cursor=previous`, state: {httpErrorContext: tenantA}}, tenantA);
    assert.equal(state.context.id, tenantB.id);
    assert.equal(state.context.label, tenantB.id);
    assert.equal(state.cursor, "previous");
    assert.deepEqual(errorLocationState({search: "", state: {httpErrorContext: tenantA}}, tenantA).context, centralErrorContext());
});

test("un enlace con UUID de tenant en mayúsculas conserva su identidad canónica y acepta el contexto del servidor", () => {
    const state = errorLocationState({search: `?tenant=${tenantA.id.toUpperCase()}`}, tenantA);
    assert.equal(state.context.id, tenantA.id);
    assert.equal(state.context.label, tenantA.label);
    assert.equal(ensureErrorResponse(response(list(tenantA)), "list", state.context).context.id, tenantA.id);
});

test("la URL de cursor conserva filtros aplicados, codifica el token y no modifica el borrador", () => {
    const draft = {uuid: ` ${errorUuid.toUpperCase()} `, code: " 503 ", date_from: "2026-11-01", date_to: "2026-12-01", per_page: 50};
    const applied = normalizeErrorFilters(draft);
    const target = errorLocationUrl("https://platform.blapos.test/http-errors", tenantA, applied, "opaque+/=token");
    const url = new URL(target, "https://platform.blapos.test");
    assert.equal(url.pathname, "/http-errors");
    assert.equal(url.searchParams.get("tenant"), tenantA.id);
    assert.equal(url.searchParams.get("uuid"), errorUuid);
    assert.equal(url.searchParams.get("code"), "503");
    assert.equal(url.searchParams.get("date_from"), "2026-11-01");
    assert.equal(url.searchParams.get("date_to"), "2026-12-01");
    assert.equal(url.searchParams.get("per_page"), "50");
    assert.equal(url.searchParams.get("cursor"), "opaque+/=token");
    assert.equal(draft.uuid, ` ${errorUuid.toUpperCase()} `);
    assert.equal(new URL(errorLocationUrl("/http-errors", centralErrorContext(), emptyErrorFilters()), "https://platform.blapos.test").search, "");
});

test("las URLs restauran el orden ascendente y conservan las referencias anteriores con el orden predeterminado", () => {
    const olderFirst = {code: "503", sort_direction: "asc"};
    const link = errorLocationUrl("/http-errors", tenantA, olderFirst, "older-first-cursor");
    const url = new URL(link, "https://platform.blapos.test");
    assert.equal(url.searchParams.get("sort_direction"), "asc");
    assert.deepEqual(errorLocationState(url).filters, {...emptyErrorFilters(), ...olderFirst});
    assert.equal(errorLocationState(url).cursor, "older-first-cursor");
    assert.equal(errorLocationUrl("/http-errors", centralErrorContext(), {sort_direction: "desc"}), "/http-errors");
    assert.deepEqual(normalizeErrorFilters({sort_direction: "unknown"}), emptyErrorFilters());
});

test("cambiar de origen o desmontar invalida cualquier respuesta anterior", () => {
    const request = createLatestRequest();
    const first = request.start();
    const second = request.start();
    assert.equal(first.signal.aborted, true);
    assert.equal(first.current(), false);
    assert.equal(second.current(), true);
    request.cancel();
    assert.equal(second.signal.aborted, true);
    assert.equal(second.current(), false);
});

test("una consulta anterior no cambia los resultados ni el indicador del nuevo origen", async () => {
    const requests = [];
    const fixture = {context: tenantA, appliedFilters: {code: "500"}, endpoint: "/api/tenants/a/http-errors", pageRequest: createLatestRequest()};
    const loadPage = loadPageWith({get: (url, options) => new Promise(resolve => requests.push({url, ...options, resolve}))});
    const previous = loadPage.call(fixture, "previous", false);
    fixture.context = tenantB;
    fixture.endpoint = "/api/tenants/b/http-errors";
    const current = loadPage.call(fixture, null, false);
    assert.equal(requests[0].signal.aborted, true);
    assert.deepEqual(requests[1].params, {code: "500", cursor: undefined});

    requests[0].resolve(response(list(tenantA)));
    await previous;
    assert.deepEqual(fixture.rows, []);
    assert.equal(fixture.context, tenantB);
    assert.equal(fixture.loading, true);

    requests[1].resolve(response(list(tenantB)));
    await current;
    assert.deepEqual(fixture.rows, [row]);
    assert.equal(fixture.meta.next_cursor, "opaque-next");
    assert.equal(fixture.loading, false);
});

test("una lista vacía válida sigue siendo distinguible de un payload ausente o de otro contexto", () => {
    const payload = list(tenantA);
    payload.data = [];
    assert.deepEqual(ensureErrorResponse(response(payload), "list", tenantA).data, []);
    assert.throws(() => ensureErrorResponse(response({}), "list", tenantA), {code: "PLATFORM_RESPONSE_INVALID"});
    assert.throws(() => ensureErrorResponse(response(list(tenantB)), "list", tenantA), {code: "PLATFORM_RESPONSE_INVALID"});
    assert.throws(() => ensureErrorResponse(response(list({...tenantA, id: [tenantA.id]})), "list", tenantA), {code: "PLATFORM_RESPONSE_INVALID"});
    assert.throws(() => ensureErrorResponse(response({...list(tenantA), meta: {}}), "list", tenantA), {code: "PLATFORM_RESPONSE_INVALID"});
});

test("un redirect HTML200 a login se reconoce como sesión expirada y nunca como cero errores", () => {
    const redirected = {data: "<!doctype html><html>Login</html>", headers: {"content-type": "text/html"}, request: {responseURL: "https://platform.blapos.test/login"}};
    assert.throws(() => ensureErrorResponse(redirected, "list", tenantA), error => isExpiredPlatformSession(error));
    assert.throws(() => ensureErrorResponse(redirected, "detail", tenantA, errorUuid), error => isExpiredPlatformSession(error));
    assert.throws(() => ensureErrorResponse(redirected, "options"), error => isExpiredPlatformSession(error));
    assert.throws(() => ensureErrorResponse(response("wrong JSON scalar"), "list", tenantA), {code: "PLATFORM_RESPONSE_INVALID"});
});

test("el detalle exige el UUID solicitado y el mismo origen, aunque otro origen devuelva una fila válida", () => {
    const detail = {data: {...row, exception_class: null, source_file: null, source_line: null}, context: tenantA};
    assert.equal(ensureErrorResponse(response(detail), "detail", tenantA, errorUuid).data.uuid, errorUuid);
    assert.throws(() => ensureErrorResponse(response({...detail, context: tenantB}), "detail", tenantA, errorUuid), {code: "PLATFORM_RESPONSE_INVALID"});
    assert.throws(() => ensureErrorResponse(response(detail), "detail", tenantA, tenantB.id), {code: "PLATFORM_RESPONSE_INVALID"});
});

test("las opciones remotas conservan sólo identidad, etiqueta y cursor, validando su estructura", () => {
    const payload = {data: [{id: tenantA.id, label: tenantA.label, status: tenantA.status}], meta: {next_cursor: "next", has_more: true}};
    assert.equal(ensureErrorResponse(response(payload), "options").data[0].id, tenantA.id);
    assert.throws(() => ensureErrorResponse(response({data: null}), "options"), {code: "PLATFORM_RESPONSE_INVALID"});
    assert.throws(() => ensureErrorResponse(response({...payload, data: [{id: "unsafe", label: "wrong"}]}), "options"), {code: "PLATFORM_RESPONSE_INVALID"});
});

test("los fallos de origen usan español contextual sin mostrar SQL y conservan sólo UUID técnico válido", () => {
    const error = {response: {status: 503, data: {message: "SQLSTATE SELECT private_column", error_id: errorUuid}}};
    assert.equal(errorQueryMessage(error), "No pudimos consultar este origen. Inténtalo nuevamente.");
    assert.equal(errorReferenceFrom(error), errorUuid);
    assert.doesNotMatch(errorQueryMessage(error), /SQLSTATE|SELECT|Server Error/);
    assert.equal(errorReferenceFrom({response: {data: {error_id: "arbitrary"}}}), null);
    assert.match(errorQueryMessage({response: {status: 422, data: {errors: {cursor: ["invalid"]}}}}), /primera página/);
});

test("la fecha UTC con microsegundos se muestra en Lima sin reinterpretar la hora local", () => {
    const formatted = formatErrorDate("2026-12-01T17:00:00.123456Z");
    assert.equal(formatted.date, "01/12/2026");
    assert.equal(formatted.time, "12:00:00");
    assert.deepEqual(formatErrorDate(null), {date: "Sin fecha", time: ""});
});

test("copiar confirma escritura real, selecciona cuando se deniega y tolera una selección no disponible", async () => {
    let copied;
    assert.deepEqual(await copyErrorReference(errorUuid, null, {writeText: async value => { copied = value; }}), {copied: true, selected: false});
    assert.equal(copied, errorUuid);
    let selected = false;
    const reference = {focus() {}, ownerDocument: {defaultView: {getSelection: () => ({removeAllRanges() {}, addRange() { selected = true; }})}, createRange: () => ({selectNodeContents() {}})}};
    assert.deepEqual(await copyErrorReference(errorUuid, reference, {writeText: async () => { throw new Error("denied"); }}), {copied: false, selected: true});
    assert.equal(selected, true);
    assert.deepEqual(await copyErrorReference(errorUuid, {focus() { throw new Error("unmounted"); }}, null), {copied: false, selected: false});
});
