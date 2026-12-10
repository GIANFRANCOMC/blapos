import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {parse} from '@vue/compiler-sfc';
import {compile} from '@vue/compiler-dom';
import * as Vue from 'vue';
import {renderToString} from '@vue/server-renderer';
import {countTextLength} from '../../resources/js/Shared/TextLength.js';
import {textInputLengthMixin, limitTextEdit, writeTextInputValue} from '../../resources/js/Shared/TextInputLength.js';

globalThis.window = {location: {origin: 'http://app.blapos.test'}, systemFormLimits: {saleRefund: {version: 1, fields: {
    reason: {type: 'string', lengthUnit: 'codePoint', required: true, nullable: false, maxLength: 500, messages: {required: 'Indica por qué se devuelve el dinero.', maxLength: 'Usa :max caracteres o menos.'}},
    'payment_references.*.reference': {type: 'string', lengthUnit: 'codePoint', required: false, nullable: true, maxLength: 100, messages: {maxLength: 'Usa :max caracteres o menos.'}}
}}}};
const {systemFieldAttrs} = await import('../../resources/js/System/Helpers/SystemFormLimits.js');
const {generalConfig} = await import('../../resources/js/System/Helpers/Constants.js');
const {formatRefundAmount, refundVariant, refundForm, refundErrors, refundPayload, refundLabels} = await import('../../resources/js/System/Pages/Sales/sales/saleRefund.js');

const modalSource = readFileSync(new URL('../../resources/js/System/Pages/Sales/sales/SaleRefundModal.vue', import.meta.url), 'utf8');
const listSource = readFileSync(new URL('../../resources/js/System/Pages/Sales/sales/list.vue', import.meta.url), 'utf8');
const deferred = () => {let resolve; const promise = new Promise(yes => {resolve = yes;}); return {promise, resolve};};
const preview = overrides => ({sale: {id: 8, code: 'BV1-00000008', amount: '37.505', currencySign: 'S/', branchName: 'Sucursal A', originalCashSessionId: 3}, eligible: true, canRefund: true, confirmationToken: 'signed-preview', sessions: [{id: 3, label: 'Caja A · Turno 3'}], payments: [{id: 1, name: 'Efectivo', amount: '10.000', referenceRequired: false}, {id: 2, name: 'Tarjeta', variantName: 'Mastercard', amount: '27.505', referenceRequired: true}], refund: null, ...overrides});
const audit = () => ({uuid: 'refund-uuid', amount: '37.505', reason: 'Devolución de prueba', createdAt: '2026-12-04T12:00:00-05:00', createdBy: 'Operador A', cashSessionLabel: 'Caja A · Turno 3', payments: [{name: 'Efectivo', amount: '10.000', reference: null, cashMovementId: 10}, {name: 'Tarjeta', variantName: 'Mastercard', amount: '27.505', reference: 'DEV-CARD-1', cashMovementId: 11}]});
const ok = data => ({bool: true, data: {bool: true, data}});

