<template>
    <FormModal :modal-id="modalId" title="Pisos y mesas" modal-class="fg-branch-restaurant-modal" modal-size="modal-xl" :show-submit="false" :close-disabled="saving" @hide="closing" @hidden="closed">
        <template #body>
            <section v-if="visible" class="fg-stack" aria-label="Distribución de la sucursal">
                <header class="fg-branch-restaurant__header">
                    <div><h3 class="h6 mb-1">{{ branch?.name }}</h3><p class="fg-help mb-0">{{ editor ? editorTitle : branch?.status === 'active' ? 'Organiza los pisos, las áreas y las mesas de esta sucursal.' : 'Consulta la distribución de esta sucursal inactiva.' }}</p></div>
                    <div v-if="!editor && !loading && !error && actions.view" class="fg-branch-restaurant__actions">
                        <FgButton v-if="canCreate" tone="secondary" :disabled="saving || branch?.status !== 'active'" @click="editFloor()">Agregar piso</FgButton>
                        <FgButton v-if="canCreate" :disabled="saving || branch?.status !== 'active'" @click="editTable()">Agregar mesa</FgButton>
                    </div>
                </header>
                <form v-if="editor" ref="editor" class="fg-stack" novalidate @submit.prevent="save">
                    <p v-if="form.has_active_session" class="fg-help mb-0" role="status">Hay una atención en curso. Puedes cambiar el área dentro del piso y ajustar la ubicación. Finaliza la atención para cambiar de piso, cambiar el tipo o inactivar la mesa.</p>
                    <div class="fg-branch-restaurant__fields">
                        <div class="fg-branch-restaurant__wide" data-validation-field="name"><InputText data-validation-field="name" v-model="form.name" :title="editorConfig.name" v-bind="systemFieldAttrs(editorConfig.contract, 'name')" show-char-counter is-required has-text-bottom :text-bottom-info="errors.name" :disabled="saving"/></div>
                        <div data-validation-field="code"><InputText data-validation-field="code" v-model="form.code" title="Código" v-bind="systemFieldAttrs(editorConfig.contract, 'code')" show-char-counter is-required has-text-bottom :text-bottom-info="errors.code" :disabled="saving"/></div>
                        <FgField label="Estado" required :error="errors.status" :help="areaStatusHelp" data-validation-field="status"><FgSelect v-model="form.status" :options="statuses" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="saving || form.has_active_session"/></FgField>
                        <div v-if="editor === 'floors'" data-validation-field="level_number"><InputNumber v-model="form.level_number" title="Nivel" :has-negative="true" v-bind="systemFieldAttrs(editorConfig.contract, 'level_number')" :decimals="0" :disabled="saving" has-text-bottom :text-bottom-info="errors.level_number"/></div>
                        <div v-if="editor !== 'tables'" data-validation-field="sort_order"><InputNumber v-model="form.sort_order" title="Orden" v-bind="systemFieldAttrs(editorConfig.contract, 'sort_order')" :decimals="0" :disabled="saving" has-text-bottom :text-bottom-info="errors.sort_order"/></div>
                        <RestaurantColorPicker v-if="editor === 'floors'" v-model="form.background_color" class="fg-branch-restaurant__wide" label="Fondo del plano" :colors="floorColors" :disabled="saving" :error="errors.background_color" data-validation-field="background_color"/>
                        <FgField v-else-if="editor === 'areas'" label="Piso" required :error="errors.service_floor_id" data-validation-field="service_floor_id">
                            <FgSelect :model-value="form.service_floor_id" :options="floorOptions" :reduce="option => option.id" :clearable="false" :searchable="false" disabled/>
                        </FgField>
                        <template v-else>
                            <FgField label="Piso" :error="errors.service_floor_id" data-validation-field="service_floor_id"><FgSelect :model-value="form.service_floor_id" :options="floorOptions" :reduce="option => option.id" :clearable="true" :searchable="false" :disabled="saving || form.has_active_session" placeholder="Sin piso" @update:model-value="changeTableFloor"/></FgField>
                            <FgField label="Área" :error="errors.service_floor_area_id" data-validation-field="service_floor_area_id">
                                <FgSelect v-model="form.service_floor_area_id" :options="tableAreaOptions" :reduce="option => option.id" :selectable="option => option.status === 'active'" :clearable="true" :searchable="false" :disabled="saving || !tableAreaOptions.length" placeholder="Sin área"/>
                            </FgField>
                            <FgField label="Tipo" required :error="errors.station_type" data-validation-field="station_type"><FgSelect v-model="form.station_type" :options="options.stationTypes || []" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="saving || form.has_active_session"/></FgField>
                            <div class="fg-branch-restaurant__appearance fg-branch-restaurant__wide">
                                <div class="fg-branch-restaurant__appearance-fields">
                                    <div data-validation-field="capacity">
                                        <InputNumber v-model="form.capacity" title="Capacidad (personas)" v-bind="systemFieldAttrs('branchRestaurantTables', 'capacity')" :decimals="0" :disabled="saving" has-text-bottom :text-bottom-info="errors.capacity"/>
                                    </div>
                                    <FgField label="Forma" :error="errors.shape" data-validation-field="shape">
                                        <FgSelect v-model="form.shape" :options="options.stationShapes || []" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="saving"/>
                                    </FgField>
                                    <FgField label="Material" :error="errors.material" data-validation-field="material">
                                        <FgSelect :model-value="form.material ?? 'solid'" :options="options.stationMaterials || []" :reduce="option => option.code" :clearable="false" :searchable="false" :disabled="saving" @update:model-value="form.material = $event"/>
                                    </FgField>
                                    <RestaurantColorPicker v-model="form.color" class="fg-branch-restaurant__wide" label="Color de mesa" :colors="tableColorOptions" :disabled="saving" :error="errors.color" data-validation-field="color" show-selection/>
                                </div>
                                <figure class="fg-branch-restaurant__preview">
                                    <div class="fg-branch-restaurant__preview-image"><RestaurantTableVisual :table="form"/></div>
                                    <figcaption class="fg-branch-restaurant__preview-caption">
                                        <span class="fg-help">Vista previa</span>
                                        <strong>{{ restaurantCapacityLabel(form.capacity) || 'Capacidad por definir' }}</strong>
                                        <small class="fg-help">{{ typeLabel(form.station_type) }} · {{ shapeLabel(form.shape) }} · {{ materialLabel(form.material) }}</small>
                                    </figcaption>
                                </figure>
                            </div>
                            <div data-validation-field="position_x"><InputNumber v-model="form.position_x" title="Posición horizontal (%)" v-bind="systemFieldAttrs('branchRestaurantTables', 'position_x')" :decimals="2" :disabled="saving" has-text-bottom :text-bottom-info="errors.position_x"/></div>
                            <div data-validation-field="position_y"><InputNumber v-model="form.position_y" title="Posición vertical (%)" v-bind="systemFieldAttrs('branchRestaurantTables', 'position_y')" :decimals="2" :disabled="saving" has-text-bottom :text-bottom-info="errors.position_y"/></div>
                        </template>
                        <div class="fg-branch-restaurant__wide" data-validation-field="description"><InputTextArea data-validation-field="description" v-model="form.description" title="Descripción" :rows="2" v-bind="systemFieldAttrs(editorConfig.contract, 'description')" has-text-bottom :text-bottom-info="errors.description" :disabled="saving"/></div>
                    </div>
                </form>
                <template v-else>
                    <FgListLoading v-if="loading" label="Cargando pisos y mesas…"/>
                    <FgEmptyState v-else-if="error" state="error" title="No pudimos consultar los pisos y las mesas" :description="error"><FgButton tone="secondary" @click="load()">Volver a intentar</FgButton></FgEmptyState>
                    <template v-else-if="actions.view">
                        <nav class="fg-service-floor-nav" aria-label="Pisos de la sucursal">
                            <div v-for="floor in floors" :key="floor.id" class="fg-service-floor-nav__group">
                                <button type="button" class="fg-service-floor-nav__item" :class="{'is-active': sameId(selectedFloorId, floor.id)}" :aria-pressed="sameId(selectedFloorId, floor.id)" :disabled="saving" @click="selectFloor(floor.id)"><span>{{ floor.name }}</span><small>{{ tableCount(floor.id) }}</small><small v-if="floor.status !== 'active'">Inactivo</small></button>
                                <FgButton v-if="canUpdate" tone="secondary" :disabled="saving" :aria-label="`Editar ${floor.name}`" @click="editFloor(floor)">Editar piso</FgButton>
                            </div>
                            <button v-if="unassignedTables.length" type="button" class="fg-service-floor-nav__item" :class="{'is-active': selectedFloorId === null}" :aria-pressed="selectedFloorId === null" :disabled="saving" @click="selectFloor(null)">Sin piso <small>{{ unassignedTables.length }}</small></button>
                        </nav>
                        <div class="fg-branch-restaurant__toolbar">
                            <div><h4 class="h6 mb-1">{{ selectedFloor?.name || 'Mesas sin piso' }}</h4><p v-if="canUpdate" class="fg-help mb-0">Edita una mesa para ajustar su posición o arrástrala en el plano.</p></div>
                            <ListOrderSelect v-if="view === 'list'" v-model="sortDirection" :disabled="saving"/>
                            <div class="fg-branch-restaurant__actions" role="group" aria-label="Vista de mesas"><FgButton :tone="view === 'plan' ? 'primary' : 'secondary'" :aria-pressed="view === 'plan'" :disabled="saving" @click="view = 'plan'">Plano</FgButton><FgButton :tone="view === 'list' ? 'primary' : 'secondary'" :aria-pressed="view === 'list'" :disabled="saving" @click="view = 'list'">Lista</FgButton></div>
                        </div>
                        <div v-if="selectedFloor && (floorAreas.length || canCreateArea)" class="fg-branch-restaurant__area-tools">
                            <FgField label="Área del piso" class="fg-branch-restaurant__area-filter">
                                <FgSelect :model-value="areaFilter" :options="areaFilterOptions" :reduce="option => option.id" :clearable="false" :searchable="false" :disabled="saving" @update:model-value="selectArea"/>
                            </FgField>
                            <div v-if="canCreateArea || (canUpdate && selectedArea)" class="fg-branch-restaurant__actions">
                                <FgButton v-if="canCreateArea" tone="secondary" :disabled="saving" @click="editArea()">Agregar área</FgButton>
                                <FgButton v-if="canUpdate && selectedArea" tone="secondary" :disabled="saving" :aria-label="`Editar área ${selectedArea.name}`" @click="editArea(selectedArea)">Editar área</FgButton>
                            </div>
                        </div>
                        <FgEmptyState illustration="locations" v-if="!floors.length && !tables.length" title="Aún no hay pisos ni mesas" description="Agrega el primer piso y sus mesas para preparar la atención en el POS."/>
                        <FgEmptyState v-else-if="view === 'plan' && areaFilter !== 'all' && !visibleTables.length" illustration="locations" :title="emptyTablesTitle" :description="emptyTablesDescription"/>
                        <RestaurantFloorPlan v-else-if="view === 'plan'" ref="floorPlan" :tables="visibleTables" :floor="selectedFloor" :editable="canUpdate" :busy="saving" :show-plan="true" @edit="editTable" @color="cycleColor" @layout="saveLayout"/>
                        <ResponsiveTable v-else><table class="fg-table fg-branch-restaurant__table mb-0"><thead v-if="visibleTables.length" class="fg-table-header-surface"><tr><th>Mesa</th><th>Tipo / capacidad</th><th>Ubicación</th><th>Estado</th><th v-if="canUpdate" class="text-end">Acciones</th></tr></thead><tbody>
                            <RecordListStateRow illustration="locations" v-if="!visibleTables.length" :column-count="canUpdate ? 5 : 4" :empty-title="emptyTablesTitle" :empty-description="emptyTablesDescription"/>
                            <tr v-for="table in sortedTables" :key="table.id">
                                <td>
                                    <span class="fg-entity-table__name">{{ table.name }}</span>
                                    <small v-if="table.code" class="fg-entity-table__meta fg-copy-value">
                                        <span>{{ table.code }}</span>
                                        <CopyButton type="button" :value="table.code" label="Código de mesa" use-label-in-tooltip/>
                                    </small>
                                </td>
                                <td>{{ typeLabel(table.station_type) }} · {{ materialLabel(table.material) }}<small class="d-block fg-help">{{ restaurantCapacityLabel(table.capacity) }}</small></td>
                                <td>{{ areaLabel(table) }}<small class="d-block fg-help">{{ table.position_x ?? 10 }} % · {{ table.position_y ?? 15 }} %</small></td>
                                <td><span class="fg-badge" :class="table.status === 'active' ? 'fg-status-active' : 'fg-status-inactive'">{{ table.status === 'active' ? 'Activa' : 'Inactiva' }}</span><small v-if="table.has_active_session" class="d-block fg-help">En atención</small></td>
                                <td v-if="canUpdate" class="text-end"><FgButton tone="secondary" :disabled="saving" @click="editTable(table)">Editar mesa</FgButton></td>
                            </tr>
                        </tbody></table></ResponsiveTable>
                    </template>
                </template>
            </section>
        </template>
        <template #footer><template v-if="editor"><FgButton tone="secondary" :disabled="saving" @click="cancelEdit">Volver a pisos y mesas</FgButton><FgButton :loading="saving" @click="save">{{ form.id ? 'Guardar cambios' : `Guardar ${editorConfig.label}` }}</FgButton></template></template>
    </FormModal>
