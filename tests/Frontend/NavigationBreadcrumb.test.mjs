import assert from "node:assert/strict";
import {readdirSync, readFileSync} from "node:fs";
import test from "node:test";

test("System y Guest montan las pantallas sin adaptadores de breadcrumb", () => {
    for(const area of ["System", "Guest"]) {
        const pages = new URL(`../../resources/js/${area}/Pages/`, import.meta.url);
        for(const entry of readdirSync(pages, {recursive: true}).filter(file => /\.(js|vue)$/.test(file))) {
            const source = readFileSync(new URL(entry.replaceAll("\\", "/"), pages), "utf8");
            assert.doesNotMatch(source, /<Breadcrumb\b|Components\/Breadcrumb\.vue|breadcrumbTitles/, entry);
        }
    }
});

test("el contenido empieza en el encabezado sin reservar espacio para breadcrumbs", () => {
    const shared = readFileSync(new URL("../../resources/css/Shared/list-layouts.css", import.meta.url), "utf8");
    const homePage = readFileSync(new URL("../../resources/js/System/Pages/Essentials/home/main.vue", import.meta.url), "utf8");
    assert.doesNotMatch(shared, /\.fg-breadcrumb(?:\b|__)/);
    assert.doesNotMatch(homePage, /<Breadcrumb\b/);
    assert.match(homePage, /<FgPageHeader title="Mis favoritos"/);
});
