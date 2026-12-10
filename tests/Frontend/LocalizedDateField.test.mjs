import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileScript, parse } from '@vue/compiler-sfc';
import { renderToString } from '@vue/server-renderer';
import * as Vue from 'vue';
import * as Calendar from '../../resources/js/Shared/LocalizedDate.js';
import * as Locale from '../../resources/js/Shared/Locale.js';

const { dateValidity, displayDate, parseDateDraft } = Calendar;

test('conserva las fechas ISO al capturar o pegar fechas y meses en español', () => {
    assert.equal(parseDateDraft('29/02/2024', 'date'), '2024-02-29');
    assert.equal(parseDateDraft('29/02/1900', 'date'), null);
    assert.equal(parseDateDraft('2024-02-29', 'date'), '2024-02-29');
    assert.equal(parseDateDraft('31/04/2024', 'date'), null);
    assert.equal(parseDateDraft(' 3/2024 ', 'month'), '2024-03');
    assert.equal(parseDateDraft('2024-00', 'month'), null);
    assert.equal(parseDateDraft('01/0001', 'month'), '0001-01');
    assert.equal(displayDate('2024-03', 'month'), '03/2024');
    assert.equal(displayDate('2024-02-29', 'date'), '29/02/2024');
});

test('conserva la hora local y admite segundos cuando la regla los permite', () => {
    assert.equal(parseDateDraft('29/02/2024 9:10', 'datetime-local'), '2024-02-29T09:10');
    assert.equal(parseDateDraft('2024-02-29T09:10:17.125', 'datetime-local'), '2024-02-29T09:10:17.125');
    assert.equal(parseDateDraft('29/02/2024 24:10', 'datetime-local'), null);
    assert.equal(parseDateDraft('29/02/2024', 'datetime-local'), null);
    assert.equal(displayDate('2024-02-29T09:10', 'datetime-local'), '29/02/2024 09:10');
    assert.match(dateValidity('2024-02-29T09:10:17', { type: 'datetime-local' }), /intervalo permitido/);
    assert.equal(dateValidity('2024-02-29T09:10:17', { type: 'datetime-local', step: 1 }), '');
});

test('valida obligatoriedad, límites e intervalos con mensajes en español', () => {
    assert.equal(dateValidity('', { type: 'date', required: true }), 'Completa este campo.');
    assert.equal(dateValidity('29/02', { type: 'date' }), 'Ingresa un valor válido con el formato indicado.');
    assert.equal(dateValidity('25/12/2024', { type: 'date', min: '2024-12-26' }), 'El valor mínimo es 26/12/2024.');
    assert.equal(dateValidity('03/2025', { type: 'month', max: '2025-02' }), 'El valor máximo es 02/2025.');
    assert.equal(dateValidity('2024-12-01T12:15', { type: 'datetime-local', min: '2024-12-01T12:30' }), 'El valor mínimo es 01/12/2024 12:30.');
    assert.equal(dateValidity('2024-12-20', { type: 'date', min: '2024-12-02', step: 2 }), '');
    assert.match(dateValidity('2024-12-21', { type: 'date', min: '2024-12-02', step: 2 }), /intervalo permitido/);
});

test('renderiza el campo visible y conserva el contrato de envío, referencias y atributos', async () => {
    const url = new URL('../../resources/js/Shared/LocalizedDateField.vue', import.meta.url);
    const { descriptor, errors } = parse(readFileSync(url, 'utf8'));
    assert.deepEqual(errors, []);
    const modules = { vue: Vue, './LocalizedDate.js': Calendar, './Locale.js': Locale };
    const script = compileScript(descriptor, { id: 'calendario', inlineTemplate: true }).content;
    const compiled = script.replace(/import\s+\{([^}]+)\}\s+from\s+['"]([^'"]+)['"]\s*;?/g, (_, names, source) => {
        const alias = names.replace(/ as /g, ': ');
        return 'const {' + alias + '} = modules[' + JSON.stringify(source) + '];\n';
    }).replace('export default', 'return');
    const field = new Function('modules', compiled)(modules);
    const render = (props) => renderToString(Vue.createSSRApp({
        render: () => Vue.h(field, { type: 'date', modelValue: '2024-02-29', id: 'fecha-inicio', name: 'from', required: true, 'aria-describedby': 'fecha-ayuda', ...props }),
    }));

    const html = await render({});
    assert.match(html, /<input[^>]*id="fecha-inicio"[^>]*aria-describedby="fecha-ayuda"[^>]*value="29\/02\/2024"[^>]*placeholder="dd\/mm\/aaaa"[^>]*required[^>]*type="text"/);
    assert.match(html, /<input type="hidden" name="from" value="2024-02-29"/);
    assert.match(html, /<button[^>]*aria-label="Calendario"[^>]*aria-haspopup="dialog"/);
    assert.doesNotMatch(await render({ readonly: true }), /<button/);
});
