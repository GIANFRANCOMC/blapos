<template>
    <svg class="fg-restaurant-table-visual" viewBox="0 0 120 84" width="100%" height="100%" aria-hidden="true" focusable="false"
         :data-material="material" :data-shape="shape" :data-station-type="table.station_type || 'table'"
         :style="{'--fg-restaurant-table-color': color}">
        <g v-for="(seat, index) in seats" :key="index" class="fg-restaurant-table-visual__seat" :transform="seat">
            <rect x="-5" y="-4" width="10" height="9" rx="3" stroke-width="1"/>
            <path d="M-3.5 -2.25h7" fill="none" stroke-width="1" stroke-linecap="round"/>
        </g>
        <g v-if="isBooth" class="fg-restaurant-table-visual__upholstery" stroke-width="1.3">
            <rect :x="surface.x - 13" :y="surface.y + 4" width="9" :height="surface.height - 8" rx="3"/>
            <rect :x="surface.x + surface.width + 4" :y="surface.y + 4" width="9" :height="surface.height - 8" rx="3"/>
        </g>
        <rect v-bind="surface" class="fg-restaurant-table-visual__edge" transform="translate(0 2.5)"/>
        <rect v-bind="surface" class="fg-restaurant-table-visual__surface" stroke-width="1.35"/>
        <g v-if="material === 'wood'" class="fg-restaurant-table-visual__grain" fill="none" stroke-width=".75" stroke-linecap="round">
            <path v-for="(grain, index) in woodGrain" :key="index" :d="grain"/>
        </g>
        <g v-else-if="material === 'glass'" fill="none" stroke="#fff" stroke-linecap="round">
            <path :d="highlight(0.08)" stroke-width="4" opacity=".86"/>
            <path :d="highlight(-0.05)" stroke-width="1.25" opacity=".7"/>
        </g>
        <path v-else :d="surfaceGlint" fill="none" stroke="#fff" :opacity="material === 'plastic' ? .66 : .37"
              :stroke-width="material === 'plastic' ? 2.2 : 1.35" stroke-linecap="round"/>
        <path v-if="isArmchair" class="fg-restaurant-table-visual__upholstery" d="M41 48V29q0-8 8-8h22q8 0 8 8v19"
              fill="none" stroke-width="5" stroke-linecap="round"/>
    </svg>
</template>

<script>
const surfaces = {
    round: {x: 37, y: 18, width: 46, height: 46, rx: 23},
    square: {x: 36, y: 17, width: 48, height: 48, rx: 6},
    rectangle: {x: 25, y: 22, width: 70, height: 38, rx: 6},
};

const materialColors = {solid: '#a88a6d', wood: '#8a5b3d', glass: '#8dbebc', plastic: '#c5bdad'};
const armchairSurface = {x: 39, y: 22, width: 42, height: 40, rx: 9};

