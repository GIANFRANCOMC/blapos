import {projectFormValidationContract} from "../../../../Shared/FormValidationContract.js";

export function referenceValidationProjection(contract, entity, values = {}, quickCreate = false) {
    const expectedFields = ["internal_code", "name", "description", "status"];
    if(entity === "brand" && !quickCreate) expectedFields.push("website_url");
    const projection = projectFormValidationContract({contract: contract?.fields?.internal_code?.regex ? contract : null, expectedFields, values});
    const website = projection.rules.website_url;
    if(website?.url) {
        // Laravel's URL rule accepts registered protocols besides HTTP and HTTPS.
        const validateWebsite = website.custom;
        website.url = false;
        website.custom = value => validateWebsite(value) ??
            (value && !/^[A-Za-z][A-Za-z0-9+.-]*:\/\/[^\s/?#][^\s]*$/u.test(value) ? website.messages.url : null);
    }
    return projection;
}
