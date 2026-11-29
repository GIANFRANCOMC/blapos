import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";

const readSharedSkeleton = () => readFileSync(new URL("../../resources/css/Shared/skeleton.css", import.meta.url), "utf8");

test("Inicio muestra un skeleton mientras espera y permite reintentar una consulta fallida", () => {
    const workspace = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/main.vue", import.meta.url), "utf8");

    assert.match(workspace, /<WorkspaceSkeleton v-if="loading" :show-favorites="Boolean\(favoritesSettingsUrl\)"\/>/);
    assert.match(workspace, /requestWorkspace\(\) \{\s*return Requests\.get\(/);
    assert.match(workspace, /async loadWorkspace\(\) \{[\s\S]*?await this\.requestWorkspace\(\)[\s\S]*?finally \{[\s\S]*?this\.loading = false/);
    assert.match(workspace, /role="alert">\{\{ loadError \}\}[\s\S]*?@click="loadWorkspace">Reintentar/);
});

test("el skeleton conserva el orden de Inicio y respeta el movimiento reducido", () => {
    const skeleton = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/WorkspaceSkeleton.vue", import.meta.url), "utf8");
    const entry = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/main.js", import.meta.url), "utf8");

    assert.match(skeleton, /role="status" aria-live="polite"[\s\S]*?Cargando Inicio/);
    assert.match(skeleton, /fg-workspace__welcome[\s\S]*?fg-workspace__layout[\s\S]*?fg-workspace__main[\s\S]*?fg-workspace__aside[\s\S]*?fg-workspace__company-disclosure/);
    assert.match(skeleton, /v-for="index in 6"/);
    assert.match(skeleton, /v-if="showFavorites" class="fg-workspace__favorites"/);
    assert.match(readSharedSkeleton(), /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(entry, /workspace\/skeleton\.css/);
});
