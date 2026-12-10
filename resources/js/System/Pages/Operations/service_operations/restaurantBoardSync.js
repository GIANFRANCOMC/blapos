/** Refresh only visible restaurant boards, with one request and one timer at a time. */
export function createRestaurantBoardSync({refresh, canRefresh, windowTarget = window, documentTarget = document, intervalMs = 30000}) {
    let active = false;
    let pending = false;
    let timer = null;

    const clear = () => {
        if(timer !== null) windowTarget.clearTimeout(timer);
        timer = null;
    };
    const schedule = () => {
        clear();
        if(active && !documentTarget.hidden) timer = windowTarget.setTimeout(request, intervalMs);
    };
    const request = async () => {
        clear();
        if(!active || pending || documentTarget.hidden) return;
        if(!canRefresh()) return schedule();
        pending = true;
        try {
            await refresh();
        } finally {
            pending = false;
            schedule();
        }
    };
    const visibilityChanged = () => documentTarget.hidden ? clear() : request();

    return {
        start() {
            if(active) return;
            active = true;
            windowTarget.addEventListener("focus", request);
            documentTarget.addEventListener("visibilitychange", visibilityChanged);
            schedule();
        },
        stop() {
            active = false;
            clear();
            windowTarget.removeEventListener("focus", request);
            documentTarget.removeEventListener("visibilitychange", visibilityChanged);
        }
    };
}

const STATION_FIELDS = ["id", "service_floor_id", "service_floor_area_id", "code", "name", "station_type", "capacity", "position_x", "position_y", "color", "material", "shape", "description", "status"];

/** An automatic layout read must never replace a pending order or editable form. */
export function restaurantStationMetadata(station) {
    return Object.fromEntries(STATION_FIELDS.filter(key => key in station).map(key => [key, station[key]]));
}
