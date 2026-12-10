import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";
import {compile} from "@vue/compiler-dom";
import * as Vue from "vue";
import {renderToString} from "@vue/server-renderer";
import {closeModal} from "../../resources/js/Shared/modal-results.js";
import {paymentAssetUrl, paymentRequiresReference, paymentVariantOptions, syncPaymentVariant} from "../../resources/js/System/Helpers/CommercialPayments.js";

globalThis.window = {
    location: {origin: "http://blapos.test"},
    systemFormLimits: {sale: {version: 1, fields: {
        "payments.*.reference": {type: "string", required: false, nullable: true, lengthUnit: "codePoint", maxLength: 100, messages: {maxLength: "Usa :max caracteres o menos."}}
    }}}
};
const {systemFieldAttrs, systemFormLimitErrors} = await import("../../resources/js/System/Helpers/SystemFormLimits.js");

const source = readFileSync(new URL("../../resources/js/System/Pages/Sales/pos/main.vue", import.meta.url), "utf8");
const deferred = () => {let resolve; const promise = new Promise(yes => {resolve = yes;}); return {promise, resolve};};
const success = session => ({bool: true, data: {bool: true, data: session}});
const session = overrides => ({id: 7, branch_id: 2, status: "in_progress", reference: "MESA-7", station: {id: 4, name: "Mesa 4", service_floor_id: 3}, customer: {id: 8, name: "Cliente del pedido"}, items: [{id: 19, quantity: "2.000", unit_price: "12.500", item: {id: 5, name: "Pedido", price: "15.000", type: "product", currency_id: 1}}], ...overrides});

function environment({search = "?service_session_id=7", get = async () => success(session()), post = async () => ({bool: true, data: {bool: true, msg: "Venta registrada"}})} = {}) {
    const script = parse(source).descriptor.script.content.replace(/^import .*;\s*$/gm, "").replace("export default", "return");
    const notifications = [], writes = [], reads = [], modals = [], formErrors = [];
    const fakeWindow = {location: {search}, Swal: {close() {}}};
    const dependencies = {
        document: {querySelector: () => null, getElementById: () => null}, closeModal, presentFormErrors: async value => formErrors.push(value),
        systemFieldAttrs, systemFormLimitErrors, paymentRequiresReference, paymentVariantOptions, syncPaymentVariant,
        window: fakeWindow, navbarItem() {}, InitialPageMixin: {}, createOptionSearch: () => ({}), requestCustomerValidation() {},
        Requests: {config: () => ({routes: {sessions: "/service-operations/sessions", store: "/sales", initParams: "/sales/init-params"}}),
            get: async request => {reads.push(request); return get(request);},
            post: async request => {writes.push(request); return post(request);},
            valid: ({result}) => Boolean(result?.bool && result?.data?.bool)},
        Alerts: {toastrs: value => notifications.push(value), loading() {}, close() {}, modals: value => modals.push(value), tooltips() {}},
        Utils: {sum: values => values.reduce((sum, value) => sum + Number(value || 0), 0), subtract: (a, b) => Number(a) - Number(b), roundNumber: value => Number(value), lineTotal: (quantity, price) => Number(quantity) * Number(price), separatorNumber: value => Number(value).toFixed(2)}
    };
    for(const name of ["PosProductCard", "ProductIdentity", "SearchInput", "SearchButton", "AddCustomer", "Breadcrumb", "InputNumber", "InputText", "Loader", "WithoutData", "CatalogImageGallery", "PaymentSelectOption"]) dependencies[name] = {};
    const component = new Function(...Object.keys(dependencies), script)(...Object.values(dependencies));
    const vm = {...component.data(), $refs: {}, $nextTick: async callback => callback?.()};
    for(const [key, method] of Object.entries(component.methods)) vm[key] = method.bind(vm);
    for(const [key, getter] of Object.entries(component.computed)) Object.defineProperty(vm, key, {get: () => getter.call(vm), configurable: true});
    vm.branches = [{id: 1, name: "Otra sucursal", series: [{id: 11, status: "active"}]}, {id: 2, name: "Sucursal del pedido", series: [{id: 22, status: "active"}]}];
    vm.warehouses = [{id: 1, branch_id: 1, status: "active"}, {id: 2, branch_id: 2, status: "active"}];
    vm.cashSessions = [{id: 1, branch_id: 1}, {id: 2, branch_id: 2}];
    vm.selectedBranch = vm.branchOptions[0];
    vm.selectedCashSession = vm.cashSessionOptions[0];
    vm.selectedCustomer = {id: 1, name: "Cliente general"};
    vm.paymentMethods = [{id: 1, name: "Efectivo", status: "active"}];
    vm.currencies = [{id: 1, sign: "S/"}];
    vm.syncFromCashSession();
    vm.resetPayments();
    return {vm, component, notifications, reads, writes, modals, dependencies, formErrors};
}

