import {getValidationIssues} from "../../Shared/ValidationFeedback.js";
import {escapeFeedbackText, feedbackIconHtml} from "./Feedback.js";
import "../../../css/Shared/form-validation-dialog.css";

let activeValidationDialog = null;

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

/** Resolve after closing the overlay, with the visible editor ready to receive focus. */
export function showFormValidationDialog({
    errors = {},
    labels = {},
    aliases = {},
    title = "Revisa los datos",
    description = "Corrige los campos indicados para guardar."
} = {}) {
    if(activeValidationDialog) return activeValidationDialog;
    const issues = getValidationIssues(errors, labels, aliases, {compact: true});
    if(!issues.length) return Promise.resolve({field: null});
    activeValidationDialog = renderFormValidationDialog({issues, title: String(title), html: validationDetailsHtml(issues, description)})
        .finally(() => {activeValidationDialog = null;});
    return activeValidationDialog;
}

async function renderFormValidationDialog({issues, title, html}) {
    const typography = pendingValidationTypography(document);
    if(typography) await typography;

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
        await Swal.fire({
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
                element.setAttribute("role", "alertdialog");
                element.addEventListener("click", selectField);
            },
            didDestroy() {
                popup?.removeEventListener("click", selectField);
                resolveDestroyed();
            }
        });
        await destroyed;
        return {field: selectedField};
    }finally {
        popup?.removeEventListener("click", selectField);
    }
}
