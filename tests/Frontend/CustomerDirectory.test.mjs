import assert from "node:assert/strict";
import test from "node:test";
import {createLatestRequest} from "../../resources/js/System/Helpers/LatestRequest.js";
import {customerFilters, customerSort, customerQueryError, fetchCustomerPage, fetchCustomerDetail} from "../../resources/js/System/Pages/Customers/customers/customerDirectory.js";

test("una consulta reemplazada o cerrada no publica datos ni detiene el loader nuevo", () => {
    const requests = createLatestRequest();
    const first = requests.start();
    assert.equal(first.current(), true);
    const second = requests.start();
    assert.equal(first.signal.aborted, true);
    assert.equal(first.current(), false);
    requests.finish(first);
    assert.equal(second.current(), true);
    requests.cancel();
    assert.equal(second.signal.aborted, true);
    assert.equal(second.current(), false);
    const third = requests.start();
    requests.finish(third);
    assert.equal(third.current(), false);
});

test("el cursor sólo aporta su token: filtros y ruta pertenecen a la consulta actual", async () => {
    const signal = new AbortController().signal;
    let observed;
    const transport = {get: async (route, options) => {observed = {route, ...options}; return {data: {pagination_type: "cursor", data: [{id: 3}]}};}};
    const page = await fetchCustomerPage({route: "/customers/list", link: "https://other.invalid/customers/list?cursor=opaque&word=old&status=inactive&page=999", filters: {filter_by: {code: "name"}, word: "  Ana  ", status: {code: "active"}}}, signal, transport);
    assert.equal(observed.route, "/customers/list");
    assert.deepEqual(observed.params, {filter_by: "name", word: "Ana", status: "active", sort_by: "name", sort_direction: "asc", pagination: "cursor", per_page: 10, cursor: "opaque"});
    assert.equal(observed.signal, signal);
    assert.equal(observed.headers.Accept, "application/json");
    assert.equal(page.data[0].id, 3);
});

test("el orden actual acompaña al cursor y a los filtros sin aceptar el orden de un enlace anterior", async () => {
    let observed;
    const transport = {get: async (route, options) => {observed = options.params; return {data: {pagination_type: "cursor", data: []}};}};
    await fetchCustomerPage({route: "/customers/list", link: "/customers/list?cursor=previous&sort_by=email&sort_direction=asc&word=old", filters: {word: "Ana", status: {code: "active"}}, sortDirection: "desc"}, undefined, transport);
    assert.deepEqual(observed, {filter_by: "all", word: "Ana", status: "active", sort_by: "name", sort_direction: "desc", pagination: "cursor", per_page: 10, cursor: "previous"});
    assert.deepEqual(customerSort(), {sort_by: "name", sort_direction: "asc"});
    assert.deepEqual(customerSort("invalid"), customerSort());
});

test("una redirección HTML de sesión no se convierte en un directorio vacío", async () => {
    await assert.rejects(fetchCustomerPage({route: "/customers/list"}, undefined, {get: async () => ({data: "<!DOCTYPE html><html>login</html>"})}), error => error.code === "SESSION_EXPIRED");
    await assert.rejects(fetchCustomerPage({route: "/customers/list"}, undefined, {get: async () => ({data: {data: []}})}), /La página de clientes no es válida/);
});

test("el detalle exige la identidad solicitada y el sobre de éxito antes de poblar una ficha", async () => {
    let url;
    const transport = {get: async route => {url = route; return {data: {bool: true, data: {customer: {id: 8, name: "Ana", medical_notes: "Dato de la ficha"}}}};}};
    assert.equal((await fetchCustomerDetail("/customers", "8", undefined, transport)).name, "Ana");
    assert.equal(url, "/customers/8");
    await assert.rejects(fetchCustomerDetail("/customers", 9, undefined, transport), /El detalle del cliente no es válido/);
    await assert.rejects(fetchCustomerDetail("/customers", 8, undefined, {get: async () => ({data: {bool: false, data: {customer: {id: 8}}}})}), /El detalle del cliente no es válido/);
});

test("los errores usan mensajes seguros para sesión, permisos, retención y origen", () => {
    assert.match(customerQueryError({response: {status: 403, data: {message: "SQL private"}}}), /No tienes permiso/);
    assert.match(customerQueryError({response: {status: 404}}), /ya no está disponible/);
    assert.match(customerQueryError({response: {status: 422}}), /Vuelve al inicio/);
    assert.match(customerQueryError({code: "SESSION_EXPIRED"}), /Tu sesión terminó/);
    assert.match(customerQueryError({code: "ECONNABORTED"}), /tardó demasiado/);
    assert.doesNotMatch(customerQueryError({response: {status: 500, data: {message: "SQL password"}}}), /SQL|password/);
    assert.deepEqual(customerFilters({}), {filter_by: "all", word: "", status: ""});
    assert.deepEqual(customerFilters(null), customerFilters({}), "el título puede renderizar antes de aplicar la primera consulta");
});
