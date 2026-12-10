import * as LocalizedDate from "../../resources/js/Shared/LocalizedDate.js";
import {getAppLocale} from "../../resources/js/Shared/Locale.js";
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import * as Vue from 'vue';
import VueSelect from 'vue-select';
import {positionSelectDropdown} from '../../resources/js/System/Helpers/SelectOverlay.js';
import {renderToString} from 'vue/server-renderer';
import {parse, compileScript} from '@vue/compiler-sfc';
import * as Numbers from '../../resources/js/Shared/Numbers.js';
import {formatValidationDetail} from '../../resources/js/Shared/ValidationFeedback.js';
import {countTextLength} from '../../resources/js/Shared/TextLength.js';
import {textInputLengthMixin, limitTextEdit, writeTextInputValue} from '../../resources/js/Shared/TextInputLength.js';

const root = new URL('../../resources/js/System/Components/', import.meta.url);
const generalConfig = {forms: {inputs: {required: '*', maxlength: 999}, errors: {styles: {default: 'text-danger'}}}};

function component(file, dependencies = {}) {
    const {descriptor, errors} = parse(readFileSync(new URL(file, root), 'utf8'), {filename: file});
    assert.deepEqual(errors, []);
    const compiled = descriptor.scriptSetup ? compileScript(descriptor, {id: file, inlineTemplate: true}) : descriptor.script;
    const scope = {...dependencies};
    const source = compiled.content.replace(/import\s+([\s\S]*?)\s+from\s+['"]([^'"]+)['"];?/g, (_, bindings, module) => {
        if(module === 'vue') {
            for(const binding of bindings.replace(/[{}]/g, '').split(',')) {
                const [original, alias = original] = binding.trim().split(/\s+as\s+/);
                scope[alias] = Vue[original];
            }
        }
        return '';
    }).replace(/^import\s+['"][^'"]+['"];?\s*$/gm, '').replace('export default', 'return');
    const result = new Function(...Object.keys(scope), source)(...Object.values(scope));
    return {result, descriptor};
}

// Ordinary options components use the runtime template compiler; setup components inline their render.
import {compile} from '@vue/compiler-dom';
function options(file, dependencies = {}) {
    const loaded = component(file, dependencies);
    if(!loaded.descriptor.scriptSetup) loaded.result.render = new Function('Vue', compile(loaded.descriptor.template.content, {mode: 'function', prefixIdentifiers: true}).code)(Vue);
    return loaded.result;
}
const FgField = options('Figma/FgField.vue', {formatValidationDetail});
const lengthDependencies = {textInputLengthMixin, limitTextEdit, writeTextInputValue};
const LocalizedDateField = options('../../Shared/LocalizedDateField.vue', {...LocalizedDate, getAppLocale});
const InputBase = options('InputBase.vue', {generalConfig, FgField, LocalizedDateField, ...lengthDependencies});
const InputText = options('InputText.vue', {InputBase, countTextLength});
const InputNumber = options('InputNumber.vue', {generalConfig, FgField, ...Numbers});
const FgSelect = options('Figma/FgSelect.vue', {VueSelect, positionSelectDropdown});
const InputDate = options('InputDate.vue', {InputBase});
const InputTextArea = options('InputTextArea.vue', {generalConfig, FgField, countTextLength, ...lengthDependencies});
const InputSelect = options('InputSelect.vue', {generalConfig, FgField});
const InputSlot = options('InputSlot.vue', {generalConfig, FgField});
const FgListLoading = options('Figma/FgListLoading.vue', {loadingIcon: 'loading.svg'});

async function render(component, props = {}, slots = {}) {
    const app = Vue.createSSRApp({render: () => Vue.h(component, props, slots)});
    return renderToString(app);
}

