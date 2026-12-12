import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";

test("descripciones de mundos e iconos de grupos provienen del catálogo de navegación", () => {

    const migration = readFileSync(new URL("../../database/migrations/2026_12_10_000000_create_blapos_schema.php", import.meta.url), "utf8");
    const seeder = readFileSync(new URL("../../database/seeders/SystemNavigationSeeder.php", import.meta.url), "utf8");
    const service = readFileSync(new URL("../../app/Services/System/Organizations/Companies/CompanySectionService.php", import.meta.url), "utf8");
    const layout = readFileSync(new URL("../../resources/views/system/layouts/app.blade.php", import.meta.url), "utf8");

    assert.match(migration, /Schema::create\("sections"[\s\S]*?\$table->string\("description", 120\)->nullable\(\)/);
    assert.match(migration, /Schema::create\("menu_groups"[\s\S]*?\$table->string\("dom_icon", 255\)->default\(""\)/);
    const worlds = seeder.match(/"sections" => \[([\s\S]*?)\n            \],/)?.[1]?.split("\n").filter(line => line.includes('"menu_category_id" =>')) ?? [];
    const groups = seeder.match(/"groups" => \[([\s\S]*?)\n            \],/)?.[1]?.split("\n").filter(line => line.includes('"section_id" =>')) ?? [];
    assert.equal(worlds.length, 6);
    assert.ok(worlds.every(line => !line.includes('"slug" => "sc_cash"') && !line.includes('"dom_id" => "menu-parent-cash"')));
    assert.ok(worlds.some(line => line.includes('"dom_label" => "Operaciones y clientes"')));
    assert.ok(worlds.some(line => line.includes('"dom_label" => "Mi negocio"')));
    assert.ok(worlds.every(line => !line.includes('"slug" => "sc_people"')));
    assert.ok(worlds.every(line => !line.includes('"dom_id" => "menu-parent-analytics"')));
    assert.ok(groups.some(line => line.includes('"section_id" => 7') && line.includes('"label" => "Analítica"')));
    assert.ok(groups.every(line => !line.includes('"label" => "Personal"') && !line.includes('"label" => "Mi cuenta"')));
    assert.ok(groups.some(line => line.includes('"id" => 21') && line.includes('"section_id" => 7') && line.includes('"label" => "Configuración del negocio"')));
    assert.ok(groups.every(line => !line.includes('"id" => 19')));
    const devices = seeder.split("\n").find(line => line.includes('"dom_route" => "biometric_devices.index"'));
    assert.match(devices ?? "", /"id" => 63, "section_id" => 7, "menu_group_id" => 21, "order" => 6/);
    assert.ok(worlds.some(line => line.includes('"dom_id" => "menu-parent-inventory"') && line.includes('"dom_label" => "Inventario y catálogo"')));
    assert.ok(worlds.every(line => !line.includes('"dom_id" => "menu-parent-items"')));
    assert.ok(worlds.every(line => /"description" => "[^"]+"/.test(line)));
    assert.ok(groups.length > 0);
    assert.ok(groups.every(line => /"dom_icon" => "fa-(?:solid|regular) fa-[a-z-]+"/.test(line)));
    assert.match(service, /"dom_icon",\s*"description",/);
    assert.match(service, /subSections\.menuGroup:id,section_id,slug,name,dom_icon,order,status/);
    assert.doesNotMatch(layout, /\{\{ \$section->description \}\}/);
    assert.doesNotMatch(layout, /\{\{ \$menuGroup->dom_icon \}\}/);
    assert.doesNotMatch(layout, /\$section->slug === "sc_workspace"\) \$section->dom_icon/);

});
