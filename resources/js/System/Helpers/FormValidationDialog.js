import {getValidationIssues} from "../../Shared/ValidationFeedback.js";
import {escapeFeedbackText, feedbackIconHtml} from "../../Shared/feedback.js";
import * as Alerts from "./Alerts.js";
import "../../../css/Shared/form-validation-dialog.css";

let activeValidationDialog = null;
let activeValidationCycle = null;

function validationDetailsHtml(issues, description) {
    const rows = issues.map((issue, index) => `
        <li><button type="button" class="fg-validation-dialog__item" data-fg-validation-index="${index}">
            <span class="fg-validation-dialog__field">${escapeFeedbackText(issue.label)}</span>
            <span class="fg-validation-dialog__message">${escapeFeedbackText(issue.message)}</span>
            <i class="fa-solid fa-arrow-right fg-validation-dialog__arrow" aria-hidden="true"></i>
        </button></li>`).join("");
    return `<p class="fg-validation-dialog__description">${escapeFeedbackText(description)}</p>
        <ul class="fg-validation-dialog__list">${rows}</ul>`;
}

function pendingValidationTypography(document) {
    const fonts = document.fonts;
    if(!fonts?.check || !fonts?.load) return null;
    const configuredFamily = typeof getComputedStyle === "function"
        ? getComputedStyle(document.documentElement).getPropertyValue("--fg-font").trim() : "";
    const family = configuredFamily || '"Source Sans 3", sans-serif';
    const descriptors = [400, 500, 600].map(weight => `${weight} 14px ${family}`);
    const pending = descriptors.filter(font => !fonts.check(font));
    return pending.length ? Promise.allSettled(pending.map(font => Promise.resolve().then(() => fonts.load(font)))) : null;
}

function validationDialogSnapshot({
    errors = {},
    labels = {},
    aliases = {},
    title = "Revisa los datos",
    description = "Corrige los campos indicados para guardar."
} = {}) {
    const issues = getValidationIssues(errors, labels, aliases, {compact: true});
    return issues.length ? {issues, title: String(title), html: validationDetailsHtml(issues, description)} : null;
}

function trackedValidationDialog(snapshot, lifecycle = {}) {
    const pending = renderFormValidationDialog({...snapshot, ...lifecycle})
        .finally(() => {if(activeValidationDialog === pending) activeValidationDialog = null;});
    activeValidationDialog = pending;
    return pending;
}

/** Resolve after closing the overlay, with the visible editor ready to receive focus. */
export function showFormValidationDialog(options = {}) {
    if(activeValidationDialog) return activeValidationDialog;
    if(activeValidationCycle?.feedback.active) return activeValidationCycle.feedback.showErrors(options);
    const snapshot = validationDialogSnapshot(options);
    return snapshot ? trackedValidationDialog(snapshot) : Promise.resolve({field: null});
}

/** Await before computing or applying validation; loading has already had a visible painted frame. */
export function beginFormValidation(options = {}) {
    if(activeValidationCycle?.feedback.active) return activeValidationCycle.ready;
    const cycle = createFormValidationCycle(options);
    activeValidationCycle = cycle;
    cycle.start();
    return cycle.ready;
}