test('el error de un campo con etiqueta conserva el detalle y sus asociaciones sin repetir el nombre', async () => {
    const errors = ['Ingresa al menos 15 caracteres en «Número de documento».', 'Otro error posterior.'];
    const before = [...errors];
    const html = await render(FgField, {label: 'Número de documento', inputId: 'customer-document', error: errors}, {
        default: ({id, invalid, describedBy}) => Vue.h('input', {id, 'aria-invalid': invalid, 'aria-describedby': describedBy})
    });
    assert.equal((html.match(/Número de documento/g) || []).length, 1);
    assert.match(html, /Ingresa al menos 15 caracteres\.<\/small>/);
    assert.match(html, /id="customer-document-error"/);
    assert.match(html, /aria-invalid="true"/);
    assert.match(html, /aria-describedby="customer-document-error"/);
    assert.doesNotMatch(html, /Otro error posterior/);
    assert.deepEqual(errors, before);
});

test('los campos conservan las referencias cruzadas y escapan el contenido del error', async () => {
    const relation = 'Ingresa el contacto de emergencia o borra su celular.';
    const html = await render(FgField, {label: 'Contacto de emergencia', error: relation});
    assert.match(html, /Ingresa el contacto de emergencia o borra su celular\./);
    const unsafe = await render(FgField, {label: 'Nombre', error: 'No uses <img src=x onerror="alert(1)">.'});
    assert.match(unsafe, /&lt;img src=x onerror=&quot;alert\(1\)&quot;&gt;/);
    assert.doesNotMatch(unsafe, /<img/);
});

test('table loading has a visible 32px indicator and one polite status label', async () => {
    const html = await render(FgListLoading, {label: 'Buscando productos…'});
    assert.match(html, /role="status" aria-live="polite"/);
    assert.match(html, /width="32" height="32"/);
    assert.match(html, /alt(?:="")? aria-hidden="true"/);
    assert.equal((html.match(/Buscando productos…/g) || []).length, 1);
});

test('fg inputs associate the real label, required state and validation error without vendor classes', async () => {
    const html = await render(InputBase, {id: 'product-name', title: 'Nombre', modelValue: '', isRequired: true, hasTextBottom: true, textBottomInfo: ['Escribe el nombre.']});
    assert.match(html, /for="product-name"/);
    assert.match(html, /id="product-name"/);
    assert.match(html, /aria-required="true"/);
    assert.match(html, /aria-invalid="true"/);
    assert.match(html, /aria-describedby="product-name-error"/);
    assert.match(html, /id="product-name-error"[^>]*role="alert"/);
    assert.doesNotMatch(html, /class="[^"]*(?:form-control|input-group|col-xl)/);
});

test('fg text counter includes the code prefix and reserves a single counter inside the control', async () => {
    const html = await render(InputText, {title: 'Código interno', modelValue: 'ABCDEFG', maxlength: 45, counterOffset: 5, showCharCounter: true});
    assert.match(html, /maxlength="45"/);
    assert.match(html, />12<\/span> \/ 50/);
    assert.equal((html.match(/class="fg-field__counter"/g) || []).length, 1);
    assert.doesNotMatch(html, /character-counter-warning/);
});

test('shared fields use FG by default for every module without a theme provider', async () => {
    const html = await render(InputBase, {title: 'Buscar', hasDiv: true, modelValue: 'café'});
    assert.match(html, /fg-field__control/);
    assert.match(html, /value="café"/);
    assert.doesNotMatch(html, /br-form-control-group/);
});

test('fg number input keeps zero, decimal precision, disabled state and empty value distinct', async () => {
    const zero = await render(InputNumber, {title: 'Stock', modelValue: 0, decimals: 2, disabled: true});
    const empty = await render(InputNumber, {title: 'Stock', modelValue: '', decimals: 2, placeholder: 'Stock inicial'});
    assert.match(zero, /value="0\.00"/);
    assert.match(zero, / disabled/);
    assert.match(empty, /value(?:=""|(?=\s|>))/);
    assert.match(empty, /placeholder="Stock inicial"/);
});

