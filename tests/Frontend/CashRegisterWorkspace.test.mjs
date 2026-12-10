import * as LocalizedDate from "../../resources/js/Shared/LocalizedDate.js";
import {getAppLocale} from "../../resources/js/Shared/Locale.js";
import assert from 'node:assert/strict';
import {cashFormValidation} from './support/cashFormValidation.mjs';
import test, {beforeEach, afterEach} from 'node:test';
import {readFileSync, existsSync} from 'node:fs';
import {parse, compileScript} from '@vue/compiler-sfc';
import {parse as parseJs} from '@babel/parser';
import {compile} from '@vue/compiler-dom';
import * as Vue from 'vue';
import {renderToString} from 'vue/server-renderer';
import VueSelect from 'vue-select';
import postcss from 'postcss';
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
import {showModalWithFocusReturn,clearModalFocusReturn} from '../../resources/js/Shared/modal-focus.js';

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
 const scope={...cashFormValidation,...dependencies},imports=parseJs(script,{sourceType:'module'}).program.body.filter(node=>node.type==='ImportDeclaration');
 for(const declaration of imports)for(const binding of declaration.specifiers){const name=binding.local.name;if(name in scope)continue;if(declaration.source.value==='vue')scope[name]=Vue[binding.imported.name];else throw new Error('Missing '+name+' in '+path);}
 for(const declaration of imports.reverse())script=script.slice(0,declaration.start)+script.slice(declaration.end);
 const component=new Function(...Object.keys(scope),script.replace(/\bimport\s*\(/g,'loadChunk(').replace('export default','return'))(...Object.values(scope));
 if(descriptor.template&&!descriptor.scriptSetup)component.render=new Function('Vue',compile(descriptor.template.content,{mode:'function',prefixIdentifiers:true}).code)(Vue);
 return component;
}
function renderer(){return Vue.createRenderer({createComment:text=>({text,children:[]}),createText:text=>({text}),createElement:tag=>({tag,children:[],style:{},scrollTop:0,querySelector:()=>null,focus(options){this.focusOptions=options;globalThis.document.activeElement=this;}}),insert(node,parent){parent.children.push(node);node.parent=parent;},remove(node){const list=node.parent?.children;if(list)list.splice(list.indexOf(node),1);},setText(){},setElementText(){},parentNode:node=>node.parent,nextSibling:()=>null,patchProp(){}});}
function present(){
 const FgButton=actual(components+'Figma/FgButton.vue'), FgField=actual(components+'Figma/FgField.vue',{formatValidationDetail}), FgSelect=actual(components+'Figma/FgSelect.vue',{VueSelect,positionSelectDropdown});
 const LocalizedDateField=actual('resources/js/Shared/LocalizedDateField.vue',{...LocalizedDate,getAppLocale});
 const SearchButton=actual('resources/js/Shared/SearchButton.vue',{tooltipOptionsFor:()=>({}),window:{}});
 const FgEmptyIllustration=actual(components+'Figma/FgEmptyIllustration.vue'),FgEmptyState=actual(components+'Figma/FgEmptyState.vue',{FgEmptyIllustration}),FgListLoading=actual(components+'Figma/FgListLoading.vue',{loadingIcon:'/loading.svg'});
 const ListOrderSelect=actual(components+'Generics/ListOrderSelect.vue',{FgField,FgSelect});
 return {ListOrderSelect,FgButton,SearchButton,FgField,FgSelect,FgEmptyState,FgListLoading,LocalizedDateField,SearchInput:Pass,CashMovementFields:Pass,CashExpenseFields:Pass,CashTransactionModal:Pass,
 RecordListSection:actual(components+'Generics/RecordListSection.vue',{separatorNumber}),RecordListStateRow:actual(components+'Generics/RecordListStateRow.vue',{FgButton,FgEmptyState,FgListLoading}),ResponsiveTable:actual('resources/js/Shared/ResponsiveTable.vue'),CursorPaginator:actual(components+'CursorPaginator.vue',{FgButton,separatorNumber})};
}
function recordComponent(overrides={}){return actual(dir+'CashRegisterRecordsPanel.vue',{...present(),...Records,...Forms,emptyCursorPagination,createLatestRequest,separatorNumber,formatCurrencyAmount,cashHistoryError,cashHistoryFilterErrors,
 Alerts:{toastrs(){},confirmAction:async()=>true,showExportReady:async()=>{}},beginFormValidation:async()=>({active:true,close:async()=>{},showErrors:async()=>({field:null})}),focusValidationField(){},...overrides});}
