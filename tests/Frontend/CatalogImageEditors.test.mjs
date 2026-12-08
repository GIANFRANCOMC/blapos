import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {parse} from '@vue/compiler-sfc';
import * as images from '../../resources/js/Shared/catalogImages.js';
import * as productConfig from '../../resources/js/System/Components/Catalogs/Products/productFormConfig.js';
import * as subscriptionValidation from '../../resources/js/System/Pages/Catalogs/subscriptions/subscriptionValidation.js';

const read = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const editors = [
    {file:'resources/js/System/Components/Catalogs/Products/ProductEditor.vue',entity:'products'},
    {file:'resources/js/System/Pages/Catalogs/services/main.vue',entity:'services'},
    {file:'resources/js/System/Pages/Catalogs/subscriptions/main.vue',entity:'subscriptions'}
];
function component(file, overrides = {}) {
    const script = parse(read(file)).descriptor.script.content;
    const dependencies = {};
    for(const [,specifier] of script.matchAll(/^import (.+) from .+;$/gm)) {
        const names = specifier.startsWith('{') ? specifier.slice(1,-1).split(',') : [specifier.replace(/^\* as /,'')];
        for(const name of names) dependencies[name.trim()] = {};
    }
    for(const [name, value] of Object.entries({...productConfig, ...subscriptionValidation, ...images})) if(Object.hasOwn(dependencies,name)) dependencies[name]=value;
    Object.assign(dependencies,{
        Requests:{config:()=>({routes:{store:'/recipes',update:'/recipes'}})},
        Forms:{validateFormData:()=>({bool:true,errors:{}})},
        Utils:{normalizeNumber:value=>Number(value||0)},
        validateCatalogCommission(){},validateCatalogCapacity(){},validateProductExpiry(){},productToday:()=>'',isValidEan13:()=>true
    },overrides);
    return new Function(...Object.keys(dependencies),script.replace(/^import .*;\s*$/gm,'').replace('export default','return'))(...Object.values(dependencies));
}
const url = number => `https://images.example.com/item-${number}.jpg?width=600&signature=ABC_${number}`;

test('catalog image URLs preserve signed addresses and reject non-HTTP URLs, credentials and invalid hosts',()=>{
    for(const value of [url(1),'http://example.test/photo','https://example.test/photo%20one.png?key=AbC','HTTPS://example.test/photo.jpg','https://[::1]/image.png'])assert.equal(images.isCatalogImageUrl(value),true,value);
    for(const value of ['',null,{},'//example.test/a.jpg','https:example.test/a.jpg','javascript:alert(1)','data:image/png;base64,ABC','file:///photo.png','ftp://example.test/a.jpg','https://user:pass@example.test/a.jpg','https://@example.test/a.jpg','https://example.test/a b.jpg','https://example.test/a\\b.jpg','https://ex_ample.test/a.jpg','https://éxample.test/a.jpg','https://example.test/á.jpg',url(1)+'x'.repeat(2048)])assert.equal(images.isCatalogImageUrl(value),false,String(value));
    assert.deepEqual(images.normalizeCatalogImageUrls([' '+url(1)+' ',url(2)]),[url(1),url(2)]);
});

test('catalog image collection validates the configured maximum, duplicate rows and empty links',()=>{
    assert.equal(images.catalogImageLimit(3),3);assert.equal(images.catalogImageLimit('2'),2);
    for(const value of [null,undefined,0,-1,11,2.5,'abc'])assert.equal(images.catalogImageLimit(value),10);
    assert.deepEqual(images.validateCatalogImageUrls(Array.from({length:10},(_,index)=>url(index))),{});
    const errors = images.validateCatalogImageUrls([url(1),' '+url(1)+' ',''],2);
    assert.match(errors.image_urls[0],/hasta 2/);assert.match(errors['image_urls.1'][0],/ya está agregado/);assert.match(errors['image_urls.2'][0],/elimina esta fila/);
    assert.ok(images.validateCatalogImageUrls('wrong').image_urls);
    assert.equal(images.catalogImagesChanged([url(1),url(2)],[url(2),url(1)]),true);
    assert.equal(images.catalogImagesChanged([' '+url(1)+' '],[url(1)]),false);
});

