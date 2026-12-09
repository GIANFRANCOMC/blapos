import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {parse,compileScript} from '@vue/compiler-sfc';
import {parse as parseJs} from '@babel/parser';
import {compile} from '@vue/compiler-dom';
import * as Vue from 'vue';
import {renderToString} from 'vue/server-renderer';
import {emptyCursorPagination} from '../../resources/js/System/Helpers/CursorPagination.js';
import {createLatestRequest,LatestListRequestMixin} from '../../resources/js/System/Helpers/LatestRequest.js';
import {fetchCatalogPage,catalogQueryError,hasCatalogCursor,loadCatalogEntityPage} from '../../resources/js/System/Components/Catalogs/catalogDirectory.js';
import {ALL_CATALOG_STATUSES} from '../../resources/js/System/Components/Catalogs/catalogFilterOptions.js';
import {catalogColumns} from '../../resources/js/System/Components/Catalogs/catalogColumns.js';

const read=file=>readFileSync(new URL(`../../${file}`,import.meta.url),'utf8');
const page=(id=1,next=null,previous=null)=>({...emptyCursorPagination(),per_page:10,count:1,data:[{id,name:`Registro ${id}`}],next_page_url:next,prev_page_url:previous,has_next_page:Boolean(next),has_previous_page:Boolean(previous)});
const pending=()=>{let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no;});return{promise,resolve,reject};};
const flush=async()=>{for(let step=0;step<5;step++){await Promise.resolve();await Vue.nextTick();}};

function moduleScenario(entity,transport){
    const source=read(`resources/js/System/Pages/Catalogs/${entity}/main.vue`);
    const script=parse(source).descriptor.script.content;
    const dependencies={};
    for(const[,specifier]of script.matchAll(/^import (.+) from .+;$/gm))for(const name of specifier.startsWith('{')?specifier.slice(1,-1).split(','):[specifier.replace(/^\* as /,'')])dependencies[name.trim()]={};
    const calls=[],exports=[];
    const list={filters:{filter_by:null,word:''},appliedFilters:null,extras:{loading:false,route:`/${entity}/list`},records:emptyCursorPagination()};
    const states=[{code:'active',label:'Activo'},{code:'inactive',label:'Inactivo'}];
    const control=createLatestRequest();
    const requestPage=(options,signal)=>fetchCatalogPage(options,signal,{get:async(route,config)=>{calls.push({route,...config});return transport?transport(route,config):{data:page()};}});
    Object.assign(dependencies,{
        emptyCursorPagination,ALL_CATALOG_STATUSES,catalogQueryError,hasCatalogCursor,
        Forms:{initFormData:structuredClone},Utils:{cloneJson:structuredClone,isDefined:({value})=>value!=null},
        Requests:{config:()=>({routes:{list:`/${entity}/list`}})},
        fetchCatalogPage:requestPage,
        loadCatalogEntityPage:(view,options)=>loadCatalogEntityPage(view,{...options,requestPage}),
        downloadCatalogList:async options=>exports.push(options),
        initCrudModule:()=>({lists:{[entity]:list},forms:{[entity]:{createUpdate:{data:{},errors:{}}}},options:{statuses:states},config:{entity:{routes:{export:`/${entity}/export`}}}})
    });
    const component=new Function(...Object.keys(dependencies),script.replace(/^import .*;\s*$/gm,'').replace('export default','return'))(...Object.values(dependencies));
    const vm={...component.data(),initialLoading:false,entityListRequest:control,beginEntityListRequest:()=>control.start(),
        runLatestEntityListRequest:LatestListRequestMixin.methods.runLatestEntityListRequest};
    if(entity==='recipes')vm.statuses=states;
    for(const[name,getter]of Object.entries(component.computed))Object.defineProperty(vm,name,typeof getter==='function'?{get:()=>getter.call(vm)}:{get:()=>getter.get.call(vm),set:value=>getter.set.call(vm,value)});
    for(const[name,method]of Object.entries(component.methods))if(typeof method==='function')vm[name]=method.bind(vm);
    return{vm,calls,exports,source,states,load:link=>entity==='recipes'?vm.listRecipes(link):vm.listEntity(link),records:()=>entity==='recipes'?vm.records:vm.entityList.records};
}