function environment({get = async () => ok(preview()), post = async () => ok({refund: audit(), saleId: 8, alreadyRecorded: false}), confirm = async () => true} = {}) {
    const reads = [], writes = [], confirmations = [], notices = [], emitted = [], overlays = [], focuses = [], modals = [];
    const element = {classList: {contains: () => false}, querySelector: () => ({focus: () => focuses.push('close')})};
    const deps = {
        FormModal: {}, FgButton: {}, FgField: {}, FgSelect: {}, FgListLoading: {}, FgEmptyState: {}, InputText: {}, InputTextArea: {}, systemFieldAttrs,
        document: {getElementById: () => element, activeElement: {}}, window: {bootstrap: {Modal: {getInstance: () => ({hide: () => modals.push('hide')})}}},
        Requests: {get: async options => {reads.push(options); return get(options);}, post: async options => {writes.push(options); return post(options);}, valid: ({result}) => Boolean(result?.bool && result?.data?.bool)},
        Alerts: {confirmAction: async options => {confirmations.push(options); return confirm(options);}, toastrs: value => notices.push(value), showStackedModal: options => modals.push(options)},
        Utils: {legibleFormatDate: ({dateString}) => dateString},
        beginFormValidation: async options => ({close: async () => {}, showErrors: async details => {overlays.push(details); return {field: Object.keys(details.errors)[0]};}}),
        showFormValidationDialog: async details => {overlays.push(details); return {field: Object.keys(details.errors)[0]};},
        focusValidationField: (_, field) => focuses.push(field), showModalWithFocusReturn: (...args) => modals.push(args), clearModalFocusReturn() {},
        formatRefundAmount, refundVariant, refundForm, refundErrors, refundPayload, refundLabels
    };
    const code = parse(modalSource).descriptor.script.content.replace(/^import .*;\s*$/gm, '').replace('export default', 'return');
    const component = new Function(...Object.keys(deps), code)(...Object.values(deps));
    const vm = {...component.data(), allowed: true, modalId: 'refund-modal', $refs: {form: {}}, $nextTick: async callback => callback?.(), $emit: (...args) => emitted.push(args)};
    for(const [key, method] of Object.entries(component.methods)) vm[key] = method.bind(vm);
    for(const [key, getter] of Object.entries(component.computed)) Object.defineProperty(vm, key, {get: () => getter.call(vm)});
    return {vm, component, reads, writes, confirmations, notices, emitted, overlays, focuses, modals};
}

function fill(vm) {vm.form.reason = '  Devolución solicitada  '; vm.form.references[2] = ' DEV-CARD-1 '; vm.form.confirmed = true;}

test('historical refund money preserves its third decimal without floating-point calculations', () => {
    assert.equal(formatRefundAmount('37.505'), '37.505');
    assert.equal(formatRefundAmount('37.500'), '37.50');
    assert.equal(formatRefundAmount('999999999999.999'), '999,999,999,999.999');
    assert.equal(formatRefundAmount('0.001'), '0.001');
    assert.equal(formatRefundAmount('not money'), '—');
});

test('review selects an authorized original session and otherwise requires a choice between open sessions', () => {
    assert.equal(refundForm(preview()).cash_session_id, 3);
    assert.equal(refundForm(preview({sessions: [{id: 4}, {id: 5}]})).cash_session_id, null);
    assert.equal(refundForm(preview({sessions: [{id: 4}]})).cash_session_id, 4);
    const result = refundForm(preview(), {cash_session_id: 999, reason: 'Keep this', confirmed: true, references: {2: 'Keep reference', 999: 'Remove'}});
    assert.equal(result.cash_session_id, 3); assert.equal(result.reason, 'Keep this'); assert.equal(result.confirmed, false);
    assert.deepEqual(result.references, {1: '', 2: 'Keep reference'});
});

test('refund validation names payment-specific corrections and sends no editable amounts or payment methods', () => {
    const review = preview(), form = refundForm(review);
    form.reason = ' '; form.references[2] = ' ';
    assert.deepEqual(Object.keys(refundErrors(form, review)).sort(), ['confirmed', 'payment_references.1.reference', 'reason']);
    assert.equal(refundLabels(review)['payment_references.1.reference'], 'Constancia de Tarjeta · Mastercard');
    form.confirmed = true; form.reason = ' Motivo válido '; form.references[2] = ' DEV-1 '; form.amount = 999; form.payment_method_id = 999;
    assert.deepEqual(refundErrors(form, review), {});
    assert.deepEqual(refundPayload(form, review), {cash_session_id: 3, reason: 'Motivo válido', confirmation_token: 'signed-preview', confirmed: true, payment_references: [{sale_payment_id: 1, reference: ''}, {sale_payment_id: 2, reference: 'DEV-1'}]});
    form.reason = '😀'.repeat(500); form.references[2] = '😀'.repeat(100);
    assert.deepEqual(refundErrors(form, review), {});
    form.reason += '😀'; form.references[2] += '😀';
    assert.deepEqual(refundErrors(form, review), {reason: 'Usa 500 caracteres o menos.', 'payment_references.1.reference': 'Usa 100 caracteres o menos.'});
});

