import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

test("servicios en curso conserva sus acciones y distingue su interfaz de restaurante", () => {

    const source = readFileSync(new URL("../../resources/js/System/Pages/Operations/service_operations/main.vue", import.meta.url), "utf8");
    const styles = readFileSync(new URL("../../resources/css/System/fg/sales.css", import.meta.url), "utf8");

    assert.equal(parse(source, {filename: "service_operations/main.vue"}).errors.length, 0);
    assert.match(source, /fg-service-page--sessions/);
    assert.match(source, /navbarItem\("menu-parent-operations", \{addClass: "open"\}\)/);
    assert.match(source, /class="fg-service-list"/);
    assert.match(source, /class="fg-service-list__table fg-table fg-record-table"/);
    assert.match(source, /<TableActionsDropdown/);
    assert.match(source, /<StatusBadge :status="session.status"/);
    assert.match(source, /<CopyButton v-if="session\.reference" :value="session\.reference"/);
    assert.match(source, /<AppTabs[\s\S]*variant="descriptive"/);
    assert.doesNotMatch(source, /\bbr-/);
    assert.match(source, /<FormModal[\s\S]*modal-id="fgServiceSessionModal"/);
    assert.doesNotMatch(source, /config\.forms/);
    assert.match(source, /v-if="isRestaurant && selectedSession.status !== 'canceled'" class="fg-badge" :class="preparationStatusClass/);
    assert.match(source, /<StatusBadge v-else :status="item.status"/);
    assert.match(source, /v-if="canEditSession" class="fg-service-add-item"/);
    assert.match(styles, /\.fg-service-toolbar--sessions/);
    assert.match(styles, /\.fg-service-report-grid/);
    assert.match(styles, /\.fg-service-detail__content[^}]*overflow: auto/);
    assert.match(styles, /\.fg-service-detail__header\s*\{[^}]*grid-template-columns: minmax\(0, 1fr\) auto/);
    assert.match(source, /<Teleport to="body">\s*<div v-if="selectedSession" class="fg-service-detail-backdrop"/);
    assert.match(source, /<InputText v-model="operationForm.note" title="Motivo o nota" v-bind="systemFieldAttrs\('serviceReassign', 'note'\)"[^>]*:text-bottom-info="operationErrors.note \|\| operationErrors.reason"/);
    assert.match(source, /<FgButton v-if="canEditSession && selectedSession.status === 'in_progress'"[^>]*@click="changeSessionStatus\('complete'\)">Finalizar sin venta/);
    assert.match(source, /@click="changePreparationStatus\(item, nextPreparationAction\(item\).status\)"/);

});
