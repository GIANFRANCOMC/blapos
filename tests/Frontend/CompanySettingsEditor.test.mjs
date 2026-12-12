import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {brandingFileIssue, buildCompanyFormData, changedCompanyFields, documentNumberIssue} from "../../resources/js/System/Pages/Organizations/companies/companyEditor.js";

test("Mi empresa envía los campos opcionales modificados y distingue un campo borrado", () => {
    const data = {
        id: 10, identity_document_type: {code: 1}, document_number: " 20777777777 ", legal_name: " Empresa ", commercial_name: "Marca",
        status: "active", description: "Conservar en el servidor", token_api_misc: "conservar", facebook: "  ", instagram: "https://example.test/red"
    };
    const fields = changedCompanyFields(data, {facebook: "https://example.test/antiguo", instagram: data.instagram});
    assert.deepEqual(fields, {
        identity_document_type_id: 1, document_number: "20777777777", legal_name: "Empresa", commercial_name: "Marca",
        status: "active", facebook: ""
    });
    const request = buildCompanyFormData(fields, {});
    assert.equal(request.get("facebook"), "");
    assert.equal(request.has("instagram"), false);
    assert.equal(request.has("token_api_misc"), false);
});

test("Mi empresa valida los límites del tipo de documento y la configuración de imágenes", () => {
    const bounds = {min: 8, max: 8};
    assert.equal(documentNumberIssue(" 12345678 ", bounds), null);
    assert.match(documentNumberIssue("1234567", bounds), /8 dígitos/);
    assert.match(documentNumberIssue("123456789", bounds), /8 dígitos/);
    assert.match(documentNumberIssue("1234567a", bounds), /solo números/);

    const config = {extensions: ["png", "jpg", "jpeg"], maxSizeKb: 2};
    assert.equal(brandingFileIssue({name: "fondo.PNG", size: 2048}, config), null);
    assert.match(brandingFileIssue({name: "fondo.png", size: 2049}, config), /2 KB/);
    assert.match(brandingFileIssue({name: "fondo.gif", size: 1024}, config), /PNG, JPG o JPEG/);
    assert.match(brandingFileIssue({name: "png", size: 1024}, config), /PNG, JPG o JPEG/);
});

test("la vista de consulta no ofrece guardar ni cambiar marcas", () => {
    const page = readFileSync(new URL("../../resources/js/System/Pages/Organizations/companies/main.vue", import.meta.url), "utf8");
    assert.match(page, /v-if="canUpdate" class="fg-company-settings__footer"/);
    assert.match(page, /<FgField v-if="canUpdate" :input-id="item\.inputId"/);
    assert.match(page, /:readonly="!canUpdate"/);
    assert.match(page, /if\(!this\.canUpdate \|\| this\.busy \|\| !this\.entityForms\.data\.id\) return/);
});

test("Mi empresa muestra solo el texto Buscar en la cabecera del documento", () => {
    const page = readFileSync(new URL("../../resources/js/System/Pages/Organizations/companies/main.vue", import.meta.url), "utf8");
    const documentField = page.match(/<InputText\b[^>]*data-validation-field="document_number"[^>]*>[\s\S]*?<\/InputText>/)?.[0];

    assert.ok(documentField);
    assert.match(documentField, /<template v-if="canUpdate && isDocumentTypeSearchable" #default>\s*<button class="fg-link" type="button"[^>]*:disabled="busy"[^>]*@click="searchDocumentNumber">Buscar<\/button>/);
});
