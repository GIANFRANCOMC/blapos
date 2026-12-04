import assert from 'node:assert/strict';
import test, {beforeEach, afterEach} from 'node:test';
import {readFileSync, existsSync} from 'node:fs';
import {parse, compileScript} from '@vue/compiler-sfc';
import {parse as parseJs} from '@babel/parser';
import {compile} from '@vue/compiler-dom';
import * as Vue from 'vue';
import {renderToString} from 'vue/server-renderer';
import VueSelect from 'vue-select';
import {emptyCursorPagination} from '../../resources/js/System/Helpers/CursorPagination.js';
import {createLatestRequest} from '../../resources/js/System/Helpers/LatestRequest.js';
import {separatorNumber, formatCurrencyAmount, compareNumbers} from '../../resources/js/Shared/Numbers.js';
import {formatValidationDetail} from '../../resources/js/Shared/ValidationFeedback.js';
import {positionSelectDropdown} from '../../resources/js/System/Helpers/SelectOverlay.js';
import {cashHistoryError, cashHistoryFilterErrors, cashHistoryFilters, emptyCashHistoryFilters} from '../../resources/js/System/Pages/Finance/cash_registers/cashRegisterHistory.js';
import * as Summary from '../../resources/js/System/Pages/Finance/cash_registers/cashRegisterSummary.js';
import {cashRegisterTabs} from '../../resources/js/System/Pages/Finance/cash_registers/cashRegisterWorkspace.js';
import * as Records from '../../resources/js/System/Pages/Finance/cash_registers/cashRegisterRecords.js';
import * as Forms from '../../resources/js/System/Pages/Finance/cash_shared/cashForms.js';

const dir='resources/js/System/Pages/Finance/cash_registers/', components='resources/js/System/Components/';
const read=path=>readFileSync(new URL('../../'+path,import.meta.url),'utf8');
const deferred=()=>{let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no;});return {promise,resolve,reject};};
const flush=async()=>{for(let i=0;i<16;i++){await Promise.resolve();await Vue.nextTick();}};
const identity=id=>({id,name:'Caja '+id,code:'QA-'+id,branch:{id:2,name:'Lima'},is_open:true,current_amount:'125.50'});
const row={id:31,concept:'Movilidad',expense_date:'2026-12-03',amount:'8.25',status:'active',cash_session:{id:8,status:'open'},currency:{code:'PEN',symbol:'S/'},occurred_at:'2026-12-03T10:00:00-05:00',movement_type:'income',reference:'QA-31',user:{name:'María 李'}};
const page=()=>({...emptyCursorPagination(),data:[structuredClone(row)],per_page:10,next_page_url:'?cursor=NEXT',prev_page_url:'?cursor=PREV'});
const options=()=>({actions:{create:true,export:true,operate:true},openSession:{id:8,status:'open'},paymentMethods:[{id:1,name:'Efectivo'}],currencies:[{id:1,code:'PEN'}],categories:[],users:[],statuses:[{id:'active',label:'Activo'}],movementTypes:Forms.cashMovementTypes()});
const Pass={inheritAttrs:false,render(){return Vue.h('div',{},[this.$slots.default?.(),this.$slots.body?.()]);}};
let oldDocument;
beforeEach(()=>{oldDocument=globalThis.document;globalThis.document={activeElement:null,getElementById:()=>null,querySelector:()=>null};});
afterEach(()=>{globalThis.document=oldDocument;});

