import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("sucursales reutiliza el panel de filtros, la tabla, el estado, el cursor y el modal FG", () => {
    const source = read("resources/js/System/Pages/Organizations/branches/main.vue");
    const modal = read("resources/js/System/Components/Generics/FormModal.vue");
    const cashRegisters = read("resources/js/System/Pages/Organizations/branches/BranchCashRegistersModal.vue");
    const tables = read("resources/js/System/Pages/Organizations/branches/BranchRestaurantLayoutModal.vue");

    assert.equal(parse(source, {filename: "branches/main.vue"}).errors.length, 0);
    assert.match(source, /<ResponsiveTable>\s*<table[^>]*class="[^"]*\bfg-table\b[^"]*\bfg-record-table\b[^"]*" role="table"/);
    assert.match(source, /fg-record-table__label" aria-hidden="true">Ubicación/);
    assert.match(source, /fg-record-table__label" aria-hidden="true">Código interno<\/span>\s*<span class="fg-record-table__value fg-branches-list__primary" v-text="record\.internal_code/);
    assert.doesNotMatch(source, /fg-entity-identifier__label[^>]*>Cód\. interno/);
    assert.doesNotMatch(source, /<CopyButton|class="fg-copy-value"|class="fg-entity-code"/);
    assert.match(source, /v-text="record\.telephone \|\| record\.email \|\| 'Sin contacto'"/);
    assert.match(cashRegisters, /<CopyButton v-if="record\.code" type="button" :value="record\.code"/);
    assert.match(tables, /<CopyButton type="button" :value="table\.code"/);
    assert.match(source, /<TableActionsDropdown/);
    assert.match(source, /<section class="fg-filters fg-catalog-filters fg-catalog-filters--status" role="search"/);
    assert.match(source, /v-model="entityList\.filters\.status" :options="statusFilterOptions"/);
    assert.match(source, /<FgFilterActions[^>]*@search="handleSearch" @clear="clearBranchFilters"/);
    assert.match(source, /<CursorPaginator[^>]*@navigate="listEntity" @reset="resetListCursor"/);
    assert.doesNotMatch(source, /seriesAudit|Auditoría de series|#secondaryActions/);
    assert.doesNotMatch(read("resources/js/System/Helpers/Requests.js"), /seriesAudit|series\/audit/);
    assert.match(source, /<FormModal/);
    assert.match(modal, /fg-modal__header/);
    assert.match(modal, /fg-modal__footer/);
    assert.doesNotMatch(source, /br-config-scope-grid|card-list-custom|br-branch-audit-toolbar/);
});

test("empresa, colaboradores y perfiles mantienen acciones y estilos compartidos", () => {
    const company = read("resources/js/System/Pages/Organizations/companies/main.vue");
    const users = read("resources/js/System/Pages/Organizations/users/main.vue");
    const roles = read("resources/js/System/Pages/Organizations/roles/main.vue");

    assert.match(company, /save: "Guardar información"/);
    assert.doesNotMatch(company, /fa-solid fa-floppy-disk/);
    assert.match(users, /<span v-text="record.email"/);
    assert.match(users, /<span v-text="record.phone_number"/);
    assert.match(users, /<SectionNavigation/);
    assert.match(roles, /<TableActionsDropdown/);
    assert.match(roles, /<StatusBadge/);
    assert.doesNotMatch(roles, /br-roles__modal-help/);
});

test("modales y botones distinguen guardar una entidad de crear y editar", () => {
    const modal = read("resources/js/System/Components/Generics/FormModal.vue");
    const buttons = read("resources/css/Shared/components.css");
    const roles = read("resources/js/System/Pages/Organizations/roles/main.vue");
    const product = read("resources/js/System/Components/Catalogs/Products/productFormConfig.js");

    assert.match(modal, /resolvedSubmitButtonText/);
    assert.match(modal, /(?:AGREGAR\|EDITAR\|CREAR\|REGISTRAR)/);
    assert.match(buttons, /\.fg-button--edit \{[^}]*background: var\(--fg-warning\);[^}]*color: var\(--fg-on-warning\)/);
    assert.match(buttons, /\.fg-button \{[^}]*background: var\(--fg-primary\)/);
    assert.doesNotMatch(roles, /fg-button--edit/);
    assert.match(roles, /Guardar perfil de acceso/);
    assert.match(product, /save: "Guardar producto"/);
});
