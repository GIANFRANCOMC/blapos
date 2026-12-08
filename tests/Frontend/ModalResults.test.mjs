import assert from "node:assert/strict";
import test from "node:test";
import {prepareModalResult} from "../../resources/js/Shared/modal-results.js";
import {initializeSweetAlertTooltips} from "../../resources/js/Shared/sweetalert-tooltips.js";
import {legibleFormatDate} from "../../resources/js/System/Helpers/DateUtils.js";
import {readFileSync} from "node:fs";
import {parse} from "@babel/parser";

const hiddenClass = "fg-modal-result-hidden";

function element(classes = []) {
    const node = new EventTarget();
    const names = new Set(classes);
    const attributes = new Map();
    return Object.assign(node, {
        classList: {contains: name => names.has(name), add: name => names.add(name), remove: name => names.delete(name)},
        style: {display: "block"}, inert: false, isConnected: true,
        getAttribute: name => attributes.get(name) ?? null,
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: name => attributes.delete(name),
        querySelectorAll: () => [], contains: target => target === node.input,
        data: {name: "Datos sin guardar"}
    });
}

function environment(count = 1, fire = options => options) {
    const modals = Array.from({length: count}, () => element(["modal", "show"]));
    const backdrop = element(["modal-backdrop"]);
    const log = [];
    const instances = new Map(modals.map((node, index) => [node, {
        _isShown: true, _isTransitioning: false,
        _focustrap: {
            _isActive: true,
            deactivate() {this._isActive = false;},
            activate() {this._isActive = true; log.push(`focus:${index}`);}
        },
        hide() {
            log.push(`hide:${index}`);
            this._isShown = false;
            this._isTransitioning = true;
            node.classList.remove("show");
        }
    }]));
    const input = {isConnected: true, blur() {document.activeElement=document.body;}, focus() {log.push("focus:input");document.activeElement=input;}};
    modals.at(-1).input = input;
    const document = {
        body: {}, activeElement: input, addEventListener() {},
        querySelectorAll: selector => selector === ".modal" ? modals : selector === ".modal-backdrop" ? [backdrop] : []
    };
    const bootstrap = {Modal: {getInstance: node => instances.get(node)}};
    const Swal = {fire: options => { log.push("alert"); return fire(options); }};
    initializeSweetAlertTooltips({Swal, document, bootstrap});
    return {
        modals, backdrop, log, instances, document, bootstrap, Swal,
        finishHide(index = 0) {
            instances.get(modals[index])._isTransitioning = false;
            modals[index].style.display = "none";
            modals[index].dispatchEvent(new Event("hidden.bs.modal"));
        }
    };
}

function confirmationApi(Swal, document) {
    const source=readFileSync(new URL('../../resources/js/System/Helpers/Alerts.js',import.meta.url),'utf8');
    const functions=parse(source,{sourceType:'module'}).program.body.map(node=>node.declaration||node).filter(node=>node.type==='FunctionDeclaration'&&['actionConfirmation','confirmAction','confirmActionWithReason'].includes(node.id.name)).map(node=>source.slice(node.start,node.end)).join('\n');
    return new Function('Swal','document','SWAL_INSTANT_TRANSITION','feedbackIconHtml','escapeFeedbackText',functions+'\nreturn {confirmAction,confirmActionWithReason};')(Swal,document,{},type=>`<img data-icon="${type}">`,value=>String(value));
}

