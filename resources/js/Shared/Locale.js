export function getAppLocale() {
    return globalThis.document?.documentElement?.lang || "es";
}