for(const entity of ['services','subscriptions','recipes','categories','brands']){
    test(`${entity}: opaque navigation keeps its own endpoint, ten rows and applied filters`,async()=>{
        const env=moduleScenario(entity);const{vm,calls,states}=env;
        if(entity==='recipes'){vm.filterBy={code:'name'};vm.word='aplicado';vm.statusFilter=states[1];await vm.searchRecipes();vm.word='borrador';vm.statusFilter=states[0];}
        else{vm.entityList.filters={filter_by:{code:'name'},word:'aplicado',status:states[1]};await vm.handleSearch();vm.entityList.filters={filter_by:{code:'all'},word:'borrador',status:states[0]};}
        const link='https://untrusted.example/other/list?cursor=opaque-next&page=99&per_page=99&status=active&word=obsoleto';
        await env.load(link);
        assert.equal(calls.at(-1).route,`/${entity}/list`);
        assert.deepEqual(calls.at(-1).params,{filter_by:'name',word:'aplicado',status:'inactive',sort_direction:vm.sortDirection,pagination:'cursor',per_page:10,cursor:'opaque-next'});
        assert.equal(vm.hasListCursor,true);
        await vm.changeSort(vm.sortDirection==='asc'?'desc':'asc');
        assert.equal(Object.hasOwn(calls.at(-1).params,'cursor'),false);
        assert.equal(calls.at(-1).params.status,'inactive');
        await env.load(link);await vm.resetListCursor();
        assert.equal(vm.hasListCursor,false);assert.equal(calls.at(-1).params.word,'aplicado');
        if(entity!=='recipes'){
            await vm.downloadRecords();
            const options=env.exports.at(-1);
            assert.equal(options.filters.status,'inactive');
            for(const key of ['cursor','pagination','per_page','page'])assert.equal(Object.hasOwn(options.filters,key),false);
        }
        assert.match(env.source,/@retry="(?:listEntity|listRecipes)\(listRequestLink\)"/);
        assert.match(env.source,/@reset="resetListCursor"/);
        assert.doesNotMatch(env.source,/current_page|\?page=/);
    });
    test(`${entity}: a failed cursor retains the requested token for retry and reset`,async()=>{
        let fail=true;
        const env=moduleScenario(entity,async()=>{if(fail)throw{response:{status:422,data:{errors:{cursor:['Expired']}}}};return{data:page(7)};});
        const link=`/${entity}/list?cursor=expired`;
        await env.load(link);
        assert.equal(env.vm.listFailed,true);assert.match(env.vm.listError,/página.*inicio/);
        assert.equal(env.vm.listRequestLink,link);assert.equal(env.records().data.length,0);
        assert.equal(env.vm.hasListCursor,true);
        fail=false;await env.load(env.vm.listRequestLink);
        assert.equal(env.calls.at(-1).params.cursor,'expired');
        assert.equal(env.vm.listFailed,false);assert.equal(env.vm.listError,'');assert.equal(env.records().data[0].id,7);
        await env.vm.resetListCursor();assert.equal(Object.hasOwn(env.calls.at(-1).params,'cursor'),false);
    });
    test(`${entity}: a late response cannot replace newer rows or stop their loader`,async()=>{
        const first=pending(),second=pending();let turn=0;
        const env=moduleScenario(entity,()=>++turn===1?first.promise:second.promise);
        const a=env.load(`/${entity}/list?cursor=old`),b=env.load(`/${entity}/list?cursor=new`);
        assert.equal(env.calls[0].signal.aborted,true);
        second.resolve({data:page(22)});await b;
        first.resolve({data:page(11)});await a;
        assert.equal(env.records().data[0].id,22);assert.match(env.vm.listRequestLink,/cursor=new/);
        assert.equal(entity==='recipes'?env.vm.loading:env.vm.entityList.extras.loading,false);
    });
}

