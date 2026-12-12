<template>
    <FgPageHeader title="Perfiles de acceso" description="Configura qué módulos puede usar cada perfil y en qué sucursales.">
        <template #actions>
            <FgButton icon="fa-solid fa-plus" :disabled="initialLoading || initFailed || saving" @click="openModal()">Agregar perfil</FgButton>
        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <RolesSkeleton v-if="initialLoading"/>

        <main v-else class="fg-entity fg-roles">
            <FgEmptyState v-if="initFailed" state="error" title="No se pudieron preparar los perfiles" description="Revisa tu conexión y vuelve a intentarlo.">
                <FgButton tone="secondary" @click="initializeRoles">Volver a intentar</FgButton>
            </FgEmptyState>
            <template v-else>
                <section class="fg-filters fg-roles-filters" role="search" aria-label="Filtros de perfiles de acceso">
                    <SearchInput ref="roleSearch" v-model="filters.word" title="Búsqueda" placeholder="Nombre del perfil"
                        v-bind="systemFieldAttrs('roleDirectoryFilters', 'word')" :disabled="loading" @search="listRoles({applyFilters: true})"/>
                    <FgField label="Estado" v-slot="{id}">
                        <FgSelect :input-id="id" v-model="filters.status" :options="statusFilterOptions" :clearable="false" :searchable="false" :disabled="loading"/>
                    </FgField>
                    <div class="fg-filter-bar__actions">
                        <FgFilterActions :loading="loading" @search="listRoles({applyFilters: true})" @clear="clearRoleFilters"/>
                    </div>
                </section>

                <header class="fg-list-heading">
                    <h2 id="roles-list-title" class="fg-section-title">{{ listTitle }}</h2>
                    <ListOrderSelect :model-value="sortDirection" :disabled="loading" @update:modelValue="changeSort"/>
                </header>
                <section class="fg-entity-list" aria-labelledby="roles-list-title">
                    <ResponsiveTable :aria-busy="loading">
                        <table class="fg-table fg-entity-table mb-0 fg-record-table" role="table">
                            <colgroup>
                                <col style="width: 34%">
                                <col style="width: 29%">
                                <col style="width: 16%">
                                <col style="width: 14%">
                                <col style="width: 7%">
                            </colgroup>
                            <thead class="fg-table-header-surface" role="rowgroup">
                                <tr role="row">
                                    <th role="columnheader" scope="col">Perfil de acceso</th>
                                    <th role="columnheader" scope="col">Módulos permitidos</th>
                                    <th role="columnheader" scope="col">Colaboradores</th>
                                    <th class="fg-align-center" role="columnheader" scope="col">Estado</th>
                                    <th class="text-center" role="columnheader" scope="col"><span class="visually-hidden">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <tr class="fg-table__state" v-if="loading" role="row">
                                    <td colspan="5" role="cell"><FgListLoading label="Buscando perfiles de acceso…"/></td>
                                </tr>
                                <tr v-else-if="listFailed" class="fg-table__state" role="row">
                                    <td colspan="5" role="cell"><FgEmptyState state="error" title="No se pudieron cargar los perfiles" :description="listError">
                                        <FgButton v-if="!invalidCursor" tone="secondary" @click="listRoles({url: listRequestLink})">Volver a intentar</FgButton>
                                    </FgEmptyState></td>
                                </tr>
                                <template v-else-if="records.data?.length > 0">
                                    <tr v-for="role in records.data" :key="role.id" role="row">
                                        <td role="cell" class="fg-record-table__identity">
                                            <strong class="fg-roles__name">{{ role.name }}</strong>
                                            <span class="fg-roles__access-type">
                                                {{ roleAccessType(role) }}
                                            </span>
                                        </td>
                                        <td role="cell">
                                            <span class="fg-record-table__label" aria-hidden="true">Módulos permitidos</span>
                                            <div class="fg-record-table__value">
                                                <span class="fg-roles__metric">
                                                    {{ roleModuleSummary(role) }}
                                                </span>
                                            </div>
                                        </td>
                                        <td role="cell">
                                            <span class="fg-record-table__label" aria-hidden="true">Colaboradores</span>
                                            <div class="fg-record-table__value">{{ role.users_count || 0 }}</div>
                                        </td>
                                        <td role="cell" class="fg-record-table__state">
                                            <StatusBadge :status="role.status" :formatted-status="role.formatted_status || statusLabel(role.status)"/>
                                        </td>
                                        <td class="text-center fg-record-table__actions" role="cell">
                                            <TableActionsDropdown v-if="role.can_edit || role.can_duplicate" :label="`Acciones de ${role.name}`">
                                                <li v-if="role.can_edit"><button type="button" class="fg-menu__item" @click="openModal(role)">Editar perfil</button></li>
                                                <li v-if="role.can_duplicate"><button type="button" class="fg-menu__item" @click="duplicateRole(role)">Duplicar perfil</button></li>
                                            </TableActionsDropdown>
                                        </td>
                                    </tr>
                                </template>
                                <tr class="fg-table__state" v-else role="row">
                                    <td colspan="5" role="cell"><FgEmptyState :illustration="hasAppliedFilters ? 'search' : 'people'"
                                        :title="hasAppliedFilters ? 'No encontramos perfiles con estos filtros' : 'Aún no hay perfiles de acceso'"
                                        :description="hasAppliedFilters ? 'Cambia el nombre o el estado para volver a buscar.' : 'Crea un perfil para asignar módulos y sucursales a tus colaboradores.'"/></td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                </section>

                <CursorPaginator :has-cursor="listHasCursor" :failed="listFailed" :pagination="records" :loading="loading"
                    singular="perfil" plural="perfiles" @navigate="url => listRoles({url})" @reset="resetListCursor"/>
            </template>
        </main>
    </InitialLoadTransition>

    <FormModal modal-id="roleModal" :title="editingId ? 'Editar perfil de acceso' : 'Agregar perfil de acceso'" modal-size="modal-xl"
        :close-disabled="saving" :submit-button-text="saving ? 'Guardando…' : editingId ? 'Guardar cambios' : 'Guardar perfil de acceso'"
        @submit="saveRole">
        <template #body>
            <div class="fg-stack">
                <div class="fg-grid">
                    <InputText data-validation-field="name" v-model="form.name" title="Nombre del perfil"
                        v-bind="systemFieldAttrs('roles', 'name')" has-text-bottom :text-bottom-info="firstError(errors.name)" :disabled="saving"/>
                    <FgField data-validation-field="status" label="Estado" required :error="errors.status" v-slot="{id}">
                        <FgSelect :input-id="id" v-model="form.status" :options="statusOptions" :clearable="false" :searchable="false" :disabled="saving"/>
                    </FgField>
                </div>
                <label v-if="canGrantFullAccess" class="fg-entity-switch fg-roles__full-access" for="roleFullAccess">
                    <input id="roleFullAccess" v-model="form.isFullAccess" class="form-check-input" type="checkbox" role="switch" :disabled="saving">
                    <span>
                        <strong>Acceso total</strong>
                        <small>El colaborador podrá usar todos los módulos habilitados para la empresa en cualquier sucursal.</small>
                    </span>
                </label>
                <section data-validation-field="sub_section_ids" tabindex="-1" class="fg-roles__access"
                    aria-labelledby="role-modules-title" :aria-describedby="moduleError ? 'role-modules-help role-modules-error' : 'role-modules-help'">
                    <header class="fg-roles__access-head">
                        <div>
                            <h3 id="role-modules-title">Módulos disponibles</h3>
                            <small id="role-modules-help">Selecciona los módulos que el perfil podrá abrir y usar.</small>
                        </div>
                        <FgButton tone="secondary" class="fg-button--small" :disabled="form.isFullAccess || saving || !allModuleIds.length" @click="toggleModules(allModuleIds)">
                            {{ allModulesSelected ? "Quitar selección" : "Seleccionar todo" }}
                        </FgButton>
                    </header>

                    <div class="fg-roles__access-tools">
                        <SearchInput v-model.trim="moduleSearch" title="Buscar módulos"
                            placeholder="Nombre del módulo o mundo" icon="fa-solid fa-magnifying-glass"/>
                        <label class="fg-roles__selected-filter">
                            <input v-model="showSelectedOnly" type="checkbox" :disabled="form.isFullAccess || saving">
                            <span>Ver solo seleccionados</span>
                        </label>
                    </div>

                    <p v-if="moduleError" id="role-modules-error" class="fg-roles__access-error fg-error" role="alert">{{ moduleError }}</p>
                    <div class="fg-roles__sections">
                        <FgEmptyState v-if="!availableSections.length" illustration="search" title="No hay módulos disponibles"
                            description="Los módulos disponibles para asignar aparecerán aquí."/>
                        <FgEmptyState v-else-if="!sections.length" illustration="search" title="No hay módulos para mostrar"
                            description="Prueba otro término o revisa el filtro de módulos seleccionados."/>
                        <article v-for="section in sections" :key="section.id" class="fg-roles__section">
                            <header>
                                <div>
                                    <h4>{{ section.dom_label }}</h4>
                                    <small>{{ selectedInSection(section) }} de {{ section.moduleIds.length }} seleccionados</small>
                                </div>
                                <FgButton tone="secondary" class="fg-button--small"
                                    :disabled="form.isFullAccess || saving"
                                    :aria-label="`${isSectionSelected(section) ? 'Quitar' : 'Seleccionar'} módulos de ${section.dom_label}`"
                                    @click="toggleModules(section.moduleIds)">
                                    {{ isSectionSelected(section) ? "Quitar mundo" : "Seleccionar mundo" }}
                                </FgButton>
                            </header>
                            <ul class="fg-roles__modules" role="list">
                                <li v-for="module in section.subSections" :key="module.id">
                                    <label :class="['fg-roles__module', {'is-selected': isSelected(module.id), 'is-disabled': form.isFullAccess || saving}]">
                                        <input
                                            type="checkbox"
                                            :checked="isSelected(module.id)"
                                            :disabled="form.isFullAccess || saving"
                                            :aria-labelledby="`role-module-${module.id}`"
                                            :aria-describedby="module.description ? `role-module-help-${module.id}` : undefined"
                                            @change="toggleModules([Number(module.id)])">
                                        <span>
                                            <strong :id="`role-module-${module.id}`">{{ module.dom_label }}</strong>
                                            <small v-if="module.description" :id="`role-module-help-${module.id}`">{{ module.description }}</small>
                                        </span>
                                    </label>
                                </li>
                            </ul>
                        </article>
                    </div>
                </section>

                <section v-if="!form.isFullAccess" class="fg-stack" aria-label="Sucursales">
                    <label class="fg-entity-switch" for="roleRestrictBranches" data-validation-field="branch_scope_mode">
                        <input id="roleRestrictBranches" class="form-check-input" type="checkbox" role="switch"
                            :checked="form.branchScopeMode === 'restricted'" :disabled="saving"
                            aria-labelledby="role-branches-label" aria-describedby="role-branches-help"
                            @change="setBranchRestriction($event.target.checked)">
                        <span>
                            <strong id="role-branches-label">Restringir sucursales</strong>
                            <small id="role-branches-help">Al activarlo, el perfil solo podrá operar en las sucursales seleccionadas.</small>
                        </span>
                    </label>
                    <FgField v-if="form.branchScopeMode === 'restricted'" data-validation-field="branch_ids"
                        label="Sucursales permitidas" required :error="firstFieldError('branch_ids')" v-slot="{id}">
                        <FgSelect :input-id="id" v-model="form.branches" :options="branchOptions"
                            :clearable="true" :searchable="branchOptions.length > 6" :disabled="saving" multiple placeholder="Seleccionar sucursales">
                            <template #selected-option="{label}">
                                <span class="fg-select-selected-text" :title="label">{{ label }}</span>
                            </template>
                        </FgSelect>
                    </FgField>
                </section>
            </div>
        </template>
    </FormModal>