function createFormValidationCycle({title = "Validando datos…", signal} = {}) {
    let phase = "loading", popup = null, frame = null, readySettled = false, errorPromise = null, rendered = null;
    let resolveReady, rejectReady, resolveClosed;
    const ready = new Promise((resolve, reject) => {resolveReady = resolve; rejectReady = reject;});
    const closed = new Promise(resolve => {resolveClosed = resolve;});
    const finish = failure => {
        if(phase === "closed") return;
        phase = "closed";
        if(frame !== null) cancelAnimationFrame(frame);
        signal?.removeEventListener("abort", close);
        if(activeValidationCycle === cycle) activeValidationCycle = null;
        if(activeValidationDialog === rendered) activeValidationDialog = null;
        if(!readySettled) {
            readySettled = true;
            if(failure) rejectReady(failure);
            else resolveReady(feedback);
        }
        resolveClosed();
    };
    const close = () => {
        if(phase === "closed" || phase === "closing") return closed;
        phase = "closing";
        if(frame !== null) cancelAnimationFrame(frame);
        if(popup && Swal.getPopup() === popup) Swal.close();
        else finish();
        return closed;
    };
    const paint = () => {
        let visibleFrame = false;
        const next = () => {
            frame = null;
            if(!feedback.active || !popup?.isConnected) return;
            const style = getComputedStyle(popup);
            const visible = style.display !== "none" && style.visibility !== "hidden" && Number(style.opacity) > 0;
            if(visible && visibleFrame) {
                readySettled = true;
                resolveReady(feedback);
                return;
            }
            visibleFrame = visible;
            frame = requestAnimationFrame(next);
        };
        frame = requestAnimationFrame(next);
    };
    const feedback = {
        get active() {return phase !== "closed" && phase !== "closing";},
        close,
        showErrors(options = {}) {
            if(!feedback.active) return Promise.resolve({field: null});
            if(errorPromise) return errorPromise;
            const snapshot = validationDialogSnapshot(options);
            if(!snapshot) return close().then(() => ({field: null}));
            phase = "preparing";
            rendered = trackedValidationDialog(snapshot, {
                cancelled: closed,
                isCancelled: () => !feedback.active,
                beforeOpen: () => {phase = "details";},
                onPopup: element => {popup = element;},
                onDestroyed: () => finish()
            });
            errorPromise = rendered.catch(async error => {await close(); throw error;}).finally(() => finish());
            return errorPromise;
        }
    };
    const cycle = {
        ready, feedback,
        start() {
            if(signal?.aborted) {finish(); return;}
            signal?.addEventListener("abort", close, {once: true});
            try {
                Promise.resolve(Alerts.swals({
                    title, returnFocus: false, formValidation: true,
                    willOpen(element) {popup = element;},
                    didOpen() {if(feedback.active) paint(); else if(Swal.getPopup() === popup) Swal.close();},
                    didDestroy() {if(phase !== "details") finish();}
                })).catch(failure => finish(failure));
            }catch(failure) {finish(failure);}
        }
    };
    return cycle;
}

async function renderFormValidationDialog({issues, title, html, cancelled, isCancelled = () => false, beforeOpen, onPopup, onDestroyed}) {
    const typography = pendingValidationTypography(document);
    if(typography) await (cancelled ? Promise.race([typography, cancelled]) : typography);
    if(isCancelled()) return {field: null};

    let selectedField = issues[0].field;
    let popup;
    let resolveDestroyed;
    const destroyed = new Promise(resolve => {resolveDestroyed = resolve;});
    const selectField = event => {
        const button = event.target?.closest?.("button[data-fg-validation-index]");
        if(!button || !popup?.contains(button)) return;
        const index = Number(button.dataset.fgValidationIndex);
        if(!Number.isInteger(index) || !issues[index]) return;
        selectedField = issues[index].field;
        Swal.clickConfirm();
    };

    try {
        beforeOpen?.();
        const result = await Swal.fire({
            titleText: title,
            icon: "error",
            iconHtml: feedbackIconHtml("error"),
            formValidation: true,
            html,
            width: 520,
            target: document.body,
            returnFocus: false,
            allowOutsideClick: false,
            allowEscapeKey: true,
            keydownListenerCapture: true,
            showCloseButton: true,
            closeButtonAriaLabel: "Cerrar validación",
            confirmButtonText: "Corregir datos",
            focusConfirm: true,
            buttonsStyling: false,
            customClass: {popup: "fg-validation-dialog"},
            showClass: {popup: "", icon: ""},
            hideClass: {popup: "", icon: ""},
            willOpen(element) {
                popup = element;
                onPopup?.(element);
                element.setAttribute("role", "alertdialog");
                element.addEventListener("click", selectField);
            },
            didDestroy() {
                popup?.removeEventListener("click", selectField);
                resolveDestroyed();
                onDestroyed?.();
            }
        });
        await destroyed;
        return {field: result?.isDismissed && !result.dismiss ? null : selectedField};
    }finally {
        popup?.removeEventListener("click", selectField);
    }
}
