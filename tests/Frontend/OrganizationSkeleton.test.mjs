import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";

const readSharedSkeleton = () => readFileSync(new URL("../../resources/css/Shared/skeleton.css", import.meta.url), "utf8");
import {parse} from "@vue/compiler-sfc";

const read = path => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("Mi empresa conserva pestañas, formulario y botón durante la carga inicial", () => {
    const page = read("resources/js/System/Pages/Organizations/companies/main.vue");
    const skeleton = read("resources/js/System/Pages/Organizations/companies/CompanySettingsSkeleton.vue");
    const styles = read("resources/css/System/Pages/Organizations/companies/skeleton.css");
    const entry = read("resources/js/System/Pages/Organizations/companies/main.js");

    assert.equal(parse(page, {filename: "companies/main.vue"}).errors.length, 0);
    assert.equal(parse(skeleton, {filename: "CompanySettingsSkeleton.vue"}).errors.length, 0);
    assert.match(page, /<CompanySettingsSkeleton v-if="initialLoading"\/>[\s\S]*?<main v-else class="fg-company-settings fg-entity-modal--tabbed">/);
    assert.match(page, /await this\.initParams\(\)[\s\S]*?finally \{[\s\S]*?this\.initialLoading = false[\s\S]*?await this\.initOthers\(\)/);
    assert.match(skeleton, /role="status" aria-live="polite" aria-label="Cargando empresa"/);
    assert.match(skeleton, /v-for="index in 3"[\s\S]*?v-for="index in 6"[\s\S]*?fg-company-settings__footer/);
    assert.match(readSharedSkeleton(), /height: var\(--fg-control-height, 36px\)/);
    assert.match(styles, /height: var\(--fg-control-height\)/);
    assert.match(readSharedSkeleton(), /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(entry, /Organizations\/companies\/skeleton\.css/);
});

test("Sucursales y Usuarios muestran su tabla esqueleto hasta terminar initParams", () => {
    const skeleton = read("resources/js/System/Components/Catalogs/CatalogListSkeleton.vue");

    for(const [route, label] of [["branches", "sucursales"], ["users", "colaboradores"]]) {
        const page = read(`resources/js/System/Pages/Organizations/${route}/main.vue`);
        const entry = read(`resources/js/System/Pages/Organizations/${route}/main.js`);

        const {descriptor, errors} = parse(page, {filename: `${route}/main.vue`});
        assert.equal(errors.length, 0, route);
        const statusField = route === "branches" ? " show-order show-status" : " show-status";
        assert.ok(page.includes(`<CatalogListSkeleton v-if="initialLoading" kind="${route}" label="${label}"${statusField}/>`), route);
        const transition = descriptor.template.ast.children.find(node => node.tag === "InitialLoadTransition");
        const branches = transition.children.filter(node => node.type === 1);
        assert.deepEqual(branches.map(node => node.tag), ["CatalogListSkeleton", "main"], route);
        assert.ok(branches[1].props.some(prop => prop.type === 7 && prop.name === "else"), route);
        assert.match(page, /await this\.initParams\(\)[\s\S]*?finally \{[\s\S]*?this\.initialLoading = false[\s\S]*?await this\.listEntity\(\{\}\)/, route);
        assert.match(page, /this\.\$nextTick\(\(\) => Alerts\.tooltips\(\{\}\)\)/, route);
        assert.match(page, /<tr class="fg-table__state" v-if="entityList\.extras\.loading"[^>]*>[\s\S]*?<FgListLoading label="Buscando [^"]+"\/>/, route);
        assert.doesNotMatch(page, /Alerts\.swals\(\{type: "initParams"\}\)/, route);
        assert.doesNotMatch(entry, /catalog-list-skeleton\.css/, route);
        const columns = readFileSync(new URL("../../resources/js/System/Components/Catalogs/catalogColumns.js", import.meta.url), "utf8");
        assert.match(columns, new RegExp(`${route}: \\[`, "m"));
    }

    assert.match(skeleton, /class="fg-table fg-record-table fg-catalog-skeleton__table"/);
    assert.match(skeleton, /:colspan="columns.length"><FgListLoading/);
});