function actual(path,dependencies={}){
 const {descriptor,errors}=parse(read(path),{filename:path});assert.deepEqual(errors,[]);
 let script=descriptor.scriptSetup?compileScript(descriptor,{id:path,inlineTemplate:true}).content:descriptor.script.content;
 const scope={...dependencies},imports=parseJs(script,{sourceType:'module'}).program.body.filter(node=>node.type==='ImportDeclaration');
 for(const declaration of imports)for(const binding of declaration.specifiers){const name=binding.local.name;if(name in scope)continue;if(declaration.source.value==='vue')scope[name]=Vue[binding.imported.name];else throw new Error('Missing '+name+' in '+path);}
 for(const declaration of imports.reverse())script=script.slice(0,declaration.start)+script.slice(declaration.end);
 const component=new Function(...Object.keys(scope),script.replace(/\bimport\s*\(/g,'loadChunk(').replace('export default','return'))(...Object.values(scope));
 if(descriptor.template&&!descriptor.scriptSetup)component.render=new Function('Vue',compile(descriptor.template.content,{mode:'function',prefixIdentifiers:true}).code)(Vue);
 return component;
}
function renderer(){return Vue.createRenderer({createComment:text=>({text,children:[]}),createText:text=>({text}),createElement:tag=>({tag,children:[],style:{},scrollTop:0,querySelector:()=>null}),insert(node,parent){parent.children.push(node);node.parent=parent;},remove(node){const list=node.parent?.children;if(list)list.splice(list.indexOf(node),1);},setText(){},setElementText(){},parentNode:node=>node.parent,nextSibling:()=>null,patchProp(){}});}
function present(){
 const FgButton=actual(components+'Figma/FgButton.vue'), FgField=actual(components+'Figma/FgField.vue',{formatValidationDetail}), FgSelect=actual(components+'Figma/FgSelect.vue',{VueSelect,positionSelectDropdown});
 const FgEmptyIllustration=actual(components+'Figma/FgEmptyIllustration.vue'),FgEmptyState=actual(components+'Figma/FgEmptyState.vue',{FgEmptyIllustration}),FgListLoading=actual(components+'Figma/FgListLoading.vue',{loadingIcon:'/loading.svg'});
 return {FgButton,FgField,FgSelect,FgEmptyState,FgListLoading,SearchInput:Pass,CashMovementFields:Pass,CashExpenseFields:Pass,
 RecordListSection:actual(components+'Generics/RecordListSection.vue',{separatorNumber}),RecordListStateRow:actual(components+'Generics/RecordListStateRow.vue',{FgButton,FgEmptyState,FgListLoading}),ResponsiveTable:actual('resources/js/Shared/ResponsiveTable.vue'),CursorPaginator:actual(components+'CursorPaginator.vue',{FgButton,separatorNumber})};
}
function recordComponent(overrides={}){return actual(dir+'CashRegisterRecordsPanel.vue',{...present(),...Records,...Forms,emptyCursorPagination,createLatestRequest,separatorNumber,formatCurrencyAmount,cashHistoryError,cashHistoryFilterErrors,
 Alerts:{toastrs(){},confirmAction:async()=>true},beginFormValidation:async()=>({active:true,close:async()=>{},showErrors:async()=>({field:null})}),focusValidationField(){},...overrides});}
function records(resource,overrides={}){
 const calls=[],emits=[],read=(operation,result)=>(args,signal)=>{calls.push({operation,args:JSON.parse(JSON.stringify(args)),signal});return overrides[operation]?overrides[operation](args,signal):Promise.resolve(result());};
 const Component={...recordComponent({fetchCashRecordOptions:read('options',options),fetchCashRecordPage:read('page',page),storeCashRecord:read('store',()=>({bool:true,msg:'Registrado'})),cancelCashRecord:read('cancel',()=>({bool:true,msg:'Anulado'})),downloadCashRecords:read('download',()=>null),...overrides.dependencies}),render:()=>null};
 const props=Vue.reactive({resource,registerId:7,register:identity(7),baseRoute:'/cashRegisters',active:false});let vm;
 const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;},onFinancialChange:()=>emits.push('financial-change'),onBusy:value=>emits.push(['busy',value]),onReturnList:()=>{emits.push('return-list');overrides.returnList?.();}})});app.mount({children:[]});
 return {get vm(){return vm;},props,calls,emits,close(){app.unmount();}};
}
const summaryData=()=>({session_count:3,totals:{opening:'50.00',expected:'125.50',counted:'124.75',difference:'-0.75'},payments:[{payment_method_id:null,payment_method:null,amount:'100.00'},{payment_method_id:2,payment_method:{id:2,name:'Tarjeta'},amount:'25.50'}]});
const summaryOptions=()=>({paymentMethods:[{id:2,name:'Tarjeta'}],statuses:[{id:'open',label:'Abierta'},{id:'closed',label:'Cerrada'}]});
function summaryComponent(overrides={}){return actual(dir+'CashRegisterSummaryPanel.vue',{...present(),...Summary,emptyCashHistoryFilters,cashHistoryFilters,cashHistoryFilterErrors,cashHistoryError,createLatestRequest,separatorNumber,compareNumbers,...overrides});}
function summaryPanel(overrides={}){
 const calls=[],request=(operation,value)=>(args,signal)=>{calls.push({operation,args:JSON.parse(JSON.stringify(args)),signal});return overrides[operation]?overrides[operation](args,signal):Promise.resolve(value());};
 const Component={...summaryComponent({fetchCashSummaryOptions:request('options',summaryOptions),fetchCashSummary:request('summary',summaryData)}),render:()=>null};
 const props=Vue.reactive({registerId:7,baseRoute:'/cashRegisters',active:false});let vm;const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;}})});app.mount({children:[]});
 return {get vm(){return vm;},props,calls,close(){app.unmount();}};
}
function workspace(capabilities={history:true,movements:true,expenses:true}){
 const imports=[],mounted=[],cancelled=[],dirty=[],modals=[],changed=[];
 const leaf=name=>({props:['registerId','resource','active'],data:()=>({draft:'',cursor:'',reads:0,initialized:false}),watch:{active:{immediate:true,handler(value){if(value&&!this.initialized){this.reads++;this.initialized=true;}}}},mounted(){mounted.push({name:name==='records'?this.resource:name,vm:this});},methods:{cancelRequests(options={}){cancelled.push({name:this.resource,options});},markDirty(){dirty.push(this.resource);}},render:()=>Vue.h('div')});
 const loadChunk=async path=>{imports.push(path);return {default:leaf(path.includes('Summary')?'summary':path.includes('History')?'history':'records')};};
 const LazySection=actual(components+'Generics/LazySection.vue',{FgButton:Pass,FgListLoading:Pass,FgEmptyState:Pass});
 const SectionNavigation={props:['modelValue','tabs'],methods:{closeSectionNavigation(){},focusSelectedSection(){}},render:()=>Vue.h('nav')};
 const Component=actual(dir+'CashRegisterDetailModal.vue',{FormModal:Pass,LazySection,SectionNavigation,Alerts:{modals:value=>modals.push(value)},separatorNumber,cashRegisterTabs,loadChunk});
 const props=Vue.reactive({capabilities,canReadBalances:false});let vm;const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;},onFinancialChange:id=>changed.push(id)})});app.mount({children:[]});
 return {get vm(){return vm;},props,imports,mounted,cancelled,dirty,modals,changed,close(){app.unmount();}};
}

