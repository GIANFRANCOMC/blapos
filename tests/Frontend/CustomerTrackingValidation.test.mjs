import assert from "node:assert/strict";
import test from "node:test";

globalThis.window = {location: new URL("http://demo.blapos.test")};
const {bindTrackingNumberLimits, submitTrackingForm, trackingReasonError} =
    await import("../../resources/js/System/Pages/Customers/trackingFormValidation.js");

const observation = maxLength => ({type: "string", lengthUnit: "codePoint", required: false, nullable: true,
    maxLength, messages: {maxLength: "Usa :max caracteres o menos."}});
const contract = (max, maxLength) => ({version: 1, fields: {
    attendance_limit_per_day: {type: "integer", min: 1, max, required: false, nullable: true,
        messages: {max: "Ingresa :max o menos."}},
    observation: observation(maxLength)
}});
window.systemFormLimits = {
    trackingSubscriptionManual: contract(999, 500),
    trackingSubscriptionRenew: contract(100, 1000),
    trackingSubscriptionCancel: {version: 1, fields: {motive: observation(300)}}
};

function dialog() {
    const operations = [];
    return {operations, showValidationMessage: message => operations.push(message),
        getPopup: () => ({querySelector: selector => ({focus: () => operations.push(selector)})})};
}

test("manual entry and renewal publish different limits and count Unicode consistently", () => {
    const manual = {}, renew = {};
    bindTrackingNumberLimits(manual, "trackingSubscriptionManual", "attendance_limit_per_day");
    bindTrackingNumberLimits(renew, "trackingSubscriptionRenew", "attendance_limit_per_day");
    assert.deepEqual(manual, {min: "1", max: "999"});
    assert.deepEqual(renew, {min: "1", max: "100"});
    assert.equal(trackingReasonError("trackingSubscriptionCancel", "🙂".repeat(300)), undefined);
    assert.equal(trackingReasonError("trackingSubscriptionCancel", "🙂".repeat(301)), "Usa 300 caracteres o menos.");
});

test("invalid renewal values stay in the editor and a backend error returns focus to its field", async () => {
    const swal = dialog();
    let posts = 0;
    const payload = {attendance_limit_per_day: "101", observation: "🙂".repeat(750)};
    const options = {form: "trackingSubscriptionRenew", payload,
        controls: {attendance_limit_per_day: "renewAttendanceLimit", end_date: "renewEndDate"},
        request: async () => {
            posts++;
            return {code: 422, errors: {end_date: ["El periodo <activo> se superpone."]}};
        }
    };
    assert.equal(await submitTrackingForm(swal, options), false);
    assert.equal(posts, 0);
    assert.deepEqual(swal.operations, ["Ingresa 100 o menos.", "#renewAttendanceLimit"]);

    payload.attendance_limit_per_day = "100";
    assert.equal(await submitTrackingForm(swal, options), false);
    assert.equal(posts, 1);
    assert.deepEqual(swal.operations.slice(-2), ["El periodo &lt;activo&gt; se superpone.", "#renewEndDate"]);
    assert.equal(payload.observation.length, 1500);
});
