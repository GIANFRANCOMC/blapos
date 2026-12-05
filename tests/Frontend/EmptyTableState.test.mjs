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
