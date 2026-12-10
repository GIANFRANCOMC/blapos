import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("sucursales reutiliza la modal y separa alta y edición en tres pestañas", () => {
    const source = read("resources/js/System/Pages/Organizations/branches/main.vue");
    const parsed = parse(source);

    assert.equal(parsed.errors.length, 0);
    assert.match(source, /<FormModal[\s\S]*?:title="isUpdate \? 'Editar sucursal' : 'Agregar sucursal'"/);
    assert.match(source, /<SectionNavigation[\s\S]*?v-model="activeFormTab"[\s\S]*?controls-prefix="branch"[\s\S]*?label="Secciones de la sucursal"/);
    assert.match(read("resources/js/Shared/SectionNavigation.vue"), /<AppTabs\b[^>]*orientation="vertical"/);

    for(const [id, fields] of [
        ["general", ["internal_code", "name", "capacity", "status"]],
        ["location", ["address", "reference", "map_url"]],
        ["contact", ["telephone", "email"]]
    ]) {
        assert.match(source, new RegExp(`\\{id: "${id}"[^\\n]*fields: \\[${fields.map(field => `"${field}"`).join(", ")}\\]\\}`));
        const panel = source.match(new RegExp(`<section v-show="activeFormTab === '${id}'" id="branch-tab-${id}"[^>]*role="tabpanel" aria-labelledby="branch-tab-trigger-${id}"[^>]*>([\\s\\S]*?)<\\/section>`));
        assert.ok(panel, `Falta el panel de la pestaña ${id}`);
        for(const field of fields) assert.match(panel[1], new RegExp(`data-validation-field="${field}"`));
    }

    assert.match(source, /this\.activeFormTab = FORM_TABS\[0\]\.id/);
    assert.match(source, /await this\.presentEntityErrors\(entityForms\.errors, \{feedback\}\)/);
    assert.match(source, /mixins: \[EntityFormFeedback/);
});

test("el aforo conserva el campo capacity y aparece también en el reporte", () => {
    const page = read("resources/js/System/Pages/Organizations/branches/main.vue");
    const skeleton = read("resources/js/System/Components/Catalogs/catalogColumns.js");
    const report = read("app/Http/Controllers/System/Essentials/ReportController.php");
    const exportFile = read("app/Exports/BranchExport.php");
    const branchRequest = read("app/Http/Requests/System/Organizations/Branches/BranchRequest.php");

    assert.match(page, /<th\b(?=[^>]*class="text-center")(?=[^>]*scope="col")[^>]*>Aforo<\/th>/);
    assert.match(page, /capacity: "Aforo"/);
    assert.match(page, /v-model="forms\[entity\]\.createUpdate\.data\.capacity"/);
    const pair = page.match(/<div class="fg-grid fg-branch-editor__capacity-status">([\s\S]*?)<\/div>/);
    assert.ok(pair);
    assert.match(pair[1], /data-validation-field="capacity"[\s\S]*data-validation-field="status"/);
    assert.match(pair[1], /errors\?\.capacity/);
    assert.match(pair[1], /errors\?\.status/);
    assert.match(page, /\.fg-grid\.fg-branch-editor__capacity-status\s*\{\s*grid-template-columns: repeat\(2, minmax\(0, 1fr\)\)/);
    assert.doesNotMatch(page, />Capacidad<|capacity: "Capacidad"/);
    assert.match(skeleton, /title: "Aforo"/);
    assert.match(report, /\$record->aforo = \$branch->capacity;/);
    assert.match(exportFile, /"AFORO"/);
    assert.match(branchRequest, /"capacity" => "aforo"/);
});
