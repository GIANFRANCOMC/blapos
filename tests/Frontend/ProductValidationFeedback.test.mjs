import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse, compileTemplate} from "@vue/compiler-sfc";
import * as imageHelpers from "../../resources/js/Shared/catalogImages.js";
import * as productConfig from "../../resources/js/System/Components/Catalogs/Products/productFormConfig.js";
import {getValidationIssues, validationField} from "../../resources/js/Shared/ValidationFeedback.js";

const editorPath = "resources/js/System/Components/Catalogs/Products/ProductEditor.vue";

function loadEditor(overrides = {}) {
    const script = parse(readFileSync(editorPath, "utf8")).descriptor.script.content;
    const dependencies = {};
    for(const [, specifier] of script.matchAll(/^import (.+) from .+;$/gm)) {
        const names = specifier.startsWith("{") ? specifier.slice(1, -1).split(",") : [specifier.replace(/^\* as /, "")];
        for(const name of names) dependencies[name.trim()] = {};
    }
    Object.assign(dependencies, productConfig, imageHelpers, {getValidationIssues, validationField}, overrides);
    const body = script.replace(/^import .+;\s*$/gm, "").replace("export default", "return");
    return new Function(...Object.keys(dependencies), body)(...Object.values(dependencies));
}

test("product dialog selection opens the matching tab and disclosure before focusing the exact field", async () => {
    const focused = [];
    const component = loadEditor({focusValidationField(root, field) {
        focused.push({root, field, tab: context.activeFormTab, open: context.detailsOpen, rendered});
        return true;
    }});
    let rendered = false;
    const context = {
        activeFormTab: "inventory", detailsOpen: false,
        validationAliases: {currency_id: "currency", brand_id: "brand"},
        revealInvalidField: component.methods.revealInvalidField,
        $refs: {validationForm: {}},
        async $nextTick() {rendered = true;}
    };
    await component.methods.focusInvalidField.call(context, "max_price");
    assert.deepEqual(focused[0], {root: context.$refs.validationForm, field: "max_price", tab: "general", open: true, rendered: true});
    for(const [field, tab, target] of [["inventory.7.minimum_stock", "inventory", "inventory.7.minimum_stock"], ["commission_value", "configuration", "commission_value"], ["currency_id", "general", "currency"]]) {
        rendered = false;
        await component.methods.focusInvalidField.call(context, field);
        assert.equal(focused.at(-1).tab, tab);
        assert.equal(focused.at(-1).field, target);
        assert.equal(focused.at(-1).rendered, true);
    }
});

test("failed product submission waits for the dialog before revealing and focusing the selected warehouse row", async () => {
    const focused = [];
    const dialogCalls = [];
    let closeDialog;
    const component = loadEditor({
        showFormValidationDialog(options) {dialogCalls.push(options); return new Promise(resolve => {closeDialog = resolve;});},
        focusValidationField(_root, field) {focused.push(field); return true;}
    });
    const context = {
        productForm: {errors: {"inventory.12.initial_stock": ["Ingresa 0 o más unidades."]}},
        validationLabels: {"inventory.*.initial_stock": "Stock inicial"}, validationAliases: {},
        activeFormTab: "general", detailsOpen: false,
        revealInvalidField: component.methods.revealInvalidField,
        focusInvalidField: component.methods.focusInvalidField,
        async $nextTick() {focused.push("render");},
        $refs: {validationForm: {}}
    };
    const pending = component.methods.focusFirstFieldWithErrors.call(context);
    assert.equal(context.activeFormTab, "general", "the dialog keeps the background editor stable");
    assert.deepEqual(focused, []);
    assert.equal(dialogCalls[0].errors, context.productForm.errors);
    assert.equal(dialogCalls[0].labels, context.validationLabels);
    closeDialog({field: "inventory.12.initial_stock"});
    await pending;
    assert.equal(context.activeFormTab, "inventory");
    assert.deepEqual(focused, ["render", "inventory.12.initial_stock"]);
    assert.equal(getValidationIssues(context.productForm.errors, context.validationLabels)[0].field, "inventory.12.initial_stock");
    context.productForm.errors = {min_price: ["Ingresa un precio válido."]};
    const second = component.methods.focusFirstFieldWithErrors.call(context);
    closeDialog({field: "min_price"});
    await second;
    assert.equal(context.activeFormTab, "general");
    assert.equal(context.detailsOpen, true);
    const aliases = component.methods.getValidationAliases({"categories.2.category_id": ["Selecciona una categoría activa."]});
    assert.equal(aliases["categories.2.category_id"], "categories");
    assert.equal(aliases.currency_id, "currency");
    assert.equal(aliases.brand_id, "brand");
});

