import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse as parseJs} from "@babel/parser";
import {compile} from "@vue/compiler-dom";
import {compileScript, parse} from "@vue/compiler-sfc";
import * as Vue from "vue";
import {renderToString} from "vue/server-renderer";
import {isCatalogImageUrl} from "../../resources/js/Shared/catalogImages.js";

const imageDirectory = "../../public/System/assets/img/catalog-defaults/";
const defaultUrl = kind => `/System/assets/img/catalog-defaults/${kind}.webp`;

function component(name, dependencies = {}) {
    const source = readFileSync(new URL(`../../resources/js/System/Components/${name}.vue`, import.meta.url), "utf8");
    const {descriptor} = parse(source);
    let script = compileScript(descriptor, {id: name, inlineTemplate: true}).content;
    const scope = {isCatalogImageUrl, ...dependencies};
    const imports = parseJs(script, {sourceType: "module"}).program.body.filter(node => node.type === "ImportDeclaration");
    for(const entry of imports.reverse()) {
        if(entry.source.value === "vue") for(const binding of entry.specifiers) scope[binding.local.name] = Vue[binding.imported.name];
        script = script.slice(0, entry.start) + script.slice(entry.end);
    }
    const result = new Function(...Object.keys(scope), script.replace("export default", "return"))(...Object.values(scope));
    if(!descriptor.scriptSetup) result.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    return result;
}

const CatalogImage = component("Catalogs/CatalogImage");
const Gallery = component("Catalogs/CatalogImageGallery", {CatalogImage});
const ExpandableText = component("Generics/ExpandableText");
const CatalogRowIdentity = component("Catalogs/CatalogRowIdentity", {CatalogImage, ExpandableText});
const render = (component, props) => renderToString(Vue.createSSRApp({render: () => Vue.h(component, props)}));

test("all six gallery types have distinct local covers and a labeled fallback when empty", async () => {
    const kinds = ["product", "service", "subscription", "recipe", "category", "brand"];
    for(const kind of kinds) {
        const bytes = readFileSync(new URL(`${imageDirectory}${kind}.webp`, import.meta.url));
        assert.equal(bytes.toString("ascii", 8, 12), "WEBP");
        const html = await render(Gallery, {kind, name: "Ficha", urls: []});
        assert.ok(html.includes(`src="${defaultUrl(kind)}"`));
        assert.ok(html.includes('alt="Imagen de referencia: Ficha"'));
        assert.doesNotMatch(html, /Imagen siguiente/);
    }
});

test("catalog rows place one decorative cover beside the name and its optional description", async () => {
    const cover = "https://images.example.test/catalog.webp";
    const linked = await render(CatalogRowIdentity, {kind: "brand", cover, name: "Marca local", description: "Fabricación artesanal"});
    assert.match(linked, /^<td role="cell" class="fg-record-table__identity"><div class="fg-catalog-row-item">/);
    assert.match(linked, /class="fg-catalog-image fg-catalog-cover" aria-hidden="true"/);
    assert.match(linked, /src="https:\/\/images\.example\.test\/catalog\.webp" alt(?:="")?(?=\s)/);
    assert.match(linked, /fg-catalog-row-item__text"><span class="fg-product-name">Marca local<\/span>[\s\S]*?fg-inline-text-action__text">Fabricación artesanal/);

    const withoutDescription = await render(CatalogRowIdentity, {kind: "recipe", name: "Ensalada", description: "  "});
    assert.ok(withoutDescription.includes(`src="${defaultUrl("recipe")}"`));
    assert.doesNotMatch(withoutDescription, /fg-inline-text-action/);
});

test("the shared gallery fills a responsive square frame and shows controls for multiple images", async () => {
    const props = {kind: "product", name: "Producto", urls: ["https://images.example.test/photo.webp", "https://images.example.test/side.webp"]};
    const html = await render(Gallery, props);
    assert.match(html, /class="fg-catalog-gallery__image"><span class="fg-catalog-image"[^>]*><img src="https:\/\/images\.example\.test\/photo\.webp"/);
    assert.match(html, /Imagen 1 de 2/);

    const css = readFileSync(new URL("../../resources/css/System/fg/catalog-images.css", import.meta.url), "utf8");
    assert.match(css, /\.fg-catalog-gallery\s*\{[^}]*inline-size: min\(100%,[^}]*margin-inline: auto;/);
    assert.match(css, /\.fg-catalog-gallery__image\s*\{[^}]*aspect-ratio: 1;[^}]*inline-size: 100%;/);
    assert.match(css, /\.fg-catalog-image\s*\{[^}]*grid-template: minmax\(0, 1fr\) \/ minmax\(0, 1fr\);/);
    assert.match(css, /\.fg-catalog-image > img\s*\{[^}]*object-fit: cover;/);
});

test("a linked cover has priority, switching once to its local cover if the request fails", async () => {
    const source = "https://images.example.test/cover.webp";
    const node = (tag, text) => ({tag, text, children: [], props: {}});
    const renderer = Vue.createRenderer({
        createElement: node,
        createText: text => node("text", text),
        createComment: text => node("comment", text),
        setText: (element, text) => {element.text = text;},
        setElementText: (element, text) => {element.text = text;},
        patchProp: (element, name, previous, value) => {element.props[name] = value;},
        insert(element, parent, anchor = null) {
            parent.children.splice(anchor ? parent.children.indexOf(anchor) : parent.children.length, 0, element);
            element.parent = parent;
        },
        remove(element) {element.parent.children.splice(element.parent.children.indexOf(element), 1);},
        parentNode: element => element.parent,
        nextSibling: element => element.parent?.children[element.parent.children.indexOf(element) + 1] ?? null
    });
    const root = node("root");
    const props = Vue.reactive({src: source, kind: "recipe", alt: "Ensalada"});
    const app = renderer.createApp({render: () => Vue.h(CatalogImage, {...props})});
    const currentImage = () => root.children[0].children[0];
    const fail = element => element.props.onError({currentTarget: {getAttribute: attribute => element.props[attribute]}});
    app.mount(root);
    try {
        assert.equal(currentImage().props.src, source);
        assert.equal(currentImage().props.alt, "Ensalada");
        fail(currentImage());
        await Vue.nextTick();
        assert.equal(currentImage().props.src, defaultUrl("recipe"));
        assert.equal(currentImage().props.alt, "Imagen de referencia: Ensalada");
        fail(currentImage());
        await Vue.nextTick();
        assert.equal(currentImage().props.role, "img");
        assert.equal(currentImage().props["aria-label"], "Imagen no disponible: Ensalada");
        props.src = "https://images.example.test/new.webp";
        await Vue.nextTick();
        assert.equal(currentImage().props.src, props.src);
    } finally {
        app.unmount();
    }
});
