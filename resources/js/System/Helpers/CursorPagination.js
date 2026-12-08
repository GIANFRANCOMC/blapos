/** A cursor page has no global total or numbered position. */
export function emptyCursorPagination() {
    return {
        pagination_type: "cursor",
        data: [],
        per_page: null,
        path: null,
        next_cursor: null,
        prev_cursor: null,
        next_page_url: null,
        prev_page_url: null,
        has_next_page: false,
        has_previous_page: false,
        count: 0
    };
}

/** Navigation contributes only its opaque cursor and size; current filters own the query. */
export function cursorRequest(baseRoute, link = null, filters = {}) {
    const address = typeof link === "object" ? link?.url : link;
    const query = new URLSearchParams(typeof address === "string" && address.includes("?")
        ? address.slice(address.indexOf("?") + 1).split("#")[0]
        : "");
    const data = {...filters};
    delete data.cursor;
    delete data.page;
    const cursor = query.get("cursor");
    if(cursor) data.cursor = cursor;

    const perPage = Number(query.get("per_page"));
    if(data.per_page == null && Number.isInteger(perPage) && perPage >= 1 && perPage <= 100) {
        data.per_page = perPage;
    }

    return {route: baseRoute, data};
}

export function hasListCursor(link) {
    return Boolean(cursorRequest("", link).data.cursor);
}