test('image editor uses the declared URL maximum and message from the request contract', () => {
    const contract = {version:1, maxItems:1, maxLength:28, lengthUnit:'codePoint',
        messages:{maxItems:'Agrega como máximo :max enlaces de imagen.', maxLength:'Usa un enlace de imagen de hasta :max caracteres.'}};
    const allowed = 'https://example.test/a.jpgxx';
    assert.equal(allowed.length, contract.maxLength);
    assert.deepEqual(images.validateCatalogImageUrls([allowed], 10, contract), {});
    assert.deepEqual(images.validateCatalogImageUrls([allowed, allowed + 'x'], 10, contract), {
        image_urls: ['Agrega como máximo 1 enlaces de imagen.'],
        'image_urls.1': ['Usa un enlace de imagen de hasta 28 caracteres.']
    });
    const source = read('resources/js/System/Components/Catalogs/CatalogImageLinks.vue');
    assert.match(source, /:maxlength="limits.maxLength"/);
    assert.match(source, /validateCatalogImageUrls\(this.urls, this.maximum, this.validation\)/);
});

test('image editor enforces add/remove/reorder bounds and cannot mutate while disabled',()=>{
    const options=component('resources/js/System/Components/Catalogs/CatalogImageLinks.vue');
    const emitted=[],focus=[];
    const vm={urls:[url(1)],limit:2,disabled:false,touched:{},focusRow:index=>focus.push(index),$emit(_event,values){emitted.push(values);this.urls=values;}};
    options.methods.add.call(vm);assert.deepEqual(vm.urls,[url(1),'']);assert.equal(focus.at(-1),1);
    options.methods.add.call(vm);assert.equal(emitted.length,1);
    options.methods.update.call(vm,1,url(2));options.methods.move.call(vm,1,-1);assert.deepEqual(vm.urls,[url(2),url(1)]);
    options.methods.move.call(vm,0,-1);assert.equal(emitted.length,3);
    options.methods.remove.call(vm,0);assert.deepEqual(vm.urls,[url(1)]);assert.equal(focus.at(-1),0);
    vm.disabled=true;for(const [method,args] of [['add',[]],['update',[0,url(3)]],['move',[0,1]],['remove',[0]]])options.methods[method].call(vm,...args);
    assert.deepEqual(vm.urls,[url(1)]);assert.equal(emitted.length,4);
    const source=read('resources/js/System/Components/Catalogs/CatalogImageLinks.vue');
    assert.doesNotMatch(source,/type=["']file|FileReader|FormData|dragover|drop\.prevent/);
    assert.match(source,/text-bottom-info="[^"\n]*\|\| \[\]"/);
});

test('preview URLs load existing images and wait for blur/Enter after editing',()=>{
    const options=component('resources/js/System/Components/Catalogs/CatalogImageLinks.vue');
    const vm={urls:[url(1)],previewUrls:[],pendingUrls:null,touched:{},disabled:false,limits:images.catalogImageValidation(),previewUrl:options.methods.previewUrl,$emit(_event,values){this.urls=values;}};
    const sync=values=>options.watch.modelValue.handler.call(vm,values);
    sync(vm.urls);assert.deepEqual(vm.previewUrls,[url(1)]);
    options.methods.update.call(vm,0,url(2));sync(vm.urls);assert.deepEqual(vm.previewUrls,[url(1)],'typing leaves the existing preview untouched');
    options.methods.commitPreview.call(vm,0);assert.deepEqual(vm.previewUrls,[url(2)]);
    options.methods.update.call(vm,0,'data:image/png,AA');sync(vm.urls);options.methods.commitPreview.call(vm,0);assert.equal(vm.previewUrls[0],'');
    sync([url(3)]);assert.deepEqual(vm.previewUrls,[url(3)],'opening another record loads its saved preview');
});

for(const {file,entity} of editors) {
    test(`${entity} preserves an unchanged gallery after the limit is reduced and validates changed links`,()=>{
        const options=component(file);
        const context={isUpdate:true,originalImageUrls:[url(1),url(2)],options:{catalog_image_limit:1},MODULE:{errorLabels:{}},validationRules:{},internalCodePayload:()=>({})};
        const values={image_urls:[url(1),url(2)],inventory:[{minimum_stock:0}],commission_type:'none'};
        let result=options.methods.validateFormData.call(context,{...values});assert.equal(result.bool,true);
        result=options.methods.validateFormData.call(context,{...values,image_urls:[url(2),url(1)]});assert.equal(result.bool,false);assert.ok(result.errors.image_urls);
        result=options.methods.validateFormData.call(context,{...values,image_urls:['data:image/png,AA']});assert.equal(result.bool,false);assert.ok(result.errors['image_urls.0']);
    });
    test(`${entity} omits unchanged images on PATCH and sends explicit gallery changes`,async()=>{
        const sent=[];
        const options=component(file,{
            Requests:{config:()=>({routes:{}}),patch:async request=>{sent.push(request);return{bool:false,code:403,data:{}};},valid:()=>false},
            Forms:{prepareFormData:value=>value,handleFormResponseErrors(){}},Utils:{cloneJson:value=>JSON.parse(JSON.stringify(value))},Alerts:{generateAlert:message=>{throw message.messages[0];}}
        });
        const form={data:{id:7,image_urls:[url(1),url(2)],inventory:[]},errors:{},extras:{modals:{default:{id:'test'}}}};
        const vm={entity,forms:{[entity]:{createUpdate:form}},productForm:form,originalImageUrls:[url(1),url(2)],MODULE:{formFieldConfig:{},errorLabels:{}},config:{messages:{}},routeActions:{update:'/catalog/7'},isSaving:false,planValidation:{ready:true},planErrorAliases:()=>({}),isDefined:value=>value!=null,internalCodePayload:()=>({}),validateFormData:()=>({bool:true,errors:{}}),getValidationAliases:()=>({}),beginEntityFeedback:async()=>({active:true,close:async()=>{}})};
        await options.methods.saveEntity.call(vm);assert.equal(Object.hasOwn(sent[0].data,'image_urls'),false);
        form.data.image_urls=[url(2),url(1)];await options.methods.saveEntity.call(vm);assert.deepEqual(sent[1].data.image_urls,[url(2),url(1)]);
        form.data.image_urls=[];await options.methods.saveEntity.call(vm);assert.deepEqual(sent[2].data.image_urls,[]);
    });
}

test('recipe uses the item gallery, preserves untouched links and replaces draft images when the item changes',()=>{
    const options=component('resources/js/System/Pages/Catalogs/recipes/main.vue');
    const item={id:7,image_urls:[url(1),url(2)]};
    const form=options.methods.mapRecordToForm.call({}, {id:1,item,components:[],dish_toppings:[],options:[]});
    const vm={form,originalImageUrls:[...item.image_urls],currencies:[]};
    assert.equal(Object.hasOwn(options.methods.buildPayload.call(vm),'image_urls'),false);
    vm.form.image_urls=[url(2),url(1)];assert.deepEqual(options.methods.buildPayload.call(vm).image_urls,[url(2),url(1)]);
    vm.form.image_urls=[];assert.deepEqual(options.methods.buildPayload.call(vm).image_urls,[]);
    options.methods.setRecipeItemImages.call(vm,{id:8,image_urls:[url(3)]});assert.deepEqual(vm.form.image_urls,[url(3)]);assert.deepEqual(vm.originalImageUrls,[url(3)]);
    vm.form.image_urls.push(url(4));assert.deepEqual(vm.originalImageUrls,[url(3)]);assert.deepEqual(item.image_urls,[url(1),url(2)]);
    options.methods.setRecipeItemImages.call(vm,{id:8,image_urls:[url(3)]});assert.deepEqual(vm.form.image_urls,[url(3),url(4)],'reselecting the same item preserves its draft gallery');
});

test('all editors register an Images tab and keep the server-provided limit',()=>{
    for(const {file} of editors)assert.match(read(file),/<CatalogImageLinks[^>]*maximum="options\.catalog_image_limit"/);
    for(const name of ['products','services','subscriptions'])assert.match(read(`resources/js/System/Pages/Catalogs/${name}/main.vue`),/this\.options\.catalog_image_limit = response\.data\.config\.catalog_image_limit/);
    assert.ok(productConfig.FORM_TABS.find(tab=>tab.id==='images').fields.includes('image_urls'));
    const recipe=component('resources/js/System/Pages/Catalogs/recipes/main.vue');
    assert.equal(recipe.computed.errorsByTab.call({errors:{'image_urls.0':['Inválido']}}).images.size,1);
});