test('ficha: orden, capacidades estrictas y primera pestaña autorizada sin abrir otras',async()=>{
 assert.deepEqual(cashRegisterTabs({history:1,movements:'true',expenses:false}),[]);
 for(const [caps,first]of [[{summary:true,history:true,movements:true,expenses:true},'summary'],[{summary:true},'summary'],[{history:true,movements:true,expenses:true},'history'],[{movements:true,expenses:true},'movements'],[{expenses:true},'miscExpenses']]){
  const env=workspace(caps);env.vm.open(identity(7));await flush();assert.equal(env.mounted.length,1);assert.equal(env.mounted[0].name,first);assert.equal(env.imports.length,1);assert.equal(env.vm.selected.current_amount,undefined);env.close();
 }
});
test('ficha: tres paneles lazy mantienen instancias, borrador, cursor y scroll al alternar',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();const history=env.mounted[0].vm;history.draft='María';history.cursor='NEXT';
 env.vm.activateTab('movements');await flush();env.vm.activateTab('expenses');await flush();assert.deepEqual(env.mounted.map(entry=>entry.name),['history','movements','miscExpenses']);assert.equal(env.imports.filter(path=>path.includes('Records')).length,1);
 env.vm.activateTab('history');await flush();assert.equal(env.mounted.length,3);assert.equal(history.draft,'María');assert.equal(history.cursor,'NEXT');assert.equal(history.reads,1);assert.ok(env.cancelled.some(entry=>entry.options.preserve===true));env.close();
});
test('ficha: editor→listado reinicia sólo el panel activo y alternar pestañas conserva su scroll',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.$refs.viewport.scrollTop=120;env.vm.activateTab('expenses');await flush();env.vm.$refs.viewport.scrollTop=270;
 env.vm.restoreListStart('history');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,270,'un panel oculto no modifica el scroll de la sección activa');
 env.vm.restoreListStart('expenses');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,0);assert.equal(env.vm.scrollPositions.expenses,0);assert.equal(env.vm.scrollPositions.history,120);
 env.vm.activateTab('history');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,120);env.vm.$refs.viewport.scrollTop=160;env.vm.activateTab('expenses');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,0);assert.equal(env.vm.scrollPositions.history,160);env.close();
});
test('ficha: revocar una pestaña retira datos y elige otra permitida; revocar todas cierra',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.activateTab('movements');await flush();env.props.capabilities={expenses:true};await flush();assert.equal(env.vm.activeTab,'expenses');assert.deepEqual(Object.keys(env.vm.visited),['expenses']);
 env.props.capabilities={};await flush();assert.equal(env.vm.selected,null);assert.equal(env.modals.at(-1).type,'hide');env.close();
});
test('ficha: una mutación marca otras pestañas visitadas sin cargar dominios nuevos',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.activateTab('movements');await flush();env.vm.financialChange('movements');
 assert.deepEqual(env.dirty,['history']);assert.equal(env.mounted.length,2);assert.deepEqual(env.changed,[7]);env.close();
});
test('ficha: Resumen independiente ocupa el primer lugar e invalida su agregado sin cargar otros dominios',async()=>{
 assert.deepEqual(cashRegisterTabs({summary:true,history:true,movements:true,expenses:true}).map(tab=>tab.id),['summary','history','movements','expenses']);
 const env=workspace({summary:true,history:true,movements:true,expenses:true});env.vm.open(identity(7));await flush();assert.equal(env.vm.activeTab,'summary');assert.deepEqual(env.mounted.map(entry=>entry.name),['summary']);assert.deepEqual(env.imports,['./CashRegisterSummaryPanel.vue']);
 env.vm.activateTab('movements');await flush();env.vm.financialChange('movements');assert.deepEqual(env.dirty,['summary']);assert.equal(env.mounted.length,2);env.close();
});
test('ficha: retirar una pestaña oculta no desbloquea el guardado de la activa',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.activateTab('movements');await flush();env.vm.setBusy('movements',true);env.vm.setBusy('expenses',false);assert.equal(env.vm.busy,true);env.props.capabilities={history:true,movements:true};await flush();assert.equal(env.vm.busy,true);env.vm.activateTab('history');assert.equal(env.vm.activeTab,'movements');env.vm.setBusy('movements',false);assert.equal(env.vm.busy,false);env.close();
});
test('ficha: cerrar y cambiar caja eliminan estado previo; los saldos requieren view',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.closing();env.vm.closed();env.vm.open(identity(8));await flush();assert.equal(env.vm.selected.id,8);assert.equal(env.vm.selected.current_amount,undefined);
 env.props.canReadBalances=true;await flush();env.vm.updateRegister({...identity(8),current_amount:'133.75'});assert.equal(env.vm.selected.current_amount,'133.75');env.close();
});

