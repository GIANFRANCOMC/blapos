export const requestRoute = window.location.origin;

export const generalConfig = {
    essential: {
        ownerApp: window.ownerApp ?? null,
        company: window.company ?? null,
        branch: window.branch ?? null,
        captchaSiteKey: window.captchaSiteKey ?? "",
        publicAttendanceAccess: window.publicAttendanceAccess ?? null
    }
};