</template>

<script>
import {bindSystemTextLimit, systemFieldAttrs, systemFormBound, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {truncateText} from "@/Shared/TextLength.js";
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {cursorRequest, emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgFilterActions from "@System/Components/Figma/FgFilterActions.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import RolesSkeleton from "./RolesSkeleton.vue";

const ALL_STATUSES = {code: "", label: "Todos los estados"};

const ROLE_LABELS = {
    name: "Nombre del perfil", status: "Estado", is_full_access: "Acceso total",
    sub_section_ids: "Módulos disponibles", branch_ids: "Sucursales permitidas",
    branch_scope_mode: "Restringir sucursales"
};

export default {
    mixins: [LatestListRequestMixin, EntityFormFeedback],
    components: {ListOrderSelect, ResponsiveTable, CursorPaginator, FgListLoading, FgEmptyState, FgPageHeader, FgSelect,
        FgButton, FgField, FgFilterActions, FormModal, InitialLoadTransition, SearchInput, StatusBadge, TableActionsDropdown, RolesSkeleton},
    async mounted() {
        navbarItem("menu-parent-configuration", {addClass: "open"});
        navbarItem("menu-configuration-roles", {});

        await this.initializeRoles();
    },
    data() {
        return {
            loading: false,
            listHasCursor: false,
            listFailed: false,
            listRequestLink: null,
            invalidCursor: false,
            initialLoading: true,
            initFailed: false,
            canGrantFullAccess: false,
            duplicateRoute: null,
            saving: false,
            editingId: null,
            records: emptyCursorPagination(),
            appliedFilters: null,
            sortDirection: "asc",
            filters: {word: "", status: ALL_STATUSES},
            options: {
                sections: [],
                statuses: [],
                branches: []
            },
            moduleSearch: "",
            showSelectedOnly: false,
            form: this.defaultForm(),
            errors: {},
            config: {entity: Requests.config({entity: "roles"})}
        };
    },
    methods: {
        systemFieldAttrs,
        async initializeRoles() {
            this.initialLoading = true;
            try {
                this.initFailed = !await this.initParams();
            } catch {
                this.initFailed = true;
            } finally {
                this.initialLoading = false;
            }
            if(!this.initFailed) await this.listRoles({});
        },
        defaultForm() {
            return {
                name: "",
                isFullAccess: false,
                selectedIds: [],
                branchScopeMode: "all",
                branches: [],
                status: {code: "active", label: "Activo"}
            };
        },
        async initParams() {
            const result = await Requests.get({
                route: this.config.entity.routes.initParams,
                data: {page: "main"},
                showAlert: true
            });
            if(!Requests.valid({result}) || !result.data.config) return false;
            const config = result.data.config;
            this.options.sections = config.sections?.records || [];
            this.options.statuses = config.statuses || [];
            this.options.branches = config.branches || [];
            this.canGrantFullAccess = config.canGrantFullAccess === true;
            this.duplicateRoute = config.duplicateRoute || null;
            return true;
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listRoles();
        },
        async listRoles({url = null, applyFilters = false} = {}) {
            if(applyFilters || !this.appliedFilters) this.appliedFilters = {...this.filters, word: (this.filters.word || "").trim()};
            this.listRequestLink = applyFilters ? null : url;
            const ticket = this.beginEntityListRequest();
            const status = this.appliedFilters.status?.code;
            const request = cursorRequest(this.config.entity.routes.list, this.listRequestLink, {
                pagination: "cursor", per_page: 10, word: this.appliedFilters.word, sort_direction: this.sortDirection,
                ...(status ? {status} : {})
            });
            this.listHasCursor = Boolean(request.data.cursor);
            this.loading = true;
            this.listFailed = false;
            this.invalidCursor = false;
            try {
                this.records = emptyCursorPagination();
                const result = await Requests.get({...request, signal: ticket.signal});
                if(!ticket.current()) return;
                this.listFailed = !result?.bool;
                this.invalidCursor = this.listHasCursor && result?.code === 422;
                this.records = result?.bool ? (result.data || emptyCursorPagination()) : emptyCursorPagination();
            } catch {
                if(ticket.current()) this.listFailed = true;
            } finally {
                if(!ticket.current()) return;
                this.loading = false;
                this.entityListRequest.finish(ticket);
            }
        },
        async clearRoleFilters() {
            this.filters = {word: "", status: ALL_STATUSES};
            await this.listRoles({applyFilters: true});
            this.$refs.roleSearch?.focus();
        },
        async resetListCursor() {
            await this.listRoles();
            this.$refs.roleSearch?.focus();
        },
        openModal(role = null) {
            if(this.saving || this.initialLoading || this.initFailed || (role && !role.can_edit)) return;
            this.errors = {};
            this.editingId = role?.id || null;
            this.form = this.defaultForm();
            this.moduleSearch = "";
            this.showSelectedOnly = false;

            if(role) {
                const branchIds = new Set((role.branches || []).map(branch => Number(branch.id)));
                this.form = {
                    name: role.name || "",
                    isFullAccess: Boolean(role.is_full_access),
                    selectedIds: (role.sub_section_ids || []).map(Number),
                    branchScopeMode: role.branch_scope_mode || "all",
                    branches: this.branchOptions.filter(option => branchIds.has(Number(option.code))),
                    status: this.statusOptions.find(option => option.code === role.status) || this.statusOptions[0]
                };
            }
            this.$nextTick(() => Alerts.modals({type: "show", id: "roleModal"}));
        },
        isSelected(id) {
            return this.form.isFullAccess || this.selectedModuleIds.has(Number(id));
        },
        toggleModules(ids) {
            if(this.form.isFullAccess || this.saving) return;
            const group = new Set(ids);

            this.form.selectedIds = ids.every(id => this.isSelected(id))
                ? this.form.selectedIds.filter(id => !group.has(id))
                : [...new Set([...this.form.selectedIds, ...group])];
        },
        isSectionSelected(section) {
            return section.moduleIds.every(id => this.isSelected(id));
        },
        selectedInSection(section) {
            return section.moduleIds.filter(id => this.isSelected(id)).length;
        },
        setBranchRestriction(restricted) {
            this.form.branchScopeMode = restricted ? "restricted" : "all";
            if(!restricted) this.form.branches = [];
        },
        async saveRole() {
            if(this.saving) return;
            this.saving = true;
            let feedback;
            try {

                const canContinue = await this.confirmRoleImpact();
                if(!canContinue) return;
                this.errors = {};

                feedback = await this.beginEntityFeedback("Validando perfil de acceso…");
                if(!feedback.active) return;
                const feedbackOptions = {feedback, modalId: "roleModal", labels: ROLE_LABELS};
                const data = {
                    name: this.form.name,
                    is_full_access: this.form.isFullAccess,
                    sub_section_ids: this.form.isFullAccess ? [] : this.form.selectedIds,
                    branch_scope_mode: this.form.isFullAccess ? "all" : this.form.branchScopeMode,
                    status: this.form.status?.code
                };
                if(data.branch_scope_mode === "restricted") {
                    data.branch_ids = this.form.branches.map(branch => Number(branch.code));
                }
                this.errors = systemFormLimitErrors("roles", data);
                if(Object.keys(this.errors).length) {
                    this.saving = false;
                    await this.presentEntityErrors(this.errors, feedbackOptions);
                    return;
                }
                const result = this.editingId
                    ? await Requests.patch({route: this.config.entity.routes.store, id: this.editingId, data})
                    : await Requests.post({route: this.config.entity.routes.store, data});

                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.saving = false;
                    await this.$nextTick();
                    Alerts.modals({type: "hide", id: "roleModal"});
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg});
                    await this.listRoles({});
                    return;
                }

                this.errors = result?.errors || result?.data?.errors || {};
                if(result?.code === 422 && Object.keys(this.errors).length) {
                    this.saving = false;
                    await this.presentEntityErrors(this.errors, feedbackOptions);
                } else {
                    await feedback.close();
                    Alerts.generateAlert({type: "error", msgContent: result?.data?.msg || "No pudimos confirmar el guardado. Consulta el listado antes de volver a guardar."});
                }
            } catch {
                await feedback?.close();
                if(!this.entityFeedbackAbort?.signal.aborted) Alerts.generateAlert({type: "error", msgContent: "No pudimos confirmar el guardado. Consulta el listado antes de volver a guardar."});
            } finally {
                await feedback?.close();
                this.saving = false;
            }

        },
        async confirmRoleImpact() {

            if(!this.editingId) return true;

            const currentRole = (this.records.data || []).find(role => Number(role.id) === Number(this.editingId));
            const affectedUsers = Number(currentRole?.users_count || 0);

            if(affectedUsers <= 0) return true;

            const willDisable = this.form.status?.code !== "active";
            const removesFullAccess = Boolean(currentRole?.is_full_access) && !this.form.isFullAccess;

            if(!willDisable && !removesFullAccess) return true;

            const confirmation = await Swal.fire({
                title: "¿Actualizar perfil asignado?",
                html: `
                    <p>Este perfil está asignado a <strong>${affectedUsers}</strong> colaborador${affectedUsers === 1 ? "" : "es"} activo${affectedUsers === 1 ? "" : "s"}.</p>
                    <p class="mb-0">Sus accesos cambiarán de inmediato. El sistema impedirá el cambio si deja a la empresa sin administrador activo.</p>
                `,
                icon: "warning",
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: "Actualizar perfil",
                allowOutsideClick: false,
                allowEscapeKey: false,
                customClass: {
                    container: "fg-swal-layer",
                    popup: "fg-swal fg-swal--confirm",
                    confirmButton: "fg-button fg-button--danger",
                    cancelButton: "fg-button fg-button--secondary ms-2"
                }
            });

            return confirmation.isConfirmed;

        },
        async duplicateRole(role) {
            if(this.saving || !role.can_duplicate || !this.duplicateRoute) return;

            Alerts.tooltips({show: false});

            const confirmation = await Swal.fire({
                title: "¿Duplicar perfil?",
                text: "Asigna un nombre para el nuevo perfil. Se copiarán sus módulos y la selección de sucursales.",
                icon: "question",
                input: "text",
                inputValue: this.suggestDuplicateName(role),
                inputAttributes: {
                    autocapitalize: "off",
                    autocomplete: "off"
                },
                didOpen: () => bindSystemTextLimit(Swal.getInput(), "roles", "name"),
                allowOutsideClick: false,
                allowEscapeKey: false,
                showCancelButton: true,
                showCloseButton: true,
                closeButtonAriaLabel: "Cerrar confirmación",
                buttonsStyling: false,
                confirmButtonText: "Duplicar perfil",
                customClass: {
                    container: "fg-swal-layer",
                    popup: "fg-swal fg-swal--confirm",
                    confirmButton: "fg-button",
                    cancelButton: "fg-button fg-button--secondary ms-2",
                    input: "fg-swal__input"
                },
                inputValidator: value => {
                    const name = String(value || "").trim();
                    const errors = systemFormLimitErrors("roles", {name}, {fields: ["name"]});
                    return errors.name?.[0] || errors._form?.[0] || null;
                }
            });

            if(!confirmation.isConfirmed) {
                Alerts.tooltips({time: 250});
                return;
            }

            this.saving = true;
            Alerts.swals({type: "loading", message: "Duplicando perfil"});

            let result;
            try {
                result = await Requests.post({
                    route: this.duplicateRoute.replace("__profile__", String(role.id)),
                    data: {name: confirmation.value.trim()}
                });
            } catch {
                result = null;
            } finally {
                this.saving = false;
                Alerts.swals({show: false});
            }

            if(Requests.valid({result})) {
                Alerts.generateAlert({type: "success", msgContent: result.data.msg});
                await this.listRoles({});
                return;
            }

            const errors = result?.errors || result?.data?.errors || {};
            const messages = Object.values(errors).flat();

            Alerts.generateAlert({
                type: "error",
                messages: messages.length ? messages : [result?.data?.msg || "No se pudo duplicar el perfil."]
            });
        },
        suggestDuplicateName(role) {
            const limit = systemFormBound("roles", "name");
            const baseName = truncateText(`Copia de ${role.name || "perfil"}`, limit, "codePoint");
            const existingNames = (this.records.data || []).map(record => String(record.name || "").toLowerCase());

            if(!existingNames.includes(baseName.toLowerCase())) return baseName;

            for(let index = 2; index <= 20; index++) {
                const suffix = ` ${index}`;
                const candidate = `${truncateText(baseName, limit - suffix.length, "codePoint")}${suffix}`;

                if(!existingNames.includes(candidate.toLowerCase())) return candidate;
            }

            return baseName;
        },
        firstError(error) {
            return Array.isArray(error) ? error[0] : error;
        },
        firstFieldError(field) {
            const key = [field, ...Object.keys(this.errors)].find(key => (key === field || key.startsWith(field + ".")) && this.errors[key]);
            return this.firstError(this.errors[key]);
        },
        statusLabel(status) {
            return this.statusOptions.find(option => option.code === status)?.label || "Estado no identificado";
        },
        roleAccessType(role) {
            return role.is_full_access ? "Acceso total" : "Módulos seleccionados";
        },
        roleModuleSummary(role) {
            if(role.is_full_access) return "Todos los módulos";
            const count = Number(role.modules_count || 0);

            return count === 1 ? "1 módulo" : `${count} módulos`;
        },
    },
    computed: {
        listTitle() {
            const word = this.appliedFilters?.word?.trim();
            return word ? "Resultados de «" + word + "»" : "Perfiles de acceso registrados";
        },
        hasAppliedFilters() {
            return Boolean(this.appliedFilters?.word || this.appliedFilters?.status?.code);
        },
        listError() {
            return this.invalidCursor ? "La página ya no está disponible. Vuelve al inicio para continuar." : "Vuelve a intentar con los filtros aplicados.";
        },
        moduleError() {
            return this.firstFieldError("sub_section_ids");
        },
        selectedModuleIds() {
            return new Set(this.form.selectedIds);
        },
        availableSections() {
            return this.options.sections
                .filter(section => section.sub_sections?.length)
                .map(({sub_sections, ...section}) => ({
                    ...section, subSections: sub_sections, moduleIds: sub_sections.map(module => Number(module.id))
                }));
        },
        sections() {
            const search = this.moduleSearch.trim().toLowerCase();

            return this.availableSections
                .map(section => {
                    const sectionText = `${section.dom_label || ""} ${section.name || ""}`.toLowerCase();
                    const sectionMatches = search && sectionText.includes(search);
                    const subSections = section.subSections.filter(module => {
                        const moduleText = `${module.dom_label || ""} ${module.description || ""} ${module.name || ""}`.toLowerCase();
                        const matchesSearch = !search || sectionMatches || moduleText.includes(search);
                        const matchesSelection = !this.showSelectedOnly || this.isSelected(module.id);

                        return matchesSearch && matchesSelection;
                    });

                    return {
                        ...section,
                        subSections
                    };
                })
                .filter(section => section.subSections.length);
        },
        statusOptions() {
            return this.options.statuses.length
                ? this.options.statuses
                : [{code: "active", label: "Activo"}, {code: "inactive", label: "Inactivo"}];
        },
        statusFilterOptions() {
            return [ALL_STATUSES, ...this.statusOptions];
        },
        allModulesSelected() {
            return this.allModuleIds.length > 0 && this.allModuleIds.every(id => this.isSelected(id));
        },
        allModuleIds() {
            return this.availableSections.flatMap(section => section.moduleIds);
        },
        branchOptions() {
            return this.options.branches.map(branch => ({code: branch.id, label: branch.name}));
        }
    }
};
</script>
