<template>
    <Breadcrumb :list="breadcrumbTitles"/>
    <FgPageHeader title="Colaboradores" description="Administra las cuentas del equipo y los accesos que tienen asignados.">
        <template #actions>
            <button type="button" class="fg-button" :disabled="initialLoading" @click="openModal()"><i class="fa-solid fa-plus" aria-hidden="true"/><span>Agregar colaborador</span></button>
            <ActionsDropdown type="button" text="Acciones" label="Acciones de colaboradores" :disabled="initialLoading">
                <li><button type="button" class="fg-menu__item" @click="openImportModal">Importar colaboradores</button></li>
                <li><button type="button" class="fg-menu__item" :disabled="isExporting" @click="downloadRecords">Exportar colaboradores</button></li>
            </ActionsDropdown>
        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <CatalogListSkeleton v-if="initialLoading" kind="users" label="colaboradores" show-status/>
        <main v-else class="fg-entity">
            <!-- Filters -->
            <FiltersSection
                :filter-by-value="filterByValue"
                @update:filterByValue="filterByValue = $event"
                :filter-word-value="filterWordValue"
                @update:filterWordValue="filterWordValue = $event"
                :filter-by-options="filterByOptions"
                v-model:status-value="statusFilterValue"
                :status-options="statusFilterOptions"
                :search-placeholder="searchPlaceholder"
                :loading="entityList.extras.loading"
                :filter-by-title="MODULE.texts.filters.filterBy"
                :search-title="MODULE.texts.filters.search"
                :add-button-text="MODULE.texts.actions.add"
                :show-add-button="false" show-clear-button
                :show-download-button="false"
                :show-import-button="false"
                :group-secondary-actions="true"
                import-button-text="Cargar masivamente"
                download-button-text="Descargar Excel"
                :downloading="isExporting"
                :title-class="[config.forms.classes.title]"
                :select-class="config.forms.classes.select2"
                @search="handleSearch"
                @add="openModal()"
                @import="openImportModal"
                @download="downloadRecords"/>

            <CatalogReferenceImportModal
                ref="userImportModal"
                modal-id="userImportModal"
                resource="colaboradores"
                template-file-name="plantilla_colaboradores.xlsx"
                intro="Usa el nombre del perfil, dni/ruc como tipo de documento y fechas en formato AAAA-MM-DD. Las cuentas quedarán inactivas."
                :file-validation="options.importValidation"
                :import-route="routeActions.import"
                @imported="listEntity({})"/>

            <!-- Records -->
            <header class="fg-list-heading">
                <h2 class="fg-section-title">{{ listTitle }}</h2>
                <ListOrderSelect :model-value="sortDirection" :disabled="entityList.extras.loading" @update:modelValue="changeSort"/>
            </header>
            <section class="fg-entity-list fg-users-list" aria-label="Listado de colaboradores">
              <ResponsiveTable>
                <table class="fg-table fg-entity-table fg-entity-table--directory mb-0 fg-record-table" role="table">
                    <colgroup>
                        <col style="width: 20%;">
                        <col style="width: 20%;">
                        <col style="width: 20%;">
                        <col style="width: 25%;">
                        <col style="width: 9%;">
                        <col style="width: 6%;">
                    </colgroup>
                    <thead class="fg-table-header-surface" role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Identificación</th>
                            <th role="columnheader" scope="col">Colaborador</th>
                            <th role="columnheader" scope="col">Acceso</th>
                            <th role="columnheader" scope="col">Contacto</th>
                            <th class="text-center" role="columnheader" scope="col">Estado</th>
                            <th role="columnheader" scope="col"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        <tr class="fg-table__state" v-if="entityList.extras.loading" role="row">
                            <td colspan="6" class="py-4" role="cell">
                                <FgListLoading label="Buscando colaboradores…"/>
                            </td>
                        </tr>
                        <tr v-else-if="entityList.extras.loadFailed" class="fg-table__state" role="row"><td colspan="6" role="cell"><FgEmptyState state="error" title="No se pudieron cargar los colaboradores" description="Vuelve a intentar con los filtros aplicados."><button type="button" class="fg-button fg-button--secondary" @click="listEntity({})">Volver a intentar</button></FgEmptyState></td></tr>
                        <template v-else-if="entityList.records.data?.length > 0">
                            <tr v-for="record in entityList.records.data" :key="record.id" role="row">
                                <td class="fg-entity-table__identification-cell" role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Documento</span>
                                    <div class="fg-record-table__value fg-record-codes">
                                        <small v-if="record.identity_document_type?.code || record.identity_document_type?.name" v-text="record.identity_document_type?.code?.toUpperCase() || record.identity_document_type?.name"></small>
                                        <span>{{ record.document_number || '—' }}</span>
                                    </div>
                                </td>
                                <td role="cell" class="fg-record-table__identity">
                                    <div class="fg-users-list__stack">
                                        <span class="fg-entity-table__name" v-text="record.name"></span>
                                    </div>
                                </td>
                                <td role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Acceso</span>
                                    <div class="fg-record-table__value">
                                        <div class="fg-users-list__stack">
                                            <span class="fg-users-list__role" v-text="record?.role?.name || 'Sin perfil'"></span>
                                            <span class="fg-entity-table__meta" v-text="branchAccessLabel(record)"></span>
                                        </div>
                                    </div>
                                </td>
                                <td role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Contacto</span>
                                    <div class="fg-record-table__value">
                                        <div class="fg-users-list__stack">
                                            <span v-if="isDefined(record.email)" class="fg-copy-value">
                                                <a :href="`mailto:${record.email}`" class="fg-entity-table__meta fg-users-contact__link" v-text="record.email"></a>
                                                <span v-text="record.email"/>
                                            </span>
                                            <span v-else class="fg-entity-table__meta">Sin correo electrónico</span>
                                            <span v-if="isDefined(record.phone_number)" class="fg-copy-value">
                                                <a :href="`tel:${record.phone_number}`" class="fg-entity-table__meta fg-users-contact__link" v-text="record.phone_number"></a>
                                                <span v-text="record.phone_number"/>
                                            </span>
                                            <span v-else class="fg-entity-table__meta">Sin celular</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center fg-record-table__state" role="cell">
                                    <StatusBadge class="flex-shrink-none" :status="record.status" :formatted-status="record.formatted_status"/>
                                </td>
                                <td class="text-center fg-record-table__actions" role="cell">
                                    <TableActionsDropdown :label="`Acciones de ${record.name}`">
                                        <li v-if="canEditCollaborator(record.id)">
                                            <button type="button" class="dropdown-item" @click="openModal(record)">
                                                <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                                <span v-text="MODULE.texts.actions.edit"></span>
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item" @click="openPasswordModal(record)">
                                                <i class="fa-solid fa-key" aria-hidden="true"></i>
                                                <span v-text="MODULE.texts.actions.changePassword"></span>
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item" @click="openAuthenticationEvents(record)">
                                                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                                                <span v-text="MODULE.texts.actions.accessHistory"></span>
                                            </button>
                                        </li>
                                    </TableActionsDropdown>
                                </td>
                            </tr>
                        </template>
                        <tr class="fg-table__state" v-else role="row">
                            <td colspan="6" class="py-4" role="cell">
                                <FgEmptyState :illustration="hasAppliedFilters ? 'search' : 'people'" :title="hasAppliedFilters ? 'No encontramos colaboradores con estos filtros' : 'Aún no hay colaboradores registrados'" :description="hasAppliedFilters ? 'Prueba con otro término o cambia el estado.' : 'Los colaboradores registrados para tu empresa aparecerán aquí.'"/>
                            </td>
                        </tr>
                    </tbody>
                </table>
              </ResponsiveTable>
            </section>

            <!-- Pagination -->
            <Paginator cursor :has-cursor="entityList.extras.hasCursor" :failed="entityList.extras.loadFailed" :links="entityList.records.links" :pagination="entityList.records" :loading="entityList.extras.loading" @clickPage="listEntity"/>
        </main>
    </InitialLoadTransition>

    <!-- Modal: Authentication events -->
    <FormModal :modal-id="authenticationEvents.modalId" title="HISTORIAL DE ACCESO" modal-size="modal-xl" :keyboard="false" :show-submit="false">
        <template #body>
                    <p v-if="authenticationEvents.user" class="fg-entity-table__meta mb-3" v-text="authenticationEvents.user.name"></p>
                    <form class="fg-filter-bar fg-filter-bar--compact fg-auth-events__filters" role="search"
                        aria-label="Filtrar historial de acceso" @submit.prevent="searchAuthenticationEvents">
                        <div class="row align-items-end g-2">
                            <div class="col-12 col-sm-6 col-lg-3">
                                <FgField label="Evento" v-slot="{id}">
                                    <FgSelect
                                        v-model="authenticationEvents.filters.eventType"
                                        :input-id="id"
                                        :options="authenticationEventTypes"
                                        :clearable="false"
                                        :searchable="false"
                                        :disabled="authenticationEvents.loading"/>
                                </FgField>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-3">
                                <FgField label="Resultado" v-slot="{id}">
                                    <FgSelect
                                        v-model="authenticationEvents.filters.result"
                                        :input-id="id"
                                        :options="authenticationResults"
                                        :clearable="false"
                                        :searchable="false"
                                        :disabled="authenticationEvents.loading"/>
                                </FgField>
                            </div>
                            <div class="col-6 col-lg-2">
                                <InputDate v-model="authenticationEvents.filters.dateFrom" title="Desde" :disabled="authenticationEvents.loading"/>
                            </div>
                            <div class="col-6 col-lg-2">
                                <InputDate v-model="authenticationEvents.filters.dateTo" title="Hasta" :disabled="authenticationEvents.loading"/>
                            </div>
                            <div class="col-auto">
                                <div class="fg-filter-bar__actions">
                                    <SearchButton
                                        type="submit"
                                        :disabled="authenticationEvents.loading"/>
                                </div>
                            </div>
                        </div>
                    </form>

                    <header class="fg-list-heading">
                        <h2 class="fg-section-title">Eventos de acceso registrados</h2>
                        <ListOrderSelect :model-value="authenticationEvents.sortDirection" :options="authenticationEvents.sortOptions" :disabled="authenticationEvents.loading" @update:modelValue="changeAuthenticationSort"/>
                    </header>
                    <ResponsiveTable class="fg-entity-table-wrap">
                        <table class="fg-table fg-entity-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 18%;">Fecha</th>
                                    <th style="width: 18%;">Evento</th>
                                    <th style="width: 14%;">Resultado</th>
                                    <th style="width: 18%;">Origen</th>
                                    <th>Detalle técnico</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="fg-table__state" v-if="authenticationEvents.loading">
                                    <td colspan="5"><FgListLoading label="Buscando accesos del colaborador…"/></td>
                                </tr>
                                <tr v-else-if="authenticationEvents.failed" class="fg-table__state">
                                    <td colspan="5"><FgEmptyState state="error" title="No se pudieron cargar los accesos" description="Vuelve a intentar con los filtros aplicados."><button type="button" class="fg-button fg-button--secondary" @click="listAuthenticationEvents()">Volver a intentar</button></FgEmptyState></td>
                                </tr>
                                <template v-else-if="authenticationEvents.records.data?.length > 0">
                                    <tr v-for="event in authenticationEvents.records.data" :key="event.id">
                                        <td>{{ legibleFormatDate({dateString: event.occurred_at, type: 'datetime'}) }}</td>
                                        <td>
                                            <strong class="fg-entity-primary">{{ authEventLabel(event.event_type) }}</strong>
                                        </td>
                                        <td>
                                            <span :class="['fg-badge', event.result === 'success' ? 'fg-status-active' : 'fg-status-inactive']">
                                                {{ authResultLabel(event.result) }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="fg-entity-table__meta">IP {{ event.ip_address || "No registrada" }}</span>
                                            <span class="fg-entity-table__meta">Entorno {{ event.tenant_key || "actual" }}</span>
                                        </td>
                                        <td>
                                            <span class="fg-entity-table__meta">{{ event.reason || "Sin observación" }}</span>
                                            <span class="fg-auth-events__agent" :title="event.user_agent">{{ event.user_agent || "Agente no registrado" }}</span>
                                        </td>
                                    </tr>
                                </template>
                                <tr class="fg-table__state" v-else>
                                    <td colspan="5"><WithoutData illustration="activity" type="image" text="Sin eventos de acceso" description="Prueba otros filtros o revisa más adelante."/></td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>

                    <Paginator cursor :has-cursor="authenticationEvents.hasCursor" :failed="authenticationEvents.failed" :links="authenticationEvents.records.links" :pagination="authenticationEvents.records" :loading="authenticationEvents.loading" @clickPage="listAuthenticationEvents"/>
        </template>
    </FormModal>

    <!-- Modal: Create/Update -->
    <FormModal
        :modal-id="collaboratorFormModalId"
        :title="isUpdate ? 'Editar colaborador' : 'Agregar colaborador'"
        modal-size="modal-lg"
        modal-class="fg-modal--editor"
        :submit-disabled="isSaving"
        @submit="saveEntity" :close-disabled="isSaving" :submit-button-text="isSaving ? 'Guardando…' : isUpdate ? 'Guardar cambios' : 'Guardar colaborador'">
        <template #body>
            <div class="fg-editor">
            <SectionNavigation
                v-model="activeFormTab"
                :tabs="collaboratorFormTabs"
                :has-errors="tabHasErrors"
                :id-prefix="collaboratorFormModalId"
                :controls-prefix="collaboratorFormModalId"
                label="Secciones del colaborador"
                />
            <form class="fg-editor__panel" @submit.prevent="saveEntity">
                <section
                    v-show="activeFormTab === 'access'"
                    :id="`${collaboratorFormModalId}-tab-access`"
                    :aria-labelledby="`${collaboratorFormModalId}-tab-trigger-access`"
                    class="fg-entity-form-section"
                    role="tabpanel">
                        <div class="row g-3">
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.role"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.role_id || forms[entity].createUpdate.errors?.role"
                                xl="12"
                                lg="12" data-validation-field="role_id">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.role"
                                        :options="roles"
                                        :class="config.forms.classes.select2"
                                        :clearable="false"
                                        :searchable="roles.length > 6"
                                        append-to-body
                                        @close="tooltips({show: true, time: 500})">
                                        <template #option="{label, data}">
                                            <span class="fg-select-option-text" :title="label">
                                                {{ label }}
                                                <small v-if="data?.is_full_access" class="fg-users-profile-option">Acceso total</small>
                                            </span>
                                        </template>
                                        <template #selected-option="{label}">
                                            <span class="fg-select-selected-text" :title="label">{{ label }}</span>
                                        </template>
                                    </FgSelect>
                                </template>
                            </InputSlot>
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.branches"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.branch_ids"
                                xl="12"
                                lg="12" data-validation-field="branch_ids">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.branches"
                                        :options="branches"
                                        :class="config.forms.classes.select2"
                                        :clearable="true"
                                        :searchable="branches.length > 6"
                                        multiple
                                        append-to-body
                                        placeholder="Heredar sucursales del perfil"
                                        @close="tooltips({show: true, time: 500})">
                                        <template #option="{label}">
                                            <span class="fg-select-option-text" :title="label">{{ label }}</span>
                                        </template>
                                        <template #selected-option="{label}">
                                            <span class="fg-select-selected-text" :title="label">{{ label }}</span>
                                        </template>
                                    </FgSelect>
                                </template>
                            </InputSlot>
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.cashRegisters"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.cash_register_ids"
                                xl="6"
                                lg="6" data-validation-field="cash_register_ids">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.cashRegisters"
                                        :options="cashRegisters"
                                        :class="config.forms.classes.select2"
                                        :clearable="true"
                                        :searchable="cashRegisters.length > 6"
                                        multiple
                                        append-to-body
                                        placeholder="Heredar cajas del perfil"
                                        @close="tooltips({show: true, time: 500})">
                                        <template #selected-option="{label}">
                                            <span class="fg-select-selected-text" :title="label">{{ label }}</span>
                                        </template>
                                    </FgSelect>
                                </template>
                            </InputSlot>
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.warehouses"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.warehouse_ids"
                                xl="6"
                                lg="6" data-validation-field="warehouse_ids">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.warehouses"
                                        :options="warehouses"
                                        :class="config.forms.classes.select2"
                                        :clearable="true"
                                        :searchable="warehouses.length > 6"
                                        multiple
                                        append-to-body
                                        placeholder="Heredar almacenes del perfil"
                                        @close="tooltips({show: true, time: 500})">
                                        <template #selected-option="{label}">
                                            <span class="fg-select-selected-text" :title="label">{{ label }}</span>
                                        </template>
                                    </FgSelect>
                                </template>
                            </InputSlot>
                            <div v-if="!isUpdate" class="form-group col-xl-6 col-lg-6 col-md-12 col-sm-12">
                                <InputText v-model.trim="forms[entity].createUpdate.data.password" input-type="password"
                                    v-bind="systemFieldAttrs('userCreation', 'password')" :title="MODULE.texts.form.password"
                                    :show-char-counter="false" autocomplete="new-password"
                                    has-text-bottom :text-bottom-info="forms[entity].createUpdate.errors?.password"/>
                            </div>
                        </div>
                </section>
                <section
                    v-show="activeFormTab === 'collaborator'"
                    :id="`${collaboratorFormModalId}-tab-collaborator`"
                    :aria-labelledby="`${collaboratorFormModalId}-tab-trigger-collaborator`"
                    class="fg-entity-form-section"
                    role="tabpanel">
                        <div class="row g-3">
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.identityDocumentType"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.identity_document_type_id || forms[entity].createUpdate.errors?.identity_document_type"
                                xl="6"
                                lg="6" data-validation-field="identity_document_type_id">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.identity_document_type"
                                        :options="identityDocumentTypes"
                                        :class="config.forms.classes.select2"
                                        @close="tooltips({show: true, time: 500})"
                                        :clearable="false"
                                        :searchable="false"/>
                                </template>
                            </InputSlot>
                            <InputText
                                v-model="forms[entity].createUpdate.data.document_number"
                                hasDiv
                                :title="MODULE.texts.form.documentNumber"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                :maxlength="documentNumberMaxLength"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.document_number"
                                xl="6"
                                lg="6" data-validation-field="document_number">
                                <template #default v-if="!isUpdate && isDocumentTypeSearchable"><SearchButton button-class="fg-link" :disabled="isSaving" aria-label="Buscar número de documento" @click="searchDocumentNumber"/></template>
                            </InputText>
                            <InputText
                                v-model="forms[entity].createUpdate.data.name"
                                hasDiv
                                :title="MODULE.texts.form.name"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                v-bind="systemFieldAttrs('users', 'name')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.name"
                                xl="6"
                                lg="6" data-validation-field="name"/>
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.status"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.status"
                                xl="6"
                                lg="6" data-validation-field="status">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.status"
                                        :options="statuses"
                                        :class="config.forms.classes.select2"
                                        :clearable="false"
                                        :searchable="false"/>
                                </template>
                            </InputSlot>
                        </div>
                </section>
                <section
                    v-show="activeFormTab === 'contact'"
                    :id="`${collaboratorFormModalId}-tab-contact`"
                    :aria-labelledby="`${collaboratorFormModalId}-tab-trigger-contact`"
                    class="fg-entity-form-section"
                    role="tabpanel">
                        <div class="row g-3">
                            <InputText
                                v-model="forms[entity].createUpdate.data.email"
                                @input="onEmailInput"
                                hasDiv
                                :title="MODULE.texts.form.email"
                                :titleClass="[config.forms.classes.title]"
                                isRequired
                                v-bind="systemFieldAttrs('users', 'email')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.email"
                                xl="6"
                                lg="6" data-validation-field="email"/>
                            <InputText
                                v-model="forms[entity].createUpdate.data.phone_number"
                                hasDiv
                                :title="MODULE.texts.form.phoneNumber"
                                :titleClass="[config.forms.classes.title]"
                                v-bind="systemFieldAttrs('users', 'phone_number')"
                                showCharCounter
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.phone_number"
                                xl="6"
                                lg="6" data-validation-field="phone_number"/>
                            <InputSlot
                                hasDiv
                                :title="MODULE.texts.form.gender"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.gender"
                                xl="6"
                                lg="6" data-validation-field="gender">
                                <template v-slot:input>
                                    <FgSelect
                                        v-model="forms[entity].createUpdate.data.gender"
                                        :options="genders"
                                        :class="config.forms.classes.select2"
                                        :clearable="false"
                                        :searchable="false"/>
                                </template>
                            </InputSlot>
                            <InputDate
                                v-model="forms[entity].createUpdate.data.birthdate"
                                hasDiv
                                :title="MODULE.texts.form.birthdate"
                                :titleClass="[config.forms.classes.title]"
                                hasTextBottom
                                :textBottomInfo="forms[entity].createUpdate.errors?.birthdate"
                                xl="6"
                                lg="6" data-validation-field="birthdate"/>
                        </div>
                </section>
            </form>
            </div>
        </template>
    </FormModal>

    <FormModal
        :modal-id="passwordModal.id"
        title="CAMBIAR CONTRASEÑA"
        modal-size="modal-md"
        :keyboard="false"
        submit-button-class="fg-button"
        :submit-disabled="passwordModal.saving" :close-disabled="passwordModal.saving"
        :submit-button-text="passwordModal.saving ? 'Guardando…' : 'Guardar contraseña'"
        @submit="savePassword">
        <template #body>
                    <p v-if="passwordModal.user" class="fg-entity-table__meta mb-3" v-text="passwordModal.user.name"></p>
                    <div class="row g-3">
                        <div class="form-group col-12">
                            <label class="form-label" :for="passwordModal.id + '-password'">Nueva contraseña</label>
                            <label class="text-danger ms-1 fw-bold">*</label>
                            <div class="input-group">
                                <input
                                    data-validation-field="password"
                                    :id="passwordModal.id + '-password'"
                                    :aria-invalid="Boolean(passwordModal.errors.password)"
                                    :aria-describedby="passwordModal.errors.password ? passwordModal.id + '-password-error' : undefined"
                                    v-model.trim="passwordModal.form.password"
                                    type="password"
                                    class="form-control"
                                    :minlength="systemFieldAttrs('userPassword', 'password').minlength"
                                    autocomplete="new-password">
                            </div>
                            <small :id="passwordModal.id + '-password-error'" class="text-danger" role="alert">{{ errorMessage(passwordModal.errors?.password) }}</small>
                            <small v-if="systemFieldAttrs('userPassword', 'password').minlength" class="fg-help">Usa al menos {{ systemFieldAttrs('userPassword', 'password').minlength }} caracteres, con letras y números.</small>
                        </div>
                        <div class="form-group col-12">
                            <label class="form-label" :for="passwordModal.id + '-password_confirmation'">Confirmar contraseña</label>
                            <label class="text-danger ms-1 fw-bold">*</label>
                            <div class="input-group">
                                <input
                                    data-validation-field="password_confirmation"
                                    :id="passwordModal.id + '-password_confirmation'"
                                    :aria-invalid="Boolean(passwordModal.errors.password_confirmation)"
                                    :aria-describedby="passwordModal.errors.password_confirmation ? passwordModal.id + '-password_confirmation-error' : undefined"
                                    v-model.trim="passwordModal.form.password_confirmation"
                                    type="password"
                                    class="form-control"
                                    autocomplete="new-password">
                            </div>
                            <small :id="passwordModal.id + '-password_confirmation-error'" class="text-danger" role="alert">{{ errorMessage(passwordModal.errors?.password_confirmation) }}</small>
                        </div>
                    </div>
                    <p class="fg-entity-table__meta mb-0">Este cambio cerrará las sesiones activas.</p>
        </template>
    </FormModal>
</template>

<script>
import {systemFieldAttrs, systemFormLimitErrors, systemFormRules} from "@System/Helpers/SystemFormLimits.js";
import {cursorRequest, emptyCursorPagination} from "@System/Helpers/CursorPagination.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import ActionsDropdown from "@System/Components/Generics/ActionsDropdown.vue";
import {downloadCatalogList} from "@System/Components/Catalogs/downloadCatalogList.js";
import {createLatestRequest, LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import EntityFormFeedback from "@System/Helpers/EntityFormFeedback.js";
import {getValidationIssues} from "@/Shared/ValidationFeedback.js";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import SearchButton from "@/Shared/SearchButton.vue";
import InitialLoadTransition from "@System/Components/Generics/InitialLoadTransition.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import { initCrudModule } from "@System/Helpers/ModuleFactory.js";
import * as Forms from "@System/Helpers/Forms.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import CatalogListSkeleton from "@System/Components/Catalogs/CatalogListSkeleton.vue";
import { validateOnlyDigits } from "@System/Helpers/ValidationHelpers.js";
import SectionNavigation from "@/Shared/SectionNavigation.vue";
import CatalogReferenceImportModal from "@System/Components/Catalogs/References/CatalogReferenceImportModal.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";

const MODULE_CONFIG = {
    entity: "users",
    menuId: "menu-configuration-users",
    pageTitle: "Colaboradores",
    pageTitleSingular: "Colaborador",
    breadcrumbParent: "Equipo y activos",
    perPage: 10
};

const FORM_FIELDS = {
    role: null,
    branches: [],
    cashRegisters: [],
    warehouses: [],
    identity_document_type: null,
    document_number: "",
    name: "",
    email: "",
    phone_number: "",
    gender: null,
    birthdate: "",
    status: null,
    password: ""
};

const COLLABORATOR_FORM_TABS = [
    {id: "collaborator", label: "COLABORADOR", description: "Identificación", icon: "fa-solid fa-user", fields: ["identity_document_type", "identity_document_type_id", "document_number", "name", "status"]},
    {id: "contact", label: "CONTACTO", description: "Datos de contacto", icon: "fa-solid fa-address-book", fields: ["email", "phone_number", "gender", "birthdate"]},
    {id: "access", label: "ACCESO", description: "Perfil y permisos", icon: "fa-solid fa-key", fields: ["role", "role_id", "branches", "branch_ids", "cashRegisters", "cash_register_ids", "warehouses", "warehouse_ids", "password"]}
];

const FORM_FIELD_CONFIG = {
    role: {mapToField: "role_id"},
    branches: {removeIfEmpty: false},
    cashRegisters: {removeIfEmpty: false},
    warehouses: {removeIfEmpty: false},
    identity_document_type: {mapToField: "identity_document_type_id"},
    document_number: {trim: true},
    name: {trim: true},
    email: {trim: true},
    phone_number: {trim: true, normalize: true},
    gender: {getCode: true, removeIfEmpty: true},
    birthdate: {normalize: true},
    status: {getCode: true},
    password: {trim: true, removeIfEmpty: true}
};

const VALIDATION_RULES = {
    role: {required: true},
    branches: {required: false},
    cashRegisters: {required: false},
    warehouses: {required: false},
    identity_document_type: {required: true},
    document_number: {required: true},
    name: {required: true},
    email: {required: true, email: true},
    phone_number: {required: false},
    gender: {required: false},
    birthdate: {required: false},
    status: {required: true},
    password: {required: false}
};

const ERROR_LABELS = {
    role: "Perfil de acceso",
    role_id: "Perfil de acceso",
    branches: "Sucursales permitidas",
    branch_ids: "Sucursales permitidas",
    cashRegisters: "Cajas permitidas",
    cash_register_ids: "Cajas permitidas",
    warehouses: "Almacenes permitidos",
    warehouse_ids: "Almacenes permitidos",
    identity_document_type: "Tipo de documento",
    identity_document_type_id: "Tipo de documento",
    document_number: "Número de documento",
    name: "Nombre",
    email: "Correo electrónico",
    phone_number: "Celular",
    gender: "Género",
    birthdate: "Fecha de nacimiento",
    status: "Estado",
    password: "Contraseña"
};

const FILTER_OPTIONS = [
    {code: "all", label: "Todos los filtros"},
    {code: "document_number", label: "Número de documento"},
    {code: "name", label: "Nombre"},
    {code: "email", label: "Correo electrónico"},
    {code: "phone_number", label: "Celular"}
];

const ALL_USER_STATUSES = {code: "", label: "Todos los estados"};

const AUTHENTICATION_EVENT_TYPES = [
    {code: "", label: "Todos los eventos"},
    {code: "login", label: "Inicio de sesión"},
    {code: "logout", label: "Cierre de sesión"},
    {code: "session_revoked", label: "Sesión revocada"},
    {code: "password_changed", label: "Contraseña modificada"}
];

const AUTHENTICATION_RESULTS = [
    {code: "", label: "Todos los resultados"},
    {code: "success", label: "Correcto"},
    {code: "failure", label: "Fallido"},
    {code: "blocked", label: "Bloqueado"}
];

const TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar colaborador",
        edit: "Editar colaborador",
        changePassword: "Cambiar contraseña",
        accessHistory: "Historial de acceso"
    },
    form: {
        role: "Perfil de acceso",
        branches: "Sucursales permitidas",
        cashRegisters: "Cajas permitidas",
        warehouses: "Almacenes permitidos",
        identityDocumentType: "Tipo de documento",
        documentNumber: "Número de documento",
        name: "Nombre",
        email: "Correo electrónico",
        phoneNumber: "Celular",
        gender: "Género",
        birthdate: "Fecha de nacimiento",
        status: "Estado",
        password: "Contraseña",
        changePassword: "Cambiar contraseña",
    }
};

