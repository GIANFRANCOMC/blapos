<template>
    <FgPageHeader v-if="isRestaurant" title="POS restaurante" description="Consulta las mesas y gestiona el servicio por piso y área."/>
    <FgPageHeader v-if="!isRestaurant" title="Servicios en curso" description="Consulta y gestiona las atenciones por sucursal." :inert="Boolean(selectedSession)">
        <template #actions>
            <button v-if="actions.openSession" ref="sessionStartTrigger" type="button" class="fg-button" :disabled="initialLoading || loading || !selectedBranch" @click="openSessionModal()">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                <span>Nueva atención</span>
            </button>
        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" :table="!isRestaurant"/>
        <div v-else>
            <div class="fg-service-page" :class="{'fg-service-page--sessions': !isRestaurant}" :inert="Boolean(selectedSession)">
                <div class="fg-service-toolbar" role="group" aria-label="Filtros de la operación" :class="{'fg-service-toolbar--sessions': !isRestaurant}">
                    <FgField label="Sucursal" class="fg-service-toolbar__field">
                        <FgSelect ref="cursorQuery"
                            v-model="selectedBranch"
                            :options="branchOptions"
                            :clearable="false"
                            :searchable="true"
                            :disabled="loading"
                            @option:selected="handleBranchChange"/>
                    </FgField>
                    <FgField v-if="!isRestaurant" label="Estado de la atención" class="fg-service-toolbar__field">
                        <FgSelect
                            v-model="selectedStatus"
                            :options="statusOptions"
                            :clearable="false"
                            :searchable="false"
                            :disabled="loading || !selectedBranch"
                            @option:selected="getSessions()"/>
                    </FgField>
                </div>

                <FgListLoading label="Cargando las mesas…" v-if="isRestaurant && loading"/>
                <p v-if="isRestaurant && boardError" class="fg-help" role="status">
                    {{ boardError }}
                    <button v-if="!boardAccessDenied" type="button" class="fg-button fg-button--secondary" :disabled="loading || boardRefreshing" @click="getBoard({silent: true})">Reintentar</button>
                </p>

                <template v-if="isRestaurant && !loading">
                    <template v-if="floors.length">
                        <div ref="floorNav" class="fg-service-floor-nav" role="group" aria-label="Pisos de la sucursal">
                            <div
                                v-for="floor in floors"
                                :key="floor.id"
                                class="fg-service-floor-nav__group">
                                <button
                                    type="button"
                                    class="fg-service-floor-nav__item"
                                    :class="{'is-active': selectedFloor?.id === floor.id}"
                                    :aria-pressed="selectedFloor?.id === floor.id"
                                    @click="selectFloor(floor)">
                                    <span>{{ floor.name }}</span>
                                    <small>{{ floor.stations_count || 0 }}</small>
                                </button>
                            </div>
                        </div>

                        <div v-if="(selectedFloor && !boardError) || areas.length || stations.length" class="fg-service-floor-scope">
                            <FgField v-if="areas.length" label="Área" class="fg-service-floor-scope__field" v-slot="{id}">
                                <div class="fg-field__control">
                                    <select :id="id" ref="areaFilter" v-model="selectedArea" class="fg-input">
                                        <option value="">Todo el piso</option>
                                        <option v-for="area in areas" :key="area.id" :value="String(area.id)">{{ area.name }}</option>
                                        <option v-if="unassignedStations.length" value="unassigned">Sin área</option>
                                    </select>
                                </div>
                            </FgField>
                            <p class="fg-service-floor-scope__summary fg-help" role="status">
                                <strong>{{ visibleStations.length === 1 ? '1 mesa' : `${visibleStations.length} mesas` }}</strong>
                                <span>Capacidad total {{ restaurantCapacityLabel(visibleCapacity) || '0 personas' }}</span>
                            </p>
                        </div>

                        <div class="fg-service-floor-meta" :class="{'fg-service-floor-meta--plan': showMobileFloorPlan}">
                            <div class="fg-service-legend" aria-label="Leyenda de disponibilidad">
                                <span><i class="is-available" aria-hidden="true"></i> Disponibles {{ stationCounts.available }}</span>
                                <span><i class="is-pending" aria-hidden="true"></i> Pendientes {{ stationCounts.pending }}</span>
                                <span><i class="is-progress" aria-hidden="true"></i> En atención {{ stationCounts.progress }}</span>
                            </div>
                            <button v-if="visibleStations.length" type="button" class="fg-button fg-button--secondary fg-service-floor-toggle" :aria-pressed="showMobileFloorPlan" @click="showMobileFloorPlan = !showMobileFloorPlan">
                                {{ showMobileFloorPlan ? "Ver lista" : "Ver plano" }}
                            </button>
                        </div>

                        <FgEmptyState v-if="areas.length && selectedArea && !visibleStations.length" illustration="locations"
                            title="Esta área aún no tiene mesas" description="Asigna mesas al área desde Sucursales."/>
                        <RestaurantFloorPlan v-else :tables="visibleStations" :floor="selectedFloor" :show-plan="showMobileFloorPlan" :table-class="stationClass"
                            :label="selectedArea ? 'Mesas del área seleccionada' : 'Mesas del piso'">
                            <template #table="{table: station}">
                                <button type="button" class="fg-service-map-station__body" :disabled="!station.active_session && !actions.openSession" @click="station.active_session ? selectSession(station.active_session, $event) : openSessionModal(station)">
                                    <strong>{{ station.name }}</strong>
                                    <small class="fg-service-map-station__capacity">{{ restaurantCapacityLabel(station.capacity) }}</small>
                                    <span class="fg-badge" :class="station.active_session ? (station.active_session.status === 'in_progress' ? 'fg-service-badge--progress' : 'fg-badge--warning') : 'fg-badge--success'">
                                        {{ station.active_session ? (station.active_session.status === "in_progress" ? "En atención" : "Pendiente") : "Disponible" }}
                                    </span>
                                    <small v-if="station.active_session">{{ elapsedLabel(station.active_session) }}</small>
                                </button>
                            </template>
                        </RestaurantFloorPlan>
                    </template>
                    <FgEmptyState v-else-if="!boardError" illustration="locations"
                        :title="selectedBranch ? 'Esta sucursal aún no tiene pisos disponibles' : 'No hay sucursales disponibles para el POS'"
                        :description="selectedBranch ? 'Los pisos y las mesas se configuran desde Sucursales.' : 'Solicita acceso a una sucursal para consultar sus mesas.'"/>
                </template>

                <template v-if="!isRestaurant">
                    <div v-if="reports" class="fg-service-report-grid" aria-label="Resumen del mes">
                        <article>
                            <span>Atenciones del mes</span>
                            <strong>{{ reports.summary.total_sessions }}</strong>
                            <small>{{ reports.summary.open_sessions }} pendientes o en curso</small>
                        </article>
                        <article>
                            <span>Cumplimiento del plazo</span>
                            <strong>{{ reports.summary.sla_compliance_rate === null ? '—' : `${reports.summary.sla_compliance_rate}%` }}</strong>
                            <small>{{ reports.summary.sla_compliance_rate === null ? 'Sin atenciones con plazo definido' : `${reports.summary.sla_late_sessions} fuera de plazo` }}</small>
                        </article>
                        <article>
                            <span>Tiempo promedio</span>
                            <strong>{{ minutesLabel(reports.summary.average_duration_minutes) }}</strong>
                            <small>{{ reports.summary.completed_sessions }} finalizadas</small>
                        </article>
                        <article>
                            <span>Comisiones estimadas</span>
                            <strong>S/ {{ money(reports.summary.commission_total) }}</strong>
                            <small>Atenciones del mes</small>
                        </article>
                    </div>

                    <section class="fg-service-list" aria-labelledby="fg-service-list-title">
                        <header class="fg-list-heading">
                            <h2 id="fg-service-list-title" class="fg-section-title">Atenciones registradas</h2>
                            <ListOrderSelect :model-value="sessionOrder" :options="sessionSortOptions" :disabled="loading || !selectedBranch" @update:modelValue="changeSessionOrder"/>
                        </header>
                        <ResponsiveTable>
                            <table class="fg-service-list__table fg-table fg-record-table" role="table">
                                <colgroup>
                                    <col style="width: 26%;">
                                    <col style="width: 17%;">
                                    <col style="width: 15%;">
                                    <col style="width: 15%;">
                                    <col style="width: 10%;">
                                    <col style="width: 11%;">
                                    <col style="width: 6%;">
                                </colgroup>
                                <thead role="rowgroup">
                                    <tr role="row">
                                        <th role="columnheader" scope="col">Atención</th>
                                        <th role="columnheader" scope="col">Cliente</th>
                                        <th role="columnheader" scope="col">Responsable</th>
                                        <th role="columnheader" scope="col">Inicio</th>
                                        <th role="columnheader" scope="col">Tiempo</th>
                                        <th role="columnheader" scope="col" class="text-center">Estado</th>
                                        <th role="columnheader" scope="col" class="text-center"><span class="visually-hidden">Acciones</span></th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup">
                                    <tr role="row" class="fg-table__state" v-if="loading">
                                        <td role="cell" colspan="7"><FgListLoading label="Consultando atenciones…"/></td>
                                    </tr>
                                    <template v-else-if="sessions.data.length">
                                        <tr role="row" v-for="session in sessions.data" :key="session.id">
                                            <td role="cell" class="fg-record-table__identity">
                                                <span class="fg-copy-value">
                                                    <span class="fg-entity-code">{{ session.reference || '—' }}</span>
                                                    <CopyButton v-if="session.reference" :value="session.reference" label="Número de atención"/>
                                                </span>
                                                <span class="fg-table-note">{{ session.items?.[0]?.name || 'Sin servicio inicial' }}</span>
                                                <span v-if="session.items?.length > 1" class="fg-table-note">+ {{ session.items.length - 1 }} {{ session.items.length === 2 ? 'servicio' : 'servicios' }}</span>
                                            </td>
                                            <td role="cell">
                                                <span class="fg-record-table__label" aria-hidden="true">Cliente</span>
                                                <span class="fg-record-table__value">{{ session.customer?.name || 'Cliente general' }}</span>
                                            </td>
                                            <td role="cell">
                                                <span class="fg-record-table__label" aria-hidden="true">Responsable</span>
                                                <span class="fg-record-table__value">{{ session.assigned_user?.name || 'Sin asignar' }}</span>
                                            </td>
                                            <td role="cell">
                                                <span class="fg-record-table__label" aria-hidden="true">Inicio</span>
                                                <span class="fg-record-table__value">{{ formatDateTime(session.started_at || session.created_at) }}</span>
                                            </td>
                                            <td role="cell">
                                                <span class="fg-record-table__label" aria-hidden="true">Tiempo</span>
                                                <span class="fg-record-table__value">{{ elapsedLabel(session) }}</span>
                                            </td>
                                            <td role="cell" class="fg-record-table__state">
                                                <StatusBadge :status="session.status" :formatted-status="statusLabel(session.status)" :custom-variants="sessionStatusVariants"/>
                                            </td>
                                            <td role="cell" class="fg-record-table__actions">
                                                <TableActionsDropdown :label="`Acciones de ${session.reference}`">
                                                    <li><button type="button" class="fg-menu__item" @click="selectSession(session, $event)">Gestionar atención</button></li>
                                                </TableActionsDropdown>
                                            </td>
                                        </tr>
                                    </template>
                                    <tr role="row" class="fg-table__state" v-else>
                                        <td role="cell" colspan="7">
                                            <FgEmptyState state="error" v-if="sessionsError" title="No se pudieron consultar las atenciones" :description="cursorListError || 'Vuelve a intentar con la sucursal y el estado elegidos.'">
                                                <FgButton tone="secondary" @click="retryListCursor">Volver a intentar</FgButton>
                                                <button v-if="hasListCursor" type="button" class="fg-button fg-button--secondary" @click="resetListCursor">Volver al inicio</button>
                                            </FgEmptyState>
                                            <FgEmptyState illustration="operations" v-else-if="hasListCursor" title="No hay atenciones en esta página" description="Los registros pueden haber cambiado. Vuelve al inicio para continuar."><button type="button" class="fg-button fg-button--secondary" @click="resetListCursor">Volver al inicio</button></FgEmptyState>
                                    <FgEmptyState illustration="search" v-else-if="selectedBranch" title="No hay atenciones con este estado" description="Cambia el estado para consultar otras atenciones de la sucursal."/>
                                            <FgEmptyState illustration="locations" v-else title="No hay sucursales disponibles" description="Solicita acceso a una sucursal para gestionar atenciones."/>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </ResponsiveTable>
                    </section>
                    <Paginator v-if="!sessionsError && (sessions.data?.length || loading)" singular="atención" plural="atenciones" cursor :has-cursor="hasListCursor" :failed="sessionsError" aria-label="Paginación de atenciones" :pagination="sessions" :loading="loading" @clickPage="getSessions"/>
                </template>

            </div>
            <Teleport to="body">
                <div v-if="selectedSession" class="fg-service-detail-backdrop" aria-hidden="true" @click="selectedSession = null"></div>
                <aside v-if="selectedSession" ref="sessionDetail" class="fg-service-detail" role="dialog" aria-modal="true"
                    aria-labelledby="fg-service-detail-title" @keydown="handleDetailKeydown">
                    <header class="fg-service-detail__header">
                        <div class="fg-service-detail__identity">
                            <p class="fg-help">Atención {{ selectedSession.reference }}</p>
                            <h2 id="fg-service-detail-title" class="fg-modal__title">
                                {{ selectedSession.station?.name || selectedSession.items?.[0]?.name || 'Atención de servicio' }}
                            </h2>
                            <p class="fg-help">
                                {{ selectedSession.customer?.name || 'Cliente general' }}
                                <span v-if="selectedSession.assigned_user"> · {{ selectedSession.assigned_user.name }}</span>
                            </p>
                        </div>
                        <button ref="closeSessionDetail" type="button" class="fg-button fg-button--icon" aria-label="Cerrar detalle" @click="selectedSession = null">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </header>

                    <div class="fg-service-detail__content">
                        <dl class="fg-service-detail__metrics" aria-label="Resumen de la atención">
                            <div>
                                <dt>Estado</dt>
                                <dd>
                                    <span v-if="isSessionPaused(selectedSession)" class="fg-badge fg-badge--warning">Pausada</span>
                                    <StatusBadge v-else :status="selectedSession.status" :formatted-status="statusLabel(selectedSession.status)" :custom-variants="sessionStatusVariants"/>
                                </dd>
                            </div>
                            <div><dt>Tiempo</dt><dd>{{ elapsedLabel(selectedSession) }}</dd></div>
                            <div><dt>{{ isRestaurant ? 'Detalles' : 'Servicios' }}</dt><dd>{{ selectedSession.items?.length || 0 }}</dd></div>
                        </dl>

                        <section v-if="canEditSession" class="fg-service-detail__section" aria-labelledby="fg-service-detail-management">
                            <h3 id="fg-service-detail-management">Gestión de la atención</h3>
                            <div class="fg-service-detail__operations">
                                <FgField label="Responsable">
                                    <FgSelect v-model="operationForm.user" :options="userOptions" :clearable="true"
                                        :searchable="true" :disabled="saving" placeholder="Sin asignar"/>
                                </FgField>
                                <FgButton tone="secondary" :disabled="saving || !operationForm.user" @click="reassignSession">Reasignar</FgButton>
                            </div>
                            <div data-validation-field="note">
                                <InputText v-model="operationForm.note" title="Motivo o nota" v-bind="systemFieldAttrs('serviceReassign', 'note')"
                                    :disabled="saving" has-text-bottom :text-bottom-info="operationErrors.note || operationErrors.reason"
                                    help="Para cancelar la atención, indica el motivo."/>
                            </div>
                            <div class="fg-service-detail__quick-actions">
                                <FgButton v-if="!isSessionPaused(selectedSession)" tone="secondary" icon="fa-solid fa-pause" :disabled="saving" @click="pauseSession">Pausar</FgButton>
                                <FgButton v-else tone="secondary" icon="fa-solid fa-play" :disabled="saving" @click="resumeSession">Reanudar</FgButton>
                                <FgButton tone="danger" :disabled="saving || !cancellationReason" @click="cancelSession">Cancelar atención</FgButton>
                            </div>
                        </section>

                        <section class="fg-service-detail__section" aria-labelledby="fg-service-detail-items">
                            <h3 id="fg-service-detail-items">{{ isRestaurant ? 'Detalle de la mesa' : 'Servicios de la atención' }}</h3>
                            <div v-if="canEditSession" class="fg-service-add-item">
                                <FgField :label="isRestaurant ? 'Producto o servicio' : 'Servicio'">
                                    <FgSelect v-model="detailForm.item" :options="itemOptions" :clearable="false" :searchable="true" :filterable="false"
                                        :loading="remoteOptions.items.loading" :disabled="saving"
                                        @open="openOptions('items')" @search="searchOptions('items', $event)"
                                        :placeholder="isRestaurant ? 'Buscar producto o servicio' : 'Buscar servicio'">
                                        <template v-for="slotName in restaurantItemSlots" #[slotName]="option">
                                            <RestaurantItemOption :item="option"/>
                                        </template>
                                    </FgSelect>
                                </FgField>
                                <FgField label="Responsable">
                                    <FgSelect v-model="detailForm.user" :options="userOptions" :clearable="true" :searchable="true"
                                        :disabled="saving" placeholder="Sin asignar"/>
                                </FgField>
                                <FgButton tone="secondary" icon="fa-solid fa-plus" :disabled="saving || !detailForm.item" @click="addSessionItem">Agregar</FgButton>
                            </div>

                            <ul v-if="selectedSession.items?.length" class="fg-service-detail__items" role="list">
                                <li v-for="item in selectedSession.items" :key="item.id">
                                    <div class="fg-service-detail__item-copy">
                                        <div class="fg-service-detail__item-heading">
                                            <div v-if="isRestaurant" class="fg-restaurant-item-cover">
                                                <CatalogImage :src="item.item?.image_urls?.[0]" :kind="item.item?.is_dish ? 'recipe' : item.item_type"/>
                                            </div>
                                            <div>
                                                <strong>{{ item.name }}</strong>
                                                <small v-if="isRestaurant">{{ Number(item.quantity || 1) }} × {{ item.item?.currency?.sign || 'S/' }} {{ money(item.unit_price) }}</small>
                                                <small>{{ item.assigned_user?.name || 'Sin responsable' }} · {{ elapsedLabel(item) }}</small>
                                            </div>
                                        </div>
                                        <details v-if="isRestaurant && item.item?.image_urls?.length > 1" class="fg-restaurant-item-gallery">
                                            <summary :aria-label="`Ver imágenes de ${item.name}`">Ver imágenes</summary>
                                            <CatalogImageGallery :urls="item.item.image_urls" :name="item.name" :kind="item.item.is_dish ? 'recipe' : item.item_type"/>
                                        </details>
                                    </div>
                                    <div class="fg-service-detail__item-actions">
                                        <span v-if="isRestaurant && selectedSession.status !== 'canceled'" class="fg-badge" :class="preparationStatusClass(item.preparation_status)">
                                            {{ preparationStatusLabel(item.preparation_status) }}
                                        </span>
                                        <StatusBadge v-else :status="item.status" :formatted-status="itemStatusLabel(item.status)" :custom-variants="sessionStatusVariants"/>
                                        <FgButton v-if="isRestaurant && canEditSession && actions.preparation && nextPreparationAction(item)" tone="secondary" :disabled="saving"
                                            @click="changePreparationStatus(item, nextPreparationAction(item).status)">
                                            {{ nextPreparationAction(item).label }}
                                        </FgButton>
                                        <FgButton v-if="item.status === 'pending' && canEditSession" tone="secondary" :disabled="saving"
                                            @click="changeItemStatus(item, 'start')">Iniciar</FgButton>
                                        <FgButton v-else-if="item.status === 'in_progress' && canEditSession" tone="secondary" :disabled="saving"
                                            @click="changeItemStatus(item, 'complete')">Finalizar</FgButton>
                                    </div>
                                </li>
                            </ul>
                            <FgEmptyState v-else illustration="catalog" :title="isRestaurant ? 'Aún no hay platillos en el pedido' : 'Aún no hay servicios en esta atención'"/>
                        </section>

                        <section v-if="selectedSession.events?.length" class="fg-service-timeline" aria-labelledby="fg-service-detail-history">
                            <h3 id="fg-service-detail-history">Línea de tiempo</h3>
                            <ol>
                                <li v-for="event in selectedSession.events" :key="event.id">
                                    <strong>{{ eventLabel(event) }}</strong>
                                    <small>
                                        <time :datetime="event.occurred_at">{{ formatDateTime(event.occurred_at) }}</time>
                                        <template v-if="event.user"> · {{ event.user.name }}</template>
                                    </small>
                                    <p v-if="event.note">{{ event.note }}</p>
                                </li>
                            </ol>
                        </section>
                    </div>

                    <footer v-if="canCheckoutSession || canEditSession" class="fg-service-detail__footer">
                        <FgButton v-if="canEditSession && selectedSession.status === 'in_progress'" :tone="selectedSession.items?.length ? 'secondary' : 'primary'" :disabled="saving"
                            @click="changeSessionStatus('complete')">Finalizar sin venta</FgButton>
                        <FgButton v-if="canCheckoutSession" :tone="selectedSession.status === 'pending' ? 'secondary' : 'primary'"
                            icon="fa-solid fa-cash-register" :disabled="saving" @click="goToPos">Cobrar en POS</FgButton>
                        <FgButton v-if="canEditSession && selectedSession.status === 'pending'" icon="fa-solid fa-play" :disabled="saving"
                            @click="changeSessionStatus('start')">Iniciar atención</FgButton>
                    </footer>
                </aside>
            </Teleport>

        </div>
    </InitialLoadTransition>
    <FormModal
        modal-id="fgServiceSessionModal"
        :title="isRestaurant ? 'Abrir mesa' : 'Nueva atención'"
        modal-size="modal-lg"
        :modal-class="isRestaurant ? '' : 'fg-entity-modal--tabbed'"
        :submit-disabled="saving || !selectedBranch || !actions.openSession || sessionStationUnavailable"
        :submit-button-text="isRestaurant ? 'Abrir mesa' : 'Crear atención'"
        @hidden="sessionFormVisible = false"
        @submit="saveSession">
        <template #body>
            <AppTabs
                v-if="!isRestaurant"
                v-model="sessionFormTab"
                :tabs="sessionFormTabs"
                id-prefix="service-session"
                controls-prefix="service-session"
                variant="descriptive"
                label="Secciones de la atención"/>
            <section
                v-show="isRestaurant || sessionFormTab === 'attention'"
                :id="isRestaurant ? undefined : 'service-session-tab-attention'"
                :aria-labelledby="isRestaurant ? undefined : 'service-session-tab-trigger-attention'"
                :role="isRestaurant ? undefined : 'tabpanel'"
                class="fg-stack">
                <div class="row g-3">
                        <div v-if="sessionForm.station" class="col-12">
                            <div class="fg-service-selected-station">
                                <i class="fa-solid fa-utensils" aria-hidden="true"></i>
                                <span>
                                    <small>Mesa</small>
                                    <strong>{{ sessionForm.station.name }}</strong>
                                    <small v-if="sessionForm.station.capacity">{{ restaurantCapacityLabel(sessionForm.station.capacity) }}</small>
                                </span>
                            </div>
                            <p v-if="sessionStationUnavailable" class="fg-help" role="alert">Esta mesa ya no está disponible. Cierra el formulario y selecciona otra mesa.</p>
                        </div>
                        <FgField class="col-md-6" label="Cliente">
                            <FgSelect v-model="sessionForm.customer" :options="customerOptions" :clearable="true" :searchable="true" :filterable="false" :loading="remoteOptions.customers.loading" @open="openOptions('customers')" @search="searchOptions('customers', $event)" placeholder="Cliente general"/>
                        </FgField>
                        <FgField class="col-md-6" label="Responsable">
                            <FgSelect v-model="sessionForm.user" :options="userOptions" :clearable="true" :searchable="true" placeholder="Sin asignar"/>
                        </FgField>
                        <FgField :class="sessionForm.item ? 'col-md-8' : 'col-12'" :label="isRestaurant ? 'Primer producto o servicio' : 'Servicio inicial'">
                            <FgSelect v-model="sessionForm.item" :options="itemOptions" :clearable="true" :searchable="true" :filterable="false" :loading="remoteOptions.items.loading" @open="openOptions('items')" @search="searchOptions('items', $event)" placeholder="Opcional · puedes agregarlo después">
                                <template v-for="slotName in restaurantItemSlots" #[slotName]="option">
                                    <RestaurantItemOption :item="option"/>
                                </template>
                            </FgSelect>
                        </FgField>
                        <div v-if="sessionForm.item" class="col-md-4" data-validation-field="quantity">
                            <InputNumber v-model="sessionForm.quantity" title="Cantidad" :min-value="quantityStep" has-text-bottom :text-bottom-info="sessionErrors.quantity"/>
                        </div>
                        <div class="col-12">
                            <label class="fg-check" for="startServiceImmediately">
                                <input id="startServiceImmediately" v-model="sessionForm.startImmediately"  type="checkbox" role="switch">
                                <span>
                                    <strong>Iniciar ahora</strong>
                                    <small>Comienza a medir el tiempo desde que confirmes la atención.</small>
                                </span>
                            </label>
                        </div>
                </div>
            </section>
            <section
                v-if="!isRestaurant"
                v-show="sessionFormTab === 'schedule'"
                id="service-session-tab-schedule"
                aria-labelledby="service-session-tab-trigger-schedule"
                class="fg-stack"
                role="tabpanel">
                <div class="row g-3">
                    <FgField class="col-md-6" label="Fecha programada" data-validation-field="scheduled_at" :error="sessionErrors.scheduled_at" v-slot="{id, describedBy}">
                        <div class="fg-field__control">
                            <LocalizedDateField :id="id" v-model="sessionForm.scheduledAt" type="datetime-local" class="fg-input" :aria-describedby="describedBy" :aria-invalid="sessionErrors.scheduled_at?.length ? 'true' : undefined"/>
                        </div>
                    </FgField>
                    <FgField class="col-md-6" label="Fin esperado" data-validation-field="expected_end_at" :error="sessionErrors.expected_end_at" v-slot="{id, describedBy}">
                        <div class="fg-field__control">
                            <LocalizedDateField :id="id" v-model="sessionForm.expectedEndAt" type="datetime-local" class="fg-input"
                                :min="systemFieldAttrs('serviceOpen', 'expected_end_at', {values: {scheduled_at: sessionForm.scheduledAt}}).min"
                                :aria-describedby="describedBy" :aria-invalid="sessionErrors.expected_end_at?.length ? 'true' : undefined"/>
                        </div>
                    </FgField>
                    <div class="col-md-6" data-validation-field="tolerance_minutes">
                        <InputNumber v-model="sessionForm.toleranceMinutes" title="Tolerancia (min)" :decimals="0" :hasDiv="true"
                            v-bind="systemFieldAttrs('serviceOpen', 'tolerance_minutes')" has-text-bottom :text-bottom-info="sessionErrors.tolerance_minutes"/>
                    </div>
                    <div class="col-md-6" data-validation-field="queue_code">
                        <InputText v-model="sessionForm.queueCode" title="Código de turno" v-bind="systemFieldAttrs('serviceOpen', 'queue_code')"
                            has-text-bottom :text-bottom-info="sessionErrors.queue_code"/>
                    </div>
                </div>
            </section>
        </template>
    </FormModal>