export default {
    name: 'RestaurantTableVisual',
    props: {table: {type: Object, required: true}},
    computed: {
        shape() {
            return Object.hasOwn(surfaces, this.table.shape) ? this.table.shape : 'round';
        },
        material() {
            return Object.hasOwn(materialColors, this.table.material) ? this.table.material : 'solid';
        },
        color() {
            return /^#[0-9a-f]{6}$/i.test(this.table.color ?? '') ? this.table.color : materialColors[this.material];
        },
        isArmchair() {return this.table.station_type === 'chair';},
        isBooth() {return this.table.station_type === 'booth';},
        surface() {return this.isArmchair ? armchairSurface : surfaces[this.shape];},
        seats() {
            if((this.table.station_type || 'table') !== 'table') return [];

            const count = Math.min(12, Math.max(0, Math.trunc(Number(this.table.capacity)) || 0));
            const {x, y, width, height} = this.surface;
            if(this.shape === 'round') {
                return Array.from({length: count}, (_, index) => {
                    const angle = index * 2 * Math.PI / count - Math.PI / 2;
                    const orbit = width / 2 + 9.5;
                    const seatX = x + width / 2 + Math.cos(angle) * orbit;
                    const seatY = y + height / 2 + Math.sin(angle) * orbit;
                    return `translate(${seatX} ${seatY}) rotate(${angle * 180 / Math.PI + 90})`;
                });
            }

            const longSideSeats = count <= 2 ? count : this.shape === 'square'
                ? Math.ceil(count / 2)
                : count - 2 + count % 2;
            const sideSeats = count - longSideSeats;
            const edges = [
                {count: Math.ceil(longSideSeats / 2), angle: 0, point: fraction => [x + width * fraction, y - 8]},
                {count: Math.floor(longSideSeats / 2), angle: 180, point: fraction => [x + width * fraction, y + height + 8]},
                {count: Math.ceil(sideSeats / 2), angle: -90, point: fraction => [x - 8, y + height * fraction]},
                {count: Math.floor(sideSeats / 2), angle: 90, point: fraction => [x + width + 8, y + height * fraction]},
            ];

            return edges.flatMap(edge => Array.from({length: edge.count}, (_, index) => {
                const [seatX, seatY] = edge.point((index + 1) / (edge.count + 1));
                return `translate(${seatX} ${seatY}) rotate(${edge.angle})`;
            }));
        },
        woodGrain() {
            const {x, y, width, height} = this.surface;
            return [0.26, 0.38, 0.49, 0.61, 0.73].map((fraction, index) => {
                const curvedInset = this.shape === 'round' && !this.isArmchair
                    ? width / 2 * (1 - Math.sqrt(1 - (2 * fraction - 1) ** 2))
                    : 0;
                const inset = curvedInset + 4;
                const grainY = y + height * fraction;
                const bend = index % 2 === 0 ? -2.2 : 1.7;
                return `M${x + inset} ${grainY} C${x + width * .38} ${grainY + bend}, ${x + width * .57} ${grainY - bend}, ${x + width - inset} ${grainY}`;
            });
        },
        surfaceGlint() {
            const {x, y, width, height} = this.surface;
            return `M${x + width * .22} ${y + height * .31} Q${x + width * .35} ${y + height * .15}, ${x + width * .56} ${y + height * .22}`;
        },
    },
    methods: {
        highlight(offset) {
            const {x, y, width, height} = this.surface;
            return `M${x + width * (.19 + offset)} ${y + height * .69} L${x + width * (.62 + offset)} ${y + height * .29}`;
        },
    },
};
</script>

<style scoped>
.fg-restaurant-table-visual {display: block;}
.fg-restaurant-table-visual__surface {
    fill: var(--fg-restaurant-table-color);
    stroke: color-mix(in srgb, var(--fg-restaurant-table-color) 70%, #2b211a);
}
.fg-restaurant-table-visual__edge {fill: color-mix(in srgb, var(--fg-restaurant-table-color) 70%, #31261f);}
.fg-restaurant-table-visual__seat rect, .fg-restaurant-table-visual__upholstery {
    fill: color-mix(in srgb, var(--fg-restaurant-table-color) 30%, #e6dfd3);
    stroke: color-mix(in srgb, var(--fg-restaurant-table-color) 55%, #4d4138);
}
.fg-restaurant-table-visual__seat path {stroke: color-mix(in srgb, var(--fg-restaurant-table-color) 70%, #60554a);}
.fg-restaurant-table-visual__upholstery[fill="none"] {fill: none;}
.fg-restaurant-table-visual__grain path {stroke: #332318; opacity: .26;}
.fg-restaurant-table-visual__grain path:nth-child(even) {stroke: #fff; opacity: .27;}
.fg-restaurant-table-visual[data-material="glass"] .fg-restaurant-table-visual__surface {fill-opacity: .48;}
.fg-restaurant-table-visual[data-material="glass"] .fg-restaurant-table-visual__edge {opacity: .28;}
</style>
