export function requestErrorMessage(error, fallback = "No se pudo completar la solicitud.", payload = error?.response?.data) {
    return [payload?.msg, payload?.message, error?.publicMessage]
        .find(message => typeof message === "string" && message.trim()) ?? fallback;
}
