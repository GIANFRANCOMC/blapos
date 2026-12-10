import assert from "node:assert/strict";
import {readdirSync, readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("las filas de carga y vacío no reaccionan al hover ni bloquean sus acciones", () => {

    const styles = read("resources/css/Shared/responsive-tables.css");
    assert.match(styles, /tr:not\(\.fg-table__state, :has\(\.fg-empty, \.fg-loader\)\):hover/);
    assert.match(styles, /tr:nth-child\(even\):not\(\.fg-table__state, :has\(\.fg-empty, \.fg-loader\)\)/);
    assert.match(styles, /\.fg-table > tbody > \.fg-table__state > td \{ padding: 0;/);
    assert.doesNotMatch(styles, /\.fg-table__state[^{}]*\{[^}]*pointer-events: none/);

});

test("las tablas de System reutilizan la base FG de Clientes", () => {
    const root = new URL("../../resources/js/System/", import.meta.url);
    function assertTableStyles(node, file) {
        if(node.tag === "table") {
            const classes = node.props.find(prop => prop.type === 6 && prop.name === "class")?.value?.content.split(/\s+/) || [];
            assert.ok(classes.includes("fg-table"), file);
            assert.ok(!classes.includes("table"), file);
        }
        for(const child of node.children || []) assertTableStyles(child, file);
    }

    for(const file of readdirSync(root, {recursive: true}).filter(file => file.endsWith(".vue"))) {
        const source = readFileSync(new URL(file.replaceAll("\\", "/"), root), "utf8");
        if(!source.includes("<table")) continue;
        const {descriptor, errors} = parse(source, {filename: file});
        assert.deepEqual(errors, [], file);
        assertTableStyles(descriptor.template.ast, file);
    }
});

test("los estados vacíos usan SVG decorativos locales y el error conserva su propia ilustración", () => {
    const {descriptor, errors} = parse(read("resources/js/System/Components/Figma/FgEmptyState.vue"));
    assert.deepEqual(errors, []);

    const content = descriptor.template.content;
    assert.match(content, /<FgEmptyIllustration v-if="state === 'error'" state="error"/);
    assert.match(content, /<img\s+v-else\s+:src="illustrationSrc"[^>]+\balt=""/);

    const variants = ["people", "catalog", "inventory", "finance", "activity", "devices", "locations", "documents", "operations", "search"];
    for (const variant of variants) {
        assert.ok(descriptor.scriptSetup.content.includes(`"${variant}"`), variant);
        assert.match(read(`public/Shared/assets/empty-states/${variant}.svg`), /<svg\b[^>]+viewBox="0 0 160 112"/);
    }
});