</template>

<script>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {emptyCursorPagination, cursorRequest} from "@System/Helpers/CursorPagination.js";
import {navbarItem} from "@System/Layout/Menu.js";
import {createOptionSearch} from "@/Shared/Options.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";
import {restaurantCapacityLabel} from "@/Shared/restaurantLayout.js";
import AppTabs from "@/Shared/AppTabs.vue";
import CopyButton from "@System/Components/CopyButton.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import RestaurantFloorPlan from "@System/Components/RestaurantFloorPlan.vue";
import CatalogImage from "@System/Components/Catalogs/CatalogImage.vue";
import CatalogImageGallery from "@System/Components/Catalogs/CatalogImageGallery.vue";
import RestaurantItemOption from "./RestaurantItemOption.vue";
import {createRestaurantBoardSync, restaurantStationMetadata} from "./restaurantBoardSync.js";

const SESSION_FORM_TABS = [
    {id: "attention", label: "ATENCIÓN", description: "Cliente y servicio", icon: "fa-solid fa-clipboard-list"},
    {id: "schedule", label: "PROGRAMACIÓN", description: "Fechas y turno", icon: "fa-solid fa-calendar-days"}
];

const SESSION_STATUS_VARIANTS = {pending: "warning", in_progress: "primary", completed: "success", canceled: "danger"};

