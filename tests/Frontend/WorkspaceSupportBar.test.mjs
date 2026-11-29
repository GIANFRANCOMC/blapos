import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";

test("la ayuda de Inicio está dentro de la ficha y ofrece solo los canales configurados", () => {
    const view = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/main.vue", import.meta.url), "utf8");
    const company = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/CompanyCard.vue", import.meta.url), "utf8");
    const styles = readFileSync(new URL("../../resources/css/System/fg/modules/workspace.css", import.meta.url), "utf8");

    assert.match(company, /<details[^>]*>[\s\S]*?<section v-if="hasSupport"[^>]+aria-labelledby="workspace-support-title"[\s\S]*?<\/details>/);
    assert.match(company, /Boolean\(this\.support\.email \|\| this\.support\.phone_href\)/);
    assert.match(company, /<h3 id="workspace-support-title">Ayuda de Blapos<\/h3>/);
    assert.match(company, /v-if="support\.email"[^>]+mailto:.*support\.email/);
    assert.match(company, /v-if="support\.phone_href"[^>]+tel:.*support\.phone_href/);
    assert.match(company, /fg-workspace__support-links[\s\S]*?Escríbenos[\s\S]*?Llámanos/);
    assert.ok(view.indexOf('class="fg-workspace__main"') < view.indexOf('class="fg-workspace__aside"'));
    assert.doesNotMatch(view, /workspace-support-title/);
    assert.match(styles, /container: fg-workspace \/ inline-size/);
    assert.match(styles, /@container fg-workspace \(max-width: 38rem\)/);
});