test('Anular gasto: confirmAction real sobre ficha apilada recibe foco dentro de Swal y restaura sólo la ficha activa',async()=>{
    let options,settle,env;const popup=element(),cancel={isConnected:true,focus(){env.document.activeElement=cancel;if(env.instances.get(env.modals[1])._focustrap._isActive)env.document.activeElement=env.modals[1].input;}};popup.contains=target=>target===cancel;
    env=environment(2,prepared=>{options=prepared;prepared.willOpen(popup);cancel.focus();return new Promise(resolve=>{settle=()=>{prepared.willClose(popup);prepared.didDestroy();resolve({isConfirmed:false});};});});
    const parent=env.modals[0],modal=env.modals[1],trap=env.instances.get(modal)._focustrap;parent.inert=true;parent.setAttribute('inert','');parent.setAttribute('aria-hidden','true');env.instances.get(parent)._focustrap._isActive=false;modal.setAttribute('aria-hidden','false');modal.setAttribute('aria-modal','true');modal.scrollTop=243;const before={...modal.data};
    const pending=confirmationApi(env.Swal,env.document).confirmAction({title:'¿Anular gasto?',text:'Su salida de dinero también se anulará.',confirmButtonText:'Anular gasto'});await Promise.resolve();await Promise.resolve();
    assert.equal(popup.contains(env.document.activeElement),true);assert.equal(modal.contains(env.document.activeElement),false);assert.equal(trap._isActive,false);assert.equal(modal.inert,true);assert.equal(modal.getAttribute('aria-hidden'),'true');assert.equal(modal.classList.contains('show'),true);assert.equal(modal.classList.contains(hiddenClass),false);assert.equal(options.returnFocus,false);assert.equal(options.focusCancel,true);assert.equal(env.log.some(item=>item.startsWith('hide:')),false);
    settle();assert.equal(await pending,false);assert.equal(parent.inert,true);assert.equal(parent.getAttribute('aria-hidden'),'true');assert.equal(env.instances.get(parent)._focustrap._isActive,false);assert.equal(modal.inert,false);assert.equal(modal.getAttribute('aria-hidden'),'false');assert.equal(modal.getAttribute('aria-modal'),'true');assert.equal(trap._isActive,true);assert.equal(env.document.activeElement===modal.input,true);assert.equal(modal.scrollTop,243);assert.deepEqual(modal.data,before);
});

test('confirmación de Clientes conserva su editor visible y sus callbacks; confirmar con motivo enfoca el input del Swal',async()=>{
    for(const reason of [false,true]){let env,prepared;const popup=element(),input={isConnected:true,value:'Motivo',focus(){env.document.activeElement=input;if(env.instances.get(env.modals[0])._focustrap._isActive)env.document.activeElement=env.modals[0].input;}};popup.contains=target=>target===input;
        env=environment(1,options=>{prepared=options;options.willOpen(popup);options.didOpen?.(popup);if(options.focusCancel)input.focus();return Promise.resolve({isConfirmed:true,value:'  Motivo  '});});env.Swal.getInput=()=>input;const api=confirmationApi(env.Swal,env.document);
        const result=reason?await api.confirmActionWithReason({title:'¿Cancelar membresía del cliente?',confirmButtonText:'Cancelar membresía'}):await api.confirmAction({title:'Exportar clientes',actionIcon:'export',showConfirmIcon:false,confirmButtonText:'Exportar clientes'});
        assert.equal(result,reason?'Motivo':true);assert.equal(popup.contains(env.document.activeElement),true);assert.equal(env.modals[0].classList.contains('show'),true);assert.equal(env.modals[0].classList.contains(hiddenClass),false);assert.equal(env.instances.get(env.modals[0])._focustrap._isActive,false);prepared.didDestroy();assert.equal(env.modals[0].inert,false);assert.equal(env.document.activeElement===env.modals[0].input,true);
    }
});

test('confirmaciones solapadas y validación comparten lease, respetan padre cerrado y foco alternativo habilitado',()=>{
    const env=environment(),modal=env.modals[0],trap=env.instances.get(modal)._focustrap;const original=modal.input,fallback={isConnected:true,disabled:false,tabIndex:0,focus(){env.document.activeElement=fallback;env.log.push('focus:fallback');}};modal.contains=target=>target===original||target===fallback;modal.querySelectorAll=()=>[fallback];
    const first=prepareModalResult({...env,options:{showCancelButton:true}}),second=prepareModalResult({...env,options:{formValidation:true,showConfirmButton:false}});original.disabled=true;first.restore();assert.equal(modal.inert,true);assert.equal(trap._isActive,false);second.restore();assert.equal(modal.inert,false);assert.equal(trap._isActive,true);assert.equal(env.document.activeElement===fallback,true);assert.equal(env.log.filter(item=>item==='focus:fallback').length,1);second.restore();assert.equal(env.log.filter(item=>item==='focus:fallback').length,1);
    const closing=prepareModalResult({...env,options:{showDenyButton:true}});modal.classList.remove('show');modal.style.display='none';closing.restore();assert.equal(trap._isActive,false);assert.equal(modal.classList.contains('show'),false);
});

