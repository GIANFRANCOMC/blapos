import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {compileTemplate,parse} from '@vue/compiler-sfc';
import {ALL_CATALOG_STATUSES} from '../../resources/js/System/Components/Catalogs/catalogFilterOptions.js';
import {currentQueryRoute} from '../../resources/js/System/Helpers/ListState.js';
import {emptyCursorPagination} from '../../resources/js/System/Helpers/CursorPagination.js';
import {fetchCatalogPage, catalogQueryError, hasCatalogCursor, loadCatalogEntityPage} from '../../resources/js/System/Components/Catalogs/catalogDirectory.js';
import {LatestListRequestMixin} from '../../resources/js/System/Helpers/LatestRequest.js';

const statuses=[{code:'active',label:'Activo'},{code:'inactive',label:'Inactivo'}];
const file=entity=>`resources/js/System/Pages/Catalogs/${entity}/main.vue`;
function scenario(entity){
    const source=readFileSync(file(entity),'utf8');
    const {descriptor,errors}=parse(source);
    assert.deepEqual(errors,[]);
    const dependencies={};
    for(const [,specifier] of descriptor.script.content.matchAll(/^import (.+) from .+;$/gm)){
        const names=specifier.startsWith('{')?specifier.slice(1,-1).split(','):[specifier.replace(/^\* as /,'')];
        for(const name of names)dependencies[name.trim()]={};
    }
    const requests=[],exports=[];
    const list={filters:{filter_by:null,word:''},appliedFilters:null,extras:{loading:false,route:`/${entity}/list`},records:{data:[],links:[],total:0}};
    const empty=()=>({total:0,data:[],links:[]});
    const requestPage=(options,signal)=>fetchCatalogPage(options,signal,{get:async(route,{params})=>{requests.push({route,data:params});return{data:{...emptyCursorPagination(),per_page:10}};}});
    Object.assign(dependencies,{
        ALL_CATALOG_STATUSES, emptyCursorPagination, catalogQueryError, hasCatalogCursor,
        fetchCatalogPage:requestPage,
        loadCatalogEntityPage:(view,options)=>loadCatalogEntityPage(view,{...options,requestPage}),
        window:{location:{origin:'http://catalog.test'}},
        Forms:{initFormData:structuredClone},
        Utils:{cloneJson:structuredClone,isDefined:({value})=>value!=null},
        Alerts:{tooltips(){}},
        Requests:{config:()=>({routes:{list:`/${entity}/list`}}),emptyPagination:empty,get:async options=>{requests.push(options);return{bool:true,data:{...empty(),current_page:1}};}},
        downloadCatalogList:async options=>exports.push(options),
        initCrudModule:()=>({lists:{[entity]:list},forms:{[entity]:{createUpdate:{data:{},errors:{}}}},options:{statuses,actions:{export:true}},config:{entity:{routes:{export:`/${entity}/export`}}}})
    });
    const component=new Function(...Object.keys(dependencies),descriptor.script.content.replace(/^import .*;\s*$/gm,'').replace('export default','return'))(...Object.values(dependencies));
    const vm={...component.data(),initialLoading:false,$refs:{},$nextTick:callback=>callback?.(),entityListRequest:{finish(){}},beginEntityListRequest:()=>({signal:new AbortController().signal,current:()=>true}),
        runLatestEntityListRequest:LatestListRequestMixin.methods.runLatestEntityListRequest};
    if(entity==='recipes')vm.statuses=statuses;
    for(const[name,getter]of Object.entries(component.computed))Object.defineProperty(vm,name,typeof getter==='function'?{get:()=>getter.call(vm)}:{get:()=>getter.get.call(vm),set:value=>getter.set.call(vm,value)});
    for(const[name,method]of Object.entries(component.methods))if(typeof method==='function')vm[name]=method.bind(vm);
    return{vm,requests,exports,source,descriptor};
}

// Requests.get removes overridden query keys before axios serializes its data.
function requestUrl(request){
    const url=new URL(currentQueryRoute(request.route,request.data),'http://catalog.test');
    for(const[key,value]of Object.entries(request.data??{}))if(value!=null)url.searchParams.set(key,value);
    return url;
}