</template>
<script>
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import FormModal from '@System/Components/Generics/FormModal.vue';
import CopyButton from '@System/Components/CopyButton.vue';
import FgButton from '@System/Components/Figma/FgButton.vue';
import FgField from '@System/Components/Figma/FgField.vue';
import FgSelect from '@System/Components/Figma/FgSelect.vue';
import ListOrderSelect from '@System/Components/Generics/ListOrderSelect.vue';
import InputText from '@System/Components/InputText.vue';
import InputTextArea from '@System/Components/InputTextArea.vue';
import InputNumber from '@System/Components/InputNumber.vue';
import FgListLoading from '@System/Components/Figma/FgListLoading.vue';
import FgEmptyState from '@System/Components/Figma/FgEmptyState.vue';
import ResponsiveTable from '@/Shared/ResponsiveTable.vue';
import RecordListStateRow from '@System/Components/Generics/RecordListStateRow.vue';
import RestaurantFloorPlan from '@System/Components/RestaurantFloorPlan.vue';
import RestaurantColorPicker from '@System/Components/RestaurantColorPicker.vue';
import RestaurantTableVisual from '@System/Components/RestaurantTableVisual.vue';
import {createLatestRequest} from '@System/Helpers/LatestRequest.js';
import {beginFormValidation} from '@System/Helpers/FormValidationDialog.js';
import {focusValidationField} from '@/Shared/ValidationFeedback.js';
import {FLOOR_BACKGROUND_COLORS, TABLE_COLORS, restaurantCapacityLabel} from '@/Shared/restaurantLayout.js';
import * as Alerts from '@System/Helpers/Alerts.js';
import {newRestaurantFloor, newRestaurantArea, newRestaurantTable, fetchBranchRestaurantLayout, saveBranchRestaurantLayout} from './branchRestaurantLayout.js';