async function renderPage(state = {}) {
    const {component} = environment();
    const render = new Function("Vue", compile(parse(source).descriptor.template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const blank = {render: () => null};
    const slots = {render() {return Vue.h("div", this.$slots.default?.());}};
    const Page = {...component, mixins: [], render, data: () => ({...component.data(), initialLoading: false, remoteOptions: {items: {loading: false, loaded: true, hasMore: false}, customers: {loading: false}}, ...state}),
        components: Object.fromEntries(["PosProductCard", "ProductIdentity", "SearchInput", "SearchButton", "AddCustomer", "Breadcrumb", "InputNumber", "InputText", "Loader", "WithoutData", "FgSelect", "FgPageHeader", "InitialLoadTransition", "PageSkeleton", "FgEmptyState", "FgListLoading", "FgTabs", "ResponsiveTable"].map(name => [name, blank]))};
    Page.components.InitialLoadTransition = slots;
    Page.components.InputText = {props: ["modelValue", "title", "isRequired", "maxlength"], render() {return Vue.h("label", [this.title, Vue.h("input", {...this.$attrs, value: this.modelValue, required: this.isRequired, maxlength: this.maxlength})]);}};
    Page.components.CatalogImageGallery = {
        props: ["urls", "name", "kind"],
        render() {return Vue.h("div", {"data-gallery": this.name, "data-kind": this.kind}, (this.urls ?? []).map(url => Vue.h("img", {src: url})));}
    };
    return renderToString(Vue.createSSRApp(Page));
}

test("POS venta uses the linked gallery or passes the item type for its default image", async () => {
    const item = {id: 5, name: "Café", type: "product", price: 12, image_urls: ["https://example.com/cover.webp", "https://example.com/side.webp"]};
    const photographed = await renderPage({selectedItemDetail: item});
    assert.match(photographed, /data-gallery="Café"[^>]*><img src="https:\/\/example\.com\/cover\.webp"><img src="https:\/\/example\.com\/side\.webp">/);
    const withoutImages = await renderPage({selectedItemDetail: {...item, is_dish: true, image_urls: []}});
    assert.match(withoutImages, /data-gallery="Café" data-kind="recipe"/);
    assert.match(withoutImages, /Agregar al detalle/);
});

test("POS venta catalog displays the first link as the cover and retains the detail and add actions", async () => {
    const source = readFileSync(new URL("../../resources/js/System/Pages/Sales/pos/PosProductCard.vue", import.meta.url), "utf8");
    const {template} = parse(source).descriptor;
    const render = new Function("Vue", compile(template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const renderCard = item => renderToString(Vue.createSSRApp({
        render: () => Vue.h({
            props: ["item", "quantity", "sign", "price", "disabled"],
            render,
            components: {
                CatalogImage: {props: ["src", "kind"], render() {return Vue.h("img", this.src ? {src: this.src} : {"data-kind": this.kind});}},
                ProductIdentity: {props: ["product", "variant"], render() {return Vue.h("span", this.product.name);}}
            }
        }, {item, quantity: 2, sign: "S/", price: "12.00", disabled: false})
    }));
    const item = {id: 5, name: "Café", type: "product", internal_code: "CAFE"};
    const photographed = await renderCard({...item, image_urls: ["https://example.com/cover.webp", "https://example.com/side.webp"]});
    assert.match(photographed, /<img src="https:\/\/example\.com\/cover\.webp">/);
    assert.doesNotMatch(photographed, /side\.webp/);
    assert.match(photographed, /aria-label="Ver detalle de Café"/);
    assert.match(photographed, /aria-label="Agregar Café al ticket"/);
    for(const [type, is_dish, expected] of [["product", false, "product"], ["service", false, "service"], ["subscription", false, "subscription"], ["product", true, "recipe"]]) {
        assert.match(await renderCard({...item, type, is_dish}), new RegExp(`class="pos-product__cover"><img data-kind="${expected}"`));
    }
});

test("valid checkout hydrates stored quantity, unit price, customer and scoped cash context", async () => {
    const {vm, reads} = environment();
    await vm.preloadServiceSession();
    assert.equal(reads[0].route, "/service-operations/sessions/7");
    assert.equal(vm.serviceSessionUnavailable, false);
    assert.equal(vm.serviceSessionId, 7);
    assert.equal(vm.cart[0].quantity, 2);
    assert.equal(vm.cart[0].price, 12.5);
    assert.equal(vm.selectedCustomer.id, 8);
    assert.equal(vm.selectedBranch.id, 2);
    assert.equal(vm.selectedCashSession.id, 2);
    assert.equal(vm.selectedWarehouse.id, 2);
    assert.deepEqual(vm.cashSessionOptions.map(cash => cash.id), [2]);
    assert.equal(vm.serviceReturnUrl, "/service-operations/restaurant?branch_id=2&service_floor_id=3");
});

test("restaurant checkout carries the station area back to its floor", async () => {
    const station = {id: 4, name: "Mesa 4", service_floor_id: 3, service_floor_area_id: 9};
    const restaurant = environment({get: async () => success(session({station}))});
    await restaurant.vm.preloadServiceSession();
    assert.equal(restaurant.vm.serviceReturnUrl, "/service-operations/restaurant?branch_id=2&service_floor_id=3&service_floor_area_id=9");

    const service = environment({get: async () => success(session({session_type: "catalog_service", station}))});
    await service.vm.preloadServiceSession();
    assert.equal(service.vm.serviceReturnUrl, "/service-operations/services?branch_id=2");
});

test("invalid checkout links cannot silently become normal POS sales", async () => {
    for(const search of ["?service_session_id=", "?service_session_id=-1", "?service_session_id=1.5", "?service_session_id=oops", "?service_session_id=9007199254740992"]) {
        const {vm, reads} = environment({search});
        await vm.preloadServiceSession();
        assert.equal(reads.length, 0);
        assert.equal(vm.serviceSessionUnavailable, true);
        assert.match(vm.serviceSessionError, /enlace.*no es válido/);
        assert.equal(vm.serviceSessionId, null);
        assert.equal(vm.canSubmit, false);
    }
});

test("failed or denied session read blocks submission and offers recovery without an unlinked cart", async () => {
    for(const reply of [{bool: false, code: 403, data: {bool: false}}, {bool: false, data: {}}, {bool: true, data: {bool: false}}]) {
        const {vm, writes} = environment({get: async () => reply});
        vm.cart = [{item: {id: 9}, quantity: 1, price: 10}];
        await vm.preloadServiceSession();
        await vm.submitSale();
        assert.equal(vm.serviceSessionUnavailable, true);
        assert.match(vm.serviceSessionError, /No fue posible consultar/);
        assert.equal(vm.cart.length, 0);
        assert.equal(vm.serviceSessionId, null);
        assert.equal(writes.length, 0);
        assert.equal(vm.serviceReturnUrl, "/service-operations/restaurant");
    }
});

test("closed or canceled attention never creates a new normal sale", async () => {
    for(const status of ["completed", "canceled"]) {
        const {vm} = environment({get: async () => success(session({status}))});
        await vm.preloadServiceSession();
        assert.equal(vm.serviceSessionUnavailable, true);
        assert.match(vm.serviceSessionError, /finalizada o cancelada/);
        assert.equal(vm.serviceSessionId, null);
        assert.equal(vm.cart.length, 0);
    }
});

test("attention outside the available branches cannot fall back to the first branch", async () => {
    const {vm} = environment({get: async () => success(session({branch_id: 999}))});
    await vm.preloadServiceSession();
    assert.equal(vm.serviceSessionUnavailable, true);
    assert.equal(vm.serviceSessionId, null);
    assert.equal(vm.cart.length, 0);
    assert.match(vm.serviceSessionError, /sucursal.*no está disponible/);
});

test("unavailable or empty order remains blocked with an explicit correction", async () => {
    for(const items of [[], [{id: 9, item: null}]]) {
        const {vm} = environment({get: async () => success(session({items}))});
        await vm.preloadServiceSession();
        assert.equal(vm.serviceSessionUnavailable, true);
        assert.equal(vm.cart.length, 0);
        assert.ok(vm.serviceSessionError.length > 20);
        assert.equal(vm.canSubmit, false);
    }
});

test("a later session read wins and unmounted checkout ignores late responses", async () => {
    const first = deferred(), second = deferred(); let count = 0;
    const {vm, component} = environment({get: () => ++count === 1 ? first.promise : second.promise});
    const read1 = vm.preloadServiceSession(), read2 = vm.preloadServiceSession();
    second.resolve(success(session({reference: "Current"}))); await read2;
    first.resolve(success(session({reference: "Stale"}))); await read1;
    assert.equal(vm.serviceSession.reference, "Current");
    const late = deferred(); const other = environment({get: () => late.promise});
    const request = other.vm.preloadServiceSession();
    component.beforeUnmount.call(other.vm);
    late.resolve(success(session())); await request;
    assert.equal(other.vm.serviceSession, null);
    assert.equal(other.vm.cart.length, 0);
});

test("successful retry clears the persistent error and restores the correct context", async () => {
    let failed = true;
    const {vm} = environment({get: async () => failed ? {bool: false, data: {bool: false}} : success(session())});
    await vm.preloadServiceSession(); assert.ok(vm.serviceSessionError);
    failed = false; await vm.preloadServiceSession();
    assert.equal(vm.serviceSessionError, "");
    assert.equal(vm.serviceSessionUnavailable, false);
    assert.equal(vm.cart.length, 1);
});

test("double confirmation sends one sale and the return waits until the checkout modal is hidden", async () => {
    const pending = deferred();
    const {vm, writes, dependencies, notifications} = environment({post: () => pending.promise});
    const closing = deferred();
    const modal = new EventTarget();
    const instance = {
        _isShown: true,
        _isTransitioning: false,
        hide() {
            this._isShown = false;
            this._isTransitioning = true;
            closing.resolve();
        }
    };
    modal.classList = {contains: name => name === "show" && instance._isShown};
    dependencies.document.getElementById = id => id === "fgPosSaleConfirmationModal" ? modal : null;
    dependencies.window.bootstrap = {Modal: {getInstance: () => instance}};
    let returnedFocus = 0;
    vm.$refs.serviceReturnLink = {focus: () => returnedFocus++};
    await vm.preloadServiceSession();
    vm.payments[0].amount = 25;
    assert.equal(vm.canSubmit, true);
    const first = vm.submitSale();
    await vm.submitSale();
    assert.equal(writes.length, 1);
    assert.equal(writes[0].data.service_session_id, 7);
    assert.equal(writes[0].data.branch_id, 2);
    assert.equal(vm.saving, true);
    assert.equal(vm.canSubmit, false);
    assert.equal(returnedFocus, 0);
    pending.resolve({bool: true, data: {bool: true}});
    await closing.promise;
    assert.equal(vm.serviceSessionCheckoutComplete, false);
    assert.equal(vm.serviceSessionUnavailable, true);
    assert.equal(vm.canSubmit, false);
    assert.equal(returnedFocus, 0);
    await vm.confirmSale();
    assert.equal(writes.length, 1);

    instance._isTransitioning = false;
    modal.dispatchEvent(new Event("hidden.bs.modal"));
    await first;
    assert.equal(vm.serviceSessionCheckoutComplete, true);
    assert.equal(vm.serviceSessionUnavailable, true);
    assert.equal(vm.serviceSessionId, null);
    assert.equal(vm.serviceSession.reference, "MESA-7");
    assert.equal(vm.cart.length, 0);
    assert.match(vm.serviceReturnUrl, /branch_id=2&service_floor_id=3/);
    assert.equal(returnedFocus, 1);
    assert.equal(notifications.some(notification => notification.type === "success"), false);
});

test("failed sale preserves the bound order and ordinary POS remains an ordinary sale", async () => {
    const failed = environment({post: async () => ({bool: false, data: {bool: false, msg: "Stock insuficiente"}})});
    let returnedFocus = 0; failed.vm.$refs.serviceReturnLink = {focus: () => returnedFocus++};
    await failed.vm.preloadServiceSession(); failed.vm.payments[0].amount = 25;
    await failed.vm.submitSale();
    assert.equal(failed.vm.serviceSessionId, 7);
    assert.equal(failed.vm.cart.length, 1);
    assert.equal(failed.vm.serviceSessionCheckoutComplete, false);
    assert.equal(failed.vm.saving, false);
    assert.equal(returnedFocus, 0);
    const normal = environment({search: ""});
    await normal.vm.preloadServiceSession();
    assert.equal(normal.reads.length, 0);
    assert.equal(normal.vm.hasServiceSessionContext, false);
    assert.equal(normal.vm.serviceSessionUnavailable, false);
});

test("contextual success and failure render clear actions without a second checkout", async () => {
    const context = {hasServiceSessionContext: true, serviceSession: session(), serviceSessionUnavailable: true};
    const closing = await renderPage(context);
    assert.doesNotMatch(closing, /Volver a POS restaurante|Cobro registrado/);
    const completed = await renderPage({...context, serviceSessionCheckoutComplete: true});
    assert.match(completed, /Cobro registrado\. La atención quedó finalizada/);
    assert.match(completed, /Volver a POS restaurante/);
    assert.match(completed, /Mesa 4.*MESA-7/);
    assert.doesNotMatch(completed, /class="fg-pos"/);
    const failure = await renderPage({hasServiceSessionContext: true, serviceSessionError: "No fue posible consultar la atención", serviceSessionUnavailable: true});
    assert.match(failure, /No fue posible consultar la atención/);
    assert.match(failure, /Reintentar/);
    assert.match(failure, /Volver a POS restaurante/);
    assert.doesNotMatch(failure, /class="fg-pos"/);
});

test("a service attention keeps the service destination instead of returning to restaurant", async () => {
    const {vm} = environment({get: async () => success(session({session_type: "catalog_service", station: null}))});
    await vm.preloadServiceSession();
    assert.equal(vm.serviceReturnUrl, "/service-operations/services?branch_id=2");
    assert.equal(vm.serviceReturnLabel, "Volver a Servicios en curso");
    assert.equal(vm.serviceSessionUnavailable, false);
    const html = await renderPage({hasServiceSessionContext: true, serviceSessionCheckoutComplete: true, serviceSession: session({session_type: "catalog_service", station: null})});
    assert.match(html, /Volver a Servicios en curso/);
    assert.doesNotMatch(html, /Volver a POS restaurante/);
});

test("mixed payments require the real reference according to the method or variant and keep the entered trace", async () => {
    const {vm, writes, notifications} = environment();
    await vm.preloadServiceSession();
    vm.paymentMethods.push({id: 4, name: "Tarjeta de débito", supports_variants: true, requires_reference: true,
        variants: [{id: 7, name: "Mastercard débito", status: "active", requires_reference: true, is_default: true}, {id: 8, name: "Variante sin referencia", status: "active", requires_reference: false}]});
    vm.payments[0].amount = 10;
    vm.addPayment(false);
    const payment = vm.payments[1];
    assert.equal(payment.method.id, 4);
    assert.equal(payment.variant.code, 7);
    assert.equal(payment.reference, "");
    assert.equal(payment.amount, 15);
    assert.equal(vm.canSubmit, false);
    assert.match(vm.paymentReferenceIssue, /referencia.*Mastercard débito/);
    vm.openSaleConfirmation();
    assert.equal(vm.showPaymentEditor, true);
    await vm.submitSale();
    assert.equal(writes.length, 0);
    assert.match(notifications.at(-1).subtitle, /referencia/);
    payment.reference = "   ";
    assert.equal(vm.canSubmit, false);
    payment.reference = " QA-REST-CARD-B ";
    assert.equal(vm.canSubmit, true);
    const payload = vm.buildPayload();
    assert.equal(payload.payments[0].reference, "POS");
    assert.equal(payload.payments[1].reference, "QA-REST-CARD-B");
    assert.equal(payload.payments[1].payment_method_variant_id, 7);
    assert.equal(vm.paymentSummary[1].reference, "QA-REST-CARD-B");
    payment.variant = vm.paymentVariantOptions(payment).find(variant => variant.code === 8);
    payment.reference = "";
    assert.equal(vm.paymentRequiresReference(payment), false);
    assert.equal(vm.canSubmit, true);
    assert.equal(vm.paymentReference(payment), "POS");
});

test("payment references survive method and variant changes and ordinary cash remains optional", async () => {
    const {vm} = environment();
    await vm.preloadServiceSession();
    vm.payments[0].amount = 25;
    assert.equal(vm.canSubmit, true);
    assert.equal(vm.paymentRequiresReference(vm.payments[0]), false);
    assert.equal(vm.paymentReference(vm.payments[0]), "POS");
    vm.payments[0].reference = " Borrador de referencia ";
    vm.syncPaymentVariant(vm.payments[0]);
    assert.equal(vm.payments[0].reference, " Borrador de referencia ");
    assert.equal(vm.buildPayload().payments[0].reference, "Borrador de referencia");
    vm.payments[0].method = {id: 4, name: "Tarjeta", requires_reference: true};
    vm.syncPaymentVariant(vm.payments[0]);
    assert.equal(vm.payments[0].reference, " Borrador de referencia ");
    assert.equal(vm.paymentRequiresReference(vm.payments[0]), true);
    vm.resetPayments();
    assert.equal(vm.payments[0].reference, "");
});

test("shared payment options keep an active selection and its presentation", async () => {
    const previous = {id: 7, name: "Débito", status: "active", image_path: "payments/debit.svg", requires_reference: false};
    const preferred = {id: 8, name: "Crédito", is_default: true};
    const inactive = {id: 9, name: "Archivado", status: "inactive", is_default: true};
    const data = {supports_variants: true, requires_reference: true, variants: [inactive, previous, preferred]};
    const payment = {method: {data}, variant: {code: "7"}, reference: "Borrador"};

    assert.deepEqual(paymentVariantOptions(payment).map(option => option.code), [7, 8]);
    syncPaymentVariant(payment);
    assert.equal(payment.variant.code, 7);
    assert.equal(paymentRequiresReference(payment), false);
    payment.variant = {code: 9};
    syncPaymentVariant(payment);
    assert.equal(payment.variant.code, 8);
    assert.equal(paymentRequiresReference(payment), true);
    payment.method = {data: {supports_variants: false}};
    syncPaymentVariant(payment);
    assert.equal(payment.variant, null);
    assert.equal(payment.reference, "Borrador");

    const option = readFileSync(new URL("../../resources/js/System/Components/Generics/PaymentSelectOption.vue", import.meta.url), "utf8");
    const {script, template} = parse(option).descriptor;
    const settings = new Function("paymentAssetUrl", script.content.replace(/^import .*;\s*$/gm, "").replace("export default", "return"))(paymentAssetUrl);
    const render = new Function("Vue", compile(template.content, {mode: "function", prefixIdentifiers: true}).code)(Vue);
    const renderOption = props => renderToString(Vue.createSSRApp({...settings, render}, props));
    assert.match(await renderOption({label: previous.name, record: previous}), /<span class="fg-payment-select-option"><img src="\/payments\/debit.svg" alt(?:="")? class="fg-payment-select-option__image"><span>Débito<\/span><\/span>/);
    assert.doesNotMatch(await renderOption({label: preferred.name, record: preferred}), /<img/);
});

test("the payment editor renders a required FG reference only for the applicable row and preserves it in the summary", async () => {
    const card = {id: 4, label: "Tarjeta de débito", data: {requires_reference: true, supports_variants: true, variants: [{id: 7, name: "Mastercard débito", requires_reference: true, status: "active"}]}};
    const payments = [{uid: 1, method: {id: 1, label: "Efectivo"}, amount: 10, reference: ""}, {uid: 2, method: card, variant: {code: 7, label: "Mastercard débito", data: {requires_reference: true}}, amount: 15, reference: "QA-REST-CARD-B"}];
    const html = await renderPage({payments, showPaymentEditor: true});
    assert.equal((html.match(/Referencia del pago/g) || []).length, 1);
    assert.match(html, /aria-label="Referencia del método 2"/);
    assert.match(html, /maxlength="100"/);
    assert.match(html, /required/);
    assert.match(html, /fg-pos-payment--with-variant/);
    assert.match(html, /value="QA-REST-CARD-B"/);
    assert.match(html, /class="fg-pos-payments__add fg-button fg-button--secondary"/);
    assert.match(html, /aria-expanded="true" aria-controls="fgPosPaymentEditor"/);
    assert.match(html, /fg-pos-payments__add-row fg-button fg-button--link/);
    const summary = await renderPage({payments, showPaymentEditor: false});
    assert.match(summary, /QA-REST-CARD-B/);
    assert.doesNotMatch(summary, /Referencia del pago/);
    assert.match(summary, /fg-document-tax-summary__row/);
    assert.match(summary, /fg-document-payment-summary__row/);
    assert.match(summary, /aria-expanded="false" aria-controls="fgPosPaymentEditor"/);
});

test("catalog quantity sums repeated order lines without merging or repricing the ticket", () => {
    const {vm} = environment();
    vm.cart = [{item: {id: 5}, quantity: 2, price: 12.5}, {item: {id: 5}, quantity: 1, price: 13}, {item: {id: 9}, quantity: 7, price: 3}];
    const before = structuredClone(vm.cart);
    assert.equal(vm.quantityInCart(5), 3);
    assert.equal(vm.quantityInCart(9), 7);
    assert.equal(vm.quantityInCart(999), 0);
    assert.deepEqual(vm.cart, before);
});

test("catalog subtraction removes only one exhausted order line and preserves the other price", () => {
    const {vm} = environment();
    const first = {item: {id: 5}, quantity: 1, price: 12.5}, second = {item: {id: 5}, quantity: 1, price: 13};
    vm.cart = [first, second];
    vm.decreaseItem(5);
    assert.equal(vm.cart.length, 1);
    assert.equal(vm.cart[0], second);
    assert.equal(vm.cart[0].price, 13);
    assert.equal(vm.cart[0].quantity, 1);
    assert.equal(vm.quantityInCart(5), 1);
});

test("ticket quantity changes only the clicked line and retains separate prices", () => {
    const {vm} = environment();
    const first = {item: {id: 5}, quantity: 2, price: 12.5}, second = {item: {id: 5}, quantity: 1, price: 13};
    vm.cart = [first, second];
    vm.increaseCartLine(second);
    assert.equal(first.quantity, 2);
    assert.equal(second.quantity, 2);
    assert.equal(first.price, 12.5);
    assert.equal(second.price, 13);
    vm.decreaseCartLine(second);
    assert.equal(first.quantity, 2);
    assert.equal(second.quantity, 1);
    vm.decreaseCartLine(second);
    assert.deepEqual(vm.cart, [first]);
    vm.increaseCartLine(second);
    assert.equal(first.quantity, 2);
    assert.deepEqual(vm.cart, [first]);
    assert.match(source, /@click="increaseCartLine\(line\)"/);
    assert.match(source, /@click="decreaseCartLine\(line\)"/);
});

test("catalog addition changes one existing line without merging duplicated orders or changing prices", () => {
    const {vm} = environment({search: ""});
    const first = {item: {id: 5}, quantity: 2, price: 12.5}, second = {item: {id: 5}, quantity: 1, price: 13};
    vm.cart = [first, second];
    vm.addItem({id: 5, price: 99});
    assert.equal(vm.cart.length, 2);
    assert.equal(first.quantity, 3);
    assert.equal(second.quantity, 1);
    assert.equal(first.price, 12.5);
    assert.equal(second.price, 13);
});

test('compact POS edits and removes the exact line, preserves price and ignores invalid quantities', () => {
    const {vm} = environment({search:''});
    const first={item:{id:5},quantity:2,price:12.5},second={item:{id:5},quantity:1,price:13};
    vm.cart=[first,second]; vm.setCartLineQuantity(second,2.125);
    assert.equal(first.quantity,2);assert.equal(second.quantity,2.125);assert.equal(second.price,13);
    for(const value of [0,-1,null,'',NaN,Infinity,'oops'])vm.setCartLineQuantity(second,value);
    assert.equal(second.quantity,2.125);vm.removeCartLine(first);assert.deepEqual(vm.cart,[second]);
    vm.saving=true;vm.setCartLineQuantity(second,99);vm.removeCartLine(second);vm.increaseCartLine(second);vm.decreaseCartLine(second);
    assert.equal(second.quantity,2.125);assert.equal(vm.cart.length,1);
});

test('emptying requires confirmation and cancellation retains the complete ticket', async () => {
    const {vm,dependencies}=environment({search:''});vm.cart=[{item:{id:1},quantity:2,price:9}];let focused=0;
    vm.$refs.productSearch={focus:()=>focused++};dependencies.Alerts.confirmAction=async()=>false;
    await vm.requestClearCart();assert.equal(vm.cart.length,1);assert.equal(focused,0);
    dependencies.Alerts.confirmAction=async()=>true;await vm.requestClearCart();assert.equal(vm.cart.length,0);assert.equal(focused,1);
});

test('keyboard shortcuts focus the working area and only open review, never submit', () => {
    const {vm,writes,modals,dependencies}=environment({search:''});let focused=0,prevented=0;
    vm.$refs.productSearch={focus:()=>focused++};vm.$refs.ticket={focus:()=>focused++};vm.cart=[{item:{id:1},quantity:1,price:8}];
    const key=key=>({key,preventDefault:()=>prevented++});
    vm.handlePosShortcut(key('F2'));vm.handlePosShortcut(key('F4'));vm.handlePosShortcut(key('F8'));
    assert.equal(focused,2);assert.equal(prevented,3);assert.equal(modals.at(-1).type,'show');assert.equal(writes.length,0);
    dependencies.document.querySelector=()=>({});vm.handlePosShortcut(key('F2'));assert.equal(focused,2);
    dependencies.document.querySelector=()=>null;vm.saving=true;vm.handlePosShortcut(key('F8'));assert.equal(prevented,3);
});

test('scanner Enter waits for fresh exact code and does not add a name-only result', async () => {
    const {vm}=environment({search:''});vm.search='POS-001';vm.remoteOptions={items:{term:'old',loading:false,error:false,hasMore:false}};
    vm.options.items.records=[{id:1,internal_code:'OLD',name:'Old',price:10}];
    const pending=deferred();vm.loadOptions=()=>pending.promise;
    const scan=vm.addExactMatch();assert.equal(vm.cart.length,0);
    vm.options.items.records=[{id:2,internal_code:'POS-001',name:'New',price:12}];pending.resolve();await scan;
    assert.equal(vm.cart.length,1);assert.equal(vm.cart[0].item.id,2);assert.equal(vm.search,'');
    vm.search='New';vm.loadOptions=async()=>{};await vm.addExactMatch();assert.equal(vm.cart[0].quantity,1);assert.match(vm.catalogNotice,/Selecciona/);
});

test('two scanner submissions and a changed search cannot add a stale or duplicate item', async () => {
    const {vm}=environment({search:''});vm.search='A';vm.remoteOptions={items:{term:'A',error:false,loading:false,hasMore:false}};
    vm.options.items.records=[{id:1,internal_code:'A',price:9}];const a=deferred(),b=deferred();let calls=0;
    vm.loadOptions=()=>++calls===1?a.promise:b.promise;const scan1=vm.addExactMatch(),scan2=vm.addExactMatch();
    b.resolve();await scan2;a.resolve();await scan1;assert.equal(vm.cart.length,1);assert.equal(vm.cart[0].quantity,1);
    vm.search='A';const c=deferred();vm.loadOptions=()=>c.promise;const scan3=vm.addExactMatch();vm.search='B';c.resolve();await scan3;
    assert.equal(vm.cart[0].quantity,1);
});

test('ambiguous or failed scans leave the ticket unchanged',async()=>{
    for(const state of [{error:true},{hasMore:true},{}]){
        const {vm}=environment({search:''});vm.search='A';vm.remoteOptions={items:{term:'A',loading:false,...state}};
        vm.options.items.records=[{id:1,barcode:'A'},{id:2,barcode:'A'}];vm.loadOptions=async()=>{};
        await vm.addExactMatch();assert.equal(vm.cart.length,0);
    }
});

test('a server validation error keeps checkout open and passes request errors to the shared dialog',async()=>{
    const {vm,modals,formErrors}=environment({search:'',post:async()=>({bool:false,code:422,data:{msg:'Revisa los pagos'},errors:{'payments.0.reference':['Ingresa la referencia.']}})});
    vm.cart=[{item:{id:1},quantity:1,price:9}];vm.syncDefaultPaymentAmount();
    await vm.confirmSale();assert.equal(vm.cart.length,1);assert.equal(vm.saving,false);assert.equal(modals.some(m=>m.type==='hide'),false);assert.equal(vm.saleError,'');assert.deepEqual(formErrors[0].errors,{'payments.0.reference':['Ingresa la referencia.']});assert.equal(formErrors[0].modalId,'fgPosSaleConfirmationModal');formErrors[0].reveal('payments.0.reference');assert.equal(vm.showPaymentEditor,true);
});

test('a rejected or uncertain payment unlocks the editor, preserves the ticket and warns to check sales',async()=>{
    for(const post of [async()=>{throw new Error('offline');},async()=>({bool:false,data:{msg:'Network Error'}})]){
        const {vm,modals,notifications}=environment({search:'',post});vm.cart=[{item:{id:1},quantity:1,price:9}];vm.syncDefaultPaymentAmount();
        await vm.confirmSale();assert.equal(vm.saving,false);assert.equal(vm.cart.length,1);assert.equal(modals.some(m=>m.type==='hide'),false);
        assert.match(vm.saleError,/Comprueba el listado/);assert.match(notifications.at(-1).subtitle,/Comprueba/);
    }
});

test('checkout cannot close during its write and a no-cash shortcut cannot open payment',()=>{
    const {vm,modals}=environment({search:''});let prevented=0;vm.saving=true;vm.guardSaleClose({preventDefault:()=>prevented++});assert.equal(prevented,1);
    vm.saving=false;vm.cashSessions=[];vm.cart=[{item:{id:1},quantity:1,price:9}];vm.openSaleConfirmation();assert.equal(modals.length,0);assert.equal(vm.mobileView,'ticket');
});
