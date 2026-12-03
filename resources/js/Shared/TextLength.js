function textValue(value) {
    return value == null ? "" : String(value);
}

function textLimit(limit) {
    if(limit == null || limit === "") return null;
    const number = Number(limit);
    return Number.isFinite(number) && number >= 0 ? Math.floor(number) : null;
}

/** codePoint matches PHP mb_strlen(..., 'UTF-8'); combining marks and ZWJ count separately. */
export function countTextLength(value, unit = "utf16") {
    const text = textValue(value);
    if(unit !== "codePoint") return text.length;
    let count = 0;
    for(const character of text) count++;
    return count;
}

export function truncateText(value, maximum, unit = "utf16") {
    const text = textValue(value);
    const limit = textLimit(maximum);
    if(limit === null) return text;
    if(unit !== "codePoint") return text.slice(0, limit);
    let count = 0, end = 0;
    for(const character of text) {
        if(count++ >= limit) break;
        end += character.length;
    }
    return text.slice(0, end);
}
