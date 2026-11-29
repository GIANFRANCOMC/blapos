<template>
    <FgPageHeader :title="activeViewMeta.label" :description="activeViewMeta.description">
        <template #actions>
            <button v-if="activeView === 'registers'" type="button" class="fg-button" :disabled="initialLoading || loadErrors.init" @click="openModal('register')">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                <span>Agregar caja</span>
            </button>
            <button v-if="activeView === 'movements'" type="button" class="fg-button" :disabled="!currentSession || loading.registers || loadErrors.registers" @click="openModal('movement')">
                <i class="fa-solid fa-right-left" aria-hidden="true"></i>
                <span>Registrar movimiento</span>
            </button>
            <button v-if="activeView === 'movements'" type="button" class="fg-button fg-button--secondary" :disabled="initialLoading || downloading || loading.movements" @click="downloadMovements">
                <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                <span>{{ downloading ? "Generando reporte…" : "Descargar movimientos" }}</span>
            </button>
        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <CashPageSkeleton v-if="initialLoading" :view="activeView"/>
        <div v-else class="fg-page-content">
            <FgEmptyState v-if="loadErrors.init" title="No se pudo preparar Caja" description="Revisa tu conexión y vuelve a intentar.">
                <button type="button" class="fg-button fg-button--secondary" @click="retryInitialLoad">Reintentar</button>
            </FgEmptyState>
            <section v-else class="fg-cash">
                <p class="fg-operational-scope mb-0">
                    <i class="fa-solid fa-cash-register" aria-hidden="true"></i>
                    <span>{{ activeView === "registers" ? "Cajas de tus sucursales permitidas" : selectedRegister ? selectedRegister.label : "Selecciona una caja para definir el alcance" }}</span>
                </p>
                <p v-if="activeView === 'movements' && !currentSession" class="fg-sales-message" role="status">
                    Para registrar un movimiento, selecciona una caja con una apertura vigente.
                </p>
                <CashFilters
                    v-model:filters="filters" v-model:register-id="registerFilterId"
                    :view="activeView" :registers="registerOptions" :payment-methods="paymentMethodOptions"
                    :statuses="options.statuses" :movement-types="options.movementTypes" :loading="loading[activeView]"
                    @search="searchActiveView" @clear="clearFilters"/>
                <p v-if="activeView !== 'registers'" class="fg-cash__muted mb-0" role="status">
                    {{ appliedFilters.date_from || appliedFilters.date_to ? 'Periodo: ' + (appliedFilters.date_from || 'sin inicio') + ' al ' + (appliedFilters.date_to || 'sin fin') : 'Historial completo de la caja seleccionada' }}.
                    {{ activeView === 'movements' ? 'Las fechas corresponden al movimiento.' : 'Las fechas corresponden a la apertura del turno.' }}
                </p>
                <CashOverview v-if="activeView === 'registers' && !loading.registers && !loadErrors.registers" :registers="registers"/>


                <section v-if="activeView === 'registers'" class="fg-cash__panel">
                    <FgListLoading v-if="loading.registers" label="Buscando cajas…"/>
                    <FgEmptyState v-else-if="loadErrors.registers" title="No se pudieron consultar las cajas" :description="queryError || 'Vuelve a intentar con los filtros aplicados.'">
                        <button type="button" class="fg-button fg-button--secondary" @click="refreshActiveView()">Reintentar</button>
                    </FgEmptyState>
                    <ResponsiveTable v-else-if="visibleRegisters.length" class="fg-sales-table-scroll">
                        <table role="table" class="fg-table fg-record-table mb-0">
                            <thead role="rowgroup" class="fg-table-header-surface">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Caja</th>
                                    <th scope="col" role="columnheader">Sucursal</th>
                                    <th scope="col" role="columnheader">Sesión actual</th>
                                    <th scope="col" role="columnheader" class="text-end">Esperado</th>
                                    <th scope="col" role="columnheader" class="text-center">Estado</th>
                                    <th scope="col" role="columnheader" class="text-center"><span class="visually-hidden">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <tr role="row" v-for="register in visibleRegisters" :key="register.id">
                                    <td role="cell" class="fg-record-table__identity">
                                        <strong>{{ register.name }}</strong>
                                        <span class="fg-cash__muted d-block">{{ register.code }}</span>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Sucursal</span>
                                        <div class="fg-record-table__value">{{ register.branch?.name || 'Sin sucursal' }}</div>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Sesión actual</span>
                                        <div class="fg-record-table__value"><span v-if="register.is_open" class="fg-status fg-status-active">Abierta</span><span v-else class="fg-status fg-status-inactive">Sin apertura</span></div>
                                    </td>
                                    <td role="cell" class="text-end fg-money__value">
                                        <span class="fg-record-table__label" aria-hidden="true">Esperado</span>
                                        <div class="fg-record-table__value">{{ register.is_open ? 'S/ ' + separatorNumber(register.current_amount) : '—' }}</div>
                                    </td>
                                    <td role="cell" class="text-center fg-record-table__state">
                                        <span :class="['fg-badge', register.status === 'active' ? 'fg-status-active' : 'fg-status-inactive']">
                                            {{ register.status === 'active' ? 'Activa' : 'Inactiva' }}
                                        </span>
                                    </td>
                                    <td role="cell" class="text-center fg-record-table__actions">
                                        <button
                                            v-if="register.is_open"
                                            type="button"
                                            class="fg-button fg-button--small fg-button--secondary"
                                            data-bs-toggle="tooltip"
                                            title="Cerrar caja"
                                            :aria-label="'Arqueo y cierre de ' + register.name"
                                            @click="openModal('close', register)">
                                            <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i><span>Arqueo y cierre</span>
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            class="fg-button fg-button--small fg-button--secondary"
                                            :disabled="register.status !== 'active'"
                                            data-bs-toggle="tooltip"
                                            title="Abrir caja"
                                            :aria-label="'Abrir caja ' + register.name"
                                            @click="openModal('open', register)">
                                            <i class="fa-solid fa-door-open" aria-hidden="true"></i><span>Abrir caja</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                    <FgEmptyState v-else :title="hasAppliedFilters ? 'No encontramos cajas' : 'Aún no hay cajas'" :description="hasAppliedFilters ? 'Cambia el nombre, código o sucursal de la búsqueda.' : 'Agrega una caja para registrar su apertura.'"/>
                </section>

                <section v-if="activeView === 'sessions'" class="fg-cash__panel">
                    <FgListLoading v-if="loading.sessions" label="Buscando aperturas y cierres…"/>
                    <FgEmptyState v-else-if="loadErrors.sessions" title="No se pudieron consultar las aperturas y cierres" :description="queryError || 'Vuelve a intentar con los filtros aplicados.'">
                        <button type="button" class="fg-button fg-button--secondary" @click="refreshActiveView()">Reintentar</button>
                    </FgEmptyState>
                    <ResponsiveTable v-else-if="sessions.data?.length" class="fg-sales-table-scroll">
                        <table role="table" class="fg-table fg-record-table mb-0">
                            <thead role="rowgroup" class="fg-table-header-surface">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Caja</th>
                                    <th scope="col" role="columnheader">Apertura</th>
                                    <th scope="col" role="columnheader">Cierre</th>
                                    <th scope="col" role="columnheader" class="text-end">Esperado</th>
                                    <th scope="col" role="columnheader" class="text-end">Contado</th>
                                    <th scope="col" role="columnheader" class="text-end">Diferencia</th>
                                    <th scope="col" role="columnheader" class="text-center">Estado</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <tr role="row" v-for="session in sessions.data" :key="session.id">
                                    <td role="cell" class="fg-record-table__identity">
                                        <strong>{{ session.register?.name }}</strong>
                                        <span class="fg-cash__muted d-block">{{ session.branch?.name }}</span>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Apertura</span>
                                        <div class="fg-record-table__value">{{ formatDateTime(session.opened_at) }}<span class="fg-cash__muted d-block">{{ session.opened_by?.name }}</span></div>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Cierre</span>
                                        <div class="fg-record-table__value">{{ session.closed_at ? formatDateTime(session.closed_at) : 'En curso' }}<span v-if="session.closed_at" class="fg-cash__muted d-block">{{ session.closed_by?.name }}</span></div>
                                    </td>
                                    <td role="cell" class="text-end fg-money__value">
                                        <span class="fg-record-table__label" aria-hidden="true">Esperado</span>
                                        <div class="fg-record-table__value">S/ {{ separatorNumber(session.expected_amount) }}</div>
                                    </td>
                                    <td role="cell" class="text-end fg-money__value">
                                        <span class="fg-record-table__label" aria-hidden="true">Contado</span>
                                        <div class="fg-record-table__value">{{ session.status === 'closed' ? 'S/ ' + separatorNumber(session.counted_amount) : 'Pendiente' }}</div>
                                    </td>
                                    <td role="cell" class="text-end fg-money__value">
                                        <span class="fg-record-table__label" aria-hidden="true">Diferencia</span>
                                        <div class="fg-record-table__value"><span v-if="session.status === 'closed'" :class="differenceClass(session.difference_amount)">S/ {{ separatorNumber(session.difference_amount) }}</span><span v-else>—</span></div>
                                    </td>
                                    <td role="cell" class="text-center fg-record-table__state">
                                        <span :class="['fg-badge', session.status === 'open' ? 'fg-status-active' : 'fg-status-inactive']">
                                            {{ options.statuses.find(status => status.id === session.status)?.label || session.status }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                    <FgEmptyState v-else :title="hasAppliedFilters ? 'No encontramos aperturas y cierres' : 'Aún no hay turnos en esta caja'" :description="hasAppliedFilters ? 'Prueba con otro periodo, método de pago o término de búsqueda.' : 'Las sesiones de caja aparecerán aquí.'"/>
                    <Paginator v-if="!loadErrors.sessions" :links="sessions.links" :pagination="sessions" :loading="loading.sessions" @clickPage="getSessions"/>
                </section>

                <section v-if="activeView === 'summary'" class="fg-cash__panel">
                    <FgListLoading v-if="loading.summary" label="Consultando el resumen de caja…"/>
                    <FgEmptyState v-else-if="loadErrors.summary" title="No se pudo consultar el resumen" :description="queryError || 'Vuelve a intentar con los filtros aplicados.'">
                        <button type="button" class="fg-button fg-button--secondary" @click="getSummary()">Reintentar</button>
                    </FgEmptyState>
                    <FgEmptyState v-else-if="!summary.session_count" title="No hay sesiones para el resumen" description="Selecciona otra caja o revisa la búsqueda."/>
                    <div v-else class="fg-cash-summary">
                        <article class="fg-cash-summary__card">
                            <span>Fondo inicial</span>
                            <strong>S/ {{ separatorNumber(summary.totals.opening) }}</strong>
                        </article>
                        <article class="fg-cash-summary__card">
                            <span>Esperado</span>
                            <strong>S/ {{ separatorNumber(summary.totals.expected) }}</strong>
                        </article>
                        <article class="fg-cash-summary__card">
                            <span>Contado en cierres</span>
                            <strong>S/ {{ separatorNumber(summary.totals.counted) }}</strong>
                        </article>
                        <article class="fg-cash-summary__card">
                            <span>Diferencia de arqueos</span>
                            <strong :class="differenceClass(summary.totals.difference)">S/ {{ separatorNumber(summary.totals.difference) }}</strong>
                        </article>
                    </div>
                    <p v-if="!loading.summary && !loadErrors.summary && summary.session_count" class="fg-cash__muted mt-3">{{ summary.session_count }} turnos incluidos. El contado y la diferencia corresponden solo a turnos cerrados.</p>
                    <div v-if="!loading.summary && !loadErrors.summary && summary.payments.length" class="table-responsive mt-3">
                        <table class="table fg-entity-table mb-0">
                            <thead class="fg-table-header-surface">
                                <tr>
                                    <th>Método de pago</th>
                                    <th class="text-end">Importe</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="payment in summary.payments" :key="payment.payment_method_id || 'opening'">
                                    <td>{{ payment.payment_method?.name || 'Efectivo / apertura' }}</td>
                                    <td class="text-end fw-medium">S/ {{ separatorNumber(payment.amount) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="activeView === 'movements'" class="fg-cash__panel">
                    <FgListLoading v-if="loading.movements" label="Buscando movimientos…"/>
                    <FgEmptyState v-else-if="loadErrors.movements" title="No se pudieron consultar los movimientos" :description="queryError || 'Vuelve a intentar con los filtros aplicados.'">
                        <button type="button" class="fg-button fg-button--secondary" @click="refreshActiveView()">Reintentar</button>
                    </FgEmptyState>
                    <ResponsiveTable v-else-if="movements.data?.length" class="fg-sales-table-scroll">
                        <table role="table" class="fg-table fg-record-table mb-0">
                            <thead role="rowgroup" class="fg-table-header-surface">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Fecha</th>
                                    <th scope="col" role="columnheader">Caja</th>
                                    <th scope="col" role="columnheader">Tipo</th>
                                    <th scope="col" role="columnheader">Método</th>
                                    <th scope="col" role="columnheader">Referencia</th>
                                    <th scope="col" role="columnheader" class="text-end">Importe</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <tr role="row" v-for="movement in movements.data" :key="movement.id">
                                    <td role="cell" class="fg-record-table__identity">{{ formatDateTime(movement.occurred_at) }}</td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Caja</span>
                                        <div class="fg-record-table__value">{{ movement.cash_session?.register?.name || 'Sin caja' }}</div>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Tipo</span>
                                        <div class="fg-record-table__value">{{ movementTypeLabel(movement.movement_type) }}</div>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Método</span>
                                        <div class="fg-record-table__value">{{ movement.payment_method?.name || 'Efectivo / caja' }}</div>
                                    </td>
                                    <td role="cell">
                                        <span class="fg-record-table__label" aria-hidden="true">Referencia</span>
                                        <div class="fg-record-table__value"><strong>{{ movement.reference || "Sin referencia" }}</strong><span v-if="movement.user?.name" class="fg-cash__muted d-block">{{ movement.user.name }}</span></div>
                                    </td>
                                    <td role="cell" class="text-end fg-money__value">
                                        <span class="fg-record-table__label" aria-hidden="true">Importe</span>
                                        <div class="fg-record-table__value">S/ {{ separatorNumber(movement.amount) }}</div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </ResponsiveTable>
                    <FgEmptyState v-else :title="hasAppliedFilters ? 'No encontramos movimientos' : 'Aún no hay movimientos en esta caja'" :description="hasAppliedFilters ? 'Revisa la caja seleccionada y el término de búsqueda.' : 'Los ingresos, salidas y ajustes registrados aparecerán aquí.'"/>
                    <Paginator v-if="!loadErrors.movements" :links="movements.links" :pagination="movements" :loading="loading.movements" @clickPage="getMovements"/>
                </section>
            </section>

        </div>
    </InitialLoadTransition>
    <div class="modal fade fg-modal fg-modal--compact" id="cashRegisterModal" tabindex="-1" aria-labelledby="cashRegisterModalTitle" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashRegisterModalTitle" class="modal-title fg-modal__title">Agregar caja</h2>
                    <button type="button" class="fg-modal-close" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <FgField label="Sucursal" required :error="errors.branch_id">
                        <FgSelect
                            v-model="forms.register.branch"
                            :options="branchOptions"
                            :clearable="false"
                            :searchable="branchOptions.length > 6"
                            placeholder="Seleccione sucursal"/>
                    </FgField>
                    <InputText
                        v-model="forms.register.name"
                        hasDiv
                        title="Nombre de caja"
                        :titleClass="['form-label']"
                        isRequired
                        maxlength="100"
                        hasTextBottom
                        :textBottomInfo="errors.name"
                        placeholder="Ej. Caja mostrador 2"/>
                    <InputText
                        v-model="forms.register.code"
                        hasDiv
                        title="Código interno"
                        :titleClass="['form-label']"
                        maxlength="30"
                        hasTextBottom
                        :textBottomInfo="errors.code"
                        placeholder="Se genera automáticamente si lo dejas vacío"/>
                    <FgField label="Estado" required :error="errors.status">
                        <FgSelect v-model="forms.register.status" :options="statusOptions" :clearable="false" :searchable="false"/>
                    </FgField>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="fg-button" :disabled="saving" @click="submitRegister">
                        {{ saving ? "Agregando caja…" : "Agregar caja" }}
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade fg-modal fg-modal--compact" id="cashOpenModal" tabindex="-1" aria-labelledby="cashOpenModalTitle" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashOpenModalTitle" class="modal-title fg-modal__title">Abrir caja</h2>
                    <button type="button" class="fg-modal-close" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <FgField label="Caja" required :error="errors.cash_register_id">
                        <FgSelect
                            v-model="forms.open.cash_register"
                            :options="registerOptions"
                            :clearable="false"
                            :searchable="false"
                            placeholder="Seleccione una caja"/>
                    </FgField>
                    <InputNumber
                        v-model="forms.open.opening_amount"
                        hasDiv
                        title="Fondo inicial"
                        :titleClass="['form-label']"
                        hasTextBottom
                        :textBottomInfo="errors.opening_amount"/>
                    <InputText
                        v-model="forms.open.observation"
                        hasDiv
                        title="Observación"
                        :titleClass="['form-label']"
                        maxlength="300"/>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="fg-button" :disabled="saving" @click="submitOpen">{{ saving ? "Abriendo caja…" : "Abrir caja" }}</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade fg-modal" id="cashCloseModal" tabindex="-1" aria-labelledby="cashCloseModalTitle" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashCloseModalTitle" class="modal-title fg-modal__title">Cerrar caja</h2>
                    <button type="button" class="fg-modal-close" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <p class="fg-operational-scope mb-0">{{ selectedRegister?.label }}</p>
                    <FgListLoading v-if="preparingClose" label="Preparando arqueo e inventario de esta caja…"/>
                    <FgEmptyState v-else-if="closePreviewError" title="No se pudo preparar el cierre" :description="closePreviewError">
                        <button type="button" class="fg-button fg-button--secondary" @click="prepareClose">Reintentar</button>
                    </FgEmptyState>
                    <template v-else>
                        <div class="fg-cash-close-summary">
                            <span>Esperado</span>
                            <strong>S/ {{ separatorNumber(forms.close.expected_amount) }}</strong>
                        </div>
                        <p class="fg-cash__muted mb-0">Registra lo contado por método. Los campos vacíos se consideran cero. El saldo se vuelve a calcular al confirmar el cierre.</p>
                        <div class="fg-cash-payment-grid">
                            <InputNumber
                                v-for="(payment, index) in forms.close.payments"
                                :key="payment.payment_method_id || 'opening'"
                                v-model="payment.counted_amount"
                                hasDiv
                                :title="payment.label"
                                :help="'Esperado: S/ ' + separatorNumber(payment.expected_amount || 0)"
                                hasTextBottom
                                :textBottomInfo="errors['payments.' + index + '.counted_amount']"
                                :titleClass="['form-label']"
                                xl="6"
                                lg="6"/>
                        </div>
                        <div class="fg-cash-close-summary" aria-live="polite">
                            <span>Contado: S/ {{ separatorNumber(countedCloseAmount) }}</span>
                            <strong :class="differenceClass(closeDifference)">Diferencia: S/ {{ separatorNumber(closeDifference) }}</strong>
                        </div>
                        <section v-if="forms.close.requires_inventory_count" class="fg-cash-inventory-count mt-3">
                            <header class="fg-cash-inventory-count__header">
                                <div>
                                    <strong>Conteo físico de inventario</strong>
                                    <span>Revisa las existencias reales antes de cerrar la caja principal.</span>
                                </div>
                                <button
                                    type="button"
                                    class="fg-button fg-button--small fg-button--secondary"
                                    @click="fillInventoryCountWithSystemStock">
                                    <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                                    <span>Usar saldo sistema</span>
                                </button>
                            </header>
                            <div class="fg-cash-inventory-count__summary">
                                <span>{{ forms.close.inventory_counts.length }} productos por almacén</span>
                                <strong :class="differenceClass(inventoryCountDifferenceTotal)">
                                    Diferencia neta: {{ separatorNumber(inventoryCountDifferenceTotal) }}
                                </strong>
                            </div>
                            <div v-if="forms.close.inventory_counts.length" class="table-responsive">
                                <table class="table fg-entity-table mb-0">
                                    <thead class="fg-table-header-surface">
                                        <tr>
                                            <th>Producto</th>
                                            <th>Almacén</th>
                                            <th class="text-end">Sistema</th>
                                            <th class="text-end">Conteo real</th>
                                            <th class="text-end">Diferencia</th>
                                            <th>Observación</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(row, index) in forms.close.inventory_counts" :key="`${row.warehouse_id}-${row.item_id}`">
                                            <td>
                                                <strong>{{ row.item_name }}</strong>
                                                <span class="fg-cash__muted d-block">
                                                    {{ [row.item_internal_code, row.brand_name].filter(Boolean).join(' · ') || 'Producto sin referencia' }}
                                                </span>
                                            </td>
                                            <td>
                                                <span>{{ row.warehouse_name }}</span>

                                            </td>
                                            <td class="text-end fw-medium">{{ separatorNumber(row.system_quantity) }}</td>
                                            <td class="text-end">
                                                <InputNumber
                                                    v-model="row.counted_quantity"
                                                    title=""
                                                    :ariaLabel="'Conteo real de ' + row.item_name + ' en ' + row.warehouse_name"
                                                    hasTextBottom
                                                    :textBottomInfo="errors['inventory_counts.' + index + '.counted_quantity']"
                                                    :titleClass="[]"
                                                    :inputClass="['form-control', {'is-invalid': row.counted_quantity === '' || row.counted_quantity === null}]"
                                                    :minValue="0"/>
                                            </td>
                                            <td class="text-end fw-medium" :class="differenceClass(inventoryRowDifference(row))">
                                                {{ separatorNumber(inventoryRowDifference(row)) }}
                                            </td>
                                            <td>
                                                <input
                                                    v-model.trim="row.observation"
                                                    type="text"
                                                    class="form-control"
                                                    maxlength="500"
                                                    :aria-label="'Observación de ' + row.item_name + ' en ' + row.warehouse_name"
                                                    placeholder="Opcional"/>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-else class="fg-cash-inventory-count__empty mb-0">
                                No hay productos con stock configurado para la sucursal de esta caja.
                            </p>
                        </section>
                        <InputText
                            v-model="forms.close.observation"
                            hasDiv
                            title="Observación"
                            :titleClass="['form-label']"
                            maxlength="300"/>
                    </template>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="fg-button" :disabled="saving || preparingClose || Boolean(closePreviewError)" @click="submitClose">{{ saving ? "Cerrando caja…" : "Confirmar cierre" }}</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade fg-modal fg-modal--compact" id="cashMovementModal" tabindex="-1" aria-labelledby="cashMovementModalTitle" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header fg-modal__header">
                    <h2 id="cashMovementModalTitle" class="modal-title fg-modal__title">Registrar movimiento</h2>
                    <button type="button" class="fg-modal-close" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body fg-modal__body fg-stack">
                    <FgField label="Tipo de movimiento" required :error="errors.movement_type">
                        <FgSelect
                            v-model="forms.movement.type"
                            :options="movementTypeOptions"
                            :clearable="false"
                            :searchable="false"
                            placeholder="Seleccione"/>
                    </FgField>
                    <FgField label="Método de pago" :error="errors.payment_method_id">
                        <FgSelect
                            v-model="forms.movement.payment_method"
                            :options="paymentMethodOptions"
                            :searchable="false"
                            placeholder="Efectivo / caja"/>
                    </FgField>
                    <InputNumber
                        v-model="forms.movement.amount"
                        hasDiv
                        title="Importe"
                        :titleClass="['form-label']"
                        isRequired
                        hasTextBottom
                        :textBottomInfo="errors.amount"/>
                    <InputText
                        v-model="forms.movement.reference"
                        hasDiv
                        title="Referencia"
                        :titleClass="['form-label']"
                        maxlength="100"
                        hasTextBottom
                        :textBottomInfo="errors.reference"/>
                    <InputText
                        v-model="forms.movement.note"
                        hasDiv
                        title="Nota interna"
                        :titleClass="['form-label']"
                        maxlength="300"/>
                </div>
                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="fg-button" :disabled="saving" @click="submitMovement">{{ saving ? "Registrando movimiento…" : "Registrar movimiento" }}</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import FgPageHeader from "@System/Components/Figma/FgPageHeader.vue";
import CashFilters from "./CashFilters.vue";
import CashOverview from "./CashOverview.vue";
import CashPageSkeleton from "./CashPageSkeleton.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";

const MODULE = {
    entity: "cash_registers",
    pageTitle: "Caja",
    breadcrumbParent: "Cajas"
};

const VIEW_MENU_MAP = {
    registers: "menu-cash-registers",
    sessions: "menu-cash-sessions",
    movements: "menu-cash-movements",
    summary: "menu-cash-summary"
};

export default {
    mixins: [InitialPageMixin],
    components: {FgPageHeader, CashFilters, CashOverview, CashPageSkeleton, FgListLoading, FgEmptyState, ResponsiveTable, FgField, FgSelect},
    props: {
        initialView: {
            type: String,
            default: "registers",
            validator: value => ["registers", "sessions", "movements", "summary"].includes(value)
        }
    },
    data() {
        return {
            config: Requests.config({entity: MODULE.entity}),
            sessionConfig: Requests.config({entity: "cash-sessions"}),
            movementConfig: Requests.config({entity: "cash-movements"}),
            summaryConfig: Requests.config({entity: "cash-summary"}),
            registers: [],
            sessions: {data: [], links: []},
            movements: {data: [], links: []},
            summary: {session_count: 0, payments: [], totals: {opening: 0, expected: 0, counted: 0, difference: 0}},
            selectedRegisterId: null,
            registerFilterId: null,
            activeView: this.initialView,
            filters: {search: "", date_from: "", date_to: "", payment_method_id: null, status: null, movement_type: null},
            appliedFilters: {},
            appliedSearch: "",
            queryError: "",
            options: {
                registers: [],
                branches: [],
                paymentMethods: [],
                statuses: [],
                movementTypes: []
            },
            forms: {
                register: {branch: null, name: "", code: "", status: null},
                open: {cash_register: null, opening_amount: "", observation: ""},
                close: {cash_session_id: null, expected_amount: 0, payments: [], inventory_counts: [], requires_inventory_count: false, observation: ""},
                movement: {
                    type: null,
                    payment_method: null,
                    amount: "",
                    reference: "",
                    note: ""
                }
            },
            errors: {},
            saving: false,
            downloading: false,
            preparingClose: false,
            closePreviewError: "",
            closePreviewSequence: 0,
            loadErrors: {init: false, registers: false, sessions: false, movements: false, summary: false},
            loading: {
                init: false,
                registers: false,
                sessions: false,
                movements: false,
                summary: false
            },
            views: [
                {id: "registers", label: "Cajas", description: "Consulta el estado de tus cajas y registra su apertura o cierre."},
                {id: "sessions", label: "Aperturas y cierres", description: "Revisa los turnos y las diferencias de arqueo."},
                {id: "summary", label: "Resumen de caja", description: "Compara lo esperado con lo contado y consulta los importes por medio de pago."},
                {id: "movements", label: "Movimientos", description: "Consulta los ingresos, salidas y ajustes de caja."}
            ]
        };
    },
    computed: {
        hasAppliedFilters() {
            return Boolean(this.appliedSearch || Object.values(this.appliedFilters).some(value => value !== null && value !== ""));
        },
        countedCloseAmount() {
            return Utils.sum(this.forms.close.payments.map(payment => payment.counted_amount || 0));
        },
        closeDifference() {
            return Utils.subtract(this.countedCloseAmount, this.forms.close.expected_amount);
        },
        registerOptions() {
            return this.options.registers.map(register => ({
                ...register,
                label: `${register.name} - ${register.branch?.name || 'Sin sucursal'}`
            }));
        },
        selectedRegister() {
            return this.registerOptions.find(register => register.id === this.selectedRegisterId) || null;
        },
        visibleRegisters() {
            const search = this.appliedSearch.trim().toLocaleLowerCase("es-PE");
            if(!search) return this.registers;

            return this.registers.filter(register =>
                [register.name, register.code, register.branch?.name]
                    .some(value => String(value ?? "").toLocaleLowerCase("es-PE").includes(search)));
        },
        branchOptions() {
            return this.options.branches.map(branch => ({...branch, label: branch.name}));
        },
        statusOptions() {
            return [
                {id: "active", label: "Activa"},
                {id: "inactive", label: "Inactiva"}
            ];
        },
        currentSession() {
            return this.selectedRegister?.open_session ?? null;
        },
        movementTypeOptions() {
            return [
                {id: "income", label: "Ingreso"},
                {id: "expense", label: "Salida"},
                {id: "adjustment", label: "Ajuste"}
            ];
        },
        paymentMethodOptions() {
            return this.options.paymentMethods.map(method => ({...method, label: method.name}));
        },
        activeViewMeta() {
            return this.views.find(view => view.id === this.activeView) || this.views[0];
        },
        inventoryCountDifferenceTotal() {
            return Utils.sum(this.forms.close.inventory_counts.map(row => this.inventoryRowDifference(row)));
        }
    },
    async mounted() {
        navbarItem("menu-parent-cash", {addClass: "open"});
        navbarItem(this.activeMenuId(), {addClass: "active"});
        document.getElementById("cashCloseModal")?.addEventListener("hidden.bs.modal", this.resetClosePreview);
        const initialized = await this.loadInitialParams(() => this.initParams());
        if(initialized) await this.refreshAll();
    },
    beforeUnmount() {
        this.resetClosePreview();
        document.getElementById("cashCloseModal")?.removeEventListener("hidden.bs.modal", this.resetClosePreview);
    },
    methods: {
        resetClosePreview() {
            this.closePreviewSequence++;
            this.preparingClose = false;
        },
        activeMenuId() {
            return VIEW_MENU_MAP[this.activeView] || VIEW_MENU_MAP.registers;
        },
        async initParams() {
            this.loading.init = true;
            const result = await Requests.get({route: this.config.routes.initParams});
            this.loading.init = false;

            this.loadErrors.init = !Requests.valid({result});
            if(this.loadErrors.init) return;

            const data = result.data.config;
            this.options.branches = data.branches || [];
            this.options.paymentMethods = data.paymentMethods || [];
            this.options.statuses = data.statuses || [];
            this.options.movementTypes = data.movementTypes || [];
            if(!this.selectedRegister) {
                this.selectedRegisterId = this.registerOptions[0]?.id ?? null;
                this.registerFilterId = this.selectedRegisterId;
            }

            return true;
        },
        async refreshAll() {
            await this.getRegisters();
            if(this.activeView !== "registers") await this.refreshActiveView();
            Alerts.tooltips({});
        },
        async retryInitialLoad() {
            this.initialLoading = true;
            const initialized = await this.loadInitialParams(() => this.initParams());
            if(initialized) await this.refreshAll();
        },
        clearFilters() {
            if(this.loading[this.activeView]) return;
            this.filters = {search: "", date_from: "", date_to: "", payment_method_id: null, status: null, movement_type: null};
            this.registerFilterId = this.registerOptions[0]?.id ?? null;
            this.searchActiveView();
            return Alerts.showFiltersCleared();
        },
        searchActiveView() {
            if(this.loading[this.activeView]) return;
            this.selectedRegisterId = this.registerFilterId;
            this.appliedSearch = this.filters.search;
            const {search, ...filters} = this.filters;
            this.appliedFilters = {...filters};
            return this.refreshActiveView();
        },
        async refreshActiveView(pageUrl = null) {
            if(this.activeView === "sessions") return this.getSessions(pageUrl);
            if(this.activeView === "movements") return this.getMovements(pageUrl);
            if(this.activeView === "summary") return this.getSummary();

            return this.getRegisters();
        },
        baseFilters() {
            return {
                filter: {
                    ...this.appliedFilters,
                    cash_register_id: this.selectedRegister?.id || null,
                    search: this.appliedSearch || null
                }
            };
        },
        async getRegisters() {
            this.loading.registers = true;
            this.loadErrors.registers = false;
            this.registers = [];

            try {
                const result = await Requests.get({route: this.config.routes.list});
                this.loadErrors.registers = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(this.loadErrors.registers) return;

                this.registers = result.data.data || [];
                this.options.registers = this.registers;
                if(!this.selectedRegister) {
                    this.selectedRegisterId = this.registers[0]?.id ?? null;
                    this.registerFilterId = this.selectedRegisterId;
                }
            } finally {
                this.loading.registers = false;
            }
        },
        async getSessions(pageUrl = null) {
            pageUrl = typeof pageUrl === "object" ? pageUrl?.url : pageUrl;
            this.loading.sessions = true;
            this.loadErrors.sessions = false;

            try {
                this.sessions = Requests.emptyPagination();
                const result = await Requests.get({
                    route: pageUrl || this.sessionConfig.routes.list,
                    data: this.baseFilters()
                });

                this.loadErrors.sessions = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.loadErrors.sessions) this.sessions = result.data.data;
            } finally {
                this.loading.sessions = false;
            }
        },
        async getMovements(pageUrl = null) {
            pageUrl = typeof pageUrl === "object" ? pageUrl?.url : pageUrl;
            this.loading.movements = true;
            this.loadErrors.movements = false;

            try {
                this.movements = Requests.emptyPagination();
                const result = await Requests.get({
                    route: pageUrl || this.movementConfig.routes.list,
                    data: this.baseFilters()
                });

                this.loadErrors.movements = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.loadErrors.movements) this.movements = result.data.data;
            } finally {
                this.loading.movements = false;
            }
        },
        async getSummary() {
            this.loading.summary = true;
            this.loadErrors.summary = false;
            this.summary = {session_count: 0, payments: [], totals: {opening: 0, expected: 0, counted: 0, difference: 0}};

            try {
                const result = await Requests.get({
                    route: this.summaryConfig.routes.data,
                    data: this.baseFilters()
                });
                this.loadErrors.summary = !Requests.valid({result});
                this.queryError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "";
                if(!this.loadErrors.summary) this.summary = result.data.data;
            } finally {
                this.loading.summary = false;
            }
        },
        async openModal(type, register = null) {
            if(this.saving || this.preparingClose) return;
            if(register) {
                this.selectedRegisterId = register.id;
                this.registerFilterId = register.id;
            }
            this.errors = {};

            if(type === "register") {
                this.forms.register = {
                    branch: this.branchOptions[0] || null,
                    name: "",
                    code: "",
                    status: this.statusOptions[0]
                };
                this.showModal("cashRegisterModal");
                return;
            }

            if(type === "open") {
                this.forms.open = {cash_register: this.selectedRegister, opening_amount: "", observation: ""};
                this.showModal("cashOpenModal");
                return;
            }

            if(type === "movement") {
                this.forms.movement = {
                    type: this.movementTypeOptions[0],
                    payment_method: null,
                    amount: "",
                    reference: "",
                    note: ""
                };
                this.showModal("cashMovementModal");
                return;
            }

            const session = register?.open_session || this.currentSession;
            const closeRegister = register || this.selectedRegister || {};
            this.forms.close = {
                cash_session_id: session?.id,
                expected_amount: session?.expected_amount || 0,
                observation: "",
                payments: this.closePaymentRows(),
                requires_inventory_count: Boolean(closeRegister?.is_main),
                inventory_counts: []
            };
            this.showModal("cashCloseModal");
            await this.prepareClose();
        },
        async prepareClose() {
            const sequence = ++this.closePreviewSequence;
            this.preparingClose = true;
            this.closePreviewError = "";
            try {
                const result = await Requests.get({route: this.sessionConfig.routes.consult + "/" + this.forms.close.cash_session_id + "/close-preview"});
                if(sequence !== this.closePreviewSequence) return;
                if(!Requests.valid({result})) {
                    this.closePreviewError = Object.values(result.data?.errors || {}).flat()[0] || result.data?.msg || result.data?.message || "No se pudo preparar el cierre. Vuelve a intentar.";
                    return;
                }
                const preview = result.data.data;
                this.forms.close.expected_amount = preview.expected_amount;
                const rows = this.closePaymentRows();
                for(const payment of preview.payments) {
                    const row = rows.find(row => row.payment_method_id === payment.payment_method_id);
                    if(row) Object.assign(row, {expected_amount: payment.expected_amount});
                    else rows.push({...payment, counted_amount: ""});
                }
                this.forms.close.payments = rows;
                this.forms.close.inventory_counts = preview.inventory_counts.map(row => ({...row, counted_quantity: "", observation: ""}));
            } finally {
                if(sequence === this.closePreviewSequence) this.preparingClose = false;
            }
        },
        fillInventoryCountWithSystemStock() {
            this.forms.close.inventory_counts = this.forms.close.inventory_counts.map(row => ({
                ...row,
                counted_quantity: Number(row.system_quantity || 0)
            }));
        },
        inventoryRowDifference(row) {
            if(row.counted_quantity === "" || row.counted_quantity === null) return 0;

            return Utils.subtract(row.counted_quantity, row.system_quantity);
        },
        inventoryCountsAreComplete() {
            if(!this.forms.close.requires_inventory_count) return true;

            return this.forms.close.inventory_counts.every(row => row.counted_quantity !== "" && row.counted_quantity !== null);
        },
        closePaymentRows() {
            const rows = this.options.paymentMethods.map(method => ({
                payment_method_id: method.id,
                label: method.name,
                counted_amount: ""
            }));

            return [{payment_method_id: null, label: "Efectivo / fondo", counted_amount: ""}, ...rows];
        },
        async submitRegister() {
            if(this.saving) return;
            this.saving = true;
            const result = await Requests.post({
                route: this.config.routes.store || "/cash_registers",
                data: {
                    branch_id: this.forms.register.branch?.id,
                    name: this.forms.register.name,
                    code: this.forms.register.code,
                    status: this.forms.register.status?.id || "active"
                }
            });
            this.saving = false;

            if(!Requests.valid({result})) return this.handleError(result);

            this.hideModal("cashRegisterModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.initParams();
            await this.refreshAll();
        },
        async submitOpen() {
            if(this.saving) return;
            this.saving = true;
            const result = await Requests.post({
                route: this.sessionConfig.routes.open,
                data: {
                    cash_register_id: this.forms.open.cash_register?.id,
                    opening_amount: this.forms.open.opening_amount,
                    observation: this.forms.open.observation
                }
            });
            this.saving = false;

            if(!Requests.valid({result})) return this.handleError(result);

            this.hideModal("cashOpenModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        async submitClose() {
            if(this.saving || this.preparingClose || this.closePreviewError) return;
            if(!this.inventoryCountsAreComplete()) {
                Alerts.toastrs({
                    type: "warning",
                    subtitle: "Completa el conteo físico de inventario antes de cerrar la caja principal."
                });
                return;
            }

            this.saving = true;
            const payload = {
                ...this.forms.close,
                inventory_counts: this.forms.close.requires_inventory_count
                    ? this.forms.close.inventory_counts.map(row => ({
                        warehouse_id: row.warehouse_id,
                        item_id: row.item_id,
                        counted_quantity: Number(row.counted_quantity || 0),
                        observation: row.observation || null
                    }))
                    : []
            };
            delete payload.requires_inventory_count;
            const result = await Requests.post({
                route: this.sessionConfig.routes.close,
                data: payload
            });
            this.saving = false;

            if(!Requests.valid({result})) return this.handleError(result);

            this.hideModal("cashCloseModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        async submitMovement() {
            if(this.saving) return;
            this.saving = true;
            const result = await Requests.post({
                route: this.movementConfig.routes.store,
                data: {
                    cash_session_id: this.currentSession?.id,
                    movement_type: this.forms.movement.type?.id,
                    payment_method_id: this.forms.movement.payment_method?.id,
                    amount: this.forms.movement.amount,
                    reference: this.forms.movement.reference,
                    note: this.forms.movement.note
                }
            });
            this.saving = false;

            if(!Requests.valid({result})) return this.handleError(result);

            this.hideModal("cashMovementModal");
            Alerts.toastrs({type: "success", subtitle: result.data.msg});
            await this.refreshAll();
        },
        async downloadMovements() {
            if(this.downloading) return;
            this.downloading = true;
            Alerts.swals({type: "loading", message: "Preparando descarga"});

            const result = await Requests.download({
                route: this.movementConfig.routes.export,
                data: this.baseFilters(),
                fileName: "caja_movimientos.csv",
                showAlert: true
            });

            this.downloading = false;
            Alerts.swals({show: false});

            if(result.bool) {
                Alerts.toastrs({type: "success", subtitle: "Descarga preparada correctamente."});
            }
        },
        handleError(result) {
            this.errors = result.errors || {};
            Alerts.toastrs({
                type: "error",
                subtitle: result.data?.msg || "No fue posible completar la acción."
            });
        },
        showModal(id) {
            const element = document.getElementById(id);
            window.bootstrap.Modal.getOrCreateInstance(element, {backdrop: "static", keyboard: false}).show();
        },
        hideModal(id) {
            const element = document.getElementById(id);
            window.bootstrap.Modal.getOrCreateInstance(element).hide();
        },
        separatorNumber(value) {
            return Utils.separatorNumber(value || 0);
        },
        formatDateTime(value) {
            if(!value) return "-";
            return new Date(value).toLocaleString("es-PE");
        },
        differenceClass(value) {
            const sign = Utils.compareNumbers(value, 0);
            if(sign > 0) return "text-success";
            if(sign < 0) return "text-danger";
            return "text-muted";
        },
        movementTypeLabel(type) {
            return this.options.movementTypes.find(item => item.id === type)?.label || type || "-";
        }
    }
};
</script>