function savingScenario({validation = {bool: true, errors: {}}, result = {code: 422, errors: {name: ["Usa otro nombre."]}}} = {}) {
    const calls = {requests: [], alerts: [], responses: [], focused: [], loading: 0, closed: 0};
    const component = loadEditor({
        Utils: {cloneJson: value => JSON.parse(JSON.stringify(value))},
        Forms: {
            prepareFormData: value => value,
            handleFormResponseErrors(options) {calls.responses.push(options); Object.assign(options.formErrorsObject, result.errors ?? {});}
        },
        Requests: {valid: () => false, async patch(options) {calls.requests.push(options); return result;}},
        Alerts: {loading() {calls.loading++;}, close() {calls.closed++;}, generateAlert(options) {calls.alerts.push(options);}}
    });
    const data = {id: 24, internal_code: "PRD-24", name: "Producto pendiente", commission_type: "none", see_my_web: true, inventory: [{warehouse_id: 7, initial_stock: 30, minimum_stock: "3"}]};
    const context = {
        isSaving: false, productForm: {data, errors: {}},
        MODULE: {formFieldConfig: {}}, config: {messages: {catchError: "Falló el guardado."}},
        validationLabels: productConfig.ERROR_LABELS, routeActions: {update: "products.update"},
        validateFormData: () => validation, internalCodePayload: () => ({}), isDefined: value => value != null,
        getValidationAliases: component.methods.getValidationAliases,
        async beginEntityFeedback() {calls.loading++; let active=true; return {get active() {return active;}, async close() {if(active) {active=false; calls.closed++;}}};},
        async focusFirstFieldWithErrors() {calls.focused.push({isSaving: this.isSaving, errors: this.productForm.errors});}
    };
    return {component, calls, context, data};
}

test("local product validation preserves the draft and delegates field errors to the shared dialog without a request", async () => {
    const errors = {name: ["Ingresa el nombre del producto."], currency: ["Selecciona la moneda."]};
    const {component, calls, context, data} = savingScenario({validation: {bool: false, errors}});
    await component.methods.saveEntity.call(context);
    assert.equal(context.productForm.data, data);
    assert.equal(context.productForm.errors, errors);
    assert.equal(context.isSaving, false);
    assert.deepEqual(calls.requests, []);
    assert.deepEqual(calls.alerts, []);
    assert.deepEqual(calls.focused, [{isSaving: false, errors}]);
});

test("product 422 fields use the validation dialog after releasing disabled controls and preserve update inventory payload", async () => {
    const {component, calls, context, data} = savingScenario();
    await component.methods.saveEntity.call(context);
    assert.equal(calls.responses[0].showAlert, false);
    assert.equal(calls.responses[0].errorAliases.currency_id, "currency");
    assert.equal(calls.focused[0].isSaving, false);
    assert.deepEqual(calls.focused[0].errors, {name: ["Usa otro nombre."]});
    assert.deepEqual(calls.requests[0].data.inventory, [{warehouse_id: 7, minimum_stock: 3}]);
    assert.equal(calls.requests[0].data.commission_value, 0);
    assert.equal(data.inventory[0].initial_stock, 30);
    assert.equal(context.productForm.data, data);
    assert.equal(calls.loading, 1);
    assert.equal(calls.closed, 1);
    assert.deepEqual(calls.alerts, []);
});

test("product permission and fieldless server failures retain the existing global feedback", async () => {
    for(const result of [{code: 403, data: {msg: "Sin permiso."}}, {code: 422, errors: {}, data: {msg: "Revisa los datos."}}, {code: 500}]) {
        const {component, calls, context} = savingScenario({result});
        await component.methods.saveEntity.call(context);
        assert.equal(calls.responses[0].showAlert, true);
        assert.deepEqual(calls.focused, []);
        assert.equal(context.isSaving, false);
    }
});

test("product fields, indexed inventory and optional checkbox feedback compile as accessible Vue templates", () => {
    assert.doesNotMatch(readFileSync(editorPath, "utf8"), /FormValidationSummary|validationSummary/);
    for(const filename of [editorPath, "resources/js/System/Components/Catalogs/Products/ProductWarehouseInventory.vue", "resources/js/System/Components/Catalogs/CatalogTaxFields.vue", "resources/js/System/Components/Catalogs/CatalogVisibilityFields.vue"]) {
        const {descriptor, errors} = parse(readFileSync(filename, "utf8"));
        assert.deepEqual(errors, []);
        assert.deepEqual(compileTemplate({source: descriptor.template.content, filename, id: filename}).errors, []);
    }
});
