<template>
    <FgPageHeader title="Listado de ventas" description="Consulta comprobantes y el estado de las ventas.">
        <template #actions>
            <a v-if="actions.create" class="fg-button" href="/sales/create"><i class="fa-solid fa-plus" aria-hidden="true"></i> Nueva venta</a>
        </template>
    </FgPageHeader>

    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading" table/>
        <div v-else-if="initialError">
            <FgEmptyState state="error" title="No pudimos abrir el listado de ventas" description="Intenta cargar la pantalla de nuevo.">
                <button type="button" class="fg-button fg-button--secondary" @click="initializePage">Reintentar</button>
            </FgEmptyState>
        </div>
        <div v-else>
            <FgResponsiveFilters
                id="sales-filters-list"
                class="fg-responsive-filters--list"
                label="Filtros de ventas"
                :loading="lists.entity.extras.loading"
                @search="listEntity({applyFilters: true})"
                @clear="clearFilters">
                <div class="fg-field-cell col-12 col-sm-6 col-lg-4">
                    <InputSlot hasDiv title="Sucursal" :titleClass="[config.forms.classes.title]" xl="3" lg="4">
                    <template #input>
                        <FgSelect
                            v-model="lists.entity.filters.branch"
                            :options="branches"
                            :clearable="true"
                            :searchable="branches.length > 6"
                            placeholder="Todas las sucursales">
                            <template #selected-option="{ label }">
                                <span class="fg-selection-summary__value" :title="label">{{ label }}</span>
                            </template>
                        </FgSelect>
                    </template>
                </InputSlot>
                </div>

                <div class="fg-field-cell col-12 col-sm-6 col-lg-4">
                    <InputSlot hasDiv title="Serie" :titleClass="[config.forms.classes.title]" xl="3" lg="4">
                    <template #input>
                        <FgSelect
                            v-model="lists.entity.filters.serie"
                            :options="series"
                            :clearable="true"
                            :searchable="false"
                            placeholder="Todas las series">
                            <template #option="{ data }">
                                <span v-text="`${data?.legible_serie} - ${documentTypeLabel(data?.document_type)}`" class="d-block fw-bold"></span>
                                <small v-text="data?.branch?.name" class="d-block"></small>
                            </template>
                            <template #selected-option="{ label }">
                                <span class="fg-selection-summary__value" :title="label">{{ label }}</span>
                            </template>
                        </FgSelect>
                    </template>
                </InputSlot>
                </div>

                <div class="fg-field-cell col-12 col-sm-6 col-lg-4">
                    <SearchInput ref="cursorQuery"
                    v-model="lists.entity.filters.sequential"
                    hasDiv
                    title="Secuencia"
                    :titleClass="[config.forms.classes.title]"
                    xl="2"
                    lg="4"/>
                </div>

                <div class="fg-field-cell col-12 col-sm-6 col-lg-6">
                    <InputDate
                    v-model="lists.entity.filters.start_date"
                    hasDiv
                    title="Desde"
                    :titleClass="[config.forms.classes.title]"
                    :max="maxIssueDate"
                    xl="2"
                    lg="6"/>
                </div>

                <div class="fg-field-cell col-12 col-sm-6 col-lg-6">
                    <InputDate
                    v-model="lists.entity.filters.end_date"
                    hasDiv
                    title="Hasta"
                    :titleClass="[config.forms.classes.title]"
                    :max="maxIssueDate"
                    xl="2"
                    lg="6"/>
                </div>

                <div class="fg-field-cell col-12 col-sm-6 col-lg-6">
                    <InputSlot hasDiv title="Cliente" :titleClass="[config.forms.classes.title]" xl="4" lg="6">
                    <template #input>
                        <FgSelect
                            v-model="lists.entity.filters.holder"
                            :options="holders"
                            :filterable="false"
                            :loading="remoteOptions.customers.loading"
                            :clearable="true"
                            placeholder="Todos los clientes"
                            @open="openOptions('customers')"
                            @search="searchOptions('customers', $event)">
                            <template #option="{ label }">
                                <span v-text="truncate({value: label, length: 50})" class="d-block"></span>
                            </template>
                            <template #selected-option="{ label }">
                                <span class="fg-selection-summary__value" :title="label">{{ label }}</span>
                            </template>
                            <template #list-footer>
                                <li v-if="remoteOptions.customers.hasMore" class="px-2 py-1">
                                    <button type="button" class="w-100 text-start fg-button fg-button--link" @mousedown.prevent @click.stop="loadMoreOptions('customers')">Cargar más clientes</button>
                                </li>
                            </template>
                            <template #no-options>Sin clientes para esta búsqueda.</template>
                        </FgSelect>
                    </template>
                </InputSlot>
                </div>

                <div class="fg-field-cell col-12 col-sm-6 col-lg-6">
                    <InputSlot hasDiv title="Estado" :titleClass="[config.forms.classes.title]" xl="3" lg="6">
                    <template #input>
                        <FgSelect
                            v-model="lists.entity.filters.status"
                            :options="statuses"
                            :clearable="true"
                            :searchable="false"
                            placeholder="Todos los estados"/>
                    </template>
                </InputSlot>
                </div>
            </FgResponsiveFilters>

            <div class="fg-list-heading">
                <h2 class="fg-section-title">{{ lists.entity.appliedFilters?.sequential ? 'Resultados de «' + lists.entity.appliedFilters.sequential + '»' : 'Ventas registradas' }}</h2>
                <ListOrderSelect :model-value="sortDirection" :options="sortOptions" :disabled="lists.entity.extras.loading" @update:model-value="changeSort"/>
            </div>
            <ResponsiveTable class="fg-sales-table-scroll">
                <table role="table" class="mb-0 fg-table fg-record-table fg-record-table--list">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader" style="width: 18%;">Documento</th>
                            <th scope="col" role="columnheader" style="width: 22%;">Cliente</th>
                            <th scope="col" role="columnheader" style="width: 16%;">Sucursal</th>
                            <th scope="col" role="columnheader" style="width: 14%;">Emisión</th>
                            <th scope="col" role="columnheader" class="text-end" style="width: 12%;">Total</th>
                            <th scope="col" role="columnheader" style="width: 10%;">Estado</th>
                            <th scope="col" role="columnheader" class="text-center" style="width: 8%;"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        <tr role="row" v-if="lists.entity.extras.loading" class="fg-table__state text-center">
                            <td role="cell" colspan="7" class="py-4">
                                <FgListLoading label="Buscando ventas…"/>
                            </td>
                        </tr>
                        <template v-else-if="lists.entity.records.data?.length > 0">
                            <tr role="row" v-for="record in lists.entity.records.data" :key="record.id" class="text-center">
                                <td role="cell" class="text-start fg-record-table__identity">
                                    <strong class="fg-row-title" v-text="record.serie_sequential"></strong>
                                    <span class="fg-table-note" v-text="record.serie?.document_type?.name"></span>
                                </td>
                                <td role="cell" class="text-start">
                                    <span class="fg-record-table__label" aria-hidden="true">Cliente</span>
                                    <div class="fg-record-table__value">
                                        <strong class="fg-row-title" v-text="record.holder?.name || 'Cliente no identificado'"></strong>
                                        <span class="fg-table-note" v-text="record.holder?.document_number || 'Sin documento'"></span>
                                    </div>
                                </td>
                                <td role="cell" class="text-start">
                                    <span class="fg-record-table__label" aria-hidden="true">Sucursal</span>
                                    <div class="fg-record-table__value">
                                        <strong class="fg-row-title" v-text="record.serie?.branch?.name || 'Sin sucursal'"></strong>
                                        <span class="fg-table-note" v-text="record.serie?.legible_serie || record.serie?.serie"></span>
                                    </div>
                                </td>
                                <td role="cell">
                                    <span class="fg-record-table__label" aria-hidden="true">Emisión</span>
                                    <div class="fg-record-table__value">
                                        <span v-text="legibleFormatDate({dateString: record.issue_date, type: 'weekday_date', separator: '/'})" class="d-block fw-medium"></span>
                                        <span
                                            :class="['fg-sales-relative-pill', { 'fg-sales-relative-pill--today': record.diff_days_issue_date === 0 }]"
                                            v-text="diffDaysLegible({diff: record.diff_days_issue_date})"></span>
                                    </div>
                                </td>
                                <td role="cell" class="text-end pe-3" title="Total">
                                    <span class="fg-record-table__label" aria-hidden="true">Total</span>
                                    <div class="fg-record-table__value">
                                        <span class="fg-money">
                                            <span class="fg-money__unit" v-text="record.currency?.sign ?? ''"></span>
                                            <span class="fg-money__value" v-text="separatorNumber(record.total)"></span>
                                        </span>
                                    </div>
                                </td>
                                <td role="cell" class="fg-record-table__state">
                                    <StatusBadge :status="record.status" :formatted-status="record.formatted_status"/>
                                    <span v-if="record.refund" class="fg-table-note">Reembolso registrado</span>
                                </td>
                                <td role="cell" class="fg-record-table__actions">
                                    <TableActionsDropdown :ref="`saleActions-${record.id}`" :label="`Acciones de ${record.serie_sequential}`">
                                        <li><button type="button" class="fg-menu__item" @click="modalActionsEntity({record})">Ver detalle</button></li>
                                        <li v-if="canCancelSale(record)"><button type="button" class="fg-menu__item" :disabled="cancelPending" @click="cancelRecord({record})">Anular venta</button></li>
                                        <li v-if="canOpenRefund(record)"><button type="button" class="fg-menu__item" @click="openRefund(record, $event)">{{ record.refund ? 'Ver reembolso' : 'Registrar reembolso' }}</button></li>
                                    </TableActionsDropdown>
                                </td>
                            </tr>
                        </template>
                        <tr role="row" class="fg-table__state" v-else>
                            <td role="cell" class="text-center" colspan="7">
                                <FgEmptyState state="error" v-if="failedList" title="No pudimos cargar ventas" :description="cursorListError || 'Vuelve a intentar la consulta.'">
                                    <button type="button" class="fg-button fg-button--secondary" @click="retryListCursor">Reintentar</button>
                                    <button v-if="hasListCursor" type="button" class="fg-button fg-button--secondary" @click="resetListCursor">Volver al inicio</button>
                                </FgEmptyState>
                                <FgEmptyState illustration="finance" v-else-if="hasListCursor" title="No hay ventas en esta página" description="Los registros pueden haber cambiado. Vuelve al inicio para continuar."><button type="button" class="fg-button fg-button--secondary" @click="resetListCursor">Volver al inicio</button></FgEmptyState>
                                    <FgEmptyState illustration="search" v-else-if="Object.values(requestFilters()).some(Boolean)" title="No encontramos ventas" description="Ajusta los filtros y vuelve a buscar."/>
                                <FgEmptyState illustration="finance" v-else title="Aún no hay ventas registradas" description="Aquí aparecerán las ventas de las sucursales a las que tienes acceso."/>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </ResponsiveTable>

            <Paginator v-if="!failedList && (lists.entity.records.data?.length || lists.entity.extras.loading)" singular="venta" plural="ventas" cursor :has-cursor="hasListCursor" :failed="Boolean(failedList)" :pagination="lists.entity.records" :loading="lists.entity.extras.loading" @clickPage="listEntity"/>

        </div>
    </InitialLoadTransition>
    <PrintSale :modalId="forms.entity.createUpdate.extras.modals.actions.id" :data="forms.entity.createUpdate.extras.modals.actions.data">
        <template v-slot:extraGroupAppend>
            <div v-if="canCancelSale(forms.entity.createUpdate.extras.modals.actions.data)" class="col-xl-3 col-lg-3 col-md-3 col-sm-3">
                <button class="fg-button fg-button--link fg-icon-danger" type="button" :disabled="cancelPending" @click="cancelEntity({})">
                    <div class="badge bg-danger p-3 rounded mb-1">
                        <i class="fa-solid fa-rectangle-xmark"></i>
                    </div>
                    <span class="d-block fw-semibold text-danger">Anular venta</span>
                </button>
            </div>
            <p v-if="forms.entity.createUpdate.extras.modals.actions.data?.status === 'canceled'" class="fg-help" role="status">{{ forms.entity.createUpdate.extras.modals.actions.data.refund ? 'Venta anulada con reembolso registrado.' : 'Venta anulada. La anulación no registra una devolución de dinero en caja.' }}</p>
            <div v-if="canOpenRefund(forms.entity.createUpdate.extras.modals.actions.data)" class="col-12 text-center">
                <button type="button" class="fg-button fg-button--secondary" @click="openRefund(forms.entity.createUpdate.extras.modals.actions.data, $event)">{{ forms.entity.createUpdate.extras.modals.actions.data.refund ? 'Ver reembolso' : 'Registrar reembolso' }}</button>
            </div>
            <div class="row g-2 justify-content-center my-4 px-1 px-md-5">
                <div class="fg-field-cell col-12">
                    <InputText
                    hasDiv
                    :placeholder="MODULE.texts.form.whatsappPlaceholder"
                    v-model="forms.entity.createUpdate.extras.modals.actions.data.whatsapp">
                    <template v-slot:inputGroupAppend>
                        <button class="fg-button" type="button" @click="sendWhatsapp({data: forms.entity.createUpdate.extras.modals.actions.data})" :disabled="!isDefined({value: forms.entity.createUpdate.extras.modals.actions.data.whatsapp})">
                            <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                            <span class="d-none d-sm-inline ms-sm-2" v-text="MODULE.texts.actions.send"></span>
                        </button>
                    </template>
                </InputText>
                </div>
                <div class="fg-field-cell col-12">
                    <InputText
                    hasDiv
                    title="Correo electrónico"
                    v-model="forms.entity.createUpdate.extras.modals.actions.data.email">
                    <template v-slot:inputGroupAppend>
                        <button class="fg-button" type="button" @click="sendEmail({data: forms.entity.createUpdate.extras.modals.actions.data})" :disabled="!isDefined({value: forms.entity.createUpdate.extras.modals.actions.data.email})">
                            <i class="fa fa-envelope"></i>
                            <span class="ms-2">Enviar</span>
                        </button>
                    </template>
                </InputText>
                </div>
            </div>
        </template>
    </PrintSale>
    <SaleRefundModal ref="refundModal" :allowed="actions.refund" @recorded="refundRecorded" @closed="restoreSaleActionFocus"/>