function actual(file,dependencies={}){
    const{descriptor,errors}=parse(read(file));assert.deepEqual(errors,[]);
    let script=descriptor.scriptSetup?compileScript(descriptor,{id:file,inlineTemplate:true}).content:descriptor.script.content;
    const scope={...dependencies};
    const imports=parseJs(script,{sourceType:'module'}).program.body.filter(node=>node.type==='ImportDeclaration');
    for(const declaration of imports)for(const binding of declaration.specifiers){const name=binding.local.name;if(name in scope)continue;if(declaration.source.value==='vue')scope[name]=Vue[binding.imported.name];else throw new Error(`Missing ${name}`);}
    for(const declaration of imports.reverse())script=script.slice(0,declaration.start)+script.slice(declaration.end);
    const component=new Function(...Object.keys(scope),script.replace('export default','return'))(...Object.values(scope));
    if(!descriptor.scriptSetup)component.render=new Function('Vue',compile(descriptor.template.content,{mode:'function',prefixIdentifiers:true}).code)(Vue);
    return component;
}

const Box={render(){return Vue.h('div',{},this.$slots.default?.());}};
const Button={inheritAttrs:false,props:{disabled:Boolean},render(){return Vue.h('button',{...this.$attrs,disabled:this.disabled},this.$slots.default?.());}};
const Empty={props:['state','title','description'],render(){return Vue.h('div',{class:'fg-empty'},[Vue.h('h3',this.title),Vue.h('p',this.description),this.$slots.default?.()]);}};
const Field={props:['label'],setup(props,{slots}){const id=Vue.useId();return()=>Vue.h('label',[props.label,slots.default?.({id})]);}};
const Select={render:()=>Vue.h('select')};
const Loading={props:['label'],render(){return Vue.h('div',{role:'status'},this.label);}};
const realCursor=actual('resources/js/System/Components/CursorPaginator.vue',{FgButton:Button,separatorNumber:String});
const stateRow=actual('resources/js/System/Components/Generics/RecordListStateRow.vue',{FgButton:Button,FgListLoading:Loading,FgEmptyState:Empty});
function listComponent(cursor=realCursor){return actual('resources/js/System/Components/Catalogs/FgCatalogList.vue',{
    ResponsiveTable:Box,ActionsDropdown:Box,InitialLoadTransition:Box,ListOrderSelect:Select,FgButton:Button,FgFilterActions:Box,FgField:Field,FgSelect:Select,
    CursorPaginator:cursor,RecordListStateRow:stateRow,showFiltersCleared(){},CatalogListSkeleton:Loading,catalogColumns,ALL_CATALOG_STATUSES
});}
const listProps=(extra={})=>({kind:'services',title:'Servicios',description:'Catálogo',singular:'servicio',plural:'servicios',listTitle:'Servicios registrados',
    filterOptions:[{code:'all',label:'Todos'}],statusOptions:[ALL_CATALOG_STATUSES],filterBy:{code:'all'},word:'',status:ALL_CATALOG_STATUSES,
    records:page(),loading:false,failed:false,hasCursor:false,...extra});
const renderList=props=>renderToString(Vue.createSSRApp({render:()=>Vue.h(listComponent(),listProps(props),{row:({record})=>Vue.h('td',record.name)})}));

test('cursor footer displays visible rows without numbered pages or global totals',async()=>{
    const html=await renderList({records:{...page(1,'/services/list?cursor=next'),total:10000,current_page:8,last_page:1000}});
    assert.match(html,/Mostrando 1 servicio en esta página/);assert.match(html,/Anterior/);assert.match(html,/Siguiente/);
    assert.doesNotMatch(html,/Primera|Última|Página actual|10000|Página 8/);
    assert.match(html,/data-cursor-action="previous"[^>]*disabled/);
});

test('empty, filtered, cursor-empty and failed states keep recovery inside the table without footer',async()=>{
    const empty=await renderList({records:emptyCursorPagination(),appliedStatus:'inactive'});
    assert.match(empty,/No encontramos servicios con estos filtros/);assert.doesNotMatch(empty,/fg-cursor-pagination|Mostrando 0|fg-empty__actions/);
    const end=await renderList({records:emptyCursorPagination(),hasCursor:true});
    assert.match(end,/No hay servicios en esta página/);assert.match(end,/Volver al inicio/);assert.doesNotMatch(end,/fg-cursor-pagination|Mostrando 0/);
    const error=await renderList({records:emptyCursorPagination(),hasCursor:true,failed:true,error:'La página venció.'});
    assert.match(error,/La página venció/);assert.match(error,/Volver a intentar/);assert.match(error,/Volver al inicio/);assert.doesNotMatch(error,/fg-cursor-pagination|Mostrando 0/);
    const loading=await renderList({records:emptyCursorPagination(),loading:true});
    assert.match(loading,/Buscando servicios/);assert.doesNotMatch(loading,/Mostrando|No encontramos|Volver al inicio/);
});

