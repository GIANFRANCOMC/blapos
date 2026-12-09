import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import axios from 'axios';
import {parse, compileTemplate} from '@vue/compiler-sfc';
import {createOptionSearch} from '../../resources/js/Shared/Options.js';

const read = file => readFileSync(new URL('../../' + file, import.meta.url), 'utf8');
const selectorFile = 'resources/js/System/Pages/Catalogs/recipes/RecipeItemSelect.vue';
function component(file, overrides = {}) {
    const script = parse(read(file)).descriptor.script.content;
    const dependencies = {};
    for(const [, specifier] of script.matchAll(/^import (.+) from .+;$/gm)) {
        const names = specifier.startsWith('{') ? specifier.slice(1, -1).split(',') : [specifier.replace(/^\* as /, '')];
        for(const name of names) dependencies[name.trim()] = {};
    }
    Object.assign(dependencies, {createOptionSearch, Requests: {config: () => ({routes: {}})}}, overrides);
    return new Function(...Object.keys(dependencies), script.replace(/^import .*;\s*$/gm, '').replace('export default', 'return'))(...Object.values(dependencies));
}
function selector(resource = 'items', modelValue = null) {
    const options = component(selectorFile);
    const mixin = options.mixins[0];
    const vm = {resource, modelValue, ...options.data(), ...mixin.data()};
    for(const [name, method] of Object.entries({...mixin.methods, ...options.methods})) vm[name] = method.bind(vm);
    return vm;
}

test('recipe selectors compile and every ingredient group uses independent remote choices with recovery', () => {
    for(const file of [selectorFile, 'resources/js/System/Pages/Catalogs/recipes/main.vue']) {
        const {descriptor, errors} = parse(read(file), {filename: file});
        assert.deepEqual(errors, []);
        assert.deepEqual(compileTemplate({source: descriptor.template.content, filename: file, id: 'recipe-options'}).errors, []);
    }
    const main = read('resources/js/System/Pages/Catalogs/recipes/main.vue');
    assert.equal((main.match(/<RecipeItemSelect\b/g) || []).length, 4);
    assert.equal((main.match(/resource="ingredients"/g) || []).length, 3);
    const source = read(selectorFile);
    assert.match(source, /:filterable="false"/);
    assert.match(source, /Volver a intentar/);
    assert.match(source, /Cargar más artículos/);
    assert.match(source, /:model-value="modelValue"/);
});

test('recipe choices retain linked selection, isolate concurrent selectors and refresh changed galleries on reopen', async ({mock}) => {
    const requests = [];
    mock.method(axios, 'get', (url, config) => new Promise(resolve => requests.push({url, config, resolve})));
    const linked = {id: 42, name: 'Platillo vinculado', image_urls: ['https://example.test/old.webp']};
    const dish = selector('items', linked), ingredient = selector('ingredients', {id: 8, name: 'Insumo'});
    const first = dish.reloadOptions(), second = ingredient.reloadOptions();
    assert.equal(requests[0].url, '/options/recipes/items');
    assert.equal(requests[1].url, '/options/recipes/ingredients');
    requests[0].resolve({data: {bool: true, data: {records: [], page: 1, has_more: false}}});
    requests[1].resolve({data: {bool: true, data: {records: [{id: 10, name: 'Otro insumo'}], page: 1, has_more: false}}});
    await Promise.all([first, second]);
    assert.equal(dish.modelValue, linked);
    assert.deepEqual(dish.options.items.records, []);
    assert.equal(ingredient.options.ingredients.records[0].id, 10);
    const reopened = dish.reloadOptions();
    requests[2].resolve({data: {bool: true, data: {records: [{...linked, image_urls: ['https://example.test/new.webp']}], page: 1, has_more: false}}});
    await reopened;
    assert.deepEqual(dish.options.items.records[0].image_urls, ['https://example.test/new.webp']);
    assert.equal(dish.modelValue, linked);
});

test('recipe configuration failures remain recoverable and preserve the configured currency and image limit on retry', async () => {
    let failed = true;
    const notices = [];
    const options = component('resources/js/System/Pages/Catalogs/recipes/main.vue', {
        Requests: {config: () => ({routes: {initParams: '/recipes/init-params'}}), get: async () => failed ? {bool: false} : {bool: true, data: {config: {catalog_image_limit: 3, currencies: {records: [{id: 2, sign: '$'}]}, statuses: [{code: 'active', label: 'Activo'}]}}}},
        Alerts: {toastrs: notice => notices.push(notice)}
    });
    const vm = {configReady: false, catalogImageMaximum: 10, currencies: [], statuses: [], form: {status: null}};
    assert.equal(await options.methods.initParams.call(vm), false);
    assert.equal(vm.configReady, false);
    assert.equal(notices.length, 1);
    failed = false;
    assert.equal(await options.methods.initParams.call(vm), true);
    assert.equal(vm.configReady, true);
    assert.equal(vm.catalogImageMaximum, 3);
    assert.equal(vm.currencies[0].id, 2);
});