for(const resource of ['movements','miscExpenses']){
 test(resource+': Volver y guardar regresan al inicio del listado sin perder filtros ni cursor al cancelar',async()=>{
  const modal=workspace(resource==='movements'?{movements:true}:{expenses:true});modal.vm.open(identity(7));await flush();const tab=resource==='movements'?'movements':'expenses';
  const env=records(resource,{returnList:()=>modal.vm.restoreListStart(tab)});env.props.active=true;await flush();env.vm.draft.search='QA';await env.vm.applyFilters();await env.vm.loadPage('?cursor=NEXT');const before=env.calls.length;
  env.vm.openEditor();modal.vm.$refs.viewport.scrollTop=330;env.vm.closeEditor();await flush();assert.equal(modal.vm.$refs.viewport.scrollTop,0);assert.equal(env.calls.length,before);assert.equal(env.vm.lastLink,'?cursor=NEXT');assert.equal(env.vm.applied.search,'QA');
  env.vm.openEditor();modal.vm.$refs.viewport.scrollTop=440;env.vm.form.amount='8.25';if(resource==='miscExpenses')env.vm.form.concept='Movilidad';await env.vm.saveRecord();await flush();assert.equal(modal.vm.$refs.viewport.scrollTop,0);assert.equal(env.vm.lastLink,null);assert.equal(env.vm.applied.search,'QA');assert.ok(env.emits.includes('return-list'));env.close();modal.close();
 });
 test(resource+': no lee antes de activarse; conserva filtros y cursor al volver sin GET',async()=>{
  const env=records(resource);assert.equal(env.calls.length,0);env.props.active=true;await flush();assert.deepEqual(env.calls.map(call=>call.operation),['options','page']);
  env.vm.draft.search='Ágata 李';await env.vm.applyFilters();await env.vm.loadPage('?cursor=NEXT');env.vm.draft.search='sin aplicar';const before=env.calls.length;
  env.props.active=false;await flush();env.props.active=true;await flush();assert.equal(env.calls.length,before);assert.equal(env.vm.lastLink,'?cursor=NEXT');assert.equal(env.vm.applied.search,'Ágata 李');assert.equal(env.vm.draft.search,'sin aplicar');env.close();
 });
 test(resource+': invalidación financiera no consulta oculto y vuelve al inicio con filtros aplicados',async()=>{
  const env=records(resource);env.props.active=true;await flush();env.vm.draft.search='QA';await env.vm.applyFilters();await env.vm.loadPage('?cursor=NEXT');env.props.active=false;await flush();const before=env.calls.length;env.vm.markDirty();assert.equal(env.calls.length,before);
  env.props.active=true;await flush();assert.deepEqual(env.calls.slice(before).map(call=>call.operation),['options','page']);assert.equal(env.calls.at(-1).args.filters.search,'QA');assert.equal(env.calls.at(-1).args.link,null);env.close();
 });
 test(resource+': aborta solicitudes ajenas al cambiar de caja y no publica una respuesta tardía',async()=>{
  const first=deferred(),second=deferred(),queue=[first,second];const env=records(resource,{page:()=>queue.shift().promise});env.props.active=true;await flush();const stale=env.calls.find(call=>call.operation==='page');env.props.registerId=8;env.props.register=identity(8);await flush();assert.equal(stale.signal.aborted,true);
  second.resolve({...page(),data:[{...row,id:88}]});await flush();first.resolve(page());await flush();assert.deepEqual(env.vm.page.data.map(record=>record.id),[88]);env.close();
 });
 test(resource+': permiso ausente y turno cerrado bloquean eventos directos y altas',async()=>{
  const env=records(resource,{options:async()=>({...options(),actions:{create:'true',export:1,operate:false},openSession:null})});env.props.active=true;await flush();env.vm.openEditor();await env.vm.saveRecord();await env.vm.download();assert.equal(env.vm.editing,false);assert.deepEqual(env.calls.map(call=>call.operation),['options','page']);env.close();
 });
 test(resource+': alta conserva precisión y usa sólo sesión actual; actualiza la pestaña y avisa saldo',async()=>{
  const env=records(resource);env.props.active=true;await flush();env.vm.openEditor();env.vm.form.amount='8.25';env.vm.form.cash_register_id=999;env.vm.form.tenant_id='ajeno';env.vm.form.branch_id=999;
  if(resource==='miscExpenses')env.vm.form.concept='Movilidad 李';await env.vm.saveRecord();const post=env.calls.find(call=>call.operation==='store');assert.equal(post.args.id,7);assert.equal(post.args.payload.cash_session_id,8);assert.equal(post.args.payload.amount,'8.25');assert.equal(post.args.payload.tenant_id,undefined);assert.equal(post.args.payload.cash_register_id,undefined);assert.equal(post.args.payload.branch_id,undefined);
  assert.deepEqual(env.calls.slice(-2).map(call=>call.operation),['options','page']);assert.ok(env.emits.includes('financial-change'));assert.equal(env.vm.editing,false);assert.equal(env.vm.saving,false);env.close();
 });
 test(resource+': rechazo422 conserva editor y muestra diálogo detallado sin otra modal',async()=>{
  const details=[];const env=records(resource,{store:async()=>{throw {response:{status:422,data:{errors:{amount:['Ingresa un importe mayor que cero.']}}}};},dependencies:{beginFormValidation:async()=>({active:true,close:async()=>{},showErrors:async value=>{details.push(value);return {field:'amount'};}}),focusValidationField(){}}});env.props.active=true;await flush();env.vm.openEditor();await env.vm.saveRecord();assert.equal(env.vm.editing,true);assert.equal(env.vm.errors.amount.length,1);assert.equal(details[0].labels.amount,'Importe');assert.equal(env.emits.includes('financial-change'),false);assert.equal(env.calls.filter(call=>call.operation==='store').length,1);env.close();
 });
}
test('editor→listado enfoca Registrar sin desplazarlo y descarta foco de otro contexto',async()=>{
 const Component=recordComponent(),calls=[],callbacks=[],vm={active:true,editing:false,$refs:{createButton:{$el:{disabled:false,focus:options=>calls.push(options)}}},context:()=>({id:7}),sameContext:()=>true,$emit:event=>calls.push(event),$nextTick:callback=>callbacks.push(callback)};
 Component.methods.restoreListPosition.call(vm);assert.deepEqual(calls,['return-list']);callbacks.shift()();assert.deepEqual(calls[1],{preventScroll:true});
 calls.length=0;Component.methods.restoreListPosition.call(vm);vm.sameContext=()=>false;callbacks.shift()();assert.deepEqual(calls,['return-list']);
});
test('gastos: después de confirmar revalida permiso, contexto y turno antes del PATCH',async()=>{
 for(const change of ['permission','context','closed']){
  const confirm=deferred(),env=records('miscExpenses',{dependencies:{Alerts:{toastrs(){},confirmAction:()=>confirm.promise}}});env.props.active=true;await flush();const expense=env.vm.page.data[0],pending=env.vm.cancelExpense(expense);
  if(change==='permission')env.vm.options.actions.operate=false;if(change==='context')env.props.active=false;if(change==='closed')expense.cash_session.status='closed';await flush();confirm.resolve(true);await pending;assert.equal(env.calls.some(call=>call.operation==='cancel'),false);env.close();
 }
});
test('gastos: una anulación permitida queda en su caja, refresca e invalida los otros saldos',async()=>{
 const env=records('miscExpenses');env.props.active=true;await flush();await env.vm.cancelExpense(env.vm.page.data[0]);const call=env.calls.find(entry=>entry.operation==='cancel');assert.equal(call.args.id,7);assert.equal(call.args.expenseId,31);assert.ok(env.emits.includes('financial-change'));assert.deepEqual(env.calls.slice(-2).map(entry=>entry.operation),['options','page']);env.close();
});
test('transporte: rutas scoped, tamaño10 y filtros aplicados no provienen del enlace',async()=>{
 for(const resource of ['movements','miscExpenses']){let request;await Records.fetchCashRecordPage({baseRoute:'/cashRegisters',id:7,resource,filters:{search:' 李 ',status:'active',date_from:'2026-01-01'},link:'https://other.invalid/99?cursor=opaque&per_page=100&filter[search]=otro'},null,{get:async(route,config)=>{request={route,config};return {data:{bool:true,data:page()}};}});assert.equal(request.route,`/cashRegisters/7/${resource}`);assert.equal(request.config.params.per_page,10);assert.equal(request.config.params.cursor,'opaque');assert.equal(request.config.params.filter.search,'李');}
});
test('exportación: mantiene filtros y extrae el mensaje real del BlobJSON422 sin reintentar',async()=>{
 let calls=0;await assert.rejects(Records.downloadCashRecords({baseRoute:'/cashRegisters',id:7,filters:{search:'QA'}},null,{get:async(route,config)=>{calls++;assert.equal(route,'/cashRegisters/7/movements/export');assert.equal(config.params.filter.search,'QA');assert.equal(config.params.cursor,undefined);throw {response:{status:422,data:new Blob([JSON.stringify({message:'El reporte supera el límite vigente.'})],{type:'application/json'})}};}}),error=>error.publicMessage==='El reporte supera el límite vigente.');assert.equal(calls,1);
});
test('tabla: carga, vacío y error ocultan encabezados comprimidos, cursor y limpiar duplicado',async()=>{
 for(const resource of ['movements','miscExpenses'])for(const state of [{loading:false,error:''},{loading:true,error:''},{loading:false,error:'No tienes permiso.'}]){const Component=recordComponent(),Preview={...Component,watch:{},data(){return {...Component.data(),optionsReady:true,options:{...options(),actions:{}},page:emptyCursorPagination(),...state};}};const html=await renderToString(Vue.createSSRApp(Preview,{resource,registerId:7,active:true}));assert.equal((html.match(/Limpiar filtros/g)||[]).length,1);assert.doesNotMatch(html,/<thead|Mostrando 0|Anterior|Siguiente|Anular gasto|Registrar gasto|Registrar movimiento/);assert.match(html,/fg-table-scroll/);assert.match(html,state.loading?/fg-loader/:/fg-empty/);}
});