for(const entity of ['products','services','subscriptions']){
    test(`${entity}: Estado starts at Todos and preserves the editor's active/inactive options`,()=>{
        const{vm,source,descriptor}=scenario(entity);
        assert.deepEqual(vm.statusFilterOptions,[ALL_CATALOG_STATUSES,...statuses]);
        assert.equal(vm.filterStatusValue.code,'');
        assert.equal(Object.hasOwn(vm.getListFilters(),'status'),false);
        if(entity!=='products')assert.deepEqual(vm.statuses,statuses);
        assert.deepEqual(compileTemplate({source:descriptor.template.content,filename:file(entity),id:entity}).errors,[]);
        assert.match(source,/v-model(?::status)?="filterStatusValue"/);
        assert.match(source,entity==='products'?/label="Estado" input-id="fg-products-status"/:/:status-options="statusFilterOptions"/);
    });
    test(`${entity}: search applies Estado while draft changes stay out of order, pagination and Excel`,async()=>{
        const{vm,requests,exports}=scenario(entity);
        vm.getListFilters();
        vm.filterStatusValue=statuses[1];
        vm.filterWordValue='borrador';
        await vm.changeSort('desc');
        assert.equal(Object.hasOwn(requests.at(-1).data,'status'),false);
        assert.equal(requests.at(-1).data.word,'');
        await vm.handleSearch();
        assert.equal(requests.at(-1).data.status,'inactive');
        assert.equal(requests.at(-1).data.word,'borrador');
        vm.filterStatusValue=statuses[0];
        vm.filterWordValue='pendiente';
        await vm.listEntity({url:`/${entity}/list?cursor=qa-next&status=active&word=obsoleto`});
        const page=requestUrl(requests.at(-1));
        assert.equal(page.searchParams.get('status'),'inactive');
        assert.equal(page.searchParams.get('word'),'borrador');
        assert.equal(page.searchParams.get('cursor'),'qa-next');
        assert.equal(page.searchParams.get('sort_direction'),'desc');
        await vm.downloadRecords();
        assert.equal(exports.at(-1).filters.status,'inactive');
        assert.equal(exports.at(-1).filters.word,'borrador');
        assert.equal(exports.at(-1).filters.sort_direction,'desc');
        assert.equal(vm.entityList.filters.status.code,'active');
    });
    test(`${entity}: Todos removes a stale status from pagination and exported filters`,async()=>{
        const{vm,requests,exports}=scenario(entity);
        vm.filterStatusValue=statuses[1];
        await vm.handleSearch();
        vm.filterStatusValue=ALL_CATALOG_STATUSES;
        await vm.handleSearch();
        assert.equal(Object.hasOwn(requests.at(-1).data,'status'),false);
        await vm.listEntity({url:`/${entity}/list?cursor=qa-next&status=inactive`});
        assert.equal(requestUrl(requests.at(-1)).searchParams.has('status'),false);
        await vm.downloadRecords();
        assert.equal(Object.hasOwn(exports.at(-1).filters,'status'),false);
    });
}

test('Products clears all draft filters, applies the reset and treats status-only results as filtered',async()=>{
    const{vm,requests,source}=scenario('products');
    vm.filterStatusValue=statuses[1];
    vm.filterByValue=vm.filterByOptions[1];
    await vm.handleSearch();
    assert.equal(vm.hasAppliedFilters,true);
    assert.equal(vm.listStateTitle,'No encontramos productos con estos filtros');
    vm.filterStatusValue=ALL_CATALOG_STATUSES;
    assert.equal(vm.hasAppliedFilters,true);
    await vm.clearProductFilters();
    assert.equal(vm.hasAppliedFilters,false);
    assert.equal(vm.entityList.appliedFilters.status.code,'');
    assert.equal(vm.entityList.appliedFilters.filter_by.code,'all');
    assert.equal(Object.hasOwn(requests.at(-1).data,'status'),false);
    assert.match(source,/CatalogListSkeleton[^>]*show-status/);
    assert.match(source,/fg-catalog-filters--status/);
});

test('Shared catalogue lists expose applied Estado separately from the pending selector value',()=>{
    for(const entity of ['services','subscriptions','categories','brands'])assert.match(readFileSync(file(entity),'utf8'),/:applied-status="entityList\.appliedFilters\?\.status\?\.code"/);
    assert.match(readFileSync(file('recipes'),'utf8'),/:applied-status="appliedFilters\.status"/);
});

