import {cursorRequest, emptyCursorPagination} from "./CursorPagination.js";

/** A cancelled or superseded request must never publish data or end a newer loader. */
export function createLatestRequest() {
    let active = null;
    return {
        start() {
            active?.abort();
            const controller = new AbortController();
            active = controller;
            return {signal: controller.signal, current: () => active === controller && !controller.signal.aborted};
        },
        finish(ticket) {
            if(ticket.current()) active = null;
        },
        cancel() {
            active?.abort();
            active = null;
        }
    };
}

export const LatestListRequestMixin = {
    beforeUnmount() {this.entityListRequest?.cancel();},
    methods: {
        beginEntityListRequest() {
            this.entityListRequest ??= createLatestRequest();
            return this.entityListRequest.start();
        },
        async runLatestEntityListRequest({request, onResult, onError, onFinish}) {
            const ticket = this.beginEntityListRequest();
            try {
                const result = await request(ticket.signal);
                if(ticket.current()) onResult(result);
            } catch(error) {
                if(ticket.current()) onError(error);
            } finally {
                if(ticket.current()) {
                    onFinish();
                    this.entityListRequest.finish(ticket);
                }
            }
        },
        loadEntityCursorPage(link, get, requestOptions = {}) {
            const list = this.entityList;
            const filters = (list.appliedFilters ??= {...list.filters});
            const status = typeof filters.status === "string" ? filters.status : filters.status?.code;
            const request = cursorRequest(list.extras.route, link, {
                pagination: "cursor", per_page: 10, filter_by: filters.filter_by?.code, word: filters.word,
                sort_direction: this.sortDirection, ...(status ? {status} : {})
            });
            list.extras.loading = true;
            list.extras.loadFailed = false;
            list.extras.hasCursor = Boolean(request.data.cursor);
            list.records = emptyCursorPagination();

            return this.runLatestEntityListRequest({
                request: signal => get({...request, ...requestOptions, signal}),
                onResult(response) {
                    list.extras.loadFailed = !response?.bool;
                    if(response?.bool && response.data) list.records = response.data;
                },
                onError() {
                    list.extras.loadFailed = true;
                },
                onFinish() {
                    list.extras.loading = false;
                }
            });
        }
    }
};
