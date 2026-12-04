import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {MODULE, CUSTOMER_FORM_TABS} from "../../resources/js/System/Pages/Customers/customers/customerForm.js";

test("clientes comparte tabla, acciones y modales del catálogo sin perder carnet ni huella", () => {

    const read = file => readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/" + file, import.meta.url), "utf8");
    const source = read("main.vue");
    const table = read("CustomerDirectoryTable.vue");
    const profile = read("CustomerProfile.vue");

    assert.equal(parse(source, {filename: "customers/main.vue"}).errors.length, 0);
    for (const file of ["CustomerDirectoryTable.vue", "CustomerFilters.vue", "CustomerProfile.vue"]) {
        assert.equal(parse(read(file), {filename: file}).errors.length, 0);
    }
    assert.match(table, /<ResponsiveTable/);
    assert.match(table, /class="fg-table fg-customer-table fg-entity-table--directory fg-record-table" role="table"/);
    assert.match(table, /<TableActionsDropdown/);
    assert.match(table, /Editar cliente/);
    assert.match(table, /actions\.update/);
    assert.doesNotMatch(source, /br-entity-person__avatar/);
    assert.doesNotMatch(source + table + profile, /CopyButton|<Breadcrumb/);
    assert.match(table, /record\.email/);
    assert.match(table, /record\.phone_number/);
    assert.match(source, /<ActionsDropdown v-if="customerActions\.import \|\| customerActions\.export" type="button" text="Acciones"/);
    assert.match(source, /<li v-if="customerActions\.import"><button[^>]*class="fg-menu__item"[^>]*@click="openImportModal">Importar cliente<\/button>/);
    assert.match(source, /<li v-if="customerActions\.export"><button[^>]*class="fg-menu__item"[^>]*@click="downloadRecords">Exportar clientes<\/button>/);
    assert.match(profile, /record\.emergency_contact_name/);
    assert.match(profile, /record\.medical_notes/);
    assert.match(source, /@view="openCustomerProfile"/);
    assert.doesNotMatch(source, /@carnet=|@history=|@notifications=/);
    assert.doesNotMatch(table, /Ver historial|Ver notificaciones|Visualizar carnet/);
    assert.match(source, /@fingerprint="openRegisterBiometricModal"/);
    assert.match(source, /<FormModal/);
    assert.match(source, /<CustomerSectionNavigation/);
    assert.match(source, /modal-class="fg-modal--editor fg-customer-editor"/);
    assert.match(source, /<div v-else class="fg-editor">\s*<CustomerSectionNavigation/);
    assert.match(source, /<form\b[^>]*class="fg-editor__panel"/);
    assert.match(source, /:has-errors="tabHasErrors"/);
    assert.match(source, /v-show="activeFormTab === 'client'"/);
    assert.doesNotMatch(source, /v-show="activeFormTab === 'contact'"/);
    assert.match(source, /v-show="activeFormTab === 'emergency'"/);
    assert.match(source, /await beginFormValidation\(/);
    assert.match(source, /await this\.revealCustomerValidationErrors\(feedback\)/);
    assert.match(source, /<FileImportModal/);
    assert.doesNotMatch(source, /CatalogReferenceImportModal|internalCodeImportHelp/);
    assert.match(source, /instructions="Usa dni o ruc y conserva el documento como texto\./);
    assert.match(source, /upload-title="2\. Selecciona el archivo"/);
    assert.match(source, /:import-route="routeActions\.import" @imported="listEntity\(\)"/);
    assert.match(source, /@click="downloadRecords"/);
    assert.match(source, /@click="openImportModal"/);
    assert.match(source, /<template v-if="showCustomerPagination" #footer>[\s\S]*?<CursorPaginator/);
    assert.match(source, /<RecordListSection :title="customerListTitle" class="fg-customer-directory__list">/);
    assert.match(source, /class="fg-list-order" label="Ordenado por"/);
    assert.doesNotMatch(source, /Directorio de clientes|singular="cliente en esta página"|:count="entityList/);
    assert.doesNotMatch(source, /records\.total|current_page|\?page=/);

    const sharedPath = "../../resources/js/System/Components/Generics/FileImportModal.vue";
    const sharedSource = readFileSync(new URL(sharedPath, import.meta.url), "utf8");
    const shared = parse(sharedSource, {filename: sharedPath});
    assert.equal(shared.errors.length, 0);
    const sharedOptions = new Function("FormModal", "Alerts", "Requests", shared.descriptor.script.content.replace(/^import .*;\r?$/gm, "").replace("export default", "return"))({}, {}, {});
    assert.equal(sharedOptions.props.uploadTitle.default, "2. Selecciona el archivo y su almacén", "el texto vigente sigue siendo el valor predeterminado para stock");
    assert.match(sharedSource, /class="fg-section-title">\{\{ uploadTitle \}\}<\/h3>/);
    const product = readFileSync(new URL("../../resources/js/System/Components/Catalogs/Products/ProductImportModal.vue", import.meta.url), "utf8");
    assert.equal(parse(product).errors.length, 0);
    assert.match(product, /<FileImportModal/);
    assert.match(product, /:required-fields="\{warehouse_id: 'Selecciona el almacén para el stock inicial\.'\}"/);
    assert.doesNotMatch(product, /upload-title|uploadTitle/, "productos conserva el título y selección de almacén predeterminados");

});

test("el formulario compacto conserva cada campo, su pestaña de errores y páginas de diez", () => {
    assert.equal(MODULE.config.perPage, 10);
    assert.deepEqual(CUSTOMER_FORM_TABS.map(tab => [tab.id, tab.label]), [["client", "Cliente"], ["emergency", "Adicional"]]);
    const fields = CUSTOMER_FORM_TABS.flatMap(tab => tab.fields);
    for (const field of Object.keys(MODULE.formFields)) {
        assert.equal(fields.filter(name => name === field).length, 1, field + " tiene una única pestaña de validación");
    }
    const source = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/main.vue", import.meta.url), "utf8");
    for (const field of Object.keys(MODULE.formFields)) assert.ok(source.includes('v-model="entityForms.data.' + field + '"'), field + " conserva su control");
    assert.ok(CUSTOMER_FORM_TABS[0].fields.includes("email"));
    assert.ok(CUSTOMER_FORM_TABS[1].fields.includes("medical_notes"));
    assert.doesNotMatch(source, /pageSize|per-page|perPageOptions/);
});
