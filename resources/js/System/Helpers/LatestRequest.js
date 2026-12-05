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
        }
    }
};
