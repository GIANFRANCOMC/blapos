import {nextTick} from "vue";
import {beginFormValidation, showFormValidationDialog} from "./FormValidationDialog.js";
import {focusValidationField, getValidationIssues, validationField} from "../../Shared/ValidationFeedback.js";

function formRoot(modalId, root) {
    return (modalId && document.getElementById(modalId)) || root?.$el || root || null;
}

export function formValidationLabels(root, labels = {}) {
    const result = {};
    for(const wrapper of root?.querySelectorAll?.("[data-validation-field]") ?? []) {
        const field = wrapper.dataset.validationField;
        const labelElement = wrapper.labels?.[0] || wrapper.querySelector(".fg-field__label, label");
        const label = labelElement?.textContent?.replace(/\*/g, "").trim();
        if(field && label) result[field] = label;
    }
    return {...result, ...labels};
}

/** Shared by editors and quick creation. Open tabs and disclosures only after the dialog closes. */
export async function presentFormErrors({errors, labels = {}, aliases = {}, modalId, root, reveal, signal, feedback, description} = {}) {
    const editor = formRoot(modalId, root);
    if(signal?.aborted) return;
    const wrappers = [...(editor?.querySelectorAll?.("[data-validation-field]") ?? [])];
    const fieldNames = new Set(wrappers.map(element => element.dataset.validationField));
    const fieldAliases = {...aliases};
    for(const {field} of getValidationIssues(errors)) {
        if(fieldNames.has(field) || fieldAliases[field]) continue;
        const collection = [...fieldNames].filter(name => field.startsWith(`${name}.`))
            .sort((left, right) => right.length - left.length)[0];
        if(collection) {
            fieldAliases[field] = collection;
            continue;
        }
        const alternative = field.endsWith("_id") ? field.slice(0, -3) : `${field}_id`;
        if(fieldNames.has(alternative)) fieldAliases[field] = alternative;
    }
    const options = {errors, labels: formValidationLabels(editor, labels), aliases: fieldAliases, description};
    if(!getValidationIssues(errors, options.labels, fieldAliases).length) return;
    const {field} = await (feedback ? feedback.showErrors(options) : showFormValidationDialog(options));
    if(!field || signal?.aborted || (editor && !editor.isConnected)) return;
    await reveal?.(field);
    await nextTick();
    const target = validationField(field, fieldAliases);
    const wrapper = [...(editor?.querySelectorAll?.("[data-validation-field]") ?? [])]
        .find(element => element.dataset.validationField === target);
    const ancestors = [];
    for(let element = wrapper; element && element !== editor; element = element.parentElement) ancestors.push(element);
    for(const element of ancestors.reverse()) {
        if(element.getAttribute("role") === "tabpanel") {
            const trigger = document.getElementById(element.getAttribute("aria-labelledby"));
            if(trigger?.getAttribute("aria-selected") === "false") trigger.click();
        }
        if(element.tagName === "DETAILS") element.open = true;
    }
    await nextTick();
    if(!signal?.aborted) focusValidationField(editor, target);
}

/** Own the validation overlay for this editor, including teardown and late responses. */
export default {
    beforeUnmount() {
        this.entityFeedbackAbort?.abort();
    },
    methods: {
        guardEntityFormClose(event) {
            if(this.isSaving || this.saving) event.preventDefault();
        },
        async beginEntityFeedback(title) {
            this.entityFeedbackAbort?.abort();
            this.entityFeedbackAbort = new AbortController();
            return beginFormValidation({title, signal: this.entityFeedbackAbort.signal});
        },
        presentEntityErrors(errors, options = {}) {
            const form = this.forms?.[this.entity]?.createUpdate;
            return presentFormErrors({
                errors,
                labels: this.MODULE?.errorLabels ?? this.errorLabels ?? {},
                modalId: form?.extras?.modals?.default?.id ?? this.resolvedModalId,
                root: document.querySelector(".modal.show") || document.getElementById("app"),
                signal: this.entityFeedbackAbort?.signal,
                reveal: field => {
                    const fields = {[field]: [""], [field.replace(/_id$/, "")]: [""]};
                    this.focusFirstErrorTab?.(fields);
                    this.focusFirstTabWithErrors?.(fields);
                },
                ...options
            });
        }
    }
};