function records(resource,overrides={}){
 const calls=[],emits=[],read=(operation,result)=>(args,signal)=>{calls.push({operation,args:JSON.parse(JSON.stringify(args)),signal});return overrides[operation]?overrides[operation](args,signal):Promise.resolve(result());};
 const Component={...recordComponent({fetchCashRecordOptions:read('options',options),fetchCashRecordPage:read('page',page),storeCashRecord:read('store',()=>({bool:true,msg:'Registrado'})),cancelCashRecord:read('cancel',()=>({bool:true,msg:'Anulado'})),downloadCashRecords:read('download',()=>null),...overrides.dependencies}),render:overrides.render || (()=>null)};
 const props=Vue.reactive({resource,registerId:7,register:identity(7),baseRoute:'/cash-registers',active:false,...overrides.props});let vm;
 const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;},onFinancialChange:()=>emits.push('financial-change'),onBusy:value=>emits.push(['busy',value]),onReturnList:change=>{emits.push('return-list');overrides.returnList?.(change);}})});app.mount({children:[]});
 return {get vm(){return vm;},props,calls,emits,close(){app.unmount();}};
}
const summaryData=()=>({session_count:3,totals:{opening:'50.00',expected:'125.50',counted:'124.75',difference:'-0.75'},payments:[{payment_method_id:null,payment_method:null,amount:'100.00'},{payment_method_id:2,payment_method:{id:2,name:'Tarjeta'},amount:'25.50'}]});
const summaryOptions=()=>({paymentMethods:[{id:2,name:'Tarjeta'}],statuses:[{id:'open',label:'Abierta'},{id:'closed',label:'Cerrada'}]});
function summaryComponent(overrides={}){return actual(dir+'CashRegisterSummaryPanel.vue',{...present(),...Summary,emptyCashHistoryFilters,cashHistoryFilters,cashHistoryFilterErrors,cashHistoryError,createLatestRequest,separatorNumber,compareNumbers,...overrides});}
function summaryPanel(overrides={}){
 const calls=[],request=(operation,value)=>(args,signal)=>{calls.push({operation,args:JSON.parse(JSON.stringify(args)),signal});return overrides[operation]?overrides[operation](args,signal):Promise.resolve(value());};
 const Component={...summaryComponent({fetchCashSummaryOptions:request('options',summaryOptions),fetchCashSummary:request('summary',summaryData)}),render:()=>null};
 const props=Vue.reactive({registerId:7,baseRoute:'/cash-registers',active:false});let vm;const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;}})});app.mount({children:[]});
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
function movementWorkspace(overrides={}) {
 const calls=[],mounted=[],events=[],imports=[];
 const request=(operation,result)=>(args,signal)=>{calls.push({operation,args:JSON.parse(JSON.stringify(args)),signal});return overrides[operation]?.(args,signal) || Promise.resolve(result());};
 const RecordsPanel={...recordComponent({fetchCashRecordOptions:request('options',options),fetchCashRecordPage:request('page',page),fetchCashExpense:request('detail',()=>({...row,cash_session:{id:8,status:'open',register:{id:7,name:'Caja 7'}}})),storeCashRecord:request('store',()=>({bool:true,data:{id:31},msg:'Guardado'})),cancelCashRecord:request('cancel',()=>({bool:true,msg:'Anulado'}))}),render:overrides.render || (()=>null),mounted(){mounted.push(this);}};
 const LazySection=actual(components+'Generics/LazySection.vue',{FgButton:Pass,FgListLoading:Pass,FgEmptyState:Pass});
 const Component=actual(dir+'CashMovementsWorkspace.vue',{...present(),LazySection,loadChunk:async path=>{imports.push(path);return {default:RecordsPanel};}});
 const props=Vue.reactive({active:true,capabilities:{ledger:true,expenses:true},actions:{createExpense:true},...overrides.props});let vm;
 const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;},onFinancialChange:change=>events.push(change)})});app.mount({children:[]});
 return {get vm(){return vm;},props,calls,mounted,events,imports,close(){app.unmount();}};
}
function transactionComponent(overrides={}) {return actual(dir+'CashTransactionModal.vue',{...present(),FormModal:actual(components+'Generics/FormModal.vue'),Alerts:{},showModalWithFocusReturn,clearModalFocusReturn,focusValidationField(){},...overrides});}
function transactionModal({scoped=false,transition=false}={}) {
 const previousWindow=globalThis.window,calls=[],elements=new Map(),instances=new Map();let vm;
 class Element {
  constructor(id,classes='') {this.id=id;this.ownerDocument=document;this.attrs={};this.listeners=new Map();this.classes=new Set(classes.split(' ').filter(Boolean));this.inert=false;this.isConnected=true;this.disabled=false;this.scrollTop=280;this.classList={contains:key=>this.classes.has(key),add:key=>this.classes.add(key),remove:key=>this.classes.delete(key)};elements.set(id,this);}
  setAttribute(k,v){this.attrs[k]=v;}getAttribute(k){return this.attrs[k]??null;}removeAttribute(k){delete this.attrs[k];}
  addEventListener(type,callback,options={}) {const listeners=this.listeners.get(type)||[];listeners.push({callback,once:options.once});this.listeners.set(type,listeners);}removeEventListener(type,callback){this.listeners.set(type,(this.listeners.get(type)||[]).filter(item=>item.callback!==callback));}
  emit(type){const event={type,defaultPrevented:false,preventDefault(){this.defaultPrevented=true;}};for(const listener of [...(this.listeners.get(type)||[])]){listener.callback(event);if(listener.once)this.removeEventListener(type,listener.callback);}return event;}
  contains(element){return element===this||element?.parent===this;}closest(selector){if(selector.includes('inert'))return this.inert||this.parent?.inert?this.parent||this:null;if(selector.includes('aria-modal'))return this.parent?.classList.contains('modal')?this.parent:null;return null;}
  getClientRects(){return this.classList.contains('modal')&&!this.classList.contains('show')?[]:[{}];}focus(options){if(document.activeElement!==this)document.activeElement?.emit?.('blur');calls.push(['focus',this.id,options]);document.activeElement=this;}
 }
 const child=new Element('qa-transaction','modal'),parent=scoped?new Element('qa-parent','modal show'):null,opener=new Element('qa-register'),input=new Element('qa-input');input.parent=child;if(parent)opener.parent=parent;
 document.activeElement=opener;document.body={classList:{add(){}}};document.getElementById=id=>elements.get(id)||null;document.querySelectorAll=()=>[...elements.values()].filter(el=>el.classList.contains('modal')&&el.classList.contains('show'));document.querySelector=()=>null;
 class Modal {
  static getInstance(element){return instances.get(element);}static getOrCreateInstance(element,options={}){if(!instances.has(element))instances.set(element,new Modal(element,options));return instances.get(element);}
  constructor(element,options){this.element=element;this._config=options;this._backdrop={_config:{isVisible:true}};this._scrollBar={hide(){},reset(){}};this._focustrap={_isActive:true,deactivate(){this._isActive=false;},activate(){this._isActive=true;}};this._isShown=element.classList.contains('show');this._isTransitioning=false;}
  show(){this._isShown=true;this.element.classList.add('show');if(transition){this._isTransitioning=true;}else this.element.emit('shown.bs.modal');}
  hide(){if(this._isTransitioning)return;if(this.element.emit('hide.bs.modal').defaultPrevented)return;this._isShown=false;this.element.classList.remove('show');this.element.emit('hidden.bs.modal');}
 }
 if(parent)Modal.getOrCreateInstance(parent);globalThis.window={bootstrap:{Modal}};
 const functions=parseJs(read('resources/js/System/Helpers/Alerts.js'),{sourceType:'module'}).program.body.map(node=>node.declaration||node).filter(node=>node.type==='FunctionDeclaration'&&['prepareModal','showStackedModal'].includes(node.id.name)).map(node=>read('resources/js/System/Helpers/Alerts.js').slice(node.start,node.end)).join('\n');
 const Alerts=new Function('document','window','HTMLElement',functions+'\nreturn {showStackedModal};')(document,window,Element);
 const Component={...transactionComponent({Alerts}),render(){return Vue.h('form',{ref:'form'});}};const props=Vue.reactive({modalId:child.id,resource:'miscExpenses',form:Forms.newCashExpenseForm(),options:options(),register:identity(7),scoped,allowed:true,saving:false});let submitted=0;
 const app=renderer().createApp({render:()=>Vue.h(Component,{...props,ref:value=>{vm=value;},onSubmit:()=>submitted++})});app.mount({children:[]});vm.$refs.form.querySelector=()=>input;child.addEventListener('hide.bs.modal',event=>vm.beforeHide(event));child.addEventListener('hidden.bs.modal',()=>vm.hidden());
 return {get vm(){return vm;},props,calls,child,parent,opener,input,instances,Modal,get submitted(){return submitted;},close(){app.unmount();globalThis.window=previousWindow;}};
}

