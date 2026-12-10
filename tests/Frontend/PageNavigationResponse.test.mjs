import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";

test("Inicio consulta sus datos sin reutilizar la URL HTML", () => {
    const component = readFileSync(
        new URL("../../resources/js/System/Pages/Essentials/workspace/main.vue", import.meta.url),
        "utf8",
    );
    const routes = readFileSync(
        new URL("../../routes/System/Essentials/Workspace.php", import.meta.url),
        "utf8",
    );
    const controller = readFileSync(
        new URL("../../app/Http/Controllers/System/Essentials/WorkspaceController.php", import.meta.url),
        "utf8",
    );

    assert.match(component, /Requests\.get\(\{route: document\.getElementById\("app"\)\.dataset\.endpoint\}\)/);
    assert.doesNotMatch(component, /__json/);
    assert.match(routes, /Route::get\("data", \[WorkspaceController::class, "data"\]\)->name\("home\.data"\)/);
    assert.match(controller, /public function index\(\): View \{[\s\S]*?return view\(/);
    assert.match(controller, /public function data\([^)]*\): JsonResponse \{/);
    assert.doesNotMatch(controller, /index\([^)]*\): View\|JsonResponse|expectsJson\(\)[\s\S]*?return view\(/);
});