test('fg selects retain vue-select models and expose the Spanish field name on the native search input', async () => {
    const html = await render(FgField, {label: 'Marca', inputId: 'product-brand'}, {default: () => Vue.h(FgSelect, {modelValue: {code: 1, label: 'Andes'}, options: [{code: 1, label: 'Andes'}], clearable: false})});
    assert.match(html, /id="product-brand"/);
    assert.match(html, /aria-label="Marca"/);
    assert.match(html, /Andes/);
    assert.doesNotMatch(html, /aria-labelledby="vs\d+__combobox"/);
    assert.match(html, /role="status"[^>]*>Cargando opciones…/);
    assert.doesNotMatch(html, /Loading\.\.\./);
});

test('los selectores adaptan los nombres accesibles de limpiar y quitar opciones', () => {
    const source = readFileSync(new URL('Figma/FgSelect.vue', root), 'utf8');
    const effect = parse(source).descriptor.scriptSetup.content.match(/watchPostEffect\(\(\) => \{[\s\S]+?\n\}\);/)[0];
    const node = () => ({attributes: {}, setAttribute(name, value) { this.attributes[name] = value; }});
    const combobox = node(), clear = node(), remove = node();
    const select = {value: {
        selectedValue: [{label: 'Alimentos'}], getOptionLabel: option => option.label,
        $el: {querySelector: selector => selector === '.vs__clear' ? clear : combobox, querySelectorAll: () => [remove]}
    }};

    new Function('watchPostEffect', 'select', 'label', effect)(callback => callback(), select, {value: 'Categorías'});

    assert.equal(combobox.attributes['aria-label'], 'Categorías');
    assert.deepEqual(clear.attributes, {'aria-label': 'Limpiar selección', title: 'Limpiar selección'});
    assert.deepEqual(remove.attributes, {'aria-label': 'Quitar Alimentos', title: 'Quitar Alimentos'});
});

test('shared controls keep help after the validation error and associate both descriptions', async () => {
    for(const control of [InputBase, InputText, InputDate, InputNumber, InputTextArea, InputSelect]) {
        const props = {title: 'Campo', help: 'Dato de apoyo.', hasTextBottom: true, textBottomInfo: ['Corrige este campo.']};
        const html = await render(control, props);
        const description = html.match(/aria-describedby="([^"]+)"/)[1].split(' ');
        assert.equal(description.length, 2);
        assert.match(description[0], /-error$/);
        assert.match(description[1], /-help$/);
        assert.ok(html.includes(`id="${description[0]}"`));
        assert.ok(html.includes(`id="${description[1]}"`));
        assert.ok(html.indexOf('Corrige este campo.') < html.indexOf('Dato de apoyo.'));
        const valid = await render(control, {...props, textBottomInfo: []});
        assert.match(valid, /aria-describedby="[^"]+-help"/);
        assert.doesNotMatch(valid, /role="alert"/);
        assert.ok(valid.includes('Dato de apoyo.'));
    }
});

test('vue-select and custom field slots receive error and help associations from the shared field', async () => {
    const props = {label: 'Comisión', inputId: 'commission', error: ['Selecciona una opción.'], help: 'Comisión interna.'};
    const html = await render(FgField, props, {default: () => Vue.h(FgSelect, {options: [], searchable: false})});
    assert.match(html, /aria-describedby="commission-error commission-help"/);
    assert.match(html, /aria-invalid="true"/);
    assert.ok(html.indexOf('Selecciona una opción.') < html.indexOf('Comisión interna.'));
    const custom = await render(InputSlot, {inputId: 'custom', help: 'Apoyo del control.'}, {
        input: ({id, describedBy}) => Vue.h('input', {id, 'aria-describedby': describedBy})
    });
    assert.match(custom, /id="custom" aria-describedby="custom-help"/);
    assert.ok(custom.includes('Apoyo del control.'));
});