test('confirmación sin modal mantiene el flujo habitual y un fallo al abrir no deja una modal inerte',async()=>{
    const empty={options:{showCancelButton:true},document:{querySelectorAll:()=>[]},bootstrap:{Modal:{getInstance(){throw Error('unexpected');}}}};assert.equal(prepareModalResult(empty),null);
    const env=environment(1,()=>{throw Error('UI unavailable');});await assert.rejects(confirmationApi(env.Swal,env.document).confirmAction({title:'¿Anular gasto?'}),/UI unavailable/);assert.equal(env.modals[0].inert,false);assert.equal(env.instances.get(env.modals[0])._focustrap._isActive,true);assert.equal(env.modals[0].classList.contains('show'),true);
});

test("un resultado exitoso espera el cierre completo de la modal antes de mostrar el Swal", async () => {
    const env = environment();
    const pending = env.Swal.fire({icon: "success", title: "Guardado"});
    assert.deepEqual(env.log, ["hide:0"]);
    assert.ok(env.modals[0].classList.contains(hiddenClass));
    assert.ok(env.backdrop.classList.contains(hiddenClass));
    env.finishHide();
    const options = await pending;
    assert.deepEqual(env.log, ["hide:0", "alert"]);
    assert.equal(options.target, env.document.body);
    options.didDestroy();
    assert.ok(!env.modals[0].classList.contains(hiddenClass));
});

test("el resultado de exportación conserva el formulario visible y devuelve su foco", async () => {
    const env = environment();
    const modal = env.modals[0];
    const options = await env.Swal.fire({icon: "success", title: "Excel generado correctamente", preserveModal: true});
    assert.deepEqual(env.log, ["alert"]);
    assert.equal(Object.hasOwn(options, "preserveModal"), false);
    assert.equal(modal.classList.contains("show"), true);
    assert.equal(modal.inert, true);
    options.didDestroy();
    assert.equal(modal.inert, false);
    assert.equal(modal.data.name, "Datos sin guardar");
    assert.equal(env.document.activeElement, modal.input);
});

test("un error muestra únicamente el Swal y devuelve el formulario con sus datos y foco al entenderlo", async () => {
    const env = environment();
    const options = await env.Swal.fire({icon: "error", title: "Revisa los campos"});
    assert.deepEqual(env.log, ["alert"]);
    assert.ok(env.modals[0].classList.contains(hiddenClass));
    assert.equal(options.returnFocus, false);
    options.didDestroy();
    assert.ok(env.modals[0].classList.contains("show"));
    assert.ok(!env.modals[0].classList.contains(hiddenClass));
    assert.equal(env.modals[0].data.name, "Datos sin guardar");
    assert.equal(env.log.at(-1), "focus:input");
});

test("también espera una modal cuyo cierre fue iniciado por el módulo", async () => {
    const env = environment();
    env.instances.get(env.modals[0]).hide();
    const pending = env.Swal.fire({icon: "success"});
    assert.deepEqual(env.log, ["hide:0"]);
    env.finishHide();
    const options = await pending;
    assert.deepEqual(env.log, ["hide:0", "alert"]);
    options.didDestroy();
});

test("el éxito en una modal apilada conserva el formulario padre", async () => {
    const env = environment(2);
    env.modals[0].inert = true;
    const pending = env.Swal.fire({icon: "success"});
    assert.deepEqual(env.log, ["hide:1"]);
    env.modals[0].inert = false; // The stacked modal restores its parent on hidden.
    env.finishHide(1);
    const options = await pending;
    options.didDestroy();
    assert.ok(env.modals[0].classList.contains("show"));
    assert.equal(env.modals[0].data.name, "Datos sin guardar");
    assert.ok(!env.modals[0].classList.contains(hiddenClass));
    assert.equal(env.log.at(-1), "focus:0");
});

