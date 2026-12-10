import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {forProduct, fromLevels, stockStatusLabels} from "../../resources/js/Shared/StockStatus.js";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("Estado del stock filtra el control de stock antes de paginar en ambos ámbitos", () => {
    const page = read("resources/js/System/Pages/Warehouses/inventory/inventoryPresentation.js");
    const state = read("resources/js/System/Pages/Warehouses/inventory/inventoryState.js");
    const controller = read("app/Http/Controllers/System/Warehouses/StockManagementController.php");
    const service = read("app/Services/System/Warehouses/StockManagement/StockManagementService.php");
    const exportClass = read("app/Exports/System/Warehouses/InventoryReportExport.php");
    const layout = read("resources/views/system/layouts/app.blade.php");

    assert.match(page, /key: "stockSituation", label: "Estado del stock", options: "stockSituations"/);
    assert.match(state, /\{code: "", label: "Todos los estados"\}/);
    assert.match(state, /Object\.entries\(StockStatus\.stockStatusLabels\(\)\)/);
    assert.match(layout, /window\.systemStockStatusLabels = .*Js::from\(.*StockStatus::labels\(\)\)[\s\S]*?@vite\(/);
    assert.match(state, /product_search: productSearch,\s*situation/);
    assert.doesNotMatch(state, /"filters\.stockSituation"\(\)|refreshStockAdvancedFilters/);
    assert.match(state, /if\(this\.activeView === "stock"\) \{\s*filters\.situation = applied\.stockSituation\?\.code \|\| "";/);
    assert.match(controller, /getPaginatedList\([\s\S]*?input\("situation", ""\)/);
    assert.match(controller, /getPaginatedConsolidatedStock\([\s\S]*?input\("situation", ""\)/);
    assert.match(service, /SystemListPagination::paginate\(self::applyStockFilters\([\s\S]*?applySituationFilter\(self::stockQuery\([\s\S]*?\), \$perPage\)/);
    assert.match(service, /SystemListPagination::paginate\(self::applyStockFilters\([\s\S]*?applySituationFilter\([\s\S]*?self::consolidatedStockQuery\([\s\S]*?\), \$perPage\)/);
    assert.match(service, /"empty" => \$query->whereRaw\("\{\$stock\} <= 0"\)/);
    assert.match(service, /"low" => \$query->whereRaw\("\{\$stock\} > 0 AND \{\$stock\} <= \{\$minimum\}"\)/);
    assert.match(service, /"healthy" => \$query->whereRaw\("\{\$stock\} > 0 AND \{\$stock\} > \{\$minimum\}"\)/);
    assert.match(exportClass, /getConsolidatedStock\([\s\S]*?"situation"[\s\S]*?getStockReport\([\s\S]*?"situation"/);
    assert.match(exportClass, /"Estado del stock"/);
    assert.match(exportClass, /StockStatus::fromLevels\(\$stock, \$minimum\)/);
});

test("los estados leen las etiquetas de System y priorizan el stock agotado", t => {
    const previousWindow = globalThis.window;
    const labels = {empty: "Sin existencias", low: "Reponer", healthy: "Disponible"};
    globalThis.window = {...previousWindow, systemStockStatusLabels: labels};
    t.after(() => {
        if(previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
    });

    assert.deepEqual(stockStatusLabels(), labels);
    assert.equal(fromLevels(0, 0), "empty");
    assert.equal(fromLevels("-0.001", "5"), "empty");
    assert.equal(fromLevels("1.001", "1.001"), "low");
    assert.equal(fromLevels("1.002", "1.001"), "healthy");
    assert.equal(forProduct(0, false), "empty");
    assert.equal(forProduct(12, true), "low");
    assert.equal(forProduct(12, false), "healthy");
});