</template>

<script>
import {LatestListRequestMixin} from "@System/Helpers/LatestRequest.js";
import {emptyCursorPagination, cursorRequest} from "@System/Helpers/CursorPagination.js";
import ListOrderSelect from "@System/Components/Generics/ListOrderSelect.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
import {navbarItem} from "@System/Layout/Menu.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts    from "@System/Helpers/Alerts.js";
import * as Constants from "@System/Helpers/Constants.js";
import * as Requests  from "@System/Helpers/Requests.js";
import * as Utils     from "@System/Helpers/Utils.js";
import * as DateUtils from "@System/Helpers/DateUtils.js";
import {createOptionSearch} from "@/Shared/Options.js";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import SaleRefundModal from "./SaleRefundModal.vue";

const MODULE = {
    texts: {
        form: {
            whatsappPlaceholder: "Número de celular (ej.: 51987654321)"
        },
        actions: {
            send: "Enviar"
        }
    }
};

export default {
    components: {ListOrderSelect, TableActionsDropdown, SearchInput, SaleRefundModal},
    mixins: [LatestListRequestMixin, InitialPageMixin, createOptionSearch("customers")],
    mounted: async function() {

        navbarItem("menu-parent-sales", {addClass: "open"});
        navbarItem(this.config.entity.page.menu.id, {});
        await this.initializePage();
    },
    data() {
        return {
            cursorListLink: null,
            cursorListError: "",
            sortDirection: "desc",
            sortOptions: [{code: "desc", label: "Últimos registrados"}, {code: "asc", label: "Primeros registrados"}],
            optionOrigin: "sales-list",
            initialError: false,
            failedList: null,
            actions: {create: false, cancel: false, refund: false},
            cancellationPolicy: {restoreStock: false, automaticRefund: false},
            cancelPending: false,
            salesDisposed: false,
            activeListUrl: null,
            lists: {
                entity: {
                    extras: {
                        loading: false,
                        route: Requests.config({entity: "sales", type: "list"})
                    },
                    filters: this.defaultFilters(),
                    appliedFilters: null,
                    records: emptyCursorPagination()
                }
            },
            forms: {
                entity: {
                    createUpdate: {
                        extras: {
                            modals: {
                                actions: {
                                    id: Utils.uuid(),
                                    data: {
                                        id: null,
                                        extras: {},
                                        whatsapp: "",
                                        email: ""
                                    },
                                    errors: {}
                                }
                            }
                        },
                        data: {},
                        errors: {}
                    }
                }
            },
            options: {},
            config: {
                ...Constants.generalConfig,
                entity: {
                    ...Requests.config({entity: "sales"}),
                    page: {
                        title: "Listado",
                        active: true,
                        menu: {
                            id: "menu-sales-list"
                        }
                    }
                }
            },
            MODULE
        };
    },
    beforeUnmount() {
        this.salesDisposed = true;
    },
    methods: {
        changeSort(direction) {
            if(this.lists.entity.extras.loading || direction === this.sortDirection || !["desc", "asc"].includes(direction)) return;
            this.sortDirection = direction;
            return this.listEntity({});
        },
        async initializePage() {
            this.initialLoading = true;
            const ready = await this.loadInitialParams(async () => {
                const loaded = await this.initParams({});
                this.initialError = !loaded;
                return loaded;
            });
            if(ready) await this.listEntity({});
        },
        defaultFilters() {
            return {
                branch: null,
                serie: null,
                sequential: "",
                start_date: "",
                end_date: "",
                holder: null,
                status: null
            };
        },
        async initParams({}) {

            let initParams = await Requests.get({route: this.config.entity.routes.initParams, data: {page: "list"}});

            this.options.branches    = initParams.data?.config?.branches;
            this.options.customers   = {records: []};
            this.options.salesHeader = initParams.data?.config?.salesHeader;
            const actions = initParams.data?.config?.actions;
            this.actions = {create: actions?.create === true, cancel: actions?.cancel === true, refund: actions?.refund === true};
            this.cancellationPolicy = {restoreStock: initParams.data?.config?.cancellationPolicy?.restoreStock === true, automaticRefund: false};

            return Requests.valid({result: initParams});

        },
        async listEntity({url = null, applyFilters = false} = {}) {
            if(applyFilters || !this.lists.entity.appliedFilters) this.lists.entity.appliedFilters = Utils.cloneJson(this.lists.entity.filters);
            const ticket = this.beginEntityListRequest();
            this.cursorListLink = applyFilters ? null : (url || null);
            this.cursorListError = "";
            this.lists.entity.extras.loading = true;
            this.failedList = null;
            this.lists.entity.records = emptyCursorPagination();
            try {
                const request = cursorRequest(this.lists.entity.extras.route, this.cursorListLink, {...this.requestFilters(), sort_direction: this.sortDirection, pagination: "cursor", per_page: 10});
                const result = await Requests.get({...request, signal: ticket.signal});
                if(!ticket.current()) return;
                const page = result?.data;
                if(result?.bool && result.data?.bool !== false && page?.pagination_type === "cursor" && Array.isArray(page.data)) {
                    this.lists.entity.records = page;
                    this.activeListUrl = this.cursorListLink;
                }else {
                    this.failedList = {url: this.cursorListLink};
                    this.cursorListError = result?.code === 422 ? "La página dejó de estar disponible. Vuelve al inicio para continuar." : "Vuelve a intentar con los filtros aplicados.";
                }
            }catch(error) {
                if(!ticket.current()) return;
                this.failedList = {url: this.cursorListLink};
                this.cursorListError = "Revisa tu conexión y vuelve a intentar la consulta.";
            }finally {
                if(!ticket.current()) return;
                this.lists.entity.extras.loading = false;
                this.entityListRequest.finish(ticket);
            }
        },
        async retryListCursor() {
            await this.listEntity({url: this.cursorListLink});
            this.$refs.cursorQuery?.focus();
        },
        async resetListCursor() {
            await this.listEntity({});
            this.$refs.cursorQuery?.focus();
        },
        requestFilters() {
            const filters = this.lists.entity.appliedFilters;

            return {
                branch_id: filters?.branch?.code,
                serie_id: filters?.serie?.code,
                sequential: filters?.sequential,
                start_date: filters?.start_date,
                end_date: filters?.end_date,
                holder_id: filters?.holder?.code,
                status: filters?.status?.code
            };
        },
        clearFilters() {
            this.lists.entity.filters = this.defaultFilters();
            return Alerts.showFiltersCleared();
        },
        modalActionsEntity({record = null}) {

            const whatsapp = record?.holder?.phone_number ?? "";
            const email    = record?.holder?.email ?? "";

            this.forms.entity.createUpdate.extras.modals.actions.data = {...record, extras: {}, whatsapp, email};

            Alerts.modals({type: "show", id: this.forms.entity.createUpdate.extras.modals.actions.id});

        },
        cancelRecord({record = null}) {

            if(this.cancelPending || !this.canCancelSale(record)) return false;

            const whatsapp = record?.holder?.phone_number ?? "";
            const email    = record?.holder?.email ?? "";

            this.forms.entity.createUpdate.extras.modals.actions.data = {...record, extras: {}, whatsapp, email};
            return this.cancelEntity({});

        },
        canCancelSale(record) {
            return this.actions.cancel && !this.salesDisposed && Boolean(record?.id) && record.status === "active";
        },
        canOpenRefund(record) {
            if(this.salesDisposed || !record?.id) return false;
            return Boolean(record.refund) || (this.actions.refund === true && record.status === "canceled" && (record.restaurant_session_exists === true || record.restaurant_session_exists === 1));
        },
        openRefund(record, event) {
            if(!this.canOpenRefund(record) || this.cancelPending) return false;
            const parent = event?.currentTarget?.closest('.modal.show');
            return this.$refs.refundModal?.open(record, {parent, opener: event?.currentTarget});
        },
        async refundRecorded({saleId, refund}) {
            if(this.salesDisposed || !refund?.uuid) return;
            const detail = this.forms.entity.createUpdate.extras.modals.actions.data;
            if(String(detail?.id) === String(saleId)) this.forms.entity.createUpdate.extras.modals.actions.data = {...detail, refund};
            this.lists.entity.records.data = (this.lists.entity.records.data || []).map(record => String(record.id) === String(saleId) ? {...record, refund} : record);
            await this.listEntity({url: this.activeListUrl});
        },
        async cancelEntity({}) {
            const form = this.forms.entity.createUpdate.extras.modals.actions.data;
            if(this.cancelPending || !this.canCancelSale(form)) return false;

            const id = form.id;
            const code = form.serie_sequential || "seleccionada";
            const stockMessage = this.cancellationPolicy.restoreStock
                ? "Los productos se repondrán en el almacén según la política configurada."
                : "El stock no se modificará. Si recibes productos, registra su devolución desde Inventario.";
            this.cancelPending = true;
            let loading = false, attempted = false;
            try {
                const confirmed = await Alerts.confirmAction({
                    title: "¿Anular venta?",
                    text: `La venta ${code} quedará anulada. ${stockMessage} Las membresías vinculadas también se anularán. Esta acción no registra una devolución de dinero en caja.`,
                    actionIcon: "warning",
                    confirmTone: "danger",
                    confirmButtonText: "Anular venta"
                });
                if(!confirmed || this.salesDisposed || !this.actions.cancel || form.status !== "active" || this.forms.entity.createUpdate.extras.modals.actions.data?.id !== id) return false;

                loading = true;
                attempted = true;
                Alerts.swals({title: "Anulando venta", returnFocus: false, formValidation: true});
                const result = await Requests.patch({route: this.config.entity.routes.cancel, id});
                if(this.salesDisposed) return false;
                if(!Requests.valid({result})) {
                    Alerts.toastrs({type: "error", subtitle: result?.data?.msg || "No fue posible anular la venta. Revisa su estado e inténtalo nuevamente."});
                    return false;
                }

                const sale = result.data?.sale;
                if(this.forms.entity.createUpdate.extras.modals.actions.data?.id === id) {
                    this.forms.entity.createUpdate.extras.modals.actions.data = {...form, ...sale, status: sale?.status || "canceled"};
                }
                Alerts.toastrs({type: "success", subtitle: result.data?.msg || "Venta anulada. La anulación no registra una devolución de dinero en caja."});
                await this.listEntity({url: this.activeListUrl});
                return true;
            } catch(error) {
                if(!this.salesDisposed) Alerts.toastrs({type: "error", subtitle: "No se pudo confirmar la anulación. Revisa el estado de la venta antes de intentarlo otra vez."});
                return false;
            } finally {
                if(loading) Alerts.swals({show: false});
                this.cancelPending = false;
                if(attempted && !this.salesDisposed) this.$nextTick(() => this.restoreSaleActionFocus(id));
            }
        },
        restoreSaleActionFocus(id) {
            const modal = document.getElementById(this.forms.entity.createUpdate.extras.modals.actions.id);
            if(modal?.classList.contains("show")) {
                modal.querySelector('[aria-label="Cerrar"]')?.focus();
                return;
            }
            const reference = this.$refs[`saleActions-${id}`];
            const component = Array.isArray(reference) ? reference[0] : reference;
            component?.$el?.querySelector("button")?.focus();
        },
        clearForm({functionName}) {

            switch(functionName) {
                case "createUpdateEntity":
                    break;
            }

        },
        formErrors({functionName, type = "clear", errors = []}) {

            if(["cancelEntity"].includes(functionName)) {

                this.forms.entity.createUpdate.extras.modals.actions.errors = ["set"].includes(type) ? errors : [];

            }

        },
        validateForm({functionName, form = null, extras = null}) {

            let result = {
                bool: true
            };

            if(["cancelEntity"].includes(functionName)) {

                result.sale = [];

                if(!this.isDefined({value: form?.id})) {

                    result.sale.push(this.config.forms.errors.labels.required);
                    result.bool = false;

                }

            }

            return result;

        },
        isDefined({value}) {

            return Utils.isDefined({value});

        },
        separatorNumber(value) {

            return Utils.separatorNumber(value);

        },
        truncate({value, length}) {

            return Utils.truncate({value, length});

        },
        diffDaysLegible({diff}) {

            return Utils.diffDaysLegible({diff});

        },
        legibleFormatDate({dateString = null, type = "datetime", separator = "/"}) {

            return Utils.legibleFormatDate({dateString, type, separator});

        },
        async sendWhatsapp({data = null, action = "reportSale"}) {

            const phoneNumber = this.forms.entity.createUpdate.extras.modals.actions.data.whatsapp;
            const url = await Requests.saleReportShareUrl({document: data?.id, type: "a4"});
            if(!url) return;
            const message = Utils.getMessageWhatsapp({data, action, url});

            Utils.sendWhatsapp({phoneNumber, message});

        },
        async sendEmail({data = null, action = "reportSale"}) {

            let route = Requests.config({entity: "helpers", type: "sendEmail"});
            const url = await Requests.saleReportShareUrl({document: data?.id, type: "a4"});
            if(!url) return;
            const formJson = {id: data?.id, serie_sequential: data?.serie_sequential, email: data?.email, message: Utils.getMessageWhatsapp({data, action, url})};

            Alerts.swals({});

            let sendEmail = await Requests.post({route: route, data: formJson, id: data?.id});

            if(Requests.valid({result: sendEmail})) {

                Alerts.toastrs({type: "success", subtitle: sendEmail?.data?.msg});
                Alerts.swals({show: false});

            }else {

                Alerts.toastrs({type: "error", subtitle: sendEmail?.data?.msg});
                Alerts.swals({show: false});

            }

            Alerts.tooltips({show: false});

        },
        documentTypeLabel(documentType) {

            const value = String(documentType?.name || documentType?.code || "Comprobante").trim().toUpperCase();

            if(value.includes("BOLETA") || value === "BV") return "Boleta";
            if(value === "FACTURA" || value === "FA") return "Factura";

            return value;

        }
    },
    computed: {
        hasListCursor() { return Boolean(cursorRequest("", this.cursorListLink).data.cursor); },
        breadcrumbTitles: function() {

            return [{title: "Ventas"}, this.config.entity.page];

        },
        maxIssueDate() {

            return DateUtils.getCurrentDate("date");

        },
        branches() {

            return (this.options?.branches?.records ?? []).map(branch => ({
                code: branch.id,
                label: branch.name,
                data: branch
            }));

        },
        series: function() {

            let series = [];
            const selectedBranchId = this.lists.entity.filters.branch?.code;
            let branches = (this.options?.branches?.records ?? []);

            for(let branch of branches) {

                if(selectedBranchId && Number(branch.id) !== Number(selectedBranchId)) continue;

                for(let branchSerie of branch.series) {

                    series.push({
                        code: branchSerie.id,
                        label: `(${branch?.name}) ${branchSerie.legible_serie} - ${this.documentTypeLabel(branchSerie?.document_type)}`,
                        data: {...branchSerie, branch}
                    });

                }

            }

            return series;

        },
        holders: function() {

            return (this.options?.customers?.records ?? []).map(e => ({code: e.id, label: `${e.document_number} - ${e.name}`, data: e}));

        },
        statuses: function() {

            return (this.options?.salesHeader?.statuses ?? []).map(e => ({code: e.code, label: e.label}));

        }
    },
    watch: {
        "lists.entity.filters.branch": function(value) {
            const serie = this.lists.entity.filters.serie;
            if(!value?.code || !serie?.data?.branch?.id) return;
            if(Number(serie.data.branch.id) !== Number(value.code)) this.lists.entity.filters.serie = null;
        }
    }
};
</script>
