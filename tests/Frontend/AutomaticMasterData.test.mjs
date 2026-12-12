import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {parse as parseScript} from "@babel/parser";
import {cursorRequest, emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {settingValueLabel} from "../../resources/js/System/Pages/General/master_data/masterDataPresentation.js";

const masterSource = () => readFileSync(new URL("../../resources/js/System/Pages/General/master_data/main.vue", import.meta.url), "utf8");

function masterMethod(name, variables = {}) {
    const script = parse(masterSource()).descriptor.script.content;
    const module = parseScript(script, {sourceType: "module"}).program.body.find(node => node.type === "ExportDefaultDeclaration").declaration;
    const methods = module.properties.find(node => node.key.name === "methods").value.properties;
    const node = methods.find(method => method.key.name === name);
    const params = node.params.map(param => script.slice(param.start, param.end)).join(",");
    return new Function(...Object.keys(variables), `return ${node.async ? "async " : ""}function(${params})${script.slice(node.body.start, node.body.end)}`)(...Object.values(variables));
}

test("maestros automáticos es de solo lectura y clientes condiciona Registrar huella", () => {

    const masters = masterSource();
    const table = readFileSync(new URL("../../resources/js/System/Pages/General/master_data/MasterDataTable.vue", import.meta.url), "utf8");
    const customers = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/main.vue", import.meta.url), "utf8");
    const directory = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/CustomerDirectoryTable.vue", import.meta.url), "utf8");
    const styles = readFileSync(new URL("../../resources/css/System/Pages/General/master_data/skeleton.css", import.meta.url), "utf8");

    assert.equal(parse(masters, {filename: "master_data/main.vue"}).errors.length, 0);
    assert.equal(parse(customers, {filename: "customers/main.vue"}).errors.length, 0);
    assert.equal(parse(directory, {filename: "customers/CustomerDirectoryTable.vue"}).errors.length, 0);
    assert.match(masters, /code: "automatic"/);
    assert.match(masters, /editableResource\(\) \{\s*return this\.selectedResourceCode !== "automatic"/);
    assert.match(masters, /<FormModal v-if="editableResource && \(actions\.create \|\| actions\.update\)"/);
    assert.match(masters, /<MasterDataTable[^>]*:can-edit="canEditRecords"/);
    assert.match(table, /props\.canEdit && props\.resourceCode !== "automatic"/);
    assert.match(table, /<td v-if="showActions"[^>]*>[\s\S]*?<TableActionsDropdown[^>]*>[\s\S]*?<button[^>]*>Editar<\/button>/);
    assert.match(table, /<RecordListStateRow[^>]*:column-count="showActions \? 4 : 3"/);
    assert.match(masters, /<FgFilterActions[^>]+@search="applySearch" @clear="clearFilters"/);
    assert.match(masters, /<CursorPaginator[^>]+@navigate="loadRecords" @reset="resetListCursor"/);
    assert.match(masters, /<AppTabs[^>]*class="fg-master-data__tabs"[^>]*:tabs="resourceTabs"[^>]*orientation="horizontal"/);
    assert.match(masters, /@update:modelValue="selectResource"/);
    assert.match(masters, /role="tabpanel"/);
    assert.doesNotMatch(masters, /<aside class="br-master-data__resources">/);
    assert.match(styles, /\.fg-master-data__tabs \.fg-tabs__list \{[^}]*flex-direction: row;[^}]*max-inline-size: 100%;[^}]*overflow-x: auto;/);
    assert.match(styles, /\.fg-master-data__tabs \.fg-tabs__item \{[^}]*flex: 0 0 auto;[^}]*inline-size: auto;/);
    assert.match(customers, /:can-register-fingerprint="canRegisterCustomerFingerprint"/);
    assert.match(directory, /<li v-if="canRegisterFingerprint">/);
    assert.match(customers, /this\.customerActions\.registerBiometricFingerprint && this\.automaticSettings\.customer_fingerprint_registration === true/);
    assert.match(customers, /this\.automaticSettings\.customer_fingerprint_registration === true/);

});

test("Maestros internos conserva los filtros aplicados al ordenar y navegar", async () => {
    const requests = [];
    const Requests = {valid: () => true, async get(query) {
        requests.push(query);
        return {data: {data: query.data.pagination ? emptyCursorPagination() : []}};
    }};
    const all = {code: ""};
    let focusCount = 0;
    const model = {
        selectedResourceCode: "company-settings", searchTerm: "  inventario  ", statusFilter: {code: "inactive"},
        sortDirection: "asc", listSequence: 0,
        resourceRoute() {return "/master-data/" + this.selectedResourceCode;},
        $refs: {directorySearch: {focus() {focusCount++;}}},
        applySearch: masterMethod("applySearch"),
        loadRecords: masterMethod("loadRecords", {Requests, emptyCursorPagination, cursorRequest, Alerts: {tooltips() {}}}),
    };
    await model.applySearch();
    model.statusFilter = {code: "active"};
    await masterMethod("changeSort").call(model, "desc");
    await model.loadRecords("/master-data/company-settings?cursor=opaque&status=active");
    await masterMethod("resetListCursor").call(model);
    await masterMethod("clearFilters", {ALL_STATUSES: all}).call(model);
    assert.deepEqual(requests.map(({data}) => [data.word, data.status, data.sort_direction, data.cursor, data.per_page]), [
        ["inventario", "inactive", "asc", undefined, 10],
        ["inventario", "inactive", "desc", undefined, 10],
        ["inventario", "inactive", "desc", "opaque", 10],
        ["inventario", "inactive", "desc", undefined, 10],
        [undefined, undefined, "desc", undefined, 10],
    ]);
    assert.equal(focusCount, 2);
    assert.equal(model.listFailed, false);
});

test("Maestros internos presenta los booleanos en español y conserva su valor original", () => {
    const label = settingValueLabel;
    const setting = {value_type: "boolean", value: "false"};
    assert.equal(label(setting), "No");
    assert.equal(setting.value, "false");
    assert.equal(label({...setting, value: "true"}), "Sí");
    assert.equal(label({...setting, value: true}), "Sí");
    assert.equal(label({...setting, value: 0}), "No");
    assert.equal(label({...setting, value: null}), "Sin valor");
    assert.equal(label({value_type: "string", value: "false"}), "false");
});
