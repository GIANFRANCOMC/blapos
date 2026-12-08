const originalWindow = globalThis.window;
globalThis.window = {location: new URL("http://demo.blapos.test")};
const helpers = await import("../../../resources/js/System/Helpers/SystemFormLimits.js");
globalThis.window = originalWindow;

const fixtures = {
    cashRegisterFilters: {version: 1, fields: {
        "filter.search": {type: "string", maxLength: 120, lengthUnit: "codePoint", required: false, nullable: true},
        "filter.date_from": {type: "date", required: false, nullable: true},
        "filter.date_to": {type: "date", required: false, nullable: true, afterOrEqual: "filter.date_from", messages: {afterOrEqual: "La fecha hasta debe ser igual o posterior a la fecha desde."}}
    }}
};

function withFilterContract(run) {
    const original = globalThis.window;
    try {
        globalThis.window = {...original, systemFormLimits: fixtures};
        return run();
    } finally {
        globalThis.window = original;
    }
}

export const cashFormValidation = {
    systemFieldAttrs(form, field) {
        return form === "cashRegisterFilters" ? withFilterContract(() => helpers.systemFieldAttrs(form, field)) : {};
    },
    systemFormLimitErrors(form, payload) {
        return form === "cashRegisterFilters" ? withFilterContract(() => helpers.systemFormLimitErrors(form, payload)) : {};
    }
};