test('refund modal loads only on demand and readers can inspect an existing audit without a mutation form', async () => {
    const env = environment({get: async () => ok(preview({canRefund: false, refund: audit()}))});
    env.vm.allowed = false;
    assert.equal(env.reads.length, 0);
    await env.vm.open({id: 8});
    assert.equal(env.reads.length, 1); assert.equal(env.reads[0].route, '/sales/8/refund');
    assert.equal(env.vm.preview.refund.uuid, 'refund-uuid'); assert.equal(env.vm.canSubmit, false);
    assert.equal(await env.vm.submit(), false); assert.equal(env.writes.length, 0);
});

test('late previews cannot overwrite another sale or publish after the modal closes', async () => {
    for(const closed of [false, true]) {
        const slow = deferred(), env = environment({get: ({route}) => route.includes('/8/') ? slow.promise : Promise.resolve(ok(preview({sale: {...preview().sale, id: 9, code: 'BV1-9'}})))});
        const first = env.vm.open({id: 8});
        if(closed) {env.vm.beforeHide(); env.vm.hidden();}
        else await env.vm.open({id: 9});
        slow.resolve(ok(preview())); await first;
        assert.equal(env.vm.preview?.sale.id ?? null, closed ? null : 9);
    }
});

test('validation opens the shared field dialog before any confirmation or write and keeps entered data', async () => {
    const env = environment(); await env.vm.open({id: 8});
    env.vm.form.reason = ' '; env.vm.form.references[2] = ' ';
    assert.equal(await env.vm.submit(), false);
    assert.equal(env.overlays.length, 1); assert.equal(env.overlays[0].labels.reason, 'Motivo del reembolso');
    assert.equal(env.confirmations.length, 0); assert.equal(env.writes.length, 0); assert.equal(env.vm.form.reason, ' ');
    assert.equal(env.vm.busy, false); assert.equal(env.vm.visible, true);
});

test('confirmation states the exact historical money and keeps the editor open when declined', async () => {
    const env = environment({confirm: async () => false}); await env.vm.open({id: 8}); fill(env.vm);
    assert.equal(await env.vm.submit(), false);
    assert.equal(env.confirmations[0].confirmTone, 'danger'); assert.equal(env.confirmations[0].actionIcon, 'warning');
    assert.match(env.confirmations[0].text, /S\/ 37\.505/); assert.match(env.confirmations[0].text, /dinero ya fue devuelto/); assert.match(env.confirmations[0].text, /stock no se modificará/);
    assert.equal(env.writes.length, 0); assert.equal(env.vm.visible, true); assert.equal(env.vm.form.reason, '  Devolución solicitada  ');
});

test('pending confirmations block duplicate submissions and permission loss or unmount prevents writing', async () => {
    for(const interruption of ['none', 'permission', 'closed', 'unmount']) {
        const decision = deferred(), env = environment({confirm: () => decision.promise}); await env.vm.open({id: 8}); fill(env.vm);
        const submit = env.vm.submit();
        await Promise.resolve(); await Promise.resolve(); await Promise.resolve();
        assert.equal(await env.vm.submit(), false);
        if(interruption === 'permission') env.vm.allowed = false;
        if(interruption === 'closed') env.vm.hidden();
        if(interruption === 'unmount') env.component.beforeUnmount.call(env.vm);
        decision.resolve(true); await submit;
        assert.equal(env.writes.length, interruption === 'none' ? 1 : 0); assert.equal(env.vm.busy, false);
    }
});

test('success uses the stored audit, remains readable and never submits it twice', async () => {
    const env = environment(); await env.vm.open({id: 8}); fill(env.vm);
    assert.equal(await env.vm.submit(), true);
    assert.equal(env.writes.length, 1); assert.equal(env.writes[0].route, '/sales/8/refund');
    assert.equal(env.vm.preview.refund.uuid, 'refund-uuid'); assert.equal(env.vm.preview.confirmationToken, null);
    assert.equal(env.vm.visible, true); assert.equal(env.emitted.filter(([name]) => name === 'recorded').length, 1);
    assert.equal(await env.vm.submit(), false); assert.equal(env.writes.length, 1);
});

