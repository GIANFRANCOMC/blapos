import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {compile} from "@vue/compiler-dom";
import {compileScript, parse} from "@vue/compiler-sfc";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {errorLocationState, resolvePlatformPage} from "../../resources/js/Platform/httpErrors.js";

const read = name => readFileSync(new URL(`../../resources/js/Platform/${name}.vue`, import.meta.url), "utf8");

function load(name, dependencies = {}) {
    const {descriptor, errors} = parse(read(name), {filename: `${name}.vue`});
    assert.deepEqual(errors, []);
    const {content, bindings} = compileScript(descriptor, {id: name, genDefaultAs: "component"});
    const script = content.replace(/^import .*\n/gm, "");
    const compiled = compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true, bindingMetadata: bindings});
    const scope = {computed: Vue.computed, ...dependencies};
    const component = new Function(...Object.keys(scope), `${script}; return component;`)(...Object.values(scope));
    component.render = new Function("Vue", compiled.code)(Vue);
    return component;
}

function paths(html) {
    assert.match(html, /<svg\b[^>]*class="[^"]*platform-navigation-icon[^>]*>/);
    assert.match(html, /<svg\b[^>]*viewBox="0 0 24 24"/);
    assert.match(html, /<svg\b[^>]*aria-hidden="true"/);
    assert.match(html, /<svg\b[^>]*focusable="false"/);
    const signature = [...html.matchAll(/<path\b[^>]*\sd="([^"]+)"/g)].map(([, path]) => path);
    assert.ok(signature.length > 0);
    return signature;
}

test("el shell usa iconos SVG distintos y marca solo la sección de la ruta actual", async () => {
    const PlatformNavigationIcon = load("components/PlatformNavigationIcon");
    const routes = {tenants: "/tenants", httpErrors: "/http-errors"};
    const page = {render: () => null};
    const renderAt = async (pathname, access = routes) => {
        const app = load("App", {
            PlatformNavigationIcon, TenantDetail: page, TenantIndex: page, HttpErrorIndex: page, PlatformFormField: page,
            passwordHelp() {}, errorLocationState, resolvePlatformPage,
            window: {location: new URL(pathname, "http://app.blapos.test"), history: {state: null}},
        });
        const data = app.data;
        app.data = function() { return {...data.call(this), showUserMenu: true}; };
        return renderToString(Vue.h(app, {config: {user: {name: "Pruebas"}, routes: access}}));
    };

    const glyphs = new Map();
    for(const [pathname, current] of [
        ["/tenants", routes.tenants],
        ["/tenants/62de14b4-0a08-4792-87a4-f03cc6d1e8bc", routes.tenants],
        ["/http-errors?tenant=62de14b4-0a08-4792-87a4-f03cc6d1e8bc", routes.httpErrors],
    ]) {
        const html = await renderAt(pathname);
        const nav = html.match(/<nav[^>]*class="platform-sections"[^>]*>([\s\S]*?)<\/nav>/)[1];
        const links = [...nav.matchAll(/(<a[^>]*href="([^"]+)"[^>]*>)([\s\S]*?)<\/a>/g)];
        assert.deepEqual(links.map(([, , href]) => href), [routes.tenants, routes.httpErrors]);
        for(const [, tag, href, body] of links) {
            const signature = paths(body);
            assert.equal(tag.includes('aria-current="page"'), href === current);
            if(!glyphs.has(href)) glyphs.set(href, signature);
            assert.deepEqual(signature, glyphs.get(href));
        }
        const profile = html.match(/<button[^>]*>((?:(?!<button)[\s\S])*?<span>Mi perfil<\/span>)<\/button>/)[1];
        const profileGlyph = paths(profile);
        if(!glyphs.has("profile")) glyphs.set("profile", profileGlyph);
        assert.deepEqual(profileGlyph, glyphs.get("profile"));
    }
    assert.equal(new Set([...glyphs.values()].map(JSON.stringify)).size, 3);
    assert.doesNotMatch(await renderAt("/tenants", {tenants: routes.tenants}), /href="\/http-errors"/);
});

test("los accesos de perfil y errores del cliente reutilizan el icono sin cambiar su acción", () => {
    assert.match(read("App"), /class="platform-modal__icon"[^>]*>\s*<PlatformNavigationIcon\s+name="profile"\s*\/>/);
    assert.match(read("pages/TenantDetail"), /<button\b(?=[^>]*v-if="canViewErrors")(?=[^>]*@click="\$emit\('errors', tenant\)")[^>]*>\s*<PlatformNavigationIcon\s+name="httpErrors"\s*\/>\s*<span>Consultar errores<\/span>/);
});