export default {
    mixins: [LatestListRequestMixin, InitialPageMixin, createOptionSearch("customers", "items")],
    components: {LocalizedDateField, AppTabs, CopyButton, FgButton, FgField, FormModal, ListOrderSelect, StatusBadge, TableActionsDropdown, RestaurantFloorPlan, CatalogImage, CatalogImageGallery, RestaurantItemOption},
    data() {
        const isRestaurant = window.location.pathname.includes("/restaurant");

        return {
            cursorListLink: null,
            cursorListError: "",
            sessionAppliedFilters: null,
            isRestaurant,
            optionOrigin: isRestaurant ? "restaurant" : "service-sessions",
            config: Requests.config({entity: "service_operations"}),
            options: {
                branches: [],
                users: [],
                customers: {records: []},
                items: {records: []},
                sessionStatuses: []
            },
            selectedBranch: null,
            selectedStatus: null,
            sessionOrder: "desc",
            sessionSortOptions: [
                {code: "desc", label: "Últimas registradas"},
                {code: "asc", label: "Primeras registradas"}
            ],
            floors: [],
            selectedFloor: null,
            areas: [],
            selectedArea: "",
            stations: [],
            sessions: emptyCursorPagination(),
            reports: null,
            selectedSession: null,
            actions: {openSession: false, operate: false, preparation: false, checkout: false},
            sessionFormVisible: false,
            sessionErrors: {},
            operationErrors: {},
            showMobileFloorPlan: false,
            sessionFormTab: SESSION_FORM_TABS[0].id,
            loading: false,
            boardRequestSequence: 0,
            boardRevision: 0,
            boardRefreshing: false,
            boardError: "",
            boardAccessDenied: false,
            restaurantDisposed: false,
            sessionStationUnavailable: false,
            sessionsRequestSequence: 0,
            sessionsError: false,
            detailRequestSequence: 0,
            reportsRequestSequence: 0,
            saving: false,
            now: Date.now(),
            timer: null,
            sessionForm: {
                station: null,
                customer: null,
                user: null,
                item: null,
                quantity: 1,
                startImmediately: true,
                scheduledAt: "",
                expectedEndAt: "",
                toleranceMinutes: 0,
                queueCode: ""
            },
            detailForm: {item: null, user: null},
            operationForm: {user: null, note: ""}
        };
    },
    watch: {
        selectedSession(current, previous) {
            if(current && !previous) {
                this.$nextTick(() => this.$refs.closeSessionDetail?.focus());
            } else if(!current && previous) {
                this.$nextTick(() => {
                    const trigger = this.detailTrigger?.isConnected ? this.detailTrigger
                        : this.$refs.sessionStartTrigger || this.$refs.areaFilter || this.$refs.floorNav?.querySelector('[aria-pressed="true"]');
                    trigger?.focus();
                });
            }
        }
    },
    computed: {
        hasListCursor() { return Boolean(cursorRequest("", this.cursorListLink).data.cursor); },
        cancellationReason() {
            return String(this.operationForm.note || "").trim();
        },
        canEditSession() {
            return this.actions.operate && ["pending", "in_progress"].includes(this.selectedSession?.status);
        },
        canCheckoutSession() {
            return this.actions.checkout && this.selectedSession?.items?.length > 0 && ["pending", "in_progress"].includes(this.selectedSession?.status);
        },
        unassignedStations() {
            return this.stations.filter(station => station.service_floor_area_id == null);
        },
        visibleStations() {
            if(!this.selectedArea) return this.stations;
            if(this.selectedArea === "unassigned") return this.unassignedStations;
            return this.stations.filter(station => String(station.service_floor_area_id) === this.selectedArea);
        },
        visibleCapacity() {
            return this.visibleStations.reduce((capacity, station) => capacity + (Number(station.capacity) || 0), 0);
        },
        stationCounts() {
            const counts = {available: 0, pending: 0, progress: 0};
            this.visibleStations.forEach(station => counts[this.stationClass(station).slice(3)]++);
            return counts;
        },
        quantityStep() {
            return Utils.decimalStep();
        },
        sessionFormTabs() {
            return SESSION_FORM_TABS;
        },
        sessionStatusVariants() {
            return SESSION_STATUS_VARIANTS;
        },
        branchOptions() {
            return this.options.branches.map(record => ({...record, label: record.name}));
        },
        userOptions() {
            return this.options.users.map(record => ({...record, label: record.name}));
        },
        customerOptions() {
            return this.options.customers.records.map(record => ({...record, label: record.name}));
        },
        itemOptions() {
            return this.options.items.records.map(record => ({
                ...record,
                label: `${record.name} · S/ ${this.money(record.price)}`
            }));
        },
        restaurantItemSlots() {
            return this.isRestaurant ? ["option", "selected-option"] : [];
        },
        statusOptions() {
            return [
                {code: "open", label: "Pendientes y en curso"},
                ...this.options.sessionStatuses
            ];
        }
    },
    async mounted() {
        navbarItem("menu-parent-operations", {addClass: "open"});
        navbarItem(this.isRestaurant ? "menu-restaurant-pos" : "menu-service-sessions", {addClass: "active"});
        this.timer = window.setInterval(() => { this.now = Date.now(); }, 30000);
        const initialized = await this.loadInitialParams(() => this.initParams());
        if(initialized && !this.restaurantDisposed) {
            await this.refresh();
            if(this.isRestaurant && !this.boardAccessDenied && !this.restaurantDisposed) {
                this.boardSync = createRestaurantBoardSync({
                    refresh: () => this.getBoard({silent: true}),
                    canRefresh: () => Boolean(this.selectedBranch) && !this.loading && !this.saving && !this.boardRefreshing && !this.boardAccessDenied
                });
                this.boardSync.start();
            }
            this.$nextTick(() => {
                this.openOptions("customers");
                this.openOptions("items");
            });
        }
    },
    beforeUnmount() {
        this.restaurantDisposed = true;
        window.clearInterval(this.timer);
        this.boardSync?.stop();
        this.boardRequestSequence++;
        this.detailRequestSequence++;
    },
    methods: {
        systemFieldAttrs,
        restaurantCapacityLabel,
        handleDetailKeydown(event) {
            if(event.defaultPrevented) return;

            if(event.key === "Escape") {
                if(this.$refs.sessionDetail.querySelector(".vs--open")) return;
                event.preventDefault();
                this.selectedSession = null;
                return;
            }
            if(event.key !== "Tab") return;

            const focusable = [...this.$refs.sessionDetail.querySelectorAll("button:not(:disabled), input:not(:disabled), summary, [href], [tabindex=\"0\"]")]
                .filter(element => element.tabIndex >= 0 && element.getClientRects().length);
            const endpoint = event.shiftKey ? focusable[0] : focusable.at(-1);
            if(endpoint !== document.activeElement) return;

            event.preventDefault();
            (event.shiftKey ? focusable.at(-1) : focusable[0])?.focus();
        },
        async initParams() {
            this.loading = true;
            const result = await Requests.get({
                route: this.config.routes.initParams,
                data: {page: this.isRestaurant ? "restaurant" : "services"}
            });
            this.loading = false;

            if(!Requests.valid({result})) {
                this.notify(result, "No fue posible cargar la operación.");
                return;
            }

            this.options = {...result.data.config, customers: {records: []}, items: {records: []}};
            this.applyOperationalActions(result.data.config.actions);
            const returnContext = new URLSearchParams(window.location.search);
            const requestedBranch = this.branchOptions.find(branch => branch.id === Number(returnContext.get("branch_id")));
            this.selectedBranch = requestedBranch || this.branchOptions[0] || null;
            const requestedFloorId = Number(returnContext.get("service_floor_id"));
            if(this.isRestaurant && requestedBranch && Number.isSafeInteger(requestedFloorId) && requestedFloorId > 0) {
                this.selectedFloor = {id: requestedFloorId};
                const requestedAreaId = Number(returnContext.get("service_floor_area_id"));
                if(Number.isSafeInteger(requestedAreaId) && requestedAreaId > 0) this.selectedArea = String(requestedAreaId);
            }
            this.selectedStatus = this.statusOptions[0] || null;
            return true;
        },
        async refresh() {
            if(!this.selectedBranch) return;
            if(this.isRestaurant) {
                await this.getBoard();
                return;
            }

            await Promise.all([this.getSessions(), this.getReports()]);
        },
        async handleBranchChange() {
            this.boardRequestSequence++;
            this.detailRequestSequence++;
            this.sessionsRequestSequence++;
            this.entityListRequest?.cancel();
            this.selectedSession = null;
            this.selectedFloor = null;
            this.floors = [];
            this.areas = [];
            this.selectedArea = "";
            this.stations = [];
            this.sessionForm.station = null;
            this.sessionStationUnavailable = false;
            this.reports = null;
            this.sessions = emptyCursorPagination();
            this.sessionAppliedFilters = null;
            this.cursorListLink = null;
            this.cursorListError = "";
            this.sessionsError = false;
            if(!this.selectedBranch) this.loading = false;
            await this.refresh();
        },
        async getBoard({silent = false} = {}) {
            if(this.restaurantDisposed || !this.selectedBranch || this.boardAccessDenied || (silent && (this.boardRefreshing || this.loading || this.saving))) return;
            const sequence = ++this.boardRequestSequence;
            const branchId = this.selectedBranch.id;
            const floorId = this.selectedFloor?.id || null;
            const current = () => sequence === this.boardRequestSequence && this.selectedBranch?.id === branchId && (this.selectedFloor?.id || null) === floorId;
            if(!silent) this.loading = true;
            this.boardRefreshing = true;
            try {
                const result = await Requests.get({
                    route: this.config.routes.board,
                    data: {
                        branch_id: branchId,
                        service_floor_id: floorId
                    }
                });
                if(!current()) return;
                if(!Requests.valid({result})) {
                    if([401, 403].includes(result?.code)) {
                        this.boardAccessDenied = true;
                        this.boardSync?.stop();
                        this.floors = [];
                        this.selectedFloor = null;
                        this.areas = [];
                        this.selectedArea = "";
                        this.stations = [];
                        this.selectedSession = null;
                        this.detailRequestSequence++;
                        this.sessionForm.station = null;
                        this.sessionStationUnavailable = true;
                        Alerts.modals({type: "hide", id: "fgServiceSessionModal"});
                        this.boardError = "Tu acceso a las mesas ha cambiado. Vuelve a ingresar para consultar tus permisos.";
                    } else {
                        this.boardError = "No se pudieron actualizar las mesas. Se conserva la última información disponible.";
                    }
                    return;
                }

                const data = result.data.data;
                this.applyOperationalActions(data.actions);
                this.boardError = "";
                this.floors = data.floors || [];
                this.selectedFloor = this.floors.find(floor => floor.id === data.selected_floor_id) || null;
                this.areas = (data.areas || []).filter(area => area.status === "active" && area.service_floor_id === this.selectedFloor?.id);
                this.stations = data.stations || [];
                if(this.selectedArea && (floorId !== this.selectedFloor?.id || !this.areas.length || (
                    this.selectedArea === "unassigned" ? !this.unassignedStations.length : !this.areas.some(area => String(area.id) === this.selectedArea)
                ))) this.selectedArea = "";
                this.boardRevision++;
                this.syncStationMetadata();
            } catch(error) {
                if(current()) this.boardError = "No se pudieron actualizar las mesas. Se conserva la última información disponible.";
            } finally {
                if(sequence === this.boardRequestSequence) {
                    this.loading = false;
                    this.boardRefreshing = false;
                }
            }
        },
        syncStationMetadata() {
            const selectedStation = this.stations.find(station => station.id === this.selectedSession?.station?.id);
            if(selectedStation) this.selectedSession.station = {...this.selectedSession.station, ...restaurantStationMetadata(selectedStation)};
            if(this.sessionForm.station) {
                const formStation = this.stations.find(station => station.id === this.sessionForm.station.id);
                this.sessionStationUnavailable = !this.actions.openSession || !formStation || Boolean(formStation.active_session);
                if(formStation) this.sessionForm.station = {...this.sessionForm.station, ...restaurantStationMetadata(formStation)};
            }
        },
        applyOperationalActions(actions = {}) {
            const next = Object.fromEntries(["openSession", "operate", "preparation", "checkout"].map(key => [key, actions?.[key] === true]));
            const losesAction = Object.keys(next).some(key => this.actions[key] && !next[key]);
            const focusedElement = losesAction && this.$refs.sessionDetail?.contains(document.activeElement) ? document.activeElement : null;
            this.actions = next;
            if(focusedElement) this.$nextTick(() => {
                if(this.selectedSession && !focusedElement.isConnected) this.$refs.closeSessionDetail?.focus();
            });
            if(this.sessionFormVisible && !this.actions.openSession) {
                this.sessionStationUnavailable = true;
                Alerts.modals({type: "hide", id: "fgServiceSessionModal"});
            }
        },
        async selectFloor(floor) {
            if(floor.id !== this.selectedFloor?.id) this.selectedArea = "";
            this.selectedFloor = floor;
            this.areas = [];
            this.stations = [];
            this.detailRequestSequence++;
            this.selectedSession = null;
            await this.getBoard();
        },
        changeSessionOrder(direction) {
            if(this.loading || !this.selectedBranch || this.sessionOrder === direction) return;
            this.sessionOrder = direction;
            return this.getSessions();
        },
        async getSessions(url = null) {
            url = typeof url === "object" ? url?.url : url;
            if(!this.selectedBranch) return;
            const sequence = ++this.sessionsRequestSequence;
            if(!url) this.sessionAppliedFilters = {branch_id: this.selectedBranch.id, status: this.selectedStatus?.code, session_type: "catalog_service"};
            const ticket = this.beginEntityListRequest();
            this.cursorListLink = url || null;
            this.cursorListError = "";
            this.loading = true;
            this.sessionsError = false;
            this.sessions = emptyCursorPagination();
            try {
                const request = cursorRequest(this.config.routes.sessions, this.cursorListLink, {...this.sessionAppliedFilters, sort_direction: this.sessionOrder, pagination: "cursor", per_page: 10});
                const result = await Requests.get({...request, signal: ticket.signal});
                if(!ticket.current() || sequence !== this.sessionsRequestSequence) return;
                const page = result?.data?.data;
                if(result?.bool && result.data?.bool !== false && page?.pagination_type === "cursor" && Array.isArray(page.data)) {
                    this.sessions = page;
                }else {
                    this.sessionsError = true;
                    this.cursorListError = result?.code === 422 ? "La página dejó de estar disponible. Vuelve al inicio para continuar." : "Vuelve a intentar con los filtros aplicados.";
                }
            }catch(error) {
                if(!ticket.current() || sequence !== this.sessionsRequestSequence) return;
                this.sessionsError = true;
                this.cursorListError = "Revisa tu conexión y vuelve a intentar la consulta.";
            }finally {
                if(!ticket.current() || sequence !== this.sessionsRequestSequence) return;
                this.loading = false;
                this.entityListRequest.finish(ticket);
            }
        },
        async retryListCursor() {
            await this.getSessions(this.cursorListLink);
            this.$refs.cursorQuery?.focus();
        },
        async resetListCursor() {
            await this.getSessions();
            this.$refs.cursorQuery?.focus();
        },
        async getReports() {
            if(this.isRestaurant || !this.selectedBranch) return;

            const sequence = ++this.reportsRequestSequence;
            this.reports = null;
            const result = await Requests.get({
                route: this.config.routes.reports,
                data: {
                    branch_id: this.selectedBranch.id,
                    session_type: "catalog_service"
                }
            });

            if(sequence !== this.reportsRequestSequence) return;

            if(Requests.valid({result})) {
                this.reports = result.data.data;
            }
        },
        openSessionModal(station = null) {
            if(!this.actions.openSession || this.boardAccessDenied) return;
            this.sessionFormVisible = true;
            this.sessionErrors = {};
            this.sessionStationUnavailable = false;
            this.sessionFormTab = SESSION_FORM_TABS[0].id;
            this.sessionForm = {
                station,
                customer: null,
                user: null,
                item: null,
                quantity: 1,
                startImmediately: true,
                scheduledAt: "",
                expectedEndAt: "",
                toleranceMinutes: 0,
                queueCode: ""
            };
            Alerts.modals({type: "show", id: "fgServiceSessionModal"});
        },
        async saveSession() {
            if(!this.actions.openSession || this.sessionStationUnavailable || this.boardAccessDenied) return;
            const payload = {
                branch_id: this.selectedBranch.id,
                service_station_id: this.sessionForm.station?.id,
                customer_id: this.sessionForm.customer?.id,
                assigned_user_id: this.sessionForm.user?.id,
                item_id: this.sessionForm.item?.id,
                quantity: this.sessionForm.quantity,
                session_type: this.isRestaurant ? "restaurant" : "catalog_service",
                start_immediately: this.sessionForm.startImmediately,
                scheduled_at: this.sessionForm.scheduledAt || null,
                expected_end_at: this.sessionForm.expectedEndAt || null,
                tolerance_minutes: this.sessionForm.toleranceMinutes || 0,
                queue_code: this.sessionForm.queueCode || null
            };
            this.sessionErrors = systemFormLimitErrors("serviceOpen", payload);
            if(Object.keys(this.sessionErrors).length) return this.presentSessionErrors(this.sessionErrors);
            await this.perform({
                message: this.isRestaurant ? "Abriendo mesa" : "Creando atención",
                request: () => Requests.post({route: this.config.routes.sessions, data: payload}),
                modalId: "fgServiceSessionModal",
                onValidation: errors => this.presentSessionErrors(errors),
                selectResult: true
            });
        },
        presentSessionErrors(errors) {
            this.sessionErrors = errors;
            return presentFormErrors({errors, modalId: "fgServiceSessionModal"});
        },
        presentOperationErrors(errors) {
            this.operationErrors = errors;
            return presentFormErrors({errors, root: this.$refs.sessionDetail, aliases: {reason: "note"}});
        },
        validateOperation(form, payload) {
            this.operationErrors = systemFormLimitErrors(form, payload);
            if(!Object.keys(this.operationErrors).length) return true;
            void this.presentOperationErrors(this.operationErrors);
            return false;
        },
        async selectSession(session, event = null) {
            const trigger = event?.currentTarget;
            const returnTarget = trigger?.closest(".fg-menu")?.querySelector("[data-bs-toggle=dropdown]") || trigger;
            const sequence = ++this.detailRequestSequence;
            const boardRevision = this.boardRevision;
            const result = await Requests.get({route: `${this.config.routes.sessions}/${session.id}`});
            if(sequence !== this.detailRequestSequence) return;
            if(Requests.valid({result})) {
                if(!this.selectedSession) this.detailTrigger = returnTarget || document.activeElement;
                this.selectedSession = result.data.data;
                if(boardRevision !== this.boardRevision) this.syncStationMetadata();
                this.detailForm = {item: null, user: this.userOptions.find(user => user.id === this.selectedSession.assigned_user_id) || null};
                this.operationForm = {
                    user: this.userOptions.find(user => user.id === this.selectedSession.assigned_user_id) || null,
                    note: ""
                };
                this.operationErrors = {};
            } else {
                this.notify(result, "No fue posible abrir el detalle de la atención.");
            }
        },
        async addSessionItem() {
            if(!this.canEditSession) return;
            const sessionId = this.selectedSession.id;
            const saved = await this.perform({
                message: "Agregando detalle",
                request: () => Requests.post({
                    route: `${this.config.routes.sessions}/${sessionId}/items`,
                    data: {
                        item_id: this.detailForm.item?.id,
                        assigned_user_id: this.detailForm.user?.id,
                        quantity: 1,
                        start_immediately: this.selectedSession.status === "in_progress"
                    }
                }),
                sessionId
            });
            if(saved) this.detailForm.item = null;
        },
        async changeSessionStatus(action) {
            if(!this.canEditSession) return;
            const sessionId = this.selectedSession.id;
            await this.perform({
                message: action === "start" ? "Iniciando atención" : "Finalizando atención",
                request: () => Requests.patch({route: `${this.config.routes.sessions}/${sessionId}/${action}`}),
                sessionId
            });
        },
        async changeItemStatus(item, action) {
            if(!this.canEditSession) return;
            await this.perform({
                message: action === "start" ? "Iniciando servicio" : "Finalizando servicio",
                request: () => Requests.patch({route: `${this.config.routes.consult}/items/${item.id}/${action}`}),
                sessionId: this.selectedSession.id
            });
        },
        async changePreparationStatus(item, status) {
            if(!this.canEditSession || !this.actions.preparation) return;
            await this.perform({
                message: "Actualizando preparación",
                request: () => Requests.patch({
                    route: `${this.config.routes.consult}/items/${item.id}/preparation-status`,
                    data: {status}
                }),
                sessionId: this.selectedSession.id
            });
        },
        async reassignSession() {
            if(!this.canEditSession) return;
            const sessionId = this.selectedSession.id;
            const payload = {assigned_user_id: this.operationForm.user?.id, note: this.operationForm.note.trim() || null};
            if(!this.validateOperation("serviceReassign", payload)) return;
            await this.perform({
                message: "Reasignando responsable",
                request: () => Requests.patch({
                    route: `${this.config.routes.sessions}/${sessionId}/reassign`,
                    data: payload
                }),
                sessionId,
                onValidation: errors => this.presentOperationErrors(errors),
                afterSuccess: () => { this.operationForm = {user: null, note: ""}; }
            });
        },
        async pauseSession() {
            if(!this.canEditSession) return;
            const sessionId = this.selectedSession.id;
            const payload = {reason: this.operationForm.note.trim() || null};
            if(!this.validateOperation("servicePause", payload)) return;
            await this.perform({
                message: "Registrando pausa",
                request: () => Requests.post({
                    route: `${this.config.routes.sessions}/${sessionId}/pause`,
                    data: payload
                }),
                sessionId,
                onValidation: errors => this.presentOperationErrors(errors)
            });
        },
        async resumeSession() {
            if(!this.canEditSession) return;
            const sessionId = this.selectedSession.id;
            await this.perform({
                message: "Reanudando atención",
                request: () => Requests.patch({route: `${this.config.routes.sessions}/${sessionId}/resume`}),
                sessionId,
                afterSuccess: () => { this.operationForm.note = ""; }
            });
        },
        async cancelSession() {
            if(!this.canEditSession || !this.cancellationReason) return;
            const sessionId = this.selectedSession.id;
            const payload = {reason: this.cancellationReason};
            if(!this.validateOperation("serviceCancel", payload)) return;
            await this.perform({
                message: "Cancelando atención",
                request: () => Requests.patch({
                    route: `${this.config.routes.sessions}/${sessionId}/cancel`,
                    data: payload
                }),
                sessionId,
                onValidation: errors => this.presentOperationErrors(errors),
                afterSuccess: result => {
                    if(result.data?.data?.id === sessionId && result.data.data.status === "canceled") this.selectedSession = result.data.data;
                    this.operationForm = {user: null, note: ""};
                }
            });
        },
        async perform({message, request, modalId = null, sessionId = null, selectResult = false, afterSuccess = null, onValidation = null}) {
            if(this.saving) return false;

            this.saving = true;
            Alerts.loading?.({message});
            let result;
            try {
                result = await request();
            } catch(error) {
                if(!this.restaurantDisposed) this.notify(null, "No se pudo confirmar la acción. Revisa la atención antes de intentarlo otra vez.");
                return false;
            } finally {
                this.saving = false;
                Alerts.close?.();
                window.Swal?.close?.();
            }
            if(this.restaurantDisposed) return false;

            if(!Requests.valid({result})) {
                if(onValidation && result?.code === 422 && Object.keys(result.errors || {}).length) {
                    await onValidation(result.errors);
                    return false;
                }
                this.notify(result, "No fue posible completar la acción.");
                return false;
            }

            if(modalId) Alerts.modals({type: "hide", id: modalId});
            this.notify(result, "Operación completada correctamente.", "success");
            if(typeof afterSuccess === "function") afterSuccess(result);
            await this.refresh();

            const targetId = sessionId || (selectResult ? result.data.data?.id : null);
            if(targetId) await this.selectSession({id: targetId});

            return true;
        },
        notify(result, fallback, type = "error") {
            const fieldError = Object.values(result?.errors || {}).flat()[0];
            Alerts.toastrs({type, subtitle: fieldError || result?.data?.msg || fallback});
        },
        goToPos() {
            if(!this.canCheckoutSession) return;
            window.location.href = `/sales/pos?service_session_id=${this.selectedSession.id}`;
        },
        stationClass(station) {
            if(!station.active_session) return "is-available";
            return station.active_session.status === "in_progress" ? "is-progress" : "is-pending";
        },
        statusLabel(status) {
            return {pending: "Pendiente", in_progress: "En curso", completed: "Finalizada", canceled: "Cancelada"}[status] || "Estado no identificado";
        },
        itemStatusLabel(status) {
            return status === "canceled" ? "Cancelado" : status === "completed" ? "Finalizado" : this.statusLabel(status);
        },
        preparationStatusLabel(status) {
            return {pending: "Por preparar", preparing: "En preparación", ready: "Listo", delivered: "Entregado"}[status || "pending"] || "Estado no identificado";
        },
        preparationStatusClass(status) {
            return {
                pending: "fg-badge--warning",
                preparing: "fg-service-badge--progress",
                ready: "fg-badge--success",
                delivered: "fg-badge--success"
            }[status || "pending"];
        },
        nextPreparationAction(item) {
            return {
                pending: {status: "preparing", label: "Preparar"},
                preparing: {status: "ready", label: "Marcar listo"},
                ready: {status: "delivered", label: "Entregar"}
            }[item.preparation_status || "pending"] || null;
        },
        isSessionPaused(session) {
            if(!["pending", "in_progress"].includes(session?.status)) return false;
            const latestPauseEvent = session.events
                ?.filter(event => ["paused", "resumed"].includes(event.event_type))
                .sort((left, right) => right.id - left.id)[0];

            return latestPauseEvent?.event_type === "paused";
        },
        eventLabel(event) {
            const labels = {
                opened: "Atención creada",
                started: "Atención iniciada",
                completed: "Atención finalizada",
                canceled: "Atención cancelada",
                reassigned: "Responsable reasignado",
                paused: "Atención pausada",
                resumed: "Atención reanudada",
                item_added: "Detalle agregado",
                item_started: "Detalle iniciado",
                item_completed: "Detalle finalizado",
                preparation_status_changed: `Preparación: ${this.preparationStatusLabel(event.new_status)}`
            };

            return labels[event.event_type] || event.event_type;
        },
        elapsedLabel(record) {
            if(record.status === "canceled" && !record.started_at) return "Sin iniciar";
            if(["completed", "canceled"].includes(record.status)) return this.minutesLabel(record.duration_minutes);
            if(record.status === "pending" && !record.started_at) return "Sin iniciar";

            const start = record.started_at;
            if(!start) return "Sin iniciar";
            return this.minutesLabel(Math.max(0, Math.floor((this.now - new Date(start).getTime()) / 60000)));
        },
        minutesLabel(minutes) {
            const value = Number(minutes || 0);
            const hours = Math.floor(value / 60);
            const remaining = value % 60;
            return hours ? `${hours} h ${remaining} min` : `${remaining} min`;
        },
        formatDateTime(value) {
            return value ? new Intl.DateTimeFormat("es-PE", {dateStyle: "short", timeStyle: "short"}).format(new Date(value)) : "-";
        },
        money(value) {
            return Utils.separatorNumber(value || 0);
        }
    }
};
</script>
