export const FLOOR_BACKGROUND_COLORS = ['#f7f8fa', '#eef6fb', '#f0fdf4', '#fff7ed', '#f5f3ff', '#ffffff'];
export const TABLE_COLORS = ['#2899e5', '#1a1a35', '#10b981', '#d97706', '#dc2626', '#7c3aed'];
export const DEFAULT_TABLE_COLOR = '#815436';

export function restaurantCapacityLabel(value) {
    const capacity = Number(value);
    if(!Number.isInteger(capacity) || capacity < 1) return '';

    return capacity === 1 ? '1 persona' : `${capacity} personas`;
}

export function tablePositionStyle(table) {
    const coordinate = (value, fallback) => value == null || value === '' || !Number.isFinite(Number(value)) ? fallback : Math.min(100, Math.max(0, Number(value)));
    return {'--fg-station-x': `${coordinate(table.position_x, 10)}%`, '--fg-station-y': `${coordinate(table.position_y, 15)}%`};
}

export function tableDragPosition(rect, pointer) {
    if(!rect?.width || !rect?.height) return null;
    const position = (point, start, length) => Math.round(Math.min(95, Math.max(5, (point - start) / length * 100)) * 100) / 100;
    return {position_x: position(pointer.clientX, rect.left, rect.width), position_y: position(pointer.clientY, rect.top, rect.height)};
}