const MODULE = {
    config: MODULE_CONFIG,
    formFields: FORM_FIELDS,
    formFieldConfig: FORM_FIELD_CONFIG,
    validationRules: VALIDATION_RULES,
    errorLabels: ERROR_LABELS,
    texts: TEXTS,
    filterOptions: FILTER_OPTIONS
};

export default {
    mixins: [EntityFormFeedback, LatestListRequestMixin],
    name: "UsersMain",
    components: {ListOrderSelect, ResponsiveTable, FgListLoading, ActionsDropdown, FgField, FgSelect, FgEmptyState, FgPageHeader, SearchButton, InitialLoadTransition, SectionNavigation, CatalogReferenceImportModal, FormModal, TableActionsDropdown, CatalogListSkeleton},
    data() {

        const crudModule = initCrudModule({
            entity: MODULE.config.entity,
            menuId: MODULE.config.menuId,
            pageTitle: MODULE.config.pageTitle,
            pageTitleSingular: MODULE.config.pageTitleSingular
        });

        crudModule.lists[MODULE.config.entity].filters.filter_by = MODULE.filterOptions[0];
        crudModule.lists[MODULE.config.entity].filters.status = ALL_USER_STATUSES;
        crudModule.forms[MODULE.config.entity].createUpdate.data = Forms.initFormData(MODULE.formFields);

        return {
            sortDirection: "asc",
            ...crudModule,
            MODULE: MODULE,
            isInitialized: false,
            isSaving: false,
            isExporting: false,
            initialLoading: true,
            activeFormTab: COLLABORATOR_FORM_TABS[0].id,
            authenticationEvents: {
                modalId: Utils.uuid(),
                loading: false,
                hasCursor: false,
                failed: false,
                user: null,
                appliedFilters: null,
                sortDirection: "desc",
                sortOptions: [{code: "desc", label: "Más recientes primero"}, {code: "asc", label: "Más antiguos primero"}],
                records: emptyCursorPagination(),
                filters: {
                    eventType: AUTHENTICATION_EVENT_TYPES[0],
                    result: AUTHENTICATION_RESULTS[0],
                    dateFrom: "",
                    dateTo: ""
                }
            },
            passwordModal: {
                id: Utils.uuid(),
                saving: false,
                user: null,
                form: {
                    password: "",
                    password_confirmation: ""
                },
                errors: {}
            }
        };

    },
    beforeUnmount() { this.authenticationEventsRequest?.cancel(); },
    mounted: async function() {

        navbarItem("menu-parent-people", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});

        let initialized;

        try {
            initialized = await this.initParams();
        } finally {
            this.initialLoading = false;
            this.isInitialized = true;
        }

        if(initialized) await this.listEntity({});
        this.$nextTick(() => Alerts.tooltips({}));
    },
    methods: {
        systemFieldAttrs,
        async initParams() {

            const response = await Requests.get({
                route: this.routeActions.initParams,
                data: {page: "main"},
                showAlert: true
            });

            if(response?.data?.config) {

                this.options.genders               = response.data.config.genders;
                this.options.identityDocumentTypes = response.data.config.identityDocumentTypes;
                this.options.roles                 = response.data.config.roles;
                this.options.branches              = response.data.config.branches;
                this.options.cashRegisters         = response.data.config.cashRegisters;
                this.options.warehouses             = response.data.config.warehouses;
                this.options.statuses              = response.data.config.statuses;
                this.options.importValidation      = response.data.config.importValidation;
                this.options.currentUserId          = response.data.config.currentUserId;

            }

            return Requests.valid({result: response});

        },
        // List
        async listEntity(params = null) {
            return this.loadEntityCursorPage(params, Requests.get, {showAlert: true});
        },
        changeSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.sortDirection) return;
            this.sortDirection = direction;
            return this.listEntity({});
        },
        handleSearch() {
            this.entityList.appliedFilters = {...this.entityList.filters};
            return this.listEntity({});
        },
        openImportModal() {

            Alerts.tooltips({show: false});
            this.$refs.userImportModal?.open();

        },
        async downloadRecords() {
            if(this.isExporting || this.initialLoading) return;
            this.isExporting = true;
            try {
                await downloadCatalogList({resource: "colaboradores", route: this.routeActions.export,
                    filters: {filter_by: this.entityList.appliedFilters?.filter_by?.code, word: this.entityList.appliedFilters?.word || "", status: this.entityList.appliedFilters?.status?.code || undefined, sort_direction: this.sortDirection},
                    fileName: "colaboradores.xlsx"});
            } finally {
                this.isExporting = false;
            }
        },
        async openAuthenticationEvents(record) {

            this.authenticationEvents.user = record;
            this.authenticationEvents.appliedFilters = null;
            this.authenticationEvents.sortDirection = "desc";
            this.authenticationEvents.records = emptyCursorPagination();
            this.authenticationEvents.filters = {
                eventType: AUTHENTICATION_EVENT_TYPES[0],
                result: AUTHENTICATION_RESULTS[0],
                dateFrom: "",
                dateTo: ""
            };

            Alerts.modals({type: "show", id: this.authenticationEvents.modalId});
            await this.listAuthenticationEvents({});

        },
        searchAuthenticationEvents() {
            if(this.authenticationEvents.loading) return;
            this.authenticationEvents.appliedFilters = {...this.authenticationEvents.filters};
            return this.listAuthenticationEvents();
        },
        changeAuthenticationSort(direction) {
            if(!["asc", "desc"].includes(direction) || direction === this.authenticationEvents.sortDirection) return;
            this.authenticationEvents.sortDirection = direction;
            return this.listAuthenticationEvents();
        },
        async listAuthenticationEvents(params = null) {
            const userId = this.authenticationEvents.user?.id;
            if(!userId) return;
            const applied = (this.authenticationEvents.appliedFilters ??= {...this.authenticationEvents.filters});
            this.authenticationEventsRequest ??= createLatestRequest();
            const ticket = this.authenticationEventsRequest.start();
            const request = cursorRequest(`${this.routeActions.consult}/${userId}/authentication-events`, params, {
                pagination: "cursor", per_page: 10, event_type: applied.eventType?.code || "", result: applied.result?.code || "",
                date_from: applied.dateFrom || "", date_to: applied.dateTo || "", sort_direction: this.authenticationEvents.sortDirection
            });
            this.authenticationEvents.hasCursor = Boolean(request.data.cursor);
            this.authenticationEvents.loading = true;
            this.authenticationEvents.failed = false;
            this.authenticationEvents.records = emptyCursorPagination();
            try {
                const response = await Requests.get({...request, signal: ticket.signal, showAlert: true});
                if(!ticket.current()) return;
                this.authenticationEvents.failed = !response?.bool;
                this.authenticationEvents.records = response?.bool ? (response.data?.data || emptyCursorPagination()) : emptyCursorPagination();
            } catch {
                if(ticket.current()) this.authenticationEvents.failed = true;
            } finally {
                if(!ticket.current()) return;
                this.authenticationEvents.loading = false;
                this.authenticationEventsRequest.finish(ticket);
            }
        },
        onEmailInput(value) {

            this.forms[this.entity].createUpdate.data.email = (value ?? "").toString().toLowerCase();

        },
        // Forms
        canEditCollaborator(id) {
            return Boolean(id && this.options.currentUserId && String(id) !== String(this.options.currentUserId));
        },
        openModal(record = null) {
            if(this.isDefined(record) && !this.canEditCollaborator(record.id)) return;

            const entityForms = this.forms[this.entity].createUpdate;

            entityForms.errors = {};
            this.activeFormTab = COLLABORATOR_FORM_TABS[0].id;
            Forms.clearFormData(entityForms.data, this.MODULE.formFields);

            if(this.isDefined(record)) {

                // Map record data to form
                const genderOption               = this.genders.find(g => g.code === record?.gender),
                      identityDocumentTypeOption = this.identityDocumentTypes.find(e => e.code === record?.identity_document_type_id),
                      roleOption                 = this.roles.find(e => e.code === record?.role_id),
                      branchOptions              = this.branches.filter(branch => (record?.branches || []).some(recordBranch => Number(recordBranch.id) === Number(branch.code))),
                      cashRegisterOptions        = this.cashRegisters.filter(option => (record?.cash_registers || []).some(item => Number(item.id) === Number(option.code))),
                      warehouseOptions           = this.warehouses.filter(option => (record?.warehouses || []).some(item => Number(item.id) === Number(option.code))),
                      statusOption               = this.statuses.find(s => s.code === record?.status);

                entityForms.data.id                     = record.id;
                entityForms.data.role                   = roleOption;
                entityForms.data.branches               = branchOptions;
                entityForms.data.cashRegisters          = cashRegisterOptions;
                entityForms.data.warehouses             = warehouseOptions;
                entityForms.data.identity_document_type = identityDocumentTypeOption;
                entityForms.data.document_number        = record.document_number;
                entityForms.data.name                   = record.name;
                entityForms.data.email                  = record.email;
                entityForms.data.phone_number           = record.phone_number;
                entityForms.data.gender                 = genderOption;
                entityForms.data.birthdate              = record.birthdate;
                entityForms.data.status                 = statusOption;
                entityForms.data.password               = "";

            }else {

                // Set defaults for new record
                entityForms.data.role                   = this.roles.length > 0 ? this.roles[0] : null;
                entityForms.data.branches               = [];
                entityForms.data.cashRegisters          = [];
                entityForms.data.warehouses             = [];
                entityForms.data.identity_document_type = this.identityDocumentTypes.length > 1 ? this.identityDocumentTypes[1] : null;
                entityForms.data.gender                 = this.genders.length > 0 ? this.genders[0] : null;
                entityForms.data.status                 = this.statuses.length > 0 ? this.statuses[0] : null;
                entityForms.data.password               = this.generatePassword({length: 10});

            }

            Alerts.modals({type: "show", id: entityForms.extras.modals.default.id});
            Alerts.tooltips({show: true, time: 500});

        },
        openPasswordModal(record) {

            Alerts.tooltips({show: false});
            this.passwordModal.user = record;
            this.passwordModal.errors = {};
            this.passwordModal.form = {
                password: "",
                password_confirmation: ""
            };
            Alerts.modals({type: "show", id: this.passwordModal.id});

        },
        async savePassword() {
            if(this.passwordModal.saving || !this.passwordModal.user?.id) return;
            this.passwordModal.saving = true;
            let feedback;
            const labels = {password: "Nueva contraseña", password_confirmation: "Confirmar contraseña"};
            try {
                feedback = await this.beginEntityFeedback("Validando contraseña…");
                if(!feedback.active) return;
                this.passwordModal.errors = systemFormLimitErrors("userPassword", this.passwordModal.form);
                if(this.passwordModal.form.password !== this.passwordModal.form.password_confirmation) this.passwordModal.errors.password_confirmation = ["Debe coincidir con la nueva contraseña."];
                if(Object.keys(this.passwordModal.errors).length) {
                    this.passwordModal.saving = false;
                    await this.presentEntityErrors(this.passwordModal.errors, {feedback, labels, modalId: this.passwordModal.id});
                    return;
                }
                const result = await Requests.patch({route: `${this.routeActions.store}/${this.passwordModal.user.id}/password`, data: this.passwordModal.form});
                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.passwordModal.saving = false;
                    await this.$nextTick();
                    Alerts.modals({type: "hide", id: this.passwordModal.id});
                    Alerts.generateAlert({type: "success", msgContent: "Contraseña actualizada. Las sesiones activas fueron revocadas."});
                    return;
                }
                this.passwordModal.errors = result?.errors || result?.data?.errors || {};
                if(result?.code === 422 && Object.keys(this.passwordModal.errors).length) {
                    this.passwordModal.saving = false;
                    await this.presentEntityErrors(this.passwordModal.errors, {feedback, labels, modalId: this.passwordModal.id});
                } else {
                    await feedback.close();
                    Alerts.generateAlert({type: "error", msgContent: result?.data?.msg || "No pudimos confirmar el cambio de contraseña. Comprueba el acceso antes de repetirlo."});
                }
            } catch {
                await feedback?.close();
                if(!this.entityFeedbackAbort?.signal.aborted) Alerts.generateAlert({type: "error", msgContent: "No pudimos confirmar el cambio de contraseña. Comprueba el acceso antes de repetirlo."});
            } finally {
                await feedback?.close();
                this.passwordModal.saving = false;
            }
        },
        errorMessage(error) {

            return Array.isArray(error) ? (error[0] || "") : (error || "");

        },
        tabHasErrors(tabId) {

            const tab = COLLABORATOR_FORM_TABS.find(item => item.id === tabId);
            const errors = this.forms[this.entity].createUpdate.errors ?? {};

            return Boolean(tab?.fields.some(field => Boolean(errors[field]?.length)));

        },
        focusFirstTabWithErrors(errors) {

            const tab = COLLABORATOR_FORM_TABS.find(item => item.fields.some(field => Boolean(errors?.[field]?.length)));

            if(tab) {

                this.activeFormTab = tab.id;

            }

        },
        async saveEntity() {

            if(this.isSaving) return;

            const entityForms = this.forms[this.entity].createUpdate;
            if(this.isUpdate && !this.canEditCollaborator(entityForms.data.id)) return;

            this.isSaving = true;
            let feedback;
            try {
                feedback = await this.beginEntityFeedback("Validando colaborador…");
                if(!feedback.active) return;
                entityForms.errors = {};

                const formData   = Utils.cloneJson(entityForms.data);
                const validation = this.validateFormData(formData);

                if(!validation.bool) {
                    entityForms.errors = validation.errors;
                    this.isSaving = false;
                    await this.presentEntityErrors(entityForms.errors, {feedback});
                    return;
                }

                const preparedData  = Forms.prepareFormData(formData, this.MODULE.formFieldConfig);
                preparedData.branch_ids = (formData.branches || []).map(branch => branch?.code ?? branch).filter(Boolean);
                preparedData.cash_register_ids = (formData.cashRegisters || []).map(register => register?.code ?? register).filter(Boolean);
                preparedData.warehouse_ids = (formData.warehouses || []).map(warehouse => warehouse?.code ?? warehouse).filter(Boolean);
                delete preparedData.branches;
                delete preparedData.cashRegisters;
                delete preparedData.warehouses;
                const id            = preparedData.id;
                const isUpdate      = this.isDefined(id);
                const requestMethod = isUpdate ? "patch" : "post";
                const route         = this.routeActions[isUpdate ? "update" : "store"];
                const result        = await Requests[requestMethod]({route, data: preparedData, id});

                if(!feedback.active) return;
                if(Requests.valid({result})) {
                    await feedback.close();
                    this.isSaving = false;
                    await this.$nextTick();

                    Alerts.modals({type: "hide", id: entityForms.extras.modals.default.id});
                    Alerts.generateAlert({type: "success", msgContent: result.data.msg});

                    Forms.clearFormData(entityForms.data, this.MODULE.formFields);

                    this.listEntity({});

                }else {

                    const hasValidationErrors = result?.code === 422 && getValidationIssues(result?.errors).length > 0;
                    if(!hasValidationErrors) await feedback.close();
                    Forms.handleFormResponseErrors({result, formErrorsObject: entityForms.errors, config: this.config,
                        errorLabels: this.MODULE.errorLabels, showAlert: !hasValidationErrors});
                    if(hasValidationErrors) {
                        this.isSaving = false;
                        await this.presentEntityErrors(entityForms.errors, {feedback});
                    }

                }

            }catch(error) {
                await feedback?.close();
                if(this.entityFeedbackAbort?.signal.aborted) return;

                Alerts.generateAlert({type: "error", messages: [error], msgContent: this.config.messages.catchError});

            }finally {
                await feedback?.close();

                this.isSaving = false;

            }

        },
        validateFormData(formData) {

            const result = Forms.validateFormData(formData, this.validationRules, {isDescriptive: true, errorLabels: this.MODULE.errorLabels});

            if(!this.isDefined(formData.id)) {
                Object.assign(result.errors, systemFormLimitErrors("userCreation", formData));
                result.bool = Object.keys(result.errors).length === 0;
            }

            return result;

        },
        // Others
        async searchDocumentNumber() {

            const entityForms          = this.forms[this.entity].createUpdate;
            const documentNumber       = entityForms.data.document_number;
            const identityDocumentType = entityForms.data.identity_document_type;

            if(!this.isDefined(documentNumber)) {

                Alerts.generateAlert({msgContent: "Debe ingresar el número de documento para realizar la búsqueda."});
                return;

            }

            if(!this.isDefined(identityDocumentType)) {

                Alerts.generateAlert({msgContent: "Debe seleccionar el tipo de documento."});
                return;

            }

            Alerts.swals({});

            const route    = Requests.config({entity: "helpers", type: "searchDocumentNumber"});
            const formJson = {document_number: documentNumber, type: identityDocumentType.data?.code};
            const response = await Requests.get({route, data: formJson});

            if(Requests.valid({result: response})) {

                const data = response.data.data;

                if(identityDocumentType.data?.code === "dni") {

                    entityForms.data.name = `${data?.first_name || ""} ${data?.last_name || ""} ${data?.second_last_name || ""}`.trim();

                }else if(identityDocumentType.data?.code === "ruc") {

                    entityForms.data.name = data?.legal_name || "";

                }

                Alerts.toastrs({type: "success", subtitle: response?.data?.msg});
                Alerts.swals({show: false});

            }else {

                Alerts.toastrs({type: "error", subtitle: response?.data?.msg});
                Alerts.swals({show: false});

            }

            Alerts.tooltips({show: false});

        },
        isDefined(value) {

            return Utils.isDefined({value});

        },
        generatePassword({length}) {

            return Utils.generatePassword({length});

        },
        legibleFormatDate({dateString = null, type = "datetime"}) {

            return Utils.legibleFormatDate({dateString, type});

        },
        tooltips({show = true, time = 10}) {

            Alerts.tooltips({show, time});

        },
        authEventLabel(value) {

            return AUTHENTICATION_EVENT_TYPES.find(option => option.code === value)?.label || (value ? "Evento no identificado" : "Sin evento");

        },
        authResultLabel(value) {

            return AUTHENTICATION_RESULTS.find(option => option.code === value)?.label || (value ? "Resultado no identificado" : "Sin resultado");

        },
        branchAccessLabel(record) {

            const branches = record?.branches || [];
            const cashRegisters = record?.cash_registers || [];
            const warehouses = record?.warehouses || [];
            const scopes = [];

            if(branches.length) scopes.push(`${branches.length} sucursal${branches.length === 1 ? "" : "es"}`);
            if(cashRegisters.length) scopes.push(`${cashRegisters.length} caja${cashRegisters.length === 1 ? "" : "s"}`);
            if(warehouses.length) scopes.push(`${warehouses.length} almacén${warehouses.length === 1 ? "" : "es"}`);

            if(!scopes.length) return "Alcance heredado";

            return scopes.join(" · ");

        }
    },
    computed: {
        listTitle() {
            const word = this.entityList.appliedFilters?.word?.trim();
            return word ? "Resultados de «" + word + "»" : "Colaboradores registrados";
        },
        hasAppliedFilters() {
            return Boolean(this.entityList.appliedFilters?.word?.trim() || this.entityList.appliedFilters?.status?.code);
        },
        collaboratorFormTabs() {

            return COLLABORATOR_FORM_TABS;

        },
        collaboratorFormModalId() {

            return this.forms[this.entity].createUpdate.extras.modals.default.id;

        },
        entity() {

            return this.MODULE.config.entity;

        },
        routeActions() {

            return this.config.entity.routes;

        },
        entityList() {

            return this.lists[this.entity];

        },
        breadcrumbTitles() {

            return [
                {title: this.MODULE.config.breadcrumbParent},
                {title: "Personal"},
                this.config.entity.page
            ];

        },
        roles() {

            return (this.options?.roles?.records ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        branches() {

            return (this.options?.branches?.records ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        cashRegisters() {

            const selectedBranchIds = (this.forms[this.entity].createUpdate.data.branches || [])
                .map(branch => Number(branch?.code ?? branch));

            return (this.options?.cashRegisters?.records ?? [])
                .filter(record => !selectedBranchIds.length || selectedBranchIds.includes(Number(record.branch_id)))
                .map(record => ({code: record.id, label: record.name, data: record}));

        },
        warehouses() {

            const selectedBranchIds = (this.forms[this.entity].createUpdate.data.branches || [])
                .map(branch => Number(branch?.code ?? branch));

            return (this.options?.warehouses?.records ?? [])
                .filter(record => !selectedBranchIds.length || selectedBranchIds.includes(Number(record.branch_id)))
                .map(record => ({code: record.id, label: record.name, data: record}));

        },
        identityDocumentTypes() {

            return (this.options?.identityDocumentTypes?.records ?? []).map(e => ({code: e.id, label: e.name, data: e}));

        },
        genders() {

            return (this.options?.genders ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        statuses() {

            return (this.options?.statuses ?? []).map(e => ({code: e.code, label: e.label, data: e}));

        },
        statusFilterOptions() {
            return [ALL_USER_STATUSES, ...this.statuses];
        },
        statusFilterValue: {
            get() {
                return this.entityList.filters.status || ALL_USER_STATUSES;
            },
            set(value) {
                this.entityList.filters.status = value;
            }
        },
        isUpdate() {

            return this.isDefined(this.forms[this.entity].createUpdate.data.id);

        },
        filterByOptions() {

            return this.MODULE.filterOptions;

        },
        authenticationEventTypes() {

            return AUTHENTICATION_EVENT_TYPES;

        },
        authenticationResults() {

            return AUTHENTICATION_RESULTS;

        },
        filterByValue: {
            get() {

                return this.entityList.filters?.filter_by || this.MODULE.filterOptions[0];

            },
            set(value) {

                this.entityList.filters.filter_by = value;

            }
        },
        filterWordValue: {
            get() {

                return this.entityList.filters.word || "";

            },
            set(value) {

                this.entityList.filters.word = value;

            }
        },
        searchPlaceholder() {

            const filterBy = this.entityList.filters.filter_by;

            if(!filterBy) return "Buscar...";

            return `Buscar por ${(filterBy.label || "...").toLowerCase()}`;

        },
        // Identity document type
        isDocumentTypeSearchable() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            return documentType?.is_searchable === true || documentType?.is_searchable === 1;

        },
        documentNumberMinLength() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            if(documentType?.min_length) {

                return parseInt(documentType.min_length);

            }

            return 1;

        },
        documentNumberMaxLength() {

            const documentType = this.forms[this.entity].createUpdate.data.identity_document_type?.data;

            if(documentType?.max_length) {

                return parseInt(documentType.max_length);

            }

            return 1;

        },
        validationRules() {

            const rules = Utils.cloneJson(this.MODULE.validationRules);

            rules.document_number = {
                ...rules.document_number,
                minLength: this.documentNumberMinLength,
                maxLength: this.documentNumberMaxLength,
                custom: (value) => validateOnlyDigits(value, this.MODULE.errorLabels.document_number)
            };

            return systemFormRules('users', rules);

        }
    },
    watch: {
        "forms.users.createUpdate.data.branches": {
            handler() {

                const formData = this.forms[this.entity].createUpdate.data;
                const cashRegisterIds = this.cashRegisters.map(option => Number(option.code));
                const warehouseIds = this.warehouses.map(option => Number(option.code));

                formData.cashRegisters = (formData.cashRegisters || [])
                    .filter(option => cashRegisterIds.includes(Number(option?.code ?? option)));
                formData.warehouses = (formData.warehouses || [])
                    .filter(option => warehouseIds.includes(Number(option?.code ?? option)));

            },
            deep: true
        },
        "forms.users.createUpdate.data.identity_document_type": {
            handler(newValue) {

                const maxLength    = this.documentNumberMaxLength;
                const currentValue = this.forms[this.entity].createUpdate.data.document_number?.toString() || "";

                if(currentValue.length > maxLength) {

                    this.forms[this.entity].createUpdate.data.document_number = currentValue.substring(0, maxLength);

                }

            },
            immediate: false
        }
    }
};
</script>

<style scoped>
</style>
