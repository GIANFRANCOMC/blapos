import {limitTextEdit, writeTextInputValue} from "../Shared/TextInputLength.js";
import {formatValidationDetail} from "../Shared/ValidationFeedback.js";
import {platformLabels, platformProjection, platformValidation, platformValidationDialog} from "./formValidation.js";

export function initializePlatformLoginValidation(form) {
    const contract = JSON.parse(form.dataset.validation || "null");
    const projection = platformProjection(contract, "login");
    if(!projection.ready) return;
    form.noValidate = true;
    const labels = platformLabels.login;
    const fields = Object.keys(labels);

    for(const name of fields) {
        const input = form.elements.namedItem(name);
        const {maxlength, lengthUnit} = projection.fields[name].attrs;
        let before;
        const enforceLimit = event => {
            if(event.isComposing) return;
            const {value, caret} = limitTextEdit(input.value, maxlength, lengthUnit, before);
            writeTextInputValue(input, value, caret);
            before = null;
        };
        input.addEventListener("beforeinput", event => {
            if(!event.isComposing) before = {value: input.value, start: input.selectionStart, end: input.selectionEnd, inputType: event.inputType};
        });
        input.addEventListener("input", enforceLimit);
        input.addEventListener("compositionend", enforceLimit);
    }

    form.addEventListener("submit", event => {
        const values = Object.fromEntries(fields.map(name => [name, form.elements.namedItem(name).value]));
        const {errors} = platformValidation(contract, "login", values);
        for(const name of fields) {
            const input = form.elements.namedItem(name);
            const feedback = form.querySelector("#platform-login-" + name + "-error");
            const message = formatValidationDetail(errors[name]?.[0], labels[name]);
            feedback.textContent = message || "";
            feedback.hidden = !message;
            input.classList.toggle("is-invalid", Boolean(message));
            if(message) input.setAttribute("aria-invalid", "true");
            else input.removeAttribute("aria-invalid");
        }
        if(!Object.keys(errors).length) return;
        event.preventDefault();
        void platformValidationDialog(form, errors, "login");
    });
}
