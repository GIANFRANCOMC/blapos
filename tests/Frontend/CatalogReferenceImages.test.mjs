import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {parse as parseJs} from '@babel/parser';
import {parse, compileScript, compileTemplate} from '@vue/compiler-sfc';
import * as Vue from 'vue';
import {renderToString} from 'vue/server-renderer';
import * as imageHelpers from '../../resources/js/Shared/catalogImages.js';
import {getValidationIssues} from '../../resources/js/Shared/ValidationFeedback.js';

const url=index=>`https://images.example.test/catalog-${index}.png?token=AbC${index}`;
const file=entity=>`resources/js/System/Pages/Catalogs/${entity}/main.vue`;
function load(entity, overrides={}) {
    const {descriptor,errors}=parse(readFileSync(file(entity),'utf8'));
    assert.deepEqual(errors,[]);
    const script=descriptor.script.content;
    const dependencies={};
    for(const [,specifier] of script.matchAll(/^import (.+) from .+;$/gm)) {
        const names=specifier.startsWith('{')?specifier.slice(1,-1).split(','):[specifier.replace(/^\* as /,'')];
        for(const name of names)dependencies[name.trim()]={};
    }
    for(const [name,value]of Object.entries(imageHelpers))if(Object.hasOwn(dependencies,name))dependencies[name]=value;
    Object.assign(dependencies,overrides);
    return new Function(...Object.keys(dependencies),script.replace(/^import .*;\s*$/gm,'').replace('export default','return'))(...Object.values(dependencies));
}
function scenario(entity, {isUpdate=true, original=[url(1),url(2)], current=[...original], maximum=1}={}) {
    const requests=[],dialogs=[];
    const clone=value=>JSON.parse(JSON.stringify(value));
    const form={data:{id:isUpdate?7:null,image_urls:current,name:'Referencia QA',internal_code:'QA-1',status:{code:'active'}},errors:{},extras:{modals:{default:{id:'referenceModal'}}}};
    const component=load(entity,{
        Requests:{valid:()=>false,post:async request=>{requests.push(request);return{bool:false,code:403,data:{}};},patch:async request=>{requests.push(request);return{bool:false,code:403,data:{}};}},
        Utils:{cloneJson:clone},Forms:{validateFormData:()=>({bool:true,errors:{}}),prepareFormData:clone,handleFormResponseErrors(){}},Alerts:{generateAlert:options=>{throw options.messages[0];}}
    });
    const vm={entity,forms:{[entity]:{createUpdate:form}},brandForm:form,isSaving:false,isUpdate,originalImageUrls:original,options:{catalog_image_limit:maximum},validationRules:{},MODULE:{errorLabels:{},formFieldConfig:{}},config:{messages:{}},routeActions:{store:`/${entity}`,update:`/${entity}`},isDefined:value=>value!=null,internalCodePayload:()=>({}),beginEntityFeedback:async()=>({active:true,close:async()=>{}}),presentEntityErrors:async errors=>dialogs.push(errors)};
    vm.referenceValidation={normalize:clone,rules:{}};
    vm.options.catalog_image_validation={version:1,maxItems:maximum,maxLength:2048,lengthUnit:'codePoint',messages:{maxItems:'Agrega como máximo :max enlaces de imagen.'}};
    if(component.methods.validateFormData)vm.validateFormData=component.methods.validateFormData.bind(vm);
    return{component,vm,form,requests,dialogs};
}
for(const entity of ['brands','categories']) {
    test(`${entity} covers and editor preserve the shared fallback and URL-only component contract`,()=>{
        const source=readFileSync(file(entity),'utf8');
        const kind=entity==='brands'?'brand':'category';
        assert.match(source,new RegExp(`<CatalogRowIdentity kind="${kind}" :cover="record.image_urls\\?\\.\\[0\\]"`));
        assert.match(source,new RegExp(`<CatalogReferenceForm v-model:tab="activeFormTab" id-prefix="${kind}"`));
        assert.match(source,/<template #images>\s*<CatalogImageLinks/);
        assert.match(source,/<CatalogImageLinks[^>]*original-value="originalImageUrls"[^>]*maximum="options.catalog_image_limit"/);
        assert.match(source,/this\.options\.catalog_image_limit = response\.data\.config\.catalog_image_limit/);
        const {descriptor}=parse(source);
        assert.deepEqual(compileTemplate({source:descriptor.template.content,filename:file(entity),id:entity}).errors,[]);
    });
    test(`${entity} preserves an unchanged gallery when the configured maximum is reduced`,async()=>{
        const {component,vm,requests,dialogs}=scenario(entity);
        await component.methods.saveEntity.call(vm);
        assert.equal(dialogs.length,0);assert.equal(requests.length,1);
        assert.equal(Object.hasOwn(requests[0].data,'image_urls'),false);
        assert.deepEqual(vm.originalImageUrls,[url(1),url(2)]);
    });
    test(`${entity} changing a gallery enforces the latest maximum without writing`,async()=>{
        const {component,vm,requests,dialogs,form}=scenario(entity,{current:[url(2),url(1)]});
        await component.methods.saveEntity.call(vm);
        assert.equal(requests.length,0);assert.equal(dialogs.length,1);assert.equal(form.errors.image_urls[0],'Agrega como máximo 1 enlaces de imagen.');assert.equal(vm.isSaving,false);
    });
    test(`${entity} creates, reorders and explicitly clears valid galleries`,async()=>{
        for(const [isUpdate,current]of [[false,[url(3)]],[true,[url(2),url(1)]],[true,[]]]) {
            const {component,vm,requests}=scenario(entity,{isUpdate,current,maximum:3});
            await component.methods.saveEntity.call(vm);assert.equal(requests.length,1);assert.deepEqual(requests[0].data.image_urls,current);
        }
    });
    test(`${entity} rejects duplicate and unsafe URLs with indexed form feedback`,async()=>{
        for(const current of [[url(3),url(3)],['javascript:alert(1)'],['']]) {
            const {component,vm,requests,dialogs}=scenario(entity,{isUpdate:false,current,maximum:3});
            await component.methods.saveEntity.call(vm);assert.equal(requests.length,0);assert.equal(dialogs.length,1);
            assert.ok(Object.keys(dialogs[0]).some(key=>key.startsWith('image_urls.')));
        }
    });
    test(`${entity} initParams transports the configured limit`,async()=>{
        const component=load(entity,{Requests:{get:async()=>({bool:true,data:{config:{catalog_image_limit:3,statuses:[],usage_types:[]}}}),valid:()=>true}});
        const vm={options:{},routeActions:{initParams:`/${entity}/init-params`}};
        assert.equal(await component.methods.initParams.call(vm),true);assert.equal(vm.options.catalog_image_limit,3);
    });
}

test('reference tabs keep both panels mounted and mark collection and indexed errors', async () => {
    const path = 'resources/js/System/Components/Catalogs/References/CatalogReferenceForm.vue';
    const {descriptor} = parse(readFileSync(path, 'utf8'));
    let script = compileScript(descriptor, {id: 'reference-form', inlineTemplate: true}).content;
    const SectionNavigation = {
        props: ['modelValue','tabs','hasErrors','controlsPrefix'],
        render() {
            return Vue.h('nav', this.tabs.map(({id,label}) => Vue.h('button', {
                'aria-controls': `${this.controlsPrefix}-tab-${id}`,
                'aria-selected': this.modelValue === id,
                'data-invalid': this.hasErrors(id)
            }, label)));
        }
    };
    const scope = {SectionNavigation, getValidationIssues};
    const imports = parseJs(script, {sourceType: 'module'}).program.body.filter(node => node.type === 'ImportDeclaration');
    for(const entry of imports.reverse()) {
        if(entry.source.value === 'vue') for(const binding of entry.specifiers) scope[binding.local.name] = Vue[binding.imported.name];
        script = script.slice(0, entry.start) + script.slice(entry.end);
    }
    const Form = new Function(...Object.keys(scope), script.replace('export default','return'))(...Object.values(scope));
    const render = (tab, errors) => renderToString(Vue.createSSRApp({
        render: () => Vue.h(Form, {tab, errors, idPrefix: 'brand', label: 'Secciones de la marca'}, {
            default: () => Vue.h('input', {value: 'Borrador'}),
            images: () => Vue.h('input', {value: url(1), 'data-validation-field': 'image_urls.0'})
        })
    }));
    const data = await render('general', {'image_urls.0': ['Enlace inválido.']});
    assert.match(data, /aria-controls="brand-tab-general" aria-selected="true" data-invalid="false">Datos/);
    assert.match(data, /aria-controls="brand-tab-images" aria-selected="false" data-invalid="true">Imágenes/);
    assert.match(data, /id="brand-tab-images" aria-labelledby="brand-tab-trigger-images" role="tabpanel" class="fg-stack" style="display:none;"[^>]*>[\s\S]*data-validation-field="image_urls.0"/);
    const images = await render('images', {name: ['Completa el nombre.'], image_urls: ['Reduce los enlaces.']});
    assert.match(images, /aria-controls="brand-tab-general" aria-selected="false" data-invalid="true">Datos/);
    assert.match(images, /aria-controls="brand-tab-images" aria-selected="true" data-invalid="true">Imágenes/);
    assert.match(images, /id="brand-tab-general"[^>]*style="display:none;"[^>]*>[\s\S]*value="Borrador"/);
});

test('quick create keeps its minimal entry and does not overwrite reference galleries',()=>{
    const source=readFileSync('resources/js/System/Components/Catalogs/QuickCreateCatalogEntity.vue','utf8');
    assert.doesNotMatch(source,/CatalogImageLinks|image_urls/);
});
