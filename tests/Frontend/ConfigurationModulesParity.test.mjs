import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("sucursales usa tabla y agrupa auditoría en acciones", () => {
    const source = read("resources/js/System/Pages/Organizations/branches/main.vue");
    const modal = read("resources/js/System/Components/Generics/FormModal.vue");

    assert.equal(parse(source, {filename: "branches/main.vue"}).errors.length, 0);
    assert.match(source, /<ResponsiveTable>\s*<table[^>]*class="[^"]*\bfg-table\b[^"]*\bfg-record-table\b[^"]*" role="table"/);
    assert.match(source, /fg-record-table__label" aria-hidden="true">Ubicación/);
    assert.match(source, /fg-record-table__label" aria-hidden="true">Código interno<\/span>\s*<div class="fg-record-table__value">\s*<span class="fg-copy-value">/);
    assert.doesNotMatch(source, /fg-entity-identifier__label[^>]*>Cód\. interno/);
    assert.match(source, /<CopyButton v-if="record\.internal_code" :value="record\.internal_code" label="Código interno"\/>/);
    assert.match(source, /<TableActionsDropdown/);
    assert.match(source, /#secondaryActions/);
    assert.match(source, /Auditoría de series/);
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