test('Resumen: es lazy, conserva filtros y agregado al alternar y no lleva cursor',async()=>{
 const env=summaryPanel();assert.equal(env.calls.length,0);env.props.active=true;await flush();assert.deepEqual(env.calls.map(call=>call.operation),['options','summary']);assert.equal(env.vm.summary.totals.expected,'125.50');
 env.vm.draft.search='Ágata 李';env.vm.draft.status='closed';await env.vm.applyFilters();env.vm.draft.search='sin aplicar';const before=env.calls.length;env.props.active=false;await flush();env.props.active=true;await flush();assert.equal(env.calls.length,before);assert.equal(env.vm.applied.search,'Ágata 李');assert.equal(env.vm.draft.search,'sin aplicar');assert.equal(env.vm.summary.session_count,3);env.close();
});
test('Resumen: actualizar dinero marca dirty oculto y sólo consulta el agregado al regresar',async()=>{
 const env=summaryPanel();env.props.active=true;await flush();env.vm.draft.payment_method_id=2;await env.vm.applyFilters();env.props.active=false;await flush();const before=env.calls.length;env.vm.markDirty();assert.equal(env.calls.length,before);env.props.active=true;await flush();assert.deepEqual(env.calls.slice(before).map(call=>call.operation),['summary']);assert.equal(env.calls.at(-1).args.filters.payment_method_id,2);env.close();
});
test('Resumen: cancelar una consulta conserva el filtro y retoma sólo la lectura interrumpida',async()=>{
 const first=deferred();let reads=0;const env=summaryPanel({summary:()=>++reads===1?first.promise:Promise.resolve(summaryData())});env.props.active=true;await flush();const request=env.calls.at(-1);env.props.active=false;await flush();assert.equal(request.signal.aborted,true);env.props.active=true;await flush();assert.equal(env.calls.filter(call=>call.operation==='options').length,1);assert.equal(env.calls.filter(call=>call.operation==='summary').length,2);first.resolve({...summaryData(),totals:{...summaryData().totals,expected:'999.00'}});await flush();assert.equal(env.vm.summary.totals.expected,'125.50');env.close();
});
test('Resumen: cambiar caja o cerrar aborta y ninguna respuesta antigua publica importes',async()=>{
 const first=deferred(),second=deferred(),queue=[first,second];const env=summaryPanel({summary:()=>queue.shift().promise});env.props.active=true;await flush();const old=env.calls.at(-1);env.props.registerId=8;await flush();assert.equal(old.signal.aborted,true);second.resolve({...summaryData(),totals:{...summaryData().totals,expected:'8.00'}});await flush();first.resolve(summaryData());await flush();assert.equal(env.vm.summary.totals.expected,'8.00');env.close();assert.equal(env.vm,null);
});
test('Resumen: opciones tardías de otra caja no consultan el agregado anterior',async()=>{
 const first=deferred(),second=deferred(),queue=[first,second];const env=summaryPanel({options:()=>queue.shift().promise});env.props.active=true;await flush();const old=env.calls[0];env.props.registerId=8;await flush();assert.equal(old.signal.aborted,true);first.resolve(summaryOptions());await flush();assert.equal(env.calls.some(call=>call.operation==='summary'),false);second.resolve(summaryOptions());await flush();assert.equal(env.calls.at(-1).args.id,8);env.close();
});
test('Resumen: fallo de permiso limpia importes y métodos; no se ofrece un valor anterior',async()=>{
 let denied=false;const env=summaryPanel({summary:async()=>{if(denied)throw {response:{status:403}};return summaryData();}});env.props.active=true;await flush();denied=true;const pending=env.vm.loadSummary();assert.equal(env.vm.summary.session_count,0);await pending;assert.equal(env.vm.optionsReady,false);assert.deepEqual(env.vm.options.paymentMethods,[]);assert.match(env.vm.error,/No tienes permiso.*resumen/);assert.deepEqual(env.vm.summary.payments,[]);env.close();
});
test('Resumen: fechas invertidas no consultan y Limpiar restaura todo el periodo sin fechas',async()=>{
 const env=summaryPanel();env.props.active=true;await flush();env.vm.draft.date_from='2026-12-03';env.vm.draft.date_to='2026-12-01';await env.vm.applyFilters();assert.equal(env.calls.length,2);assert.ok(env.vm.filterErrors.date_to);await env.vm.clearFilters();assert.equal(env.calls.length,3);assert.equal(env.calls.at(-1).args.filters.date_from,'');assert.equal(env.calls.at(-1).args.filters.date_to,'');env.close();
});
test('Resumen: transporte restringe caja/filtros y conserva precisión sin paginación',async()=>{
 let request;const data=summaryData();data.totals.expected='9007199254740993.25';const signal=new AbortController().signal;
 const result=await Summary.fetchCashSummary({baseRoute:'/cashRegisters',id:7,filters:{search:' 李 ',status:'closed',date_from:'2026-01-01',date_to:'2026-12-03',payment_method_id:2,cash_register_id:999,tenant_id:'ajeno',cursor:'opaque',page:2,per_page:10}},signal,{get:async(route,config)=>{request={route,config};return {data:{bool:true,data}};}});
 assert.equal(request.route,'/cashRegisters/7/summary');assert.deepEqual(request.config.params,{filter:{search:'李',status:'closed',date_from:'2026-01-01',date_to:'2026-12-03',payment_method_id:2}});assert.equal(request.config.signal,signal);assert.equal(result.totals.expected,'9007199254740993.25');assert.equal(result.payments[1].amount,'25.50');
});
test('Resumen: valida opciones, HTML, caja y contrato decimal del servidor',async()=>{
 let route;await Summary.fetchCashSummaryOptions({id:7},null,{get:async value=>{route=value;return {data:{bool:true,data:summaryOptions()}};}});assert.equal(route,'/cashRegisters/7/summary/initParams');
 await assert.rejects(Summary.fetchCashSummaryOptions({id:7},null,{get:async()=>({data:'<!doctype html><html>Login</html>'})}),{code:'SESSION_EXPIRED'});
 await assert.rejects(Summary.fetchCashSummary({id:'../8'},null,{get:()=>{throw new Error('Must not call');}}),TypeError);
 for(const data of [{...summaryData(),session_count:-1},{...summaryData(),totals:{expected:1}},{...summaryData(),payments:[{amount:'NaN'}]}])await assert.rejects(Summary.fetchCashSummary({id:7},null,{get:async()=>({data:{bool:true,data}})}));
});
test('Resumen: cuatro métricas del servidor y distribución real; sin controles de cursor',async()=>{
 const Component=summaryComponent(),Preview={...Component,watch:{},data(){return {...Component.data(),optionsReady:true,summary:summaryData(),options:summaryOptions()};}};const warnings=[],app=Vue.createSSRApp(Preview,{registerId:7,active:false});app.config.warnHandler=warning=>warnings.push(warning);const html=await renderToString(app);assert.deepEqual(warnings,[]);
 assert.equal((html.match(/<dt>/g)||[]).length,4);for(const label of ['Fondo inicial','Esperado','Contado en cierres','Diferencia','Efectivo / apertura','Tarjeta'])assert.ok(html.includes(label));assert.match(html,/125\.50/);assert.match(html,/124\.75/);assert.match(html,/-0\.75/);assert.match(html,/text-danger/);assert.match(html,/<thead/);assert.doesNotMatch(html,/Anterior|Siguiente|Mostrando|Caja de trabajo/);assert.equal((html.match(/Las fechas corresponden a la apertura\./g)||[]).length,1);assert.match(html,/El contado y la diferencia corresponden a turnos cerrados\./);assert.ok(html.indexOf('fg-record-list__footer')>html.indexOf('</table>'));
});
test('Resumen: carga, vacío y error mantienen el estado claro sin ceros, encabezados ni limpiar duplicado',async()=>{
 for(const state of [{loading:false,error:''},{loading:true,error:''},{loading:false,error:'No pudimos consultar el resumen.'}]){const Component=summaryComponent(),Preview={...Component,watch:{},data(){return {...Component.data(),optionsReady:true,options:summaryOptions(),...state};}};const html=await renderToString(Vue.createSSRApp(Preview,{registerId:7,active:false}));assert.doesNotMatch(html,/<thead|<dt>|Mostrando 0|Anterior|Siguiente/);assert.equal((html.match(/Limpiar filtros/g)||[]).length,1);assert.match(html,state.loading?/fg-loader/:/fg-empty/);}
});
test('Movimientos y Resumen no conservan páginas, entradas de build ni alias JS antiguos',()=>{
 for(const section of ['cash_movements','cash_summary'])for(const path of [`resources/js/System/Pages/Finance/${section}/main.vue`,`resources/js/System/Pages/Finance/${section}/main.js`,`resources/views/System/general/Finance/${section}/main.blade.php`])assert.equal(existsSync(new URL('../../'+path,import.meta.url)),false,path);
 assert.doesNotMatch(read('vite.config.js'),/Finance\/(?:cash_movements|cash_summary)\/main.js/);assert.doesNotMatch(read('resources/js/System/Helpers/Requests.js'),/"cash-(?:movements|summary)"\s*:/);
});
