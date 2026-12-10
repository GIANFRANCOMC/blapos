import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import {renderToString} from "vue/server-renderer";
import * as Vue from "vue";
import {inventoryStockStatus, productStockTotal} from "../../resources/js/System/Components/Catalogs/Products/productInventory.js";
import {editableNumber, separatorNumber} from "../../resources/js/Shared/Numbers.js";

test("la ficha calcula el total y cada almacén conserva su estado de stock", t => {

    const previousWindow = globalThis.window;
    globalThis.window = {...previousWindow, systemStockStatusLabels: {
        empty: "Agotado", low: "Stock bajo", healthy: "Stock saludable"
    }};
    t.after(() => {
        if(previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
    });

    const record = {
        warehouse_items: [
            {quantity: "8.000", minimum_stock: "3.000"},
            {quantity: "2.000", minimum_stock: "2.000"}
        ]
    };

    assert.equal(productStockTotal(record), "10.00");
    assert.equal(productStockTotal({...record, total_stock_quantity: "11.00"}), "11.00");
    assert.equal(productStockTotal({warehouse_items: []}), "0.00");
    assert.deepEqual(inventoryStockStatus({initial_stock: "10", minimum_stock: "2"}), {code: "healthy", text: "Stock saludable"});
    assert.deepEqual(inventoryStockStatus({initial_stock: 2, minimum_stock: 2}), {code: "low", text: "Stock bajo"});
    assert.deepEqual(inventoryStockStatus({initial_stock: 0, minimum_stock: 3}), {code: "empty", text: "Agotado"});
    for(const initial_stock of ["", null, undefined, 0, "0", "0.00"]) {
        assert.deepEqual(inventoryStockStatus({initial_stock, minimum_stock: 3}), {code: "empty", text: "Agotado"});
    }

});

test("el acceso abre una ficha de consulta con los datos, imágenes y tabla de inventario", () => {

 const read=p=>readFileSync(new URL("../../resources/js/System/"+p,import.meta.url),"utf8");
 const page=read("Pages/Catalogs/products/main.vue"),modal=read("Components/Catalogs/Products/ProductDetailModal.vue"),editor=read("Components/Catalogs/Products/ProductEditor.vue"),inventory=read("Components/Catalogs/Products/ProductWarehouseInventory.vue");
 for(const source of [page,modal,editor,inventory]) assert.equal(parse(source).errors.length,0);
 assert.match(page,/@click="openProductDetail\(record, \$event.currentTarget\)"/);
 assert.match(page,/<CatalogRowIdentity :kind="record.is_dish \? 'recipe' : 'product'" :cover="record.image_urls\?\.\[0\]"/);
 assert.match(modal,/:show-submit="false"/);
 assert.match(modal,/<ProductWarehouseInventory/);
 assert.match(modal,/<CatalogImageGallery :urls="record.image_urls" :name="record.name" :kind="record.is_dish \? 'recipe' : 'product'"\/>/);
 for(const field of ["record.internal_code","record.barcode","record.brand?.name"]) assert.ok(modal.includes(field));
 assert.match(editor,/v-model:rows="productForm.data.inventory"/);
 assert.match(inventory,/Sucursal y almacén/);
 assert.match(inventory,/Stock actual/);
 assert.match(inventory,/Stock mínimo/);
 assert.match(inventory,/<ResponsiveTable>/);
 assert.match(inventory,/v-if="mode === 'edit' && !isUpdate"/);
 assert.match(inventory,/@update:modelValue="updateRow\(item.index, 'minimum_stock', \$event\)"/);
 assert.doesNotMatch(inventory,/remove-row|fa-trash|Restaurar/);
 assert.doesNotMatch(editor,/@remove-row|restoreInventoryRows/);

});

function productDetailFixture() {
    const source = readFileSync(new URL("../../resources/js/System/Components/Catalogs/Products/ProductDetailModal.vue", import.meta.url), "utf8");
    const {descriptor} = parse(source);
    const code = descriptor.script.content.replace(/^import .*;\s*$/gm, "").replace("export default", "return");
    const show = [];
    const setup = {
        CatalogImageGallery: {props: ["urls", "kind", "name"], render() {return Vue.h("div", {"data-kind": this.kind}, this.urls?.join(","));}},
        CatalogPriceCell: {props: ["record"], render() {return Vue.h("span", this.record.price);}},
        FgEmptyState: {props: ["title"], render() {return Vue.h("p", this.title);}},
        FormModal: {props: ["title"], render() {return Vue.h("section", {role: "dialog", "aria-label": this.title}, this.$slots.body?.());}},
        ProductWarehouseInventory: {props: ["rows"], render() {return Vue.h("ul", this.rows.map(row => Vue.h("li", `${row.branch_name} · ${row.warehouse_name} · ${row.initial_stock}`)));}},
        QuantityValue: {props: ["value"], render() {return Vue.h("span", this.value);}},
        StatusBadge: {props: ["status"], render() {return Vue.h("span", this.status);}},
        Alerts: {modals: config => show.push(config)},
        productStockTotal
    };
    const component = new Function(...Object.keys(setup), code)(...Object.values(setup));
    component.render = new Function("Vue", compile(descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const render = record => renderToString(Vue.createSSRApp({...component, data: () => ({...component.data(), record})}));
    return {component, render, show};
}

test("la ficha consulta la galería del producto y conserva cantidades y orden por ubicación", async () => {
    const {render} = productDetailFixture();
    const record = {
        id: 42, name: "Hamburguesa", status: "active", internal_code: "PRO-042", barcode: "1234567890128", price: "10.00", igv_exempt: true,
        brand: {name: "Marca de prueba"}, category_items: [{category: {name: "Comidas"}}, {category: null}],
        description: "Con vegetales", is_dish: true, image_urls: ["https://images.example.test/uno.webp", "https://images.example.test/dos.webp"],
        warehouse_items: [
            {warehouse_id: 1, warehouse: {name: "Principal", branch: {name: "Zarumilla"}}, quantity: "2.00", minimum_stock: "2.00"},
            {warehouse_id: 2, warehouse: {name: "Bodega", branch: {name: "Barranco"}}, quantity: "90071992547409.91", minimum_stock: "1.00"}
        ]
    };
    const html = await render(record);
    assert.match(html, /aria-label="Ficha del producto"/);
    assert.match(html, /Hamburguesa[\s\S]*Imágenes[\s\S]*Datos del producto[\s\S]*PRO-042[\s\S]*1234567890128[\s\S]*Exonerado de IGV[\s\S]*Marca de prueba[\s\S]*Comidas[\s\S]*Con vegetales/);
    assert.match(html, /data-kind="recipe">https:\/\/images\.example\.test\/uno\.webp,https:\/\/images\.example\.test\/dos\.webp/);
    assert.match(html, /Inventario por almacén[\s\S]*Stock total[\s\S]*90071992547411.91[\s\S]*Barranco · Bodega · 90071992547409.91[\s\S]*Zarumilla · Principal · 2.00/);
    assert.doesNotMatch(html, /almacén con alerta|almacenes con alerta/);
    assert.match(await render({...record, is_dish: false, image_urls: [], warehouse_items: []}), /data-kind="product"[\s\S]*Sin inventario registrado/);
    assert.match(await render({...record, warehouse_items: undefined}), /Imágenes[\s\S]*Datos del producto[\s\S]*El inventario no está disponible para esta ficha/);
});

test("cerrar la ficha limpia el registro y devuelve el foco al botón que la abrió", () => {
    const {component, show} = productDetailFixture();
    const calls = [];
    const context = {...component.data(), $emit: name => calls.push(name)};
    component.methods.open.call(context, null, {});
    assert.equal(show.length, 0);
    component.methods.open.call(context, {id: 16}, {isConnected: true, focus: options => calls.push(options)});
    component.methods.open.call(context, {id: 17}, null);
    assert.equal(context.record.id, 16);
    assert.deepEqual(show, [{type: "show", id: context.modalId}]);
    component.methods.closed.call(context);
    assert.equal(context.record, null);
    assert.equal(context.opener, null);
    assert.deepEqual(calls, [{preventScroll: true}]);
    component.methods.open.call(context, {id: 17}, {isConnected: false});
    component.methods.closed.call(context);
    assert.equal(calls.at(-1), "fallback-focus");
});

test("el campo numérico distingue cero de un campo vacío con placeholder", () => {
    const source = readFileSync(new URL("../../resources/js/System/Components/InputNumber.vue", import.meta.url), "utf8");
    const {descriptor} = parse(source);
    const script = descriptor.script.content.replace(/^import .*;\s*$/gm, "").replace("export default", "return");
    const generalConfig = {forms: {inputs: {required: "*"}, errors: {styles: {default: "text-danger"}}}};
    const options = new Function("generalConfig", "editableNumber", "separatorNumber", "FgField", script)(generalConfig, editableNumber, separatorNumber, {});
    const format = modelValue => options.computed.formattedValue.call({modelValue, decimalPlaces: 2});

    assert.equal(format(0), "0.00");
    assert.equal(format(""), "");
    assert.equal(format(null), "");
    assert.match(descriptor.template.content, /:placeholder="placeholder"[\s\S]*?:aria-label="ariaLabel \|\| undefined"/);
});

test("los tooltips se restauran al cerrar cualquier modal", async () => {

    const previousWindow = globalThis.window;
    const previousDocument = globalThis.document;
    const listeners = new Map();
    const attributes = new Map([["title", "Ver ficha del producto"]]);
    const trigger = {
        getAttribute: name => attributes.get(name) ?? null,
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: name => attributes.delete(name)
    };

    class Tooltip {
        static instances = new Map();

        constructor(element) {

            this.element = element;
            Tooltip.instances.set(element, this);

        }

        static getInstance(element) {

            return Tooltip.instances.get(element) ?? null;

        }

        dispose() {

            Tooltip.instances.delete(this.element);

        }
    }

    globalThis.window = {
        location: {protocol: "http:", hostname: "demo.blapos.test", href: "http://demo.blapos.test/products"},
        bootstrap: {Tooltip}
    };
    globalThis.document = {
        addEventListener: (name, listener) => listeners.set(name, listener),
        querySelectorAll: selector => selector === '[data-bs-toggle="tooltip"]' ? [trigger] : [],
        createElement: () => ({
            setAttribute(name, value) {

                if(name !== "href") return;

                const url = new URL(value, globalThis.window.location.href);

                Object.assign(this, {
                    href: url.href,
                    protocol: url.protocol,
                    host: url.host,
                    search: url.search,
                    hash: url.hash,
                    hostname: url.hostname,
                    port: url.port,
                    pathname: url.pathname
                });

            }
        })
    };

    try {

        const alerts = await import("../../resources/js/System/Helpers/Alerts.js");

        alerts.tooltips({time: 0});
        assert.ok(Tooltip.getInstance(trigger));

        alerts.tooltips({show: false});
        assert.equal(Tooltip.getInstance(trigger), null);

        listeners.get("hidden.bs.modal")();
        await new Promise(resolve => setTimeout(resolve, 20));
        assert.ok(Tooltip.getInstance(trigger));

    }finally {

        if(previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;

        if(previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;

    }

});