const EDITOR_CONFIG = {
    floors: {label: 'piso', name: 'Nombre del piso', contract: 'branchRestaurantFloors', saved: 'Piso guardado.'},
    areas: {label: 'área', name: 'Nombre del área', contract: 'branchRestaurantAreas', saved: 'Área guardada.'},
    tables: {label: 'mesa', name: 'Nombre de la mesa', contract: 'branchRestaurantTables', saved: 'Mesa guardada.'}
};
const LABELS = {name: 'Nombre', code: 'Código', level_number: 'Nivel', sort_order: 'Orden', background_color: 'Fondo del plano', service_floor_id: 'Piso', service_floor_area_id: 'Área', station_type: 'Tipo', capacity: 'Capacidad', position_x: 'Posición horizontal', position_y: 'Posición vertical', color: 'Color de mesa', shape: 'Forma', material: 'Material', status: 'Estado', description: 'Descripción'};
const areaOption = area => ({id: String(area.id), label: `${area.name}${area.status === 'active' ? '' : ' · Inactiva'}`, status: area.status});
const emptyActions = () => ({view: false, create: false, update: false});
const byName = new Intl.Collator('es-PE', {numeric: true, sensitivity: 'base'});
export default {
    name: 'BranchRestaurantLayoutModal',
    components: {FormModal, CopyButton, FgButton, FgField, FgSelect, ListOrderSelect, InputText, InputTextArea, InputNumber, FgListLoading, FgEmptyState, ResponsiveTable, RecordListStateRow, RestaurantFloorPlan, RestaurantColorPicker, RestaurantTableVisual},
    props: {modalId: {type: String, default: 'branchRestaurantLayoutModal'}, allowed: {type: Boolean, default: false}, routes: {type: Object, default: () => ({})}}, emits: ['changed'],
    data() {return {visible: false, branch: null, floors: [], areas: [], tables: [], actions: emptyActions(), options: {}, loading: false, error: '', selectedFloorId: undefined, areaFilter: 'all', view: 'plan', sortDirection: 'asc', editor: null, form: {}, errors: {}, saving: false, opener: null, readRequest: createLatestRequest(), writeRequest: createLatestRequest()};},
    computed: {
        canCreate() {return this.branch?.status === 'active' && this.actions.create;},
        canUpdate() {return this.branch?.status === 'active' && this.actions.update;},
        canCreateArea() {return this.canCreate && this.selectedFloor !== null;},
        selectedFloor() {return this.floors.find(row => this.sameId(row.id, this.selectedFloorId)) || null;},
        floorAreas() {return this.areas.filter(row => this.sameId(row.service_floor_id, this.selectedFloorId));},
        selectedArea() {return this.floorAreas.find(row => this.sameId(row.id, this.areaFilter)) || null;},
        areaFilterOptions() {
            return [{id: 'all', label: 'Todas las áreas'}, ...this.floorAreas.map(areaOption), {id: 'unassigned', label: 'Sin área'}];
        },
        tableAreaOptions() {
            return this.areas.filter(row => this.sameId(row.service_floor_id, this.form.service_floor_id)
                && (row.status === 'active' || this.sameId(row.id, this.form.service_floor_area_id))).map(areaOption);
        },
        visibleTables() {
            return this.tables.filter(row => this.sameId(row.service_floor_id, this.selectedFloorId)
                && (this.areaFilter === 'all' || this.sameId(row.service_floor_area_id, this.areaFilter === 'unassigned' ? null : this.areaFilter)));
        },
        emptyTablesTitle() {
            if(this.areaFilter === 'unassigned') return 'No hay mesas sin área';
            if(this.selectedArea) return `No hay mesas en ${this.selectedArea.name}`;
            return this.selectedFloor ? 'No hay mesas en este piso' : 'No hay mesas sin piso';
        },
        emptyTablesDescription() {
            if(this.areaFilter === 'unassigned') return 'Las mesas de este piso que no tengan un área asignada se mostrarán aquí.';
            if(this.selectedArea) return 'Las mesas asignadas a esta área se mostrarán aquí.';
            return this.selectedFloor ? 'Las mesas que agregues a este piso se mostrarán aquí.' : 'Las mesas sin piso asignado se mostrarán aquí.';
        },
        sortedTables() {
            const direction = this.sortDirection === 'desc' ? -1 : 1;
            return [...this.visibleTables].sort((left, right) => (byName.compare(left.name, right.name) || byName.compare(String(left.id), String(right.id))) * direction);
        },
        unassignedTables() {return this.tables.filter(row => row.service_floor_id == null);},
        floorOptions() {return this.floors.map(row => ({id: row.id, label: `${row.name}${row.status === 'active' ? '' : ' · Inactivo'}`}));},
        floorColors() {return FLOOR_BACKGROUND_COLORS;}, tableColors() {return this.options.stationColors?.length ? this.options.stationColors : TABLE_COLORS;},
        tableColorOptions() {return this.options.stationColorOptions?.length ? this.options.stationColorOptions : this.tableColors;},
        statuses() {return this.options.statuses || [];},
        editorConfig() {return EDITOR_CONFIG[this.editor];},
        editorTitle() {return `${this.form.id ? 'Editar' : 'Agregar'} ${this.editorConfig.label}`;},
        areaStatusHelp() {
            if(this.editor === 'areas' && this.form.id && this.tables.some(row => row.status === 'active' && this.sameId(row.service_floor_area_id, this.form.id))) {
                return 'Para inactivar esta área, reasigna o inactiva sus mesas activas.';
            }
            return undefined;
        }
    },
    watch: {allowed(value) {if(!value && this.visible) this.revoke();}},
    beforeUnmount() {this.readRequest.cancel(); this.writeRequest.cancel(); this.$refs.floorPlan?.cancelDrag();},
    methods: {
        systemFieldAttrs,
        restaurantCapacityLabel,
        sameId(left, right) {return left == null || right == null ? left == null && right == null : String(left) === String(right);},
        tableCount(id) {return this.tables.filter(row => this.sameId(row.service_floor_id, id)).length;},
        areaLabel(table) {return this.floorAreas.find(row => this.sameId(row.id, table.service_floor_area_id))?.name ?? 'Sin área';},
        typeLabel(code) {return this.options.stationTypes?.find(row => row.code === code)?.label || 'Tipo no identificado';},
        shapeLabel(code) {return this.options.stationShapes?.find(row => row.code === (code ?? 'round'))?.label || 'Forma por definir';},
        materialLabel(code) {return this.options.stationMaterials?.find(row => row.code === (code ?? 'solid'))?.label || 'Liso';},
        open(branch, opener = null) {
            if(!this.allowed || this.saving || !/^[1-9]\d{0,19}$/.test(String(branch?.id))) return;
            this.readRequest.cancel(); this.writeRequest.cancel(); this.$refs.floorPlan?.cancelDrag(); this.branch = {id: branch.id, name: branch.name, status: branch.status}; this.floors = []; this.areas = []; this.tables = []; this.actions = emptyActions(); this.options = {}; this.selectedFloorId = undefined; this.areaFilter = 'all'; this.editor = null; this.form = {}; this.errors = {}; this.error = ''; this.view = 'plan'; this.visible = true;
            this.opener = opener?.closest('.fg-menu')?.querySelector('[data-bs-toggle="dropdown"]') || opener || document.activeElement;
            Alerts.modals({type: 'show', id: this.modalId}); return this.load();
        },
        async load(preferredFloorId = this.selectedFloorId, preferredAreaFilter = this.areaFilter) {
            if(!this.visible || !this.allowed || !this.branch) return;
            const branchId = this.branch.id, ticket = this.readRequest.start(); this.loading = true; this.error = '';
            try {
                const data = await fetchBranchRestaurantLayout(branchId, ticket.signal, this.routes);
                if(!ticket.current() || !this.visible || !this.allowed || !this.sameId(this.branch?.id, branchId)) return;
                this.branch = data.branch; this.actions = {view: data.actions.view === true, create: data.actions.create === true, update: data.actions.update === true}; this.options = data.options;
                if(!this.actions.view) {this.floors = []; this.areas = []; this.tables = []; this.editor = null; this.error = 'Tu perfil ya no tiene acceso a los pisos y las mesas de esta sucursal.'; return;}
                this.floors = data.floors; this.areas = data.areas; this.tables = data.tables;
                this.selectedFloorId = this.floors.some(row => this.sameId(row.id, preferredFloorId)) ? preferredFloorId : (preferredFloorId === null && this.unassignedTables.length ? null : this.floors[0]?.id ?? null);
                this.areaFilter = this.selectedFloor && this.sameId(this.selectedFloorId, preferredFloorId)
                    && this.areaFilterOptions.some(option => option.id === preferredAreaFilter) ? preferredAreaFilter : 'all';
                if(this.editor && !(this.form.id ? this.actions.update : this.actions.create)) {this.editor = null; this.form = {}; this.errors = {};}
            } catch(error) {
                if(ticket.current()) {this.floors = []; this.areas = []; this.tables = []; this.options = {}; this.actions = emptyActions(); this.editor = null; this.error = error?.response?.data?.message || error?.response?.data?.msg || 'Revisa tus permisos y vuelve a intentarlo.';}
            } finally {if(ticket.current()) {this.loading = false; this.readRequest.finish(ticket);}}
        },
        selectFloor(id) {
            if(this.saving || this.sameId(this.selectedFloorId, id) || (id === null ? !this.unassignedTables.length : !this.floors.some(row => this.sameId(row.id, id)))) return;
            this.$refs.floorPlan?.cancelDrag();
            this.selectedFloorId = id;
            this.areaFilter = 'all';
        },
        selectArea(id) {
            if(this.saving || !this.selectedFloor || !this.areaFilterOptions.some(option => option.id === id)) return;
            this.$refs.floorPlan?.cancelDrag();
            this.areaFilter = id;
        },
        canEdit(record) {return this.visible && this.allowed && this.actions.view && this.branch?.status === 'active' && !this.loading && !this.saving && (record ? this.actions.update : this.actions.create);},
        editFloor(record = null) {if(!this.canEdit(record) || (record && !this.floors.some(row => this.sameId(row.id, record.id)))) return; this.edit('floors', record ? {...record} : newRestaurantFloor(this.floors.length + 1));},
        editArea(record = null) {
            if(!this.canEdit(record) || !this.selectedFloor) return;
            if(record) {
                const area = this.floorAreas.find(row => this.sameId(row.id, record.id));
                if(area) this.edit('areas', {...area});
                return;
            }
            const codes = new Set(this.floorAreas.map(row => row.code.toUpperCase()));
            let sequence = this.floorAreas.length + 1;
            let draft = newRestaurantArea(this.selectedFloor, sequence);
            while(codes.has(draft.code)) draft = newRestaurantArea(this.selectedFloor, ++sequence);
            this.edit('areas', draft);
        },
        editTable(record = null) {
            if(!this.canEdit(record) || (record && !this.tables.some(row => this.sameId(row.id, record.id)))) return;
            const defaultColor = this.options.stationColorOptions?.[0]?.value;
            const area = this.selectedArea?.status === 'active' ? this.selectedArea : null;
            const draft = record ? {...record, service_floor_area_id: record.service_floor_area_id ?? null}
                : newRestaurantTable(this.selectedFloor, this.tableCount(this.selectedFloorId) + 1, defaultColor, area);
            if(draft.service_floor_area_id != null) draft.service_floor_area_id = String(draft.service_floor_area_id);
            this.edit('tables', draft);
        },
        changeTableFloor(id) {
            if(this.editor !== 'tables' || this.saving || this.form.has_active_session || this.sameId(this.form.service_floor_id, id)) return;
            this.form.service_floor_id = id;
            this.form.service_floor_area_id = null;
        },
        edit(kind, form) {this.$refs.floorPlan?.cancelDrag(); this.editor = kind; this.form = form; this.errors = {}; this.$nextTick(() => this.$refs.editor?.querySelector('input:not(:disabled)')?.focus({preventScroll: true}));},
        focusList() {document.getElementById(this.modalId)?.querySelector('.fg-branch-restaurant__toolbar button')?.focus({preventScroll: true});},
        cancelEdit() {if(this.saving) return; this.editor = null; this.form = {}; this.errors = {}; this.$nextTick(() => this.focusList());},
        async save() {
            if(!this.editor || !this.canEdit(this.form.id ? this.form : null)) return;
            await this.write(this.editor, {...this.form});
        },
        async saveLayout(draft) {
            const table = this.tables.find(row => this.sameId(row.id, draft.id));
            if(!table || !this.canEdit(table)) return;
            await this.write('tables', {...table, position_x: draft.position_x, position_y: draft.position_y}, true);
        },
        async cycleColor(table) {
            if(!this.tables.some(row => this.sameId(row.id, table.id)) || !this.canEdit(table)) return;
            const nextColor = this.tableColors[(this.tableColors.indexOf(table.color) + 1) % this.tableColors.length];
            await this.write('tables', {...table, color: nextColor}, true);
        },
        async write(kind, form, layout = false) {
            if(!this.canEdit(form.id ? form : null)) return;
            const branchId = this.branch.id, ticket = this.writeRequest.start(), config = EDITOR_CONFIG[kind];
            this.saving = true; this.errors = {};
            let feedback, saved = false;
            try {
                feedback = await beginFormValidation({title: layout ? 'Guardando distribución…' : `Guardando ${config.label}…`, signal: ticket.signal});
                if(!ticket.current() || !this.allowed || !this.visible || !this.sameId(branchId, this.branch?.id) || !(form.id ? this.actions.update : this.actions.create)) return;
                const fields = layout ? ['service_floor_id', 'position_x', 'position_y'] : undefined;
                const errors = systemFormLimitErrors(config.contract, form, {fields});
                if(Object.keys(errors).length) {
                    await this.presentErrors(errors, feedback, ticket);
                    return;
                }
                const result = await saveBranchRestaurantLayout(branchId, kind, form, ticket.signal, layout, this.routes);
                if(!ticket.current() || !this.visible || !this.sameId(branchId, this.branch?.id)) return;
                await feedback.close(); this.editor = null; this.form = {}; this.$emit('changed', branchId); Alerts.toastrs({type: 'success', subtitle: result.msg || (layout ? 'Distribución guardada.' : config.saved)});
                await this.load(kind === 'floors' ? result.data.id : form.service_floor_id);
                saved = true;
            } catch(error) {
                if(!ticket.current()) return;
                const errors = error?.response?.data?.errors;
                if(errors && typeof errors === 'object') {await this.presentErrors(errors, feedback, ticket);}
                else {await feedback?.close(); Alerts.toastrs({type: 'error', subtitle: error?.response?.data?.msg || error?.response?.data?.message || 'No pudimos confirmar los cambios. Revisa la distribución antes de volver a guardar.'}); if([401, 403, 404].includes(error?.response?.status)) await this.load();}
            } finally {
                await feedback?.close();
                if(ticket.current()) {
                    this.saving = false;
                    this.writeRequest.finish(ticket);
                    if(saved && !layout) await this.$nextTick(() => this.focusList());
                }
            }
        },
        async presentErrors(errors, feedback, ticket) {
            this.errors = errors;
            const result = await feedback?.showErrors({errors, labels: LABELS});
            if(result?.field && ticket.current() && this.editor) {
                this.saving = false;
                await this.$nextTick();
                focusValidationField(this.$refs.editor, result.field);
            }
        },
        revoke() {this.readRequest.cancel(); this.writeRequest.cancel(); this.$refs.floorPlan?.cancelDrag(); this.saving = false; this.loading = false; this.floors = []; this.areas = []; this.tables = []; this.actions = emptyActions(); this.options = {}; this.editor = null; this.form = {}; this.errors = {}; Alerts.modals({type: 'hide', id: this.modalId});},
        closing(event) {if(this.saving) {event?.preventDefault(); return;} this.readRequest.cancel(); this.$refs.floorPlan?.cancelDrag(); this.loading = false;},
        closed() {const opener = this.opener; this.visible = false; this.branch = null; this.floors = []; this.areas = []; this.tables = []; this.actions = emptyActions(); this.options = {}; this.editor = null; this.form = {}; this.errors = {}; this.opener = null; this.$nextTick(() => {if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true});});}
    }
};
</script>
<style>
.fg-branch-restaurant__header, .fg-branch-restaurant__toolbar {display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--fg-space-3);}
.fg-branch-restaurant__actions {display: flex; flex-wrap: wrap; align-items: center; gap: var(--fg-space-2);}
.fg-branch-restaurant__area-tools {display: flex; flex-wrap: wrap; align-items: end; gap: var(--fg-space-3);}
.fg-branch-restaurant__area-filter {flex: 0 1 16rem; min-inline-size: 0;}
.fg-branch-restaurant__fields {display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--fg-space-4);}
.fg-branch-restaurant__wide {grid-column: 1 / -1;}
.fg-branch-restaurant__appearance {display: grid; grid-template-columns: minmax(0, 1fr) minmax(10rem, 28%); gap: var(--fg-space-4); align-items: start;}
.fg-branch-restaurant__appearance-fields {display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--fg-space-4);}
.fg-branch-restaurant__preview {display: flex; flex-direction: column; align-items: center; justify-content: center; gap: var(--fg-space-2); margin: 0; padding: var(--fg-space-3); border: 1px solid var(--fg-border); border-radius: var(--fg-panel-radius); background: var(--fg-surface-soft);}
.fg-branch-restaurant__preview-image {flex: none; inline-size: min(100%, 10.5rem); block-size: 7.375rem;}
.fg-branch-restaurant__preview-caption {display: grid; gap: var(--fg-space-1); text-align: center;}
.fg-branch-restaurant__table {min-inline-size: 40rem;}
.fg-branch-restaurant-modal .fg-service-floor-plan {min-block-size: 26rem;}
.fg-branch-restaurant-modal .fg-service-floor-plan__empty {min-block-size: 26rem;}
.fg-branch-restaurant-modal .fg-service-map-station {inline-size: 9rem; block-size: 8rem;}
.fg-branch-restaurant-modal .fg-service-map-station__body {justify-content: end;}
.fg-branch-restaurant-modal .fg-service-map-station :is(.fg-service-map-station__drag, .fg-service-map-station__color) {inline-size: 36px; block-size: 36px;}
.fg-branch-restaurant-modal .fg-service-color-options button {outline-offset: 2px;}
.fg-branch-restaurant-modal .fg-service-color-options .is-selected {outline: 2px solid var(--fg-primary);}
.fg-branch-restaurant-modal .fg-service-color-options i {padding: 3px; border-radius: 50%; background: var(--fg-surface); color: var(--fg-text);}
@media (max-width: 767.98px) {
    .fg-branch-restaurant__appearance {grid-template-columns: minmax(0, 1fr);}
    .fg-branch-restaurant__preview {grid-row: 1; flex-direction: row; justify-content: flex-start;}
    .fg-branch-restaurant__preview-image {inline-size: min(37%, 9rem); block-size: 5.25rem;}
    .fg-branch-restaurant__preview-caption {text-align: start;}
    .fg-branch-restaurant-modal .fg-button, .fg-branch-restaurant-modal .fg-service-floor-nav__item, .fg-branch-restaurant-modal .fg-service-color-options button {min-block-size: 44px;}
    .fg-branch-restaurant-modal .fg-service-color-options button {min-inline-size: 44px;}
    .fg-branch-restaurant-modal .fg-service-map-station :is(.fg-service-map-station__drag, .fg-service-map-station__color) {inline-size: 44px; block-size: 44px;}
}
@media (max-width: 479.98px) {
    .fg-branch-restaurant__fields, .fg-branch-restaurant__appearance-fields {grid-template-columns: minmax(0, 1fr);}
    .fg-branch-restaurant__area-filter {flex-basis: 100%;}
}
</style>