function uiScenario(){
    const focused=[],emitted=[];let mounts=0,unmounts=0;
    const cursor={...realCursor,mounted(){mounts++;},unmounted(){unmounts++;}};
    const component=listComponent(cursor);
    const descendants=node=>[node,...node.children.flatMap(descendants)];
    function node(tag,text=''){return{tag,tagName:tag.toUpperCase(),text,children:[],props:{},parent:null,addEventListener(){},removeEventListener(){},focus(){focused.push(this.props['data-cursor-action']||this.tag);},scrollIntoView(){},querySelector(selector){return descendants(this).find(child=>{
        if(child.tag!=='button'||child.props.disabled)return false;
        const action=selector.match(/data-cursor-action="([^"]+)"/)?.[1];return!action||child.props['data-cursor-action']===action;
    });}};}
    const renderer=Vue.createRenderer({
        createElement:node,createText:text=>node('text',text),createComment:text=>node('comment',text),
        setText:(element,text)=>element.text=text,setElementText:(element,text)=>{element.text=text;element.children=[];},
        patchProp:(element,name,_previous,value)=>element.props[name]=value,
        insert(element,parent,anchor=null){if(element.parent){const old=element.parent.children.indexOf(element);if(old>=0)element.parent.children.splice(old,1);}const index=anchor?parent.children.indexOf(anchor):-1;parent.children.splice(index<0?parent.children.length:index,0,element);element.parent=parent;},
        remove(element){if(!element.parent)return;const index=element.parent.children.indexOf(element);if(index>=0)element.parent.children.splice(index,1);element.parent=null;},
        parentNode:element=>element.parent,nextSibling:element=>element.parent?.children[element.parent.children.indexOf(element)+1]??null
    });
    const props=Vue.reactive(listProps({records:page(1,'/services/list?cursor=next'),onPage:link=>emitted.push(['page',link]),onReset:()=>emitted.push(['reset']),onRetry:()=>emitted.push(['retry'])}));
    const root=node('root');const app=renderer.createApp({render:()=>Vue.h(component,props,{row:({record})=>Vue.h('td',record.name)})});app.mount(root);
    const text=element=>element.text+element.children.map(text).join('');
    const button=name=>descendants(root).find(child=>child.tag==='button'&&text(child).trim()===name);
    return{app,props,focused,emitted,button,counts:()=>({mounts,unmounts})};
}

test('loading preserves CursorPaginator instance and restores focus to an enabled action',async()=>{
    const ui=uiScenario();
    try{
        ui.button('Siguiente').props.onClick();assert.deepEqual(ui.emitted,[['page','/services/list?cursor=next']]);
        ui.props.loading=true;ui.props.records=emptyCursorPagination();await flush();
        assert.deepEqual(ui.counts(),{mounts:1,unmounts:0});
        ui.props.records=page(2,null,'/services/list?cursor=previous');ui.props.loading=false;await flush();
        assert.deepEqual(ui.counts(),{mounts:1,unmounts:0});assert.equal(ui.focused.at(-1),'previous');
    }finally{ui.app.unmount();}
});

test('a cursor error removes footer and reset restores focus to the search field',async()=>{
    const ui=uiScenario();
    try{
        ui.props.hasCursor=true;ui.props.records=emptyCursorPagination();ui.props.failed=true;await flush();
        assert.deepEqual(ui.counts(),{mounts:1,unmounts:1});assert.equal(ui.button('Siguiente'),undefined);
        ui.button('Volver al inicio').props.onClick();assert.deepEqual(ui.emitted,[['reset']]);
        ui.props.loading=true;ui.props.failed=false;await flush();
        ui.props.hasCursor=false;ui.props.records=page(3);ui.props.loading=false;await flush();
        assert.equal(ui.focused.at(-1),'input');
    }finally{ui.app.unmount();}
});