test("loaders y formularios Swal ajenos al flujo conservan su contrato anterior", () => {
    const env = environment();
    for(const options of [
        {icon: "warning"},
        {icon: "success", showConfirmButton: false}, {icon: "error", input: "textarea"}
    ]) assert.equal(prepareModalResult({...env, options}), null);
    assert.ok(!env.modals[0].classList.contains(hiddenClass));
});

test("resultados consecutivos no restauran una modal que otro mensaje mantiene oculta", () => {
    const env = environment();
    const first = prepareModalResult({...env, options: {icon: "error"}});
    const second = prepareModalResult({...env, options: {icon: "error"}});
    first.restore();
    assert.ok(env.modals[0].classList.contains(hiddenClass));
    second.restore();
    assert.ok(!env.modals[0].classList.contains(hiddenClass));
});

test("el diálogo de validación mantiene el editor visible y conserva sus datos, scroll y ciclo de vida", async () => {
    const env = environment();
    const modal = env.modals[0], trap = env.instances.get(modal)._focustrap;
    const events = [];
    for(const name of ["show.bs.modal", "shown.bs.modal", "hide.bs.modal", "hidden.bs.modal"]) modal.addEventListener(name, () => events.push(name));
    modal.setAttribute("aria-hidden", "false");
    modal.setAttribute("aria-modal", "true");
    Object.assign(modal.style, {visibility: "visible", opacity: "1"});
    modal.scrollTop = 271; modal.scrollLeft = 9;
    const styles = {...modal.style};
    const options = await env.Swal.fire({icon: "error", formValidation: true, title: "Corrige los datos"});
    assert.deepEqual(env.log, ["alert"]);
    assert.ok(modal.classList.contains("show"));
    assert.equal(modal.classList.contains(hiddenClass), false);
    assert.equal(env.backdrop.classList.contains(hiddenClass), false);
    assert.deepEqual(modal.style, styles);
    assert.equal(modal.inert, true);
    assert.equal(modal.getAttribute("aria-hidden"), "true");
    assert.equal(modal.getAttribute("aria-modal"), "false");
    assert.equal(trap._isActive, false);
    assert.equal(Object.hasOwn(options, "formValidation"), false, "la opción interna no llega al vendor");
    assert.equal(options.returnFocus, false);
    options.didDestroy();
    assert.equal(modal.inert, false);
    assert.equal(modal.getAttribute("aria-hidden"), "false");
    assert.equal(modal.getAttribute("aria-modal"), "true");
    assert.equal(modal.getAttribute("inert"), null);
    assert.equal(trap._isActive, true);
    assert.deepEqual(modal.style, styles);
    assert.deepEqual([modal.scrollTop, modal.scrollLeft], [271, 9]);
    assert.equal(modal.data.name, "Datos sin guardar");
    assert.deepEqual(events, []);
    assert.equal(env.log.at(-1), "focus:input");
});

test("al restaurar validación conserva atributos originales y no activa una trampa previamente inactiva", () => {
    const env = environment();
    const modal = env.modals[0], trap = env.instances.get(modal)._focustrap;
    modal.inert = true;
    modal.setAttribute("inert", "original");
    modal.setAttribute("aria-hidden", "true");
    trap._isActive = false;
    const overlay = prepareModalResult({...env, options: {icon: "error", formValidation: true}});
    overlay.restore();
    overlay.restore();
    assert.equal(modal.inert, true);
    assert.equal(modal.getAttribute("inert"), "original");
    assert.equal(modal.getAttribute("aria-hidden"), "true");
    assert.equal(modal.getAttribute("aria-modal"), null);
    assert.equal(trap._isActive, false);
    assert.deepEqual(env.log, []);
});

test("la validación apilada sólo reactiva la modal que tenía el foco operativo", () => {
    const env = environment(2);
    env.modals[0].inert = true;
    env.modals[0].setAttribute("aria-hidden", "true");
    env.instances.get(env.modals[0])._focustrap._isActive = false;
    const overlay = prepareModalResult({...env, options: {icon: "error", formValidation: true}});
    overlay.restore();
    assert.equal(env.modals[0].inert, true);
    assert.equal(env.modals[0].getAttribute("aria-hidden"), "true");
    assert.equal(env.instances.get(env.modals[0])._focustrap._isActive, false);
    assert.equal(env.modals[1].inert, false);
    assert.equal(env.modals[1].getAttribute("aria-hidden"), null);
    assert.deepEqual(env.log, ["focus:1", "focus:input"]);
});

