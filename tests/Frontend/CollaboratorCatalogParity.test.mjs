import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

test("colaboradores reutiliza tabla, menú y modal con pestañas sin perder acceso y seguridad", () => {

    const source = readFileSync(new URL("../../resources/js/System/Pages/Organizations/users/main.vue", import.meta.url), "utf8");

    assert.equal(parse(source, {filename: "users/main.vue"}).errors.length, 0);
    assert.match(source, /<ResponsiveTable>\s*<table[^>]*class="[^"]*\bfg-table\b[^"]*\bfg-record-table\b[^"]*" role="table"/);
    assert.match(source, /fg-record-table__label" aria-hidden="true">Contacto/);
    assert.match(source, /class="fg-users-list__stack"/);
    assert.doesNotMatch(source, /br-users-profile-label/);
    assert.match(source, /fg-record-table__label" aria-hidden="true">Documento<\/span>\s*<div class="fg-record-table__value fg-record-codes">\s*<small v-if="record\.identity_document_type\?\.code \|\| record\.identity_document_type\?\.name"[^>]*><\/small>\s*<span>\{\{ record\.document_number \|\| '—' \}\}<\/span>/);
    assert.match(source, /edit: "Editar colaborador"/);
    assert.match(source, /changePassword: "Cambiar contraseña"/);
    assert.match(source, /accessHistory: "Historial de acceso"/);
    assert.match(source, /<TableActionsDropdown/);
    assert.match(source, /<li v-if="canEditCollaborator\(record.id\)">\s*<button[^>]+@click="openModal\(record\)"/);
    assert.match(source, /<li>\s*<button[^>]+@click="openPasswordModal\(record\)"/);
    assert.match(source, /<li>\s*<button[^>]+@click="openAuthenticationEvents\(record\)"/);
    assert.match(source, /@click="openPasswordModal\(record\)"/);
    assert.match(source, /@click="openAuthenticationEvents\(record\)"/);
    assert.match(source, /<FormModal/);
    assert.match(source, /<SectionNavigation/);
    assert.match(source, /label="Secciones del colaborador"/);
    assert.match(source, /<CatalogReferenceImportModal/);
    assert.match(source, /@download="downloadRecords"/);
    assert.match(source, /@import="openImportModal"/);
    assert.match(source, /title="HISTORIAL DE ACCESO"/);
    assert.match(source, /title="CAMBIAR CONTRASEÑA"/);
    assert.doesNotMatch(source, /br-entity-modal__eyebrow|br-entity-modal__subtitle/);
    assert.match(source, /id: "collaborator", label: "COLABORADOR"[\s\S]*id: "contact", label: "CONTACTO"[\s\S]*id: "access", label: "ACCESO"/);
    assert.match(source, /v-show="activeFormTab === 'access'"/);
    assert.match(source, /v-show="activeFormTab === 'collaborator'"/);
    assert.match(source, /v-show="activeFormTab === 'contact'"/);
    assert.match(source, /presentEntityErrors\(entityForms.errors, \{feedback\}\)/);
    assert.match(source, /:textBottomInfo="forms\[entity\]\.createUpdate\.errors\?\.branch_ids"/);
    assert.match(source, /:textBottomInfo="forms\[entity\]\.createUpdate\.errors\?\.cash_register_ids"/);
    assert.match(source, /:textBottomInfo="forms\[entity\]\.createUpdate\.errors\?\.warehouse_ids"/);
    assert.doesNotMatch(source, /branchesHint|cashRegistersHint|warehousesHint/);

});

test("Contacto muestra una sola vez cada dato y conserva los enlaces y estados vacíos", () => {
    const source = readFileSync(new URL("../../resources/js/System/Pages/Organizations/users/main.vue", import.meta.url), "utf8");
    const contact = source.match(/aria-hidden="true">Contacto<\/span>([\s\S]*?)<\/td>/)?.[1];

    assert.ok(contact);
    assert.match(contact, /<a v-if="isDefined\(record\.email\)" :href="`mailto:\$\{record\.email\}`"[^>]*v-text="record\.email"><\/a>\s*<span v-else[^>]*>Sin correo electrónico<\/span>/);
    assert.match(contact, /<a v-if="isDefined\(record\.phone_number\)" :href="`tel:\$\{record\.phone_number\}`"[^>]*v-text="record\.phone_number"><\/a>\s*<span v-else[^>]*>Sin celular<\/span>/);
    assert.equal(Array.from(contact.matchAll(/v-text="record\.(?:email|phone_number)"/g)).length, 2);
});

test("el editor de colaboradores requiere un actor conocido y permite editar únicamente otras cuentas", () => {
    const source = readFileSync(new URL("../../resources/js/System/Pages/Organizations/users/main.vue", import.meta.url), "utf8");
    const canEdit = source.match(/canEditCollaborator\(id\) \{([\s\S]*?)\n        \}/);
    assert.ok(canEdit);
    const check = new Function("id", canEdit[1]);
    assert.equal(check.call({options: {currentUserId: 12}}, "12"), false);
    assert.equal(check.call({options: {currentUserId: "12"}}, 13), true);
    assert.equal(check.call({options: {}}, 13), false);
    assert.match(source, /this\.options\.currentUserId\s*= response\.data\.config\.currentUserId/);
    assert.match(source, /openModal\(record = null\) \{\s*if\(this\.isDefined\(record\) && !this\.canEditCollaborator\(record\.id\)\) return/);
    assert.match(source, /async saveEntity\(\)[\s\S]*?if\(this\.isUpdate && !this\.canEditCollaborator\(entityForms\.data\.id\)\) return;\s*this\.isSaving = true/);
});