test('uncertain writes require a read before retry and can discover the already-recorded refund without posting again', async () => {
    let committed = false;
    const env = environment({get: async () => ok(preview(committed ? {refund: audit()} : {})), post: async () => {committed = true; throw Error('connection lost after commit');}});
    await env.vm.open({id: 8}); fill(env.vm);
    assert.equal(await env.vm.submit(), false); assert.equal(env.vm.needsReview, true); assert.equal(env.vm.canSubmit, false);
    assert.equal(await env.vm.submit(), false); assert.equal(env.writes.length, 1);
    assert.equal(await env.vm.loadReview({preserveForm: true}), true);
    assert.equal(env.vm.preview.refund.uuid, 'refund-uuid'); assert.equal(env.writes.length, 1);
    assert.equal(env.emitted.filter(([name]) => name === 'recorded').length, 1);
});

test('server field rejection preserves inputs and a reviewed retry renews the token and confirmation', async () => {
    let reads = 0;
    const env = environment({get: async () => ok(preview({confirmationToken: `token-${++reads}`})), post: async () => ({bool: false, code: 422, data: {msg: 'Revisa la constancia'}, errors: {'payment_references.1.reference': ['La constancia no es válida.']}})});
    await env.vm.open({id: 8}); fill(env.vm);
    assert.equal(await env.vm.submit(), false); assert.equal(env.vm.form.references[2], ' DEV-CARD-1 '); assert.equal(env.vm.needsReview, true);
    assert.equal(env.overlays.length, 1); assert.equal(env.vm.visible, true);
    await env.vm.loadReview({preserveForm: true});
    assert.equal(env.vm.preview.confirmationToken, 'token-2'); assert.equal(env.vm.form.reason, '  Devolución solicitada  '); assert.equal(env.vm.form.confirmed, false);
});

async function renderModal(state) {
    const {component} = environment();
    const render = new Function('Vue', compile(parse(modalSource).descriptor.template.content, {mode: 'function', prefixIdentifiers: true}).code)(Vue);
    const slot = {render() {return Vue.h('section', [this.$slots.body?.(), this.$slots.default?.({id: 'field', invalid: false, describedBy: null}), this.$slots.footer?.()]);}};
    const field = {props: ['error'], render() {
        const invalid = Array.isArray(this.error) ? Boolean(this.error[0]) : Boolean(this.error);
        return Vue.h('section', this.$slots.default?.({id: 'field', invalid, describedBy: invalid ? 'field-error' : undefined}));
    }};
    const button = {render() {return Vue.h('button', this.$slots.default?.());}};
    const blank = {render: () => null};
    function textControl(file, dependencies = {}) {
        const {descriptor} = parse(readFileSync(new URL(`../../resources/js/System/Components/${file}.vue`, import.meta.url), 'utf8'));
        const code = descriptor.script.content.replace(/^import .*;\s*$/gm, '').replace('export default', 'return');
        const deps = {FgField: field, LocalizedDateField: blank, useId: Vue.useId, generalConfig, countTextLength, textInputLengthMixin, limitTextEdit, writeTextInputValue, ...dependencies};
        const options = new Function(...Object.keys(deps), code)(...Object.values(deps));
        return {...options, render: new Function('Vue', compile(descriptor.template.content, {mode: 'function', prefixIdentifiers: true}).code)(Vue)};
    }
    const InputText = textControl('InputText', {InputBase: textControl('InputBase')});
    const InputTextArea = textControl('InputTextArea');
    const Page = {...component, render, data: () => ({...component.data(), visible: true, selected: {id: 8}, preview: preview(), form: refundForm(preview()), ...state}), components: {FormModal: slot, FgButton: button, FgField: field, FgSelect: blank, FgListLoading: blank, FgEmptyState: slot, InputText, InputTextArea}};
    return renderToString(Vue.createSSRApp(Page, {modalId: 'refund', allowed: true}));
}

