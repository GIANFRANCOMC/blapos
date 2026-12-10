<template>
    <div class="fg-service-floor-plan-scroll" :class="{'fg-service-floor-plan-scroll--plan': showPlan, 'fg-service-floor-plan-scroll--editor': editable}" role="region" :aria-label="label" tabindex="0">
        <div ref="plan" class="fg-service-floor-plan" :style="{backgroundColor: floor?.background_color || 'var(--fg-table-head)'}">
            <article v-for="table in tables" :key="table.id" class="fg-service-map-station" :class="[`is-${table.shape || 'round'}`, tableClass?.(table)]" :style="positionStyle(table)">
                <div class="fg-service-map-station__visual">
                    <RestaurantTableVisual :table="table"/>
                </div>
                <template v-if="editable">
                    <button type="button" class="fg-service-map-station__drag" :disabled="busy" :aria-label="`Mover ${table.name}`" title="Arrastrar mesa. También puedes editar su posición." @pointerdown.prevent="startDrag($event, table)"><i class="fa-solid fa-grip" aria-hidden="true"></i></button>
                    <button type="button" class="fg-service-map-station__color" :disabled="busy" :aria-label="`Cambiar color de ${table.name}`" @click="$emit('color', table)"><i class="fa-solid fa-palette" aria-hidden="true"></i></button>
                </template>
                <slot name="table" :table="table">
                    <component :is="editable ? 'button' : 'div'" :type="editable ? 'button' : undefined" class="fg-service-map-station__body" :disabled="editable ? busy : undefined" :aria-label="editable ? ['Editar ' + table.name, restaurantCapacityLabel(table.capacity)].filter(Boolean).join(', ') : undefined" @click="editable && $emit('edit', table)">
                        <strong>{{ table.name }}</strong>
                        <small v-if="restaurantCapacityLabel(table.capacity)">{{ restaurantCapacityLabel(table.capacity) }}</small>
                        <small>{{ table.status === 'active' ? (table.has_active_session ? 'En atención' : 'Activa') : 'Inactiva' }}</small>
                    </component>
                </slot>
            </article>
            <FgEmptyState v-if="!tables.length" class="fg-service-floor-plan__empty" illustration="locations"
                title="Este piso aún no tiene mesas"
                :description="editable ? 'Agrega una mesa para organizar este espacio.' : 'Las mesas se configuran desde Sucursales.'"/>
        </div>
    </div>
</template>
<script>
import {restaurantCapacityLabel, tablePositionStyle, tableDragPosition} from '@/Shared/restaurantLayout.js';
import FgEmptyState from '@System/Components/Figma/FgEmptyState.vue';
import RestaurantTableVisual from '@System/Components/RestaurantTableVisual.vue';

export default {
    name: 'RestaurantFloorPlan',
    components: {FgEmptyState, RestaurantTableVisual},
    props: {tables: {type: Array, default: () => []}, floor: {type: Object, default: null}, editable: {type: Boolean, default: false}, busy: {type: Boolean, default: false}, showPlan: {type: Boolean, default: false}, tableClass: {type: Function, default: null}, label: {type: String, default: 'Mesas del piso'}},
    emits: ['edit', 'color', 'layout'],
    data() {return {drag: null, handlers: null, draft: null};},
    watch: {tables() {this.cancelDrag();}, editable(value) {if(!value) this.cancelDrag();}, busy(value) {if(value) this.cancelDrag();}},
    beforeUnmount() {this.cancelDrag();},
    methods: {
        restaurantCapacityLabel,
        positionStyle(table) {return tablePositionStyle(this.draft?.id === table.id ? {...table, ...this.draft} : table);},
        startDrag(event, table) {
            if(!this.editable || this.busy || (event.button != null && event.button !== 0)) return;
            this.cancelDrag();
            const rect = this.$refs.plan?.getBoundingClientRect();
            if(!rect?.width || !rect?.height) return;
            this.drag = {id: table.id, rect, pointerId: event.pointerId};
            this.handlers = {move: event => this.moveDrag(event), up: event => this.endDrag(event), cancel: () => this.cancelDrag(), key: event => {if(event.key === 'Escape' && this.drag) {event.preventDefault(); event.stopImmediatePropagation(); this.cancelDrag();}}};
            window.addEventListener('pointermove', this.handlers.move, {passive: false}); window.addEventListener('pointerup', this.handlers.up); window.addEventListener('pointercancel', this.handlers.cancel); window.addEventListener('keydown', this.handlers.key, true);
            event.currentTarget?.setPointerCapture?.(event.pointerId);
        },
        moveDrag(event) {if(!this.drag || event.pointerId !== this.drag.pointerId) return; event.preventDefault(); const position = tableDragPosition(this.drag.rect, event); if(position) this.draft = {id: this.drag.id, ...position};},
        endDrag(event) {if(!this.drag || event.pointerId !== this.drag.pointerId) return; const draft = this.draft; this.cancelDrag(); if(draft && this.editable && !this.busy) this.$emit('layout', draft);},
        cancelDrag() {if(this.handlers) {window.removeEventListener('pointermove', this.handlers.move); window.removeEventListener('pointerup', this.handlers.up); window.removeEventListener('pointercancel', this.handlers.cancel); window.removeEventListener('keydown', this.handlers.key, true);} this.handlers = null; this.drag = null; this.draft = null;}
    }
};
</script>
