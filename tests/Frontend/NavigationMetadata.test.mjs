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
    assert.ok(worlds.some(line => line.includes('"slug" => "sc_configuration"') && line.includes('"dom_label" => "Gestión empresarial"')));
    assert.ok(worlds.every(line => !line.includes('"slug" => "sc_people"')));
    assert.ok(worlds.every(line => !line.includes('"dom_id" => "menu-parent-analytics"')));
    assert.ok(groups.every(line => !line.includes('"label" => "Personal"') && !line.includes('"label" => "Mi cuenta"')));
    assert.ok(groups.every(line => !line.includes('"id" => 19')));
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

test("Gestión empresarial separa sus accesos por tarea y conserva el orden de cada grupo", () => {
    const catalog = readFileSync(new URL("../../database/seeders/SystemNavigationSeeder.php", import.meta.url), "utf8");
    const groups = [...catalog.matchAll(/\["id" => (\d+), "section_id" => 7, "code" => "[^"]+", "label" => "([^"]+)", [^\n]*"order" => (\d+)\]/g)]
        .map(([, id, label, order]) => ({id: Number(id), label, order: Number(order)}))
        .sort((first, second) => first.order - second.order);
    const items = [...catalog.matchAll(/\["id" => \d+, "section_id" => 7, "menu_group_id" => (\d+), "order" => (\d+), [^\n]*"dom_route" => "([^"]+)"/g)]
        .map(([, groupId, order, route]) => ({groupId: Number(groupId), order: Number(order), route}))
        .sort((first, second) => first.order - second.order);

    assert.deepEqual(groups.map(({id, label}) => [id, label]), [
        [24, "Analítica"],
        [21, "Empresa y equipo"],
        [34, "Acceso y configuración"],
    ]);
    assert.deepEqual(groups.map(group => items.filter(item => item.groupId === group.id).map(item => item.route)), [
        ["dashboard.index", "analytics.commercial_performance.index", "analytics.stock_turnover_replenishment.index", "reports.index"],
        ["users.index", "branches.index", "companies.index"],
        ["roles.index", "master_data.index", "biometric_devices.index"],
    ]);
});
