import {escapeFeedbackText} from "../../../Shared/feedback.js";
import {systemFieldAttrs, systemFormLimitErrors} from "../../Helpers/SystemFormLimits.js";
import {getValidationIssues} from "../../../Shared/ValidationFeedback.js";

export function bindTrackingNumberLimits(input, form, field) {
    if(!input) return;
    const {minValue, maxValue} = systemFieldAttrs(form, field);
    if(minValue != null) input.min = String(minValue);
    if(maxValue != null) input.max = String(maxValue);
}

export function trackingReasonError(form, motive) {
    const [issue] = getValidationIssues(systemFormLimitErrors(form, {motive}));
    return issue ? escapeFeedbackText(issue.message) : undefined;
}

function showTrackingErrors(dialog, errors, controls) {
    const [issue] = getValidationIssues(errors);
    if(!issue) return false;
    dialog.showValidationMessage(escapeFeedbackText(issue.message));
    const control = controls[issue.field];
    if(control) {
        const input = dialog.getPopup()?.querySelector(`#${control}`);
        input?.focus();
    }
    return true;
}

export async function submitTrackingForm(dialog, {form, payload, controls, request}) {
    if(showTrackingErrors(dialog, systemFormLimitErrors(form, payload), controls)) return false;
    const response = await request(payload);
    if(response?.code === 422 && showTrackingErrors(dialog, response.errors, controls)) return false;
    return response;
}