test('modal global: abre, enfoca y restaura el activador sin mover el listado; guardando impide cerrar y reenviar',async()=>{
 const env=transactionModal();let blurred=0;env.opener.addEventListener('blur',()=>blurred++);try{assert.equal(await env.vm.open({opener:env.opener}),true);assert.equal(document.activeElement===env.input,true);assert.equal(blurred,1);assert.equal(env.child.classList.contains('show'),true);env.vm.submit();assert.equal(env.submitted,1);env.props.saving=true;await flush();env.vm.submit();assert.equal(env.submitted,1);assert.equal(await env.vm.close(),false);assert.equal(env.child.emit('hide.bs.modal').defaultPrevented,true);assert.equal(env.vm.visible,true);env.props.saving=false;await flush();await env.vm.close();assert.equal(env.vm.visible,false);assert.equal(document.activeElement?.id,'qa-register');assert.equal(env.opener.scrollTop,280);assert.deepEqual(env.calls.at(-1),['focus','qa-register',{preventScroll:true}]);}finally{env.close();}
});
test('modal scoped: reutiliza stacking real, mantiene ficha visible e inerte y restaura trap/foco/scroll al cerrar',async()=>{
 const env=transactionModal({scoped:true});try{await env.vm.open({parent:env.parent,opener:env.opener});assert.equal(env.parent.classList.contains('show'),true);assert.equal(env.parent.inert,true);assert.equal(env.instances.get(env.parent)._focustrap._isActive,false);assert.equal(env.child.classList.contains('fg-modal--stacked'),true);await env.vm.close();assert.equal(env.parent.inert,false);assert.equal(env.parent.classList.contains('show'),true);assert.equal(env.instances.get(env.parent)._focustrap._isActive,true);assert.equal(document.activeElement?.id,'qa-register');assert.equal(env.parent.scrollTop,280);}finally{env.close();}
});
test('modal: cerrar durante entrada espera shown y la retirada de contexto no restaura foco ajeno',async()=>{
 const env=transactionModal({scoped:true,transition:true});try{await env.vm.open({parent:env.parent,opener:env.opener});const pending=env.vm.close({force:true,restoreFocus:false});assert.equal(env.vm.visible,true);env.instances.get(env.child)._isTransitioning=false;env.child.emit('shown.bs.modal');await pending;assert.equal(env.vm.visible,false);assert.equal(env.parent.inert,false);assert.equal(env.calls.some(call=>call[0]==='focus'&&call[1]==='qa-register'),false);}finally{env.close();}
});
test('modal SSR: identidad fija Caja/Sucursal y acciones FG sin contador; global permite origen y scoped lo excluye',async()=>{
 const Component=transactionComponent(),Preview={...Component,data(){return {...Component.data(),visible:true};}};
 for(const resource of ['movements','miscExpenses']){const context={},app=Vue.createSSRApp(Preview,{modalId:'qa-'+resource,resource,form:resource==='movements'?Forms.newCashMovementForm():Forms.newCashExpenseForm(),options:options(),types:Forms.cashMovementTypes(),paymentMethods:[],sessions:[],scoped:true,register:identity(7),allowed:true});await renderToString(app,context);const html=context.teleports.body;assert.match(html,/role="dialog"/);assert.match(html,/Caja 7 · Lima/);assert.match(html,/readonly/);assert.doesNotMatch(html,/Origen del gasto|Sin caja|Volver al listado|fg-cash-detail__editor/);assert.match(html,/form="qa-[^"]+-form"/);}
});
test('registro: doble submit produce1POST, cierra bloqueado al guardar y cambiar caja descarta respuesta anterior',async()=>{
 const pending=deferred(),env=records('movements',{store:()=>pending.promise});try{env.props.active=true;await flush();env.vm.openEditor();env.vm.form.amount='8.25';const first=env.vm.saveRecord();await flush();const post=env.calls.find(call=>call.operation==='store');await env.vm.saveRecord();await env.vm.closeEditor();assert.equal(env.vm.editing,true);assert.equal(env.calls.filter(call=>call.operation==='store').length,1);env.props.registerId=8;await flush();assert.equal(post.signal.aborted,true);pending.resolve({bool:true,data:{id:55}});await first;assert.equal(env.emits.includes('financial-change'),false);assert.equal(env.vm.editing,false);}finally{env.close();}
});
test('modal: revocar create elimina borrador y cancela escritura sin afectar página confirmada',async()=>{
 const pending=deferred(),env=records('miscExpenses',{store:()=>pending.promise});try{env.props.active=true;await flush();env.vm.openEditor();env.vm.form.concept='Movilidad';const savedPage=env.vm.page;const saving=env.vm.saveRecord();await flush();const post=env.calls.find(call=>call.operation==='store');env.vm.options.actions.create=false;await flush();assert.equal(post.signal.aborted,true);assert.equal(env.vm.editing,false);assert.equal(env.vm.form.concept,undefined);assert.equal(env.vm.page===savedPage,true);pending.resolve({bool:true});await saving;assert.equal(env.emits.includes('financial-change'),false);}finally{env.close();}
});
test('registro: confirma cierre de modal antes de refrescar una sola vez, conservando cursor/filtros y estado busy',async()=>{
 const closing=deferred(),events=[];let modal;
 const Bridge={props:['saving'],emits:['closed'],data:()=>({visible:false}),methods:{async open(){this.visible=true;events.push('open');return true;},async close(){events.push('close');await closing.promise;this.visible=false;this.$emit('closed');return true;}},render:()=>null,mounted(){modal=this;}};
 const env=records('movements',{render(){return Vue.h(Bridge,{ref:'transaction',saving:this.saving,onClosed:this.transactionClosed});}});try{env.props.active=true;await flush();env.vm.draft.search='QA';await env.vm.applyFilters();await env.vm.loadPage('?cursor=KEEP');env.vm.openEditor();await flush();env.vm.form.amount='8.25';const before=env.calls.length,pending=env.vm.saveRecord();await flush();assert.equal(events.at(-1),'close');assert.equal(env.vm.saving,true);assert.equal(env.emits.includes('financial-change'),false);assert.equal(env.calls.length,before+1);closing.resolve();await pending;assert.equal(modal.visible,false);assert.equal(env.vm.editing,false);assert.equal(env.vm.saving,false);assert.equal(env.vm.lastLink,'?cursor=KEEP');assert.equal(env.vm.applied.search,'QA');assert.deepEqual(env.calls.slice(-2).map(call=>call.operation),['options','page']);assert.equal(env.emits.filter(event=>event==='financial-change').length,1);assert.deepEqual(env.emits.at(-1),['busy',false]);}finally{closing.resolve();env.close();}
});
test('registro422: diálogo sobre modal abierta, conserva datos/lista y devuelve foco al campo sin cerrar',async()=>{
 let modal;const focused=[],dialog=deferred();const Bridge={emits:['closed'],data:()=>({visible:false}),methods:{open(){this.visible=true;return true;},close(){this.visible=false;this.$emit('closed');},focusField:field=>focused.push(field)},render:()=>null,mounted(){modal=this;}};
 const env=records('miscExpenses',{render(){return Vue.h(Bridge,{ref:'transaction',onClosed:this.transactionClosed});},store:async()=>{throw {response:{status:422,data:{errors:{amount:['Ingresa un importe mayor que cero.']}}}};},dependencies:{beginFormValidation:async()=>({active:true,close:async()=>{},showErrors:()=>dialog.promise})}});try{env.props.active=true;await flush();env.vm.openEditor();await flush();env.vm.form.concept='Movilidad';const page=env.vm.page,pending=env.vm.saveRecord();await flush();assert.equal(modal.visible,true);assert.equal(env.vm.editing,true);assert.equal(env.vm.form.concept,'Movilidad');assert.equal(env.vm.page===page,true);dialog.resolve({field:'amount'});await pending;assert.deepEqual(focused,['amount']);assert.equal(modal.visible,true);assert.equal(env.vm.editing,true);assert.equal(env.vm.saving,false);assert.equal(env.emits.includes('financial-change'),false);}finally{dialog.resolve({field:null});env.close();}
});
test('LazySection: el consumidor anterior conserva markDirty sin opciones y el nuevo recibe preserveCursor',()=>{
 const Lazy=actual(components+'Generics/LazySection.vue',{FgButton:Pass,FgListLoading:Pass,FgEmptyState:Pass}),calls=[],vm={$refs:{content:{markDirty:value=>calls.push(value)}}};Lazy.methods.markDirty.call(vm);Lazy.methods.markDirty.call(vm,{preserveCursor:true});assert.deepEqual(calls,[undefined,{preserveCursor:true}]);
});

test('Movimientos integrado: ledger inicial y Gastos por selección cargan sólo su fuente y conservan filtros/cursor',async()=>{
 const env=movementWorkspace();await flush();assert.equal(env.vm.source,'movements');assert.deepEqual(env.calls.map(call=>[call.operation,call.args.resource]),[['options','movements'],['page','movements']]);
 const ledger=env.mounted[0];ledger.draft.search='María 李';await ledger.applyFilters();await ledger.loadPage('?cursor=NEXT');const ledgerCalls=env.calls.filter(call=>call.args.resource==='movements').length;
 env.vm.selectSource('miscExpenses');await flush();assert.equal(env.mounted.length,2);const expense=env.mounted[1];expense.draft.search='Movilidad';await expense.applyFilters();await expense.loadPage('?cursor=OTHER');
 env.vm.selectSource('movements');await flush();assert.equal(env.calls.filter(call=>call.args.resource==='movements').length,ledgerCalls);assert.equal(ledger.applied.search,'María 李');assert.equal(ledger.lastLink,'?cursor=NEXT');
 env.vm.selectSource('miscExpenses');await flush();assert.equal(expense.applied.search,'Movilidad');assert.equal(expense.lastLink,'?cursor=OTHER');assert.equal(env.imports.length,1);env.close();
});
test('Movimientos integrado: sólo109 abre Gastos sin leer ledger y los permisos revocados cancelan y eliminan su fuente',async()=>{
 const pending=deferred(),env=movementWorkspace({props:{capabilities:{ledger:false,expenses:true}},page:()=>pending.promise});await flush();assert.equal(env.vm.source,'miscExpenses');assert.ok(env.calls.every(call=>call.args.resource==='miscExpenses'));const ticket=env.calls.find(call=>call.operation==='page');
 env.props.capabilities={ledger:true,expenses:false};await flush();assert.equal(ticket.signal.aborted,true);assert.equal(env.vm.source,'movements');assert.equal(env.vm.canCreateExpense,false);assert.deepEqual(Object.keys(env.vm.visited),['movements']);pending.resolve(page());await flush();env.close();
});
test('Registrar gasto desde ledger: modal a demanda conserva el listado y refresca su cursor una sola vez con caja',async()=>{
 const env=movementWorkspace();await flush();const ledger=env.mounted[0];await ledger.loadPage('?cursor=KEEP');const initialLedger=env.calls.filter(call=>call.operation==='page'&&call.args.resource==='movements').length;env.vm.createExpense();await flush();assert.equal(env.vm.source,'movements');const expense=env.mounted.find(panel=>panel.resource==='miscExpenses');assert.equal(expense.editing,true);assert.equal(env.calls.some(call=>call.operation==='page'&&call.args.resource==='miscExpenses'),false);
 expense.form.cash_source='register';await flush();expense.form.amount='8.25';expense.form.concept='Movilidad';expense.form.cash_session_id=8;await expense.saveRecord();await flush();const post=env.calls.find(call=>call.operation==='store');assert.equal(post.args.payload.cash_source,'register');assert.equal(post.args.payload.cash_session_id,8);assert.equal(post.args.payload.branch_id,undefined);assert.equal(env.vm.source,'movements');assert.equal(env.calls.filter(call=>call.operation==='page'&&call.args.resource==='movements').length,initialLedger+1);assert.equal(env.calls.some(call=>call.operation==='page'&&call.args.resource==='miscExpenses'),false);
 assert.equal(env.vm.busy,false);assert.equal(env.vm.transactionSource,null);assert.equal(ledger.lastLink,'?cursor=KEEP');env.vm.selectSource('miscExpenses');await flush();assert.equal(env.calls.filter(call=>call.operation==='page'&&call.args.resource==='miscExpenses').length,1);env.close();
});
test('Cancelar gasto desde ledger no cambia fuente, cursor ni listado y la consulta de Gastos espera a seleccionarse',async()=>{
 const env=movementWorkspace();try{await flush();const ledger=env.mounted[0];await ledger.loadPage('?cursor=KEEP');const before=env.calls.length;env.vm.createExpense();await flush();const expense=env.mounted.find(panel=>panel.resource==='miscExpenses');assert.equal(env.vm.busy,true);assert.equal(env.vm.source,'movements');await expense.closeEditor();await flush();assert.equal(env.vm.busy,false);assert.equal(env.vm.source,'movements');assert.equal(ledger.lastLink,'?cursor=KEEP');assert.equal(env.calls.slice(before).filter(call=>call.operation==='page').length,0);env.vm.selectSource('miscExpenses');await flush();assert.equal(env.calls.filter(call=>call.operation==='page'&&call.args.resource==='miscExpenses').length,1);}finally{env.close();}
});
test('Registrar gasto Sin caja: queda en Gastos, no invalida el ledger y nunca envía una sesión ni datos ajenos',async()=>{
 const env=movementWorkspace();await flush();env.vm.createExpense();await flush();const expense=env.mounted.find(panel=>panel.resource==='miscExpenses');expense.form.cash_source='unlinked';await flush();expense.form.amount='8.25';expense.form.branch_id=2;expense.form.cash_session_id=999;expense.form.tenant_id='otro';const count=env.calls.filter(call=>call.args.resource==='movements').length;await expense.saveRecord();await flush();const post=env.calls.find(call=>call.operation==='store');assert.equal(post.args.payload.cash_source,'unlinked');assert.equal(post.args.payload.branch_id,2);assert.equal(post.args.payload.cash_session_id,undefined);assert.equal(post.args.payload.tenant_id,undefined);assert.equal(env.vm.source,'miscExpenses');assert.equal(env.vm.busy,false);assert.equal(expense.editing,false);assert.equal(env.events[0].cashSessionId,null);env.vm.selectSource('movements');await flush();assert.equal(env.calls.filter(call=>call.args.resource==='movements').length,count);env.close();
});
test('guardar Sin caja tras modal devuelve foco a Registrar gasto visible y no desplaza la página al ocultar ledger',async()=>{
 const env=movementWorkspace({render(){return Vue.h(this.$options.components.FgButton,{ref:'createButton'},()=>this.isMovements?'Registrar movimiento':'Registrar gasto');}});try{await flush();const ledger=env.mounted[0],opener=ledger.$refs.createButton.$el;opener.focus({preventScroll:true});env.vm.createExpense(opener);await flush();const expense=env.mounted.find(panel=>panel.resource==='miscExpenses');expense.form.cash_source='unlinked';await flush();expense.form.amount='8.25';await expense.saveRecord();await flush();assert.equal(env.vm.source,'miscExpenses');assert.equal(document.activeElement===expense.$refs.createButton.$el,true);assert.equal(document.activeElement===opener,false);assert.deepEqual(document.activeElement.focusOptions,{preventScroll:true});assert.equal(env.vm.busy,false);}finally{env.close();}
});
test('Registrar gasto global requiere elegir origen y un422 conserva datos con etiqueta de negocio',async()=>{
 assert.equal(Forms.newCashExpenseForm(options()).cash_source,null);assert.equal(Forms.newCashExpenseForm(options(),{sessionId:8}).cash_source,'register');
 const dialogs=[],env=records('miscExpenses',{props:{registerId:null,register:null},store:async()=>{throw {response:{status:422,data:{errors:{cash_source:['Selecciona el origen del gasto.']}}}};},dependencies:{beginFormValidation:async()=>({active:true,close:async()=>{},showErrors:async value=>{dialogs.push(value);return {field:null};}})}});env.props.active=true;await flush();env.vm.openEditor();env.vm.form.concept='Movilidad';env.vm.form.amount='8.25';await env.vm.saveRecord();const post=env.calls.find(call=>call.operation==='store');assert.equal(post.args.payload.cash_source,null);assert.equal(post.args.payload.cash_session_id,undefined);assert.equal(post.args.payload.branch_id,undefined);assert.equal(dialogs[0].labels.cash_source,'Origen del gasto');assert.equal(env.vm.editing,true);assert.equal(env.vm.form.concept,'Movilidad');assert.equal(env.emits.includes('financial-change'),false);env.close();
});
test('campos de gasto global: el encabezado no atribuye a caja un origen vacío o Sin caja',async()=>{
 const Fields=actual('resources/js/System/Pages/Finance/cash_shared/CashExpenseFields.vue',{...present(),InputNumber:Pass,InputText:Pass,InputDate:Pass});
 for(const source of [null,'register','unlinked']) {const form={...Forms.newCashExpenseForm(),cash_source:source};const html=await renderToString(Vue.createSSRApp(Fields,{form,options:{},scoped:false}));assert.match(html,/<h3>Registro del gasto<\/h3>/);assert.doesNotMatch(html,/Registro en caja/);if(source==='unlinked')assert.match(html,/Este gasto no modifica el saldo de ninguna caja/);}
 const scoped=await renderToString(Vue.createSSRApp(Fields,{form:Forms.newCashExpenseForm({}, {sessionId:8}),options:{},scoped:true}));assert.doesNotMatch(scoped,/Registro del gasto|Origen del gasto|Sin caja/);
});
test('acciones de Gastos: objetivo táctil FG móvil y ancho natural de la tabla se conservan',()=>{
 const css=postcss.parse(read('resources/css/System/fg/modules/cash.css')),shared=postcss.parse(read('resources/css/Shared/components.css'));let mobileRule,widthRule,token;
 css.walkRules(rule=>{if(rule.selector==='.fg-cash-history__table .fg-cash-table__actions .fg-button')mobileRule=rule;if(rule.selector==='.fg-cash-table__actions .fg-button')widthRule=rule;});
 assert.equal(mobileRule.parent.type,'atrule');assert.equal(mobileRule.parent.params,'(max-width: 767.98px)');assert.deepEqual(mobileRule.nodes.map(node=>[node.prop,node.value]),[['min-block-size','var(--fg-control-height)']]);
 shared.walkDecls('--fg-control-height',decl=>{if(decl.parent.parent.params==='(max-width: 767px)')token=decl.value;});assert.equal(token,'44px');assert.equal(widthRule.nodes.find(node=>node.prop==='inline-size').value,'max-content');assert.equal(widthRule.nodes.find(node=>node.prop==='flex').value,'0 0 auto');
});
test('filtros globales: cuatro columnas legibles en escritorio sin cambiar la grilla scoped, dos columnas seguras a320px',async()=>{
 const css=postcss.parse(read('resources/css/System/fg/modules/cash.css')),rules=[];css.walkRules(rule=>rules.push(rule));
 const globalGrid=rules.find(rule=>rule.selector==='.fg-theme .fg-cash-history__filters--global'&&rule.parent.params==='(min-width: 1024px)');assert.equal(globalGrid.nodes.find(node=>node.prop==='grid-template-columns').value,'repeat(4, minmax(160px, 1fr))');
 const scopedGrid=rules.find(rule=>rule.selector==='.fg-theme .fg-cash-detail__filters--expenses');assert.equal(scopedGrid.nodes.find(node=>node.prop==='grid-template-columns').value,'minmax(120px, 1.4fr) minmax(110px, 1fr) 105px 105px max-content');
 const expenseActions=rules.find(rule=>rule.selector==='.fg-cash-history__filters--global.fg-cash-detail__filters--expenses .fg-filter-bar__actions');assert.equal(expenseActions.nodes.find(node=>node.prop==='grid-column').value,'3 / span 2');
 const globalActions=rules.find(rule=>rule.selector==='.fg-cash-history__filters--global .fg-filter-bar__actions');assert.deepEqual(globalActions.nodes.map(node=>[node.prop,node.value]),[['flex-wrap','wrap'],['inline-size','auto']]);
 const smallGrid=rules.find(rule=>rule.selector==='.fg-theme .fg-cash-history__filters--global'&&rule.parent.params==='(max-width: 359.98px)');assert.equal(smallGrid.nodes[0].value,'repeat(2, minmax(0, 1fr))');
 const SearchInput={props:['title'],render(){return Vue.h('div',{class:'fg-field'},[Vue.h('label',{},this.title),Vue.h('input')]);}};
 for(const [resource,expected]of [['movements',['Búsqueda','Sucursal','Caja','Tipo','Desde','Hasta','Método de pago']],['miscExpenses',['Búsqueda','Sucursal','Origen','Estado','Desde','Hasta']]]){
  const Component=recordComponent({SearchInput}),Preview={...Component,watch:{},data(){return {...Component.data(),optionsReady:true,options:{...options(),actions:{}},page:emptyCursorPagination()};}};
  const html=await renderToString(Vue.createSSRApp(Preview,{resource,active:true})),form=html.match(/<form class="fg-filter-bar[\s\S]*?<\/form>/)[0];assert.match(form,/fg-cash-history__filters--global/);assert.deepEqual([...form.matchAll(/<label\b[^>]*>([\s\S]*?)<\/label>/g)].map(match=>match[1].replace(/<[^>]+>/g,'').trim()),expected);assert.equal((form.match(/>Buscar</g)||[]).length,1);assert.match(form,/Limpiar filtros/);
  const scoped=await renderToString(Vue.createSSRApp(Preview,{resource,registerId:7,active:true}));assert.doesNotMatch(scoped,/fg-cash-history__filters--global/);
 }
});
test('Ver gasto desde ledger usa ID exacto y contexto scoped; no consulta por referencia ni presenta otro gasto tardío',async()=>{
 const first=deferred(),second=deferred(),queue=[first,second],env=movementWorkspace({props:{registerId:7,register:identity(7)},detail:()=>queue.shift().promise});await flush();env.vm.inspectExpense(31);await flush();const request=env.calls.find(call=>call.operation==='detail');assert.equal(request.args.expenseId,31);assert.equal(request.args.id,7);assert.equal(request.args.filters,undefined);env.props.registerId=8;env.props.register=identity(8);await flush();assert.equal(request.signal.aborted,true);env.vm.inspectExpense(32);await flush();second.resolve({...row,id:32});await flush();first.resolve(row);await flush();const current=env.mounted.at(-1);assert.equal(current.selectedExpense?.id,32);env.close();
});
test('transporte global: filtros por sucursal/caja/origen y cursores no cambian la URL ni el contexto scoped',async()=>{
 for(const [id,resource,expected] of [[null,'movements','/cash-registers/movements'],[null,'miscExpenses','/cash-registers/movements/expenses'],[7,'miscExpenses','/cash-registers/7/movements/expenses']]) {let request;await Records.fetchCashRecordPage({baseRoute:'/cash-registers',id,resource,filters:{search:' 李 ',branch_id:2,cash_register_id:7,cash_source:'unlinked',tenant_id:'otro'},link:'https://otro.test/999?cursor=NEXT&filter[branch_id]=999'},null,{get:async(route,config)=>{request={route,config};return {data:{bool:true,data:page()}};}});assert.equal(request.route,expected);assert.equal(request.config.params.per_page,10);assert.equal(request.config.params.filter.tenant_id,undefined);assert.equal(request.config.params.filter.branch_id,id==null?2:undefined);if(resource==='miscExpenses')assert.equal(request.config.params.filter.cash_source,id==null?'unlinked':undefined);}
});

test('ficha: orden, capacidades estrictas y primera pestaña autorizada sin abrir otras',async()=>{
 assert.deepEqual(cashRegisterTabs({history:1,movements:'true',expenses:false}),[]);
 for(const [caps,first]of [[{summary:true,history:true,movements:true},'summary'],[{summary:true},'summary'],[{history:true,movements:true},'history'],[{movements:true},'movements']]){
  const env=workspace(caps);env.vm.open(identity(7));await flush();assert.equal(env.mounted.length,1);assert.equal(env.mounted[0].name,first);assert.equal(env.imports.length,1);assert.equal(env.vm.selected.current_amount,undefined);env.close();
 }
});
test('ficha: paneles lazy mantienen instancias, borrador, cursor y scroll al alternar',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();const history=env.mounted[0].vm;history.draft='María';history.cursor='NEXT';
 env.vm.activateTab('movements');await flush();assert.deepEqual(env.mounted.map(entry=>entry.name),['history','movements']);assert.equal(env.imports.filter(path=>path.includes('CashMovementsWorkspace')).length,1);
 env.vm.activateTab('history');await flush();assert.equal(env.mounted.length,2);assert.equal(history.draft,'María');assert.equal(history.cursor,'NEXT');assert.equal(history.reads,1);assert.ok(env.cancelled.some(entry=>entry.options.preserve===true));env.close();
});
test('ficha: editor→listado reinicia sólo el panel activo y alternar pestañas conserva su scroll',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.$refs.viewport.scrollTop=120;env.vm.activateTab('movements');await flush();env.vm.$refs.viewport.scrollTop=270;
 env.vm.restoreListStart('history');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,270,'un panel oculto no modifica el scroll de la sección activa');
 env.vm.restoreListStart('movements');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,0);assert.equal(env.vm.scrollPositions.movements,0);assert.equal(env.vm.scrollPositions.history,120);
 env.vm.activateTab('history');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,120);env.vm.$refs.viewport.scrollTop=160;env.vm.activateTab('movements');await flush();assert.equal(env.vm.$refs.viewport.scrollTop,0);assert.equal(env.vm.scrollPositions.history,160);env.close();
});
test('ficha: revocar una pestaña retira datos y elige otra permitida; revocar todas cierra',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.activateTab('movements');await flush();env.props.capabilities={summary:true};await flush();assert.equal(env.vm.activeTab,'summary');assert.deepEqual(Object.keys(env.vm.visited),['summary']);
 env.props.capabilities={};await flush();assert.equal(env.vm.selected,null);assert.equal(env.modals.at(-1).type,'hide');env.close();
});
test('ficha: una mutación marca otras pestañas visitadas sin cargar dominios nuevos',async()=>{
 const env=workspace();env.vm.open(identity(7));await flush();env.vm.activateTab('movements');await flush();env.vm.financialChange('movements');
 assert.deepEqual(env.dirty,['history']);assert.equal(env.mounted.length,2);assert.deepEqual(env.changed,[7]);env.close();
});
test('ficha: Resumen independiente ocupa el primer lugar e invalida su agregado sin cargar otros dominios',async()=>{
 assert.deepEqual(cashRegisterTabs({summary:true,history:true,movements:true,expenses:true}).map(tab=>tab.id),['summary','history','movements']);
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
 test(resource+': cerrar y guardar modal conservan scroll, filtros y cursor del listado',async()=>{
  const modal=workspace({movements:true});modal.vm.open(identity(7));await flush();const tab='movements';
  const env=records(resource,{returnList:()=>modal.vm.restoreListStart(tab)});env.props.active=true;await flush();env.vm.draft.search='QA';await env.vm.applyFilters();await env.vm.loadPage('?cursor=NEXT');const before=env.calls.length;
  env.vm.openEditor();modal.vm.$refs.viewport.scrollTop=330;env.vm.closeEditor();await flush();assert.equal(modal.vm.$refs.viewport.scrollTop,330);assert.equal(env.calls.length,before);assert.equal(env.vm.lastLink,'?cursor=NEXT');assert.equal(env.vm.applied.search,'QA');
  env.vm.openEditor();modal.vm.$refs.viewport.scrollTop=440;env.vm.form.amount='8.25';if(resource==='miscExpenses')env.vm.form.concept='Movilidad';await env.vm.saveRecord();await flush();assert.equal(modal.vm.$refs.viewport.scrollTop,440);assert.equal(env.vm.lastLink,'?cursor=NEXT');assert.equal(env.vm.applied.search,'QA');assert.equal(env.emits.includes('return-list'),false);env.close();modal.close();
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
 const Component=recordComponent(),calls=[],callbacks=[],vm={active:true,editing:false,$refs:{createButton:{$el:{disabled:false,focus:options=>calls.push(options)}}},context:()=>({id:7}),sameContext:()=>true,$emit:event=>calls.push(event),$nextTick:callback=>callbacks.push(callback)};vm.focusListTrigger=()=>Component.methods.focusListTrigger.call(vm);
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
 for(const resource of ['movements','miscExpenses']){let request;await Records.fetchCashRecordPage({baseRoute:'/cash-registers',id:7,resource,filters:{search:' 李 ',status:'active',date_from:'2026-01-01'},link:'https://other.invalid/99?cursor=opaque&per_page=100&filter[search]=otro'},null,{get:async(route,config)=>{request={route,config};return {data:{bool:true,data:page()}};}});assert.equal(request.route,`/cash-registers/7/movements${resource==='miscExpenses'?'/expenses':''}`);assert.equal(request.config.params.per_page,10);assert.equal(request.config.params.cursor,'opaque');assert.equal(request.config.params.filter.search,'李');}
});
test('exportación: mantiene filtros y extrae el mensaje real del BlobJSON422 sin reintentar',async()=>{
 let calls=0;await assert.rejects(Records.downloadCashRecords({baseRoute:'/cash-registers',id:7,filters:{search:'QA'}},null,{get:async(route,config)=>{calls++;assert.equal(route,'/cash-registers/7/movements/export');assert.equal(config.params.filter.search,'QA');assert.equal(config.params.cursor,undefined);throw {response:{status:422,data:new Blob([JSON.stringify({message:'El reporte supera el límite vigente.'})],{type:'application/json'})}};}}),error=>error.publicMessage==='El reporte supera el límite vigente.');assert.equal(calls,1);
});
test('exportación de Caja descarga un CSV real y rechaza una respuesta inválida sin abrir un archivo',async()=>{
 const events=[];
 globalThis.document.createElement=()=>({click(){events.push(this.download);},remove(){events.push('removed');}});
 globalThis.document.body={appendChild(){events.push('appended');}};
 const request={baseRoute:'/cash-registers',id:null,filters:{search:'QA',branch_id:7,cash_register_id:8}};
 const file=new Blob(['\uFEFFFecha;Caja;Sucursal;Tipo;Método de pago;Referencia;Responsable;Importe\r\n2026-12-07;Caja;Lima;Ingreso;Efectivo;QA;María;20.00\r\n'],{type:'text/csv'});
 await Records.downloadCashRecords(request,null,{get:async(route,config)=>{
  assert.equal(route,'/cash-registers/movements/export');
  assert.equal(config.params.filter.cash_register_id,8);
  return {data:file,headers:{'content-type':'text/csv; charset=UTF-8'}};
 }});
 assert.deepEqual(events,['appended','caja_movimientos.csv','removed']);
 for(const invalid of [new Blob([],{type:'text/csv'}),new Blob(['<html>Iniciar sesión</html>'],{type:'text/html'})]){
  await assert.rejects(Records.downloadCashRecords(request,null,{get:async()=>({data:invalid})}));
 }
 assert.equal(events.length,3);
});
test('Caja espera la confirmación CSV, preserva filtros y evita confirmar descargas canceladas o fallidas',async()=>{
 for(const outcome of ['success','cancel','failure']){
  const transport=deferred(),dialog=deferred(),ready=[],errors=[];
  const env=records('movements',{download:()=>transport.promise,dependencies:{Alerts:{
   showExportReady:options=>{ready.push(options);return dialog.promise;},
   toastrs:options=>errors.push(options)
  }}});
  try{
   env.props.active=true;await flush();
   env.vm.applied.search='consulta';
   const pending=env.vm.download();
   const request=env.calls.find(call=>call.operation==='download');
   assert.equal(request.args.filters.search,'consulta');
   assert.equal(env.vm.downloading,true);
   assert.deepEqual(ready,[]);
   if(outcome==='cancel'){env.props.active=false;await flush();assert.equal(request.signal.aborted,true);}
   if(outcome==='failure') transport.reject(Object.assign(new Error('Sin acceso'),{publicMessage:'Sin acceso'}));
   else transport.resolve();
   await flush();
   if(outcome==='success'){
    assert.deepEqual(ready,[{format:'CSV'}]);
    assert.equal(env.vm.downloading,true);
    await env.vm.download();
    assert.equal(env.calls.filter(call=>call.operation==='download').length,1);
    dialog.resolve();
   }else{
    assert.deepEqual(ready,[]);
   }
   await pending;
   assert.equal(env.vm.downloading,false);
   assert.deepEqual(errors.map(error=>error.subtitle),outcome==='failure'?['Sin acceso']:[]);
  }finally{env.close();}
 }
});
test('tabla: carga, vacío y error ocultan encabezados comprimidos, cursor y limpiar duplicado',async()=>{
 for(const resource of ['movements','miscExpenses'])for(const state of [{loading:false,error:''},{loading:true,error:''},{loading:false,error:'No tienes permiso.'}]){const Component=recordComponent(),Preview={...Component,watch:{},data(){return {...Component.data(),optionsReady:true,options:{...options(),actions:{}},page:emptyCursorPagination(),...state};}};const html=await renderToString(Vue.createSSRApp(Preview,{resource,registerId:7,active:true}));assert.equal((html.match(/Limpiar filtros/g)||[]).length,1);assert.doesNotMatch(html,/<thead|Mostrando 0|Anterior|Siguiente|Anular gasto|Registrar gasto|Registrar movimiento/);assert.match(html,/fg-table-scroll/);assert.match(html,state.loading?/fg-loader/:/fg-empty/);}
});
test('cursor vacío o rechazado: recuperación exterior sin Mostrando0 ni anterior/siguiente y sin permiso no se ofrece',async()=>{
 for(const state of [{error:'',optionsReady:true},{error:'El cursor ya no corresponde a esta consulta.',optionsReady:true},{error:'No tienes permiso.',optionsReady:false}]){const Component=recordComponent(),Preview={...Component,watch:{},data(){return {...Component.data(),options:{...options(),actions:{}},page:emptyCursorPagination(),lastLink:'?cursor=KEEP',...state};}};const html=await renderToString(Vue.createSSRApp(Preview,{resource:'miscExpenses',registerId:7,active:true}));assert.equal(html.includes('Volver al inicio'),state.optionsReady);assert.doesNotMatch(html,/Mostrando 0|>Anterior<|>Siguiente</);}
 const env=records('miscExpenses',{page:args=>Promise.resolve(args.link?emptyCursorPagination():page())});try{env.props.active=true;await flush();await env.vm.loadPage('?cursor=KEEP');assert.equal(env.vm.canResetPage,true);assert.equal(env.vm.lastLink,'?cursor=KEEP');await env.vm.loadPage();assert.equal(env.vm.lastLink,null);assert.equal(env.vm.page.data.length,1);}finally{env.close();}
});

test('Resumen: es lazy, conserva filtros y agregado al alternar y no lleva cursor',async()=>{
 const env=summaryPanel();assert.equal(env.calls.length,0);env.props.active=true;await flush();assert.deepEqual(env.calls.map(call=>call.operation),['options','summary']);assert.equal(env.vm.summary.totals.expected,'125.50');
 env.vm.draft.search='Ágata 李';env.vm.draft.status='closed';await env.vm.applyFilters();env.vm.draft.search='sin aplicar';const before=env.calls.length;env.props.active=false;await flush();env.props.active=true;await flush();assert.equal(env.calls.length,before);assert.equal(env.vm.applied.search,'Ágata 李');assert.equal(env.vm.draft.search,'sin aplicar');assert.equal(env.vm.summary.session_count,3);env.close();
});
test('Resumen: Ordenado por reorganiza todos los métodos agregados y conserva la búsqueda aplicada',async()=>{
 const env=summaryPanel();
 env.props.active=true;
 await flush();
 env.vm.draft.search='Referencia';
 await env.vm.applyFilters();
 const reads=env.calls.length;
 assert.deepEqual(env.vm.sortedPayments.map(payment=>payment.payment_method_id),[null,2]);
 env.vm.sortDirection='desc';
 assert.deepEqual(env.vm.sortedPayments.map(payment=>payment.payment_method_id),[2,null]);
 assert.equal(env.vm.applied.search,'Referencia');
 assert.equal(env.calls.length,reads);
 env.close();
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
 const result=await Summary.fetchCashSummary({baseRoute:'/cash-registers',id:7,filters:{search:' 李 ',status:'closed',date_from:'2026-01-01',date_to:'2026-12-03',payment_method_id:2,cash_register_id:999,tenant_id:'ajeno',cursor:'opaque',page:2,per_page:10}},signal,{get:async(route,config)=>{request={route,config};return {data:{bool:true,data}};}});
 assert.equal(request.route,'/cash-registers/7/summary');assert.deepEqual(request.config.params,{filter:{search:'李',status:'closed',date_from:'2026-01-01',date_to:'2026-12-03',payment_method_id:2}});assert.equal(request.config.signal,signal);assert.equal(result.totals.expected,'9007199254740993.25');assert.equal(result.payments[1].amount,'25.50');
});
test('Resumen: valida opciones, HTML, caja y contrato decimal del servidor',async()=>{
 let route;await Summary.fetchCashSummaryOptions({id:7},null,{get:async value=>{route=value;return {data:{bool:true,data:summaryOptions()}};}});assert.equal(route,'/cash-registers/7/summary/init-params');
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
 for(const section of ['cash_movements','cash_summary'])for(const path of [`resources/js/System/Pages/Finance/${section}/main.vue`,`resources/js/System/Pages/Finance/${section}/main.js`,`resources/views/system/general/Finance/${section}/main.blade.php`])assert.equal(existsSync(new URL('../../'+path,import.meta.url)),false,path);
 assert.doesNotMatch(read('vite.config.js'),/Finance\/(?:cash_movements|cash_summary)\/main.js/);assert.doesNotMatch(read('resources/js/System/Helpers/Requests.js'),/"cash-(?:movements|summary)"\s*:/);
});