test("validaciones consecutivas conservan el bloqueo hasta destruir la última sin acumular cambios", () => {
    const env = environment();
    const modal = env.modals[0], trap = env.instances.get(modal)._focustrap;
    const first = prepareModalResult({...env, options: {icon: "error", formValidation: true}});
    const second = prepareModalResult({...env, options: {icon: "error", formValidation: true}});
    first.restore();
    assert.equal(modal.inert, true);
    assert.equal(trap._isActive, false);
    assert.deepEqual(env.log, []);
    second.restore();
    second.restore();
    assert.equal(modal.inert, false);
    assert.equal(modal.getAttribute("aria-hidden"), null);
    assert.equal(modal.getAttribute("aria-modal"), null);
    assert.deepEqual(env.log, ["focus:0", "focus:input"]);
});

test("el diálogo no reactiva una modal que ya salió por otra operación", () => {
    const env = environment();
    const modal = env.modals[0];
    const overlay = prepareModalResult({...env, options: {icon: "error", formValidation: true}});
    modal.classList.remove("show");
    modal.style.display = "none";
    overlay.restore();
    assert.equal(modal.classList.contains("show"), false);
    assert.equal(modal.style.display, "none");
    assert.equal(modal.inert, false);
    assert.equal(env.instances.get(modal)._focustrap._isActive, false);
    assert.deepEqual(env.log, []);
});

test("confirmaciones conservan visible la modal y suspenden su interacción sin filtrar flags al vendor", async () => {
    const env = environment();
    const options = await env.Swal.fire({icon: "error", formValidation: true, showCancelButton: true});
    assert.equal(Object.hasOwn(options, "formValidation"), false);
    assert.equal(env.modals[0].inert, true);
    assert.equal(env.instances.get(env.modals[0])._focustrap._isActive, false);
    assert.equal(env.modals[0].classList.contains(hiddenClass), false);
    options.didDestroy();
    assert.equal(env.modals[0].inert, false);
    assert.equal(env.instances.get(env.modals[0])._focustrap._isActive, true);
});

test("un fallo al mostrar la validación restaura inmediatamente el editor sin dejarlo inerte", async () => {
    const env = environment(1, () => {throw new Error("UI unavailable");});
    await assert.rejects(env.Swal.fire({icon: "error", formValidation: true}), /UI unavailable/);
    assert.equal(env.modals[0].inert, false);
    assert.equal(env.modals[0].getAttribute("aria-hidden"), null);
    assert.equal(env.modals[0].getAttribute("aria-modal"), null);
    assert.equal(env.instances.get(env.modals[0])._focustrap._isActive, true);
    assert.equal(env.modals[0].classList.contains("show"), true);
    assert.equal(env.modals[0].classList.contains(hiddenClass), false);
});

test("el lease del detalle se adquiere antes de destruir el loader sin reactivar el editor entre ambos", async () => {
    let previous, env;
    env = environment(1, options => {
        previous?.didDestroy();
        assert.equal(env.modals[0].inert, true);
        assert.equal(env.instances.get(env.modals[0])._focustrap._isActive, false);
        assert.equal(env.modals[0].classList.contains("show"), true);
        assert.equal(env.modals[0].classList.contains(hiddenClass), false);
        previous = options;
        return options;
    });
    await env.Swal.fire({formValidation: true, showConfirmButton: false});
    const details = await env.Swal.fire({icon: "error", formValidation: true});
    assert.deepEqual(env.log, ["alert", "alert"]);
    details.didDestroy();
    assert.equal(env.modals[0].inert, false);
    assert.deepEqual(env.log, ["alert", "alert", "focus:0", "focus:input"]);
});

test("el formato reutilizado para traslados incluye ceros iniciales y no agrega coma", () => {
    assert.equal(legibleFormatDate({dateString: "2026-11-02 09:03:00"}), "02/11/2026 09:03 AM");
    assert.equal(legibleFormatDate({dateString: "2026-11-02 13:04:00"}), "02/11/2026 01:04 PM");
});