for(const entity of ['categories','brands']){
    test(`${entity}: Estado has Todos plus configured statuses and preserves its accessible bindings`,()=>{
        const{vm,source,descriptor}=scenario(entity);
        assert.deepEqual(vm.statusFilterOptions,[ALL_CATALOG_STATUSES,...statuses]);
        assert.equal(vm.entityList.filters.status.code,'');
        assert.deepEqual(vm.statuses,statuses);
        assert.match(source,/v-model:status="entityList\.filters\.status"/);
        assert.match(source,/:status-options="statusFilterOptions"/);
        assert.deepEqual(compileTemplate({source:descriptor.template.content,filename:file(entity),id:entity}).errors,[]);
    });
    test(`${entity}: pending Estado stays out of sorting, paging and Excel until Buscar applies it`,async()=>{
        const{vm,requests,exports}=scenario(entity);
        await vm.listEntity();
        vm.entityList.filters.status=statuses[1];
        vm.filterWordValue='borrador';
        await vm.changeSort('desc');
        assert.equal(requests.at(-1).data.status,null);
        assert.equal(requests.at(-1).data.word,'');
        await vm.handleSearch();
        assert.equal(requests.at(-1).data.status,'inactive');
        vm.entityList.filters.status=statuses[0];
        vm.filterWordValue='pendiente';
        await vm.listEntity({url:`/${entity}/list?cursor=qa-next&status=active&word=obsoleto`});
        let page=requestUrl(requests.at(-1));
        assert.equal(page.searchParams.get('cursor'),'qa-next');
        assert.equal(page.searchParams.get('status'),'inactive');
        assert.equal(page.searchParams.get('word'),'borrador');
        assert.equal(page.searchParams.get('sort_direction'),'desc');
        await vm.changeSort('asc');
        page=requestUrl(requests.at(-1));
        assert.equal(page.searchParams.has('cursor'),false);
        assert.equal(page.searchParams.get('status'),'inactive');
        assert.equal(page.searchParams.get('sort_direction'),'asc');
        await vm.downloadRecords();
        assert.deepEqual(exports.at(-1).filters,{filter_by:'all',word:'borrador',status:'inactive',sort_direction:'asc'});
        assert.equal(vm.entityList.filters.status.code,'active');
        assert.equal(vm.entityList.filters.word,'pendiente');
    });
    test(`${entity}: applying Todos removes an inherited status and exports an unfiltered Estado`,async()=>{
        const{vm,requests,exports}=scenario(entity);
        vm.entityList.filters.status=statuses[1];
        await vm.handleSearch();
        vm.entityList.filters.status=ALL_CATALOG_STATUSES;
        await vm.handleSearch();
        assert.equal(requests.at(-1).data.status,null);
        await vm.listEntity({url:`/${entity}/list?cursor=qa-next&status=inactive`});
        assert.equal(requestUrl(requests.at(-1)).searchParams.has('status'),false);
        await vm.downloadRecords();
        assert.equal(exports.at(-1).filters.status,null);
    });
}

test('Recipes keeps Estado as a draft option and the applied value as a scalar API filter',async()=>{
    const{vm,requests,source,descriptor}=scenario('recipes');
    assert.deepEqual(vm.statusFilterOptions,[ALL_CATALOG_STATUSES,...statuses]);
    assert.equal(vm.statusFilter.code,'');
    assert.equal(vm.appliedFilters.status,null);
    vm.statusFilter=statuses[1];
    vm.word='borrador de platillo';
    vm.filterBy=vm.filterOptions[1];
    await vm.changeSort('asc');
    assert.deepEqual(requests.at(-1).data,{filter_by:'all',word:'',status:null,sort_direction:'asc',pagination:'cursor',per_page:10});
    await vm.searchRecipes();
    assert.deepEqual(vm.appliedFilters,{filter_by:'name',word:'borrador de platillo',status:'inactive'});
    assert.equal(requests.at(-1).data.status,'inactive');
    vm.statusFilter=statuses[0];
    vm.word='pendiente';
    await vm.listRecipes({url:'/recipes/list?cursor=qa-next&status=active&word=obsoleto&sort_direction=desc'});
    const page=requestUrl(requests.at(-1));
    assert.equal(page.searchParams.get('cursor'),'qa-next');
    assert.equal(page.searchParams.get('status'),'inactive');
    assert.equal(page.searchParams.get('word'),'borrador de platillo');
    assert.equal(page.searchParams.get('sort_direction'),'asc');
    await vm.changeSort('desc');
    assert.equal(requestUrl(requests.at(-1)).searchParams.has('cursor'),false);
    assert.equal(requests.at(-1).data.status,'inactive');
    assert.equal(vm.statusFilter.code,'active');
    assert.equal(vm.word,'pendiente');
    assert.match(source,/:allow-export="false"/);
    assert.deepEqual(compileTemplate({source:descriptor.template.content,filename:file('recipes'),id:'recipes'}).errors,[]);
});

test('Recipes Todos clears Estado from a previously filtered pagination URL',async()=>{
    const{vm,requests}=scenario('recipes');
    vm.statusFilter=statuses[1];
    await vm.searchRecipes();
    vm.statusFilter=ALL_CATALOG_STATUSES;
    await vm.searchRecipes();
    assert.equal(vm.appliedFilters.status,null);
    await vm.listRecipes({url:'/recipes/list?cursor=qa-next&status=inactive'});
    const page=requestUrl(requests.at(-1));
    assert.equal(page.searchParams.get('cursor'),'qa-next');
    assert.equal(page.searchParams.has('status'),false);
    assert.equal(requests.at(-1).data.status,null);
});