test('audit and ineligible views expose no registration controls and preserve mixed-payment references', async () => {
    const done = await renderModal({preview: preview({refund: audit()})});
    assert.match(done, /refund-uuid/); assert.match(done, /DEV-CARD-1/); assert.match(done, /Mastercard/); assert.match(done, /37\.505/);
    assert.doesNotMatch(done, /Confirmo que el dinero|<textarea|type="submit"/);
    const denied = await renderModal({preview: preview({eligible: false, reason: 'La venta sigue activa.'})});
    assert.match(denied, /La venta sigue activa/); assert.doesNotMatch(denied, /Confirmo que el dinero|<textarea|type="submit"/);
});

test('editable refund text controls render inside the shared FG surface with invalid state and a bounded reason counter', async () => {
    const html = await renderModal({errors: {reason: 'Completa el motivo.', 'payment_references.1.reference': 'Ingresa la constancia.'}});
    assert.match(html, /class="fg-field__control"[^>]*>(?:<!--.*?-->)*<input[^>]*>/);
    assert.match(html, /class="fg-field__control fg-field__control--invalid"[^>]*>(?:<!--.*?-->)*<input[^>]*aria-invalid="true"[^>]*aria-describedby="field-error"/);
    assert.match(html, /class="fg-field__control fg-field__control--invalid"[^>]*><textarea[^>]*aria-invalid="true"[^>]*aria-describedby="field-error"/);
    assert.doesNotMatch(html, /<input[^>]*maxlength|<textarea[^>]*maxlength/);
    assert.match(html, /class="fg-field__counter">0 \/ 500</);
    assert.equal((html.match(/class="fg-field__control(?: fg-field__control--invalid)?"/g) || []).length, 3);
});

test('original payment names that already contain the variant render once in both review and audit', async () => {
    const same = {id: 2, name: 'Mastercard débito', variantName: ' Mastercard débito ', amount: '27.505', referenceRequired: true};
    assert.equal(refundVariant(same), '');
    assert.equal(refundLabels(preview({payments: [same]}))['payment_references.0.reference'], 'Constancia de Mastercard débito');
    const review = await renderModal({preview: preview({payments: [same]})});
    assert.equal((review.match(/Mastercard débito/g) || []).length, 1);
    const history = await renderModal({preview: preview({refund: {...audit(), payments: [{...same, cashMovementId: 11}]}})});
    assert.equal((history.match(/Mastercard débito/g) || []).length, 1);
});

test('list refund actions use their own capability and preserve filters and page when recording succeeds', async () => {
    const code = parse(listSource).descriptor.script.content;
    const methodSource = code.slice(code.indexOf('canOpenRefund(record)'), code.indexOf('async cancelEntity({})')).replace(/^\s*},?\s*$/, '');
    const methods = new Function(`return {${methodSource}}`)();
    const reads = [], vm = {salesDisposed: false, actions: {refund: false}, forms: {entity: {createUpdate: {extras: {modals: {actions: {data: {id: 8, email: 'keep@example.test'}}}}}}}, lists: {entity: {appliedFilters: {branch: 2}, records: {data: [{id: 8}, {id: 9}]}}}, activeListUrl: '/sales/list?cursor=page-four', listEntity: async options => reads.push(options)};
    assert.equal(methods.canOpenRefund.call(vm, {id: 8, status: 'canceled', restaurant_session_exists: true}), false);
    vm.actions.refund = true;
    assert.equal(methods.canOpenRefund.call(vm, {id: 8, status: 'active', restaurant_session_exists: true}), false);
    assert.equal(methods.canOpenRefund.call(vm, {id: 8, status: 'canceled', restaurant_session_exists: true}), true);
    vm.actions.refund = false;
    assert.equal(methods.canOpenRefund.call(vm, {id: 8, status: 'canceled', refund: audit()}), true);
    const filters = vm.lists.entity.appliedFilters;
    await methods.refundRecorded.call(vm, {saleId: 8, refund: audit()});
    assert.deepEqual(reads, [{url: '/sales/list?cursor=page-four'}]); assert.equal(vm.lists.entity.appliedFilters, filters);
    assert.equal(vm.forms.entity.createUpdate.extras.modals.actions.data.email, 'keep@example.test'); assert.equal(vm.lists.entity.records.data[0].refund.uuid, 'refund-uuid');
    assert.equal(vm.lists.entity.records.data[1].refund, undefined);
});
