import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";

test("Inicio conserva la identidad de la empresa y muestra sus datos como texto", () => {
    const view = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/main.vue", import.meta.url), "utf8");
    const card = readFileSync(new URL("../../resources/js/System/Pages/Essentials/workspace/CompanyCard.vue", import.meta.url), "utf8");
    const controller = readFileSync(new URL("../../app/Http/Controllers/System/Essentials/WorkspaceController.php", import.meta.url), "utf8");
    const companyCardData = readFileSync(new URL("../../app/Services/System/Organizations/Companies/CompanyCardDataService.php", import.meta.url), "utf8");
    const resolver = readFileSync(new URL("../../app/Services/System/Organizations/Companies/CompanyLogomarkService.php", import.meta.url), "utf8");

    assert.match(view, /<CompanyCard :company="company" :support="support"\/>/);
    assert.match(card, /<img v-if="company\.logomark_url" :src="company\.logomark_url" alt="">/);
    assert.match(card, /<span class="fg-workspace__company-document-number">\{\{ company\.document_number \}\}<\/span>/);
    assert.match(card, /<details v-if="details\.length \|\| hasSupport"[^>]*>[\s\S]*?<summary>[\s\S]*?<dl v-if="details\.length"/);
    assert.match(card, /<span class="fg-workspace__company-text">\{\{ detail\.value \}\}<\/span>/);
    assert.match(card, /\.filter\(detail => String\(detail\.value \?\? ""\)\.trim\(\)\)/);
    assert.doesNotMatch(view + card, /\bCopyButton\b|fg-copy-/);
    assert.match(controller, /\$this->companyCardDataService->current\(\)/);
    assert.match(companyCardData, /\$this->companyContext->get\(\)/);
    assert.match(companyCardData, /\$this->logomarkService->url\(\$company->logomark\)/);
    assert.match(resolver, /assets->img->logomark/);
});
