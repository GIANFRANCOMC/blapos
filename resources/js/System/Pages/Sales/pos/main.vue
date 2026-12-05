<template>
    <header class="pos-heading"><div><h1>POS venta</h1><p>Busca, agrega y cobra</p></div><details class="pos-shortcuts"><summary class="fg-button fg-button--secondary">Atajos</summary><div><p><kbd>F2</kbd> Buscar producto</p><p><kbd>F4</kbd> Ver ticket</p><p><kbd>F8</kbd> Revisar cobro</p><small>Ningún atajo confirma un cobro.</small></div></details></header>

    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading"/>
        <div v-else-if="initialError">
            <FgEmptyState title="No pudimos abrir el POS" description="Intenta cargar la pantalla de nuevo.">
                <button type="button" class="fg-button fg-button--secondary" @click="initializePage">Reintentar</button>
            </FgEmptyState>
        </div>
        <div v-else>
            <section v-if="hasServiceSessionContext" class="fg-sales-message mb-3" :class="{'fg-sales-message--warning': serviceSessionError}" role="status" aria-live="polite">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <strong>{{ serviceSession?.station?.name || 'Cobro de atención' }}<template v-if="serviceSession?.reference"> · {{ serviceSession.reference }}</template></strong>
                        <p class="mb-0">{{ serviceSessionError || (serviceSessionCheckoutComplete ? 'Cobro registrado. La atención quedó finalizada.' : 'Revisa el pedido y los pagos antes de confirmar el cobro.') }}</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button v-if="serviceSessionError" type="button" class="fg-button fg-button--secondary" :disabled="initialLoading || saving" @click="initializePage">Reintentar</button>
                        <a ref="serviceReturnLink" class="fg-button fg-button--secondary" :href="serviceReturnUrl">{{ serviceReturnLabel }}</a>
                    </div>
                </div>
            </section>
            <p class="visually-hidden" role="status" aria-live="polite">Ticket: {{ totalQuantity }} unidades. Total {{ currencySign() }} {{ separatorNumber(total) }}.</p>
            <nav v-if="!serviceSessionCheckoutComplete && !serviceSessionError" class="pos-mobile-nav" aria-label="Vista de venta"><button type="button" class="fg-button" :class="{'fg-button--secondary': mobileView !== 'catalog'}" :aria-pressed="mobileView === 'catalog'" @click="setMobileView('catalog')">Catálogo</button><button type="button" class="fg-button" :class="{'fg-button--secondary': mobileView !== 'ticket'}" :aria-pressed="mobileView === 'ticket'" @click="setMobileView('ticket')">Ticket · {{ totalQuantity }}</button></nav>
            <section v-if="!serviceSessionCheckoutComplete && !serviceSessionError" class="pos-workspace" :data-mobile-view="mobileView" :aria-busy="saving || undefined">
                <div class="pos-catalog" aria-label="Catálogo">

                    <FgListLoading label="Cargando el catálogo…" v-if="loading"/>
                    <template v-else>
                        <SearchInput ref="productSearch" v-model.trim="search" title="Buscar o escanear" placeholder="Nombre, código o marca · F2" aria-label="Buscar o escanear producto" @search="addExactMatch"/>
                        <p v-if="catalogNotice" class="fg-help" role="status">{{ catalogNotice }}</p>
                        <nav class="fg-pos-categories" aria-label="Categorías">
                            <button
                                type="button"
                                class="fg-pos-category"
                                :class="{'is-active': selectedCategoryId === null}" :aria-pressed="selectedCategoryId === null"
                                @click="selectedCategoryId = null">
                                <span>
                                    <strong>Todos</strong>
                                </span>
                                <small class="fg-pos-category__count">{{ catalogTotal }}</small>
                            </button>
                            <button
                                v-for="category in visibleCategories"
                                :key="category.id"
                                type="button"
                                class="fg-pos-category"
                                :class="{'is-active': selectedCategoryId === category.id}" :aria-pressed="selectedCategoryId === category.id"
                                @click="selectedCategoryId = category.id">
                                <span>
                                    <strong>{{ category.name }}</strong>
                                </span>
                                <small class="fg-pos-category__count">{{ category.sale_items_count }}</small>
                            </button>
                        </nav>


                        <FgListLoading v-if="remoteOptions.items.loading && !remoteOptions.items.page" label="Buscando productos…"/>
                        <template v-else>
                            <header class="pos-catalog__heading"><h2 class="fg-section-title">Catálogo</h2><div class="pos-view-switch" role="group" aria-label="Presentación del catálogo"><button type="button" class="fg-button fg-button--secondary" :aria-pressed="catalogView === 'grid'" @click="catalogView = 'grid'">Cuadrícula</button><button type="button" class="fg-button fg-button--secondary" :aria-pressed="catalogView === 'list'" @click="catalogView = 'list'">Lista</button></div></header>
                            <section class="pos-products" :class="{'pos-products--list': catalogView === 'list'}" aria-label="Productos">
                                <PosProductCard v-for="item in options.items.records" :key="item.id" :item="item" :quantity="quantityInCart(item.id)" :sign="currencySign(item)" :price="separatorNumber(item.price)" :disabled="saving || serviceSessionUnavailable" @detail="openItemDetail" @add="addItem"/>
                            </section>
                        </template>
                        <div v-if="remoteOptions.items.error" class="fg-sales-message" role="status">
                            No pudimos cargar el catálogo.
                            <button type="button" class="fg-button fg-button--link" @click="loadOptions('items', remoteOptions.items.page + 1)">Volver a intentar</button>
                        </div>
                        <FgEmptyState v-else-if="remoteOptions.items.loaded && !options.items.records.length" title="No encontramos productos" description="Prueba con otro nombre, código o marca."/>
                        <div v-if="remoteOptions.items.hasMore && !remoteOptions.items.error" class="text-center">
                            <button type="button" class="fg-button fg-button--secondary" :disabled="remoteOptions.items.loading" @click="loadMoreOptions('items')">
                                {{ remoteOptions.items.loading ? "Buscando productos…" : "Cargar más productos" }}
                            </button>
                        </div>
                    </template>
                </div>

                <aside ref="ticket" class="pos-ticket" aria-label="Resumen de venta" tabindex="-1">
                    <header class="pos-ticket__heading"><h2>Venta actual</h2><button type="button" class="fg-button fg-button--secondary" :disabled="!cart.length || saving" @click="requestClearCart">Vaciar</button></header>
                    <section class="pos-ticket__config">
                        <details v-if="hasOpenCashSessions" :open="!selectedCashSession || Boolean(posConfigurationIssue)">
                            <summary><span>{{ selectedCashSession?.register?.name || 'Configurar caja' }}<small>{{ selectedBranch?.name || 'Selecciona una caja abierta' }}<template v-if="selectedWarehouse"> · {{ selectedWarehouse.name }}</template></small></span><span>Cambiar</span></summary><div class="pos-ticket__settings">
                        <div v-if="hasSingleCashSession" class="fg-pos-cash-static">
                            <span>Caja activa</span>
                            <strong>{{ selectedCashSession?.register?.name || 'Caja' }}</strong>
                            <small>{{ selectedCashSession?.branch?.name || 'Sucursal no definida' }}</small>
                        </div>
                        <label v-else>
                            <span>Caja</span>
                            <FgSelect
                                v-model="selectedCashSession"
                                aria-label="Caja abierta"
                                :options="cashSessionOptions"
                                :clearable="true"
                                :searchable="false"
                                placeholder="Seleccione caja abierta"
                                @option:selected="syncFromCashSession"/>
                        </label>
                        <label v-if="hasOpenCashSessions && showWarehouseInput">
                            <span>Almacén</span>
                            <FgSelect
                                v-model="selectedWarehouse"
                                aria-label="Almacén"
                                :options="warehouseOptions"
                                :clearable="false"
                                :searchable="false"
                                placeholder="Seleccione almacén"/>
                        </label>
                        <div v-if="posConfigurationIssue" class="fg-pos-alert fg-pos-alert--danger mb-0">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span>{{ posConfigurationIssue }}</span>
                        </div>
                        </div></details>
                        <p v-if="!hasOpenCashSessions" class="fg-error" role="status">Abre una caja para registrar ventas POS.</p>
                    </section>

                    <section class="pos-ticket__items">
                        <h3 class="visually-hidden">Detalle de la venta</h3>
                        <div v-if="!cart.length" class="pos-ticket__empty"><strong>Tu ticket está vacío</strong><p>Busca un producto o escanea su código para comenzar.</p><SearchButton button-class="fg-button fg-button--secondary" label="Buscar producto" @click="focusProductSearch"/></div>
                        <article v-for="(line, index) in cart" :key="line.key || index" class="pos-ticket-line">
                            <div>
                                <ProductIdentity :product="line.item" variant="expandable"/>
                                <small>{{ currencySign(line.item) }} {{ separatorNumber(line.price) }} / unidad</small>
                            </div>
                            <div class="fg-pos-ticket-item__side">
                                <strong>{{ currencySign(line.item) }} {{ separatorNumber(lineTotal(line)) }}</strong>
                                <div class="fg-pos-ticket-item__qty">
                                    <button type="button" class="fg-button fg-button--icon fg-icon-danger" :aria-label="'Quitar una unidad de ' + line.item.name" @click="decreaseCartLine(line)">−</button>
                                    <InputNumber :model-value="line.quantity" :aria-label="`Cantidad de ${line.item.name}`" :min-value="0.001" :decimals="3" :disabled="saving" @change="setCartLineQuantity(line, $event)"/>
                                    <button type="button" class="fg-button fg-button--icon" :disabled="saving" :aria-label="'Agregar una unidad de ' + line.item.name" @click="increaseCartLine(line)">+</button>
                                    <button type="button" class="fg-button fg-button--icon fg-icon-danger" :disabled="saving" :aria-label="'Quitar ' + line.item.name + ' del ticket'" @click="removeCartLine(line)"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                                </div>
                            </div>
                        </article>
                    </section>

                    <section class="pos-ticket__checkout" aria-label="Cierre de venta">
                        <section class="fg-pos-total-box" aria-label="Total de venta">
                            <div class="fg-pos-ticket__totals">
                                <div>
                                    <span>Subtotal</span>
                                    <strong>S/ {{ separatorNumber(subtotal) }}</strong>
                                </div>
                                <div v-for="tax in taxSummary" :key="tax.tax_id">
                                    <span>{{ tax.label }}</span>
                                    <strong>S/ {{ separatorNumber(tax.amount) }}</strong>
                                </div>
                                <div v-if="!taxSummary.length">
                                    <span>IGV</span>
                                    <strong>S/ {{ separatorNumber(0) }}</strong>
                                </div>
                            </div>

                            <header class="fg-pos-ticket__header">
                                <div>
                                    <p>Total</p>
                                    <h2>S/ {{ separatorNumber(total) }}</h2>
                                    <span>{{ totalQuantity }} ítems agregados</span>
                                </div>

                            </header>
                        </section>

                        <button
                            type="button"
                            class="fg-button fg-pos-ticket__pay"
                            :disabled="saving || serviceSessionUnavailable || !hasOpenCashSessions || !cart.length || Boolean(posConfigurationIssue)"
                            :title="!hasOpenCashSessions ? 'Abre una caja para cobrar' : posConfigurationIssue || 'Revisar venta'"
                            @click="openSaleConfirmation">
                            <i class="fa-solid fa-cash-register" aria-hidden="true"></i>
                            <span>Cobrar · {{ currencySign() }} {{ separatorNumber(total) }}</span>
                        </button>
                        <small class="fg-help">F8 · Revisa los pagos antes de confirmar</small>
                    </section>
                </aside>
                <div v-if="cart.length && mobileView === 'catalog'" class="pos-cart-dock"><span>{{ totalQuantity }} unidades · {{ currencySign() }} {{ separatorNumber(total) }}</span><button type="button" class="fg-button" @click="setMobileView('ticket')">Ver ticket</button></div>
            </section>

        </div>
    </InitialLoadTransition>
    <div
        class="modal fade fg-modal fg-pos-detail-modal"
        id="fgPosItemDetailModal"
        data-bs-backdrop="static"
        tabindex="-1"
        role="dialog"
        aria-modal="true"
        aria-labelledby="fgPosItemDetailModalTitle">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content fg-modal__content">
                <div class="modal-header fg-modal__header">
                    <div>
                        <p class="fg-help mb-1">Catálogo comercial</p>
                        <h2 id="fgPosItemDetailModalTitle" class="modal-title fg-modal__title">
                            Detalle del catálogo
                        </h2>
                        <ProductIdentity v-if="selectedItemDetail" class="mt-1" :product="selectedItemDetail"/>
                    </div>
                    <button type="button" class="fg-button fg-button--icon" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="modal-body fg-modal__body fg-pos-detail-modal__body">
                    <div class="fg-pos-detail-modal__hero" :style="itemCardStyle(selectedItemDetail || {})">
                        <span class="fg-pos-product__image" :style="itemImageStyle(selectedItemDetail || {})" aria-hidden="true">
                            <i :class="itemIcon(selectedItemDetail || {})"></i>
                        </span>
                        <div>
                            <strong>{{ itemTypeLabel(selectedItemDetail) }}</strong>
                            <span>{{ currencySign(selectedItemDetail) }} {{ separatorNumber(selectedItemDetail?.price) }}</span>
                        </div>
                    </div>

                    <CatalogImageGallery v-if="selectedItemDetail?.image_urls?.length" :key="selectedItemDetail.id"
                        :urls="selectedItemDetail.image_urls" :name="selectedItemDetail.name"/>

                    <dl class="fg-pos-detail-modal__list">
                        <div>
                            <dt>Marca</dt>
                            <dd>{{ selectedItemDetail?.brand?.name || 'Sin marca' }}</dd>
                        </div>
                        <div>
                            <dt>Descripción</dt>
                            <dd>{{ selectedItemDetail?.description || 'Sin descripción registrada' }}</dd>
                        </div>
                        <div>
                            <dt>Categorías</dt>
                            <dd>{{ formattedItemCategories(selectedItemDetail) }}</dd>
                        </div>
                        <div>
                            <dt>IGV exonerado</dt>
                            <dd>{{ boolLabel(itemIsIgvExempt(selectedItemDetail)) }}</dd>
                        </div>
                        <div>
                            <dt>Incluye IGV</dt>
                            <dd>{{ itemIsIgvExempt(selectedItemDetail) ? 'No aplica' : boolLabel(includesTax(selectedItemDetail)) }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="fg-button" @click="addItem(selectedItemDetail)" data-bs-dismiss="modal">
                        <span>Agregar al detalle</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div
        class="modal fade fg-modal fg-pos-sale-modal"
        id="fgPosSaleConfirmationModal"
        data-bs-backdrop="static"
        tabindex="-1"
        role="dialog"
        aria-modal="true"
        aria-labelledby="fgPosSaleConfirmationModalTitle">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content fg-modal__content">
                <div class="modal-header fg-modal__header">
                    <div>
                        <p class="fg-help mb-1">POS venta</p>
                        <h2 id="fgPosSaleConfirmationModalTitle" class="modal-title fg-modal__title">
                            Revisar y cobrar
                        </h2>
                    </div>
                    <button type="button" class="fg-button fg-button--icon" :disabled="saving" data-bs-dismiss="modal" aria-label="Cerrar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="modal-body fg-modal__body fg-pos-sale-modal__body">
                    <p v-if="saleError" class="fg-sales-message fg-error" role="alert">{{ saleError }}</p>
                    <section class="fg-pos-sale-document" data-validation-field="serie" aria-label="Comprobante de pago">
                        <label v-if="hasMultipleSeries">
                            <span class="fg-pos-field-label">
                                <span>Comprobante</span>
                            </span>
                            <FgSelect
                                :disabled="saving"
                                v-model="selectedSerie"
                                :options="serieOptions"
                                :clearable="false"
                                :searchable="false"
                                placeholder="Seleccione comprobante"/>
                        </label>
                        <div v-else class="fg-pos-sale-static-field">
                            <span>Comprobante</span>
                            <strong>{{ selectedSerieLabel }}</strong>
                            <small v-if="!selectedSerie">No hay comprobantes disponibles para esta sucursal.</small>
                        </div>
                    </section>

                    <section class="fg-pos-sale-customer" data-validation-field="holder" aria-label="Cliente de la venta">
                        <label>
                            <span class="fg-pos-field-label">
                                <span>Cliente</span>
                                <AddCustomer
                                    triggerLabel="Agregar"
                                    :options="customerQuickCreateOptions"
                                    :load-validation="loadCustomerValidation"
                                    @postAction="addCustomerPostAction"/>
                            </span>
                            <FgSelect
                                :disabled="saving"
                                v-model="selectedCustomer"
                                aria-label="Cliente"
                                :options="customerOptions"
                                :clearable="false"
                                :searchable="true"
                                :filterable="false"
                                :loading="remoteOptions.customers.loading"
                                placeholder="Seleccione cliente"
                                @open="openOptions('customers')"
                                @search="searchOptions('customers', $event)">
                                <template #list-footer>
                                    <li v-if="remoteOptions.customers.hasMore" class="px-2 py-1">
                                        <button type="button" class="fg-button fg-button--link" @mousedown.prevent @click.stop="loadMoreOptions('customers')">Cargar más clientes</button>
                                    </li>
                                </template>
                            </FgSelect>
                        </label>
                    </section>

                    <section class="fg-pos-sale-summary" aria-label="Resumen de importes">
                        <div class="fg-document-tax-summary__row">
                            <span>Subtotal</span>
                            <strong>S/ {{ separatorNumber(subtotal) }}</strong>
                        </div>
                        <div v-for="tax in taxSummary" :key="`summary-${tax.tax_id}`" class="fg-document-tax-summary__row">
                            <span>{{ tax.label }}</span>
                            <strong>S/ {{ separatorNumber(tax.amount) }}</strong>
                        </div>
                        <div v-if="!taxSummary.length" class="fg-document-tax-summary__row">
                            <span>IGV</span>
                            <strong>S/ {{ separatorNumber(0) }}</strong>
                        </div>
                        <div class="fg-document-tax-summary__row is-total">
                            <span>Total</span>
                            <strong>S/ {{ separatorNumber(total) }}</strong>
                        </div>
                    </section>
                    <section v-if="optionalTaxes.length" class="fg-document-settlement__taxes" aria-label="Impuestos extras">
                        <label class="fg-field__label">Impuestos extras</label>
                        <template v-for="tax in optionalTaxes" :key="`pos-optional-tax-${tax.id}`">
                            <label class="fg-check fg-document-settlement__tax-option">
                                <input
                                    v-model="selectedTaxIds"

                                    type="checkbox"
                                    :value="tax.id"
                                    @change="syncSelectedTaxQuantity(tax)">
                                <span class="fg-check__text">
                                    <strong>{{ tax.name }}</strong>
                                    <small>{{ taxLabel(tax) }}</small>
                                </span>
                            </label>
                            <InputNumber
                                    :disabled="saving"
                                v-if="isFixedTax(tax) && selectedTaxIds.includes(tax.id)"
                                v-model="selectedTaxQuantities[tax.id]"
                                title=""
                                :inputClass="['form-control', 'fg-tax-quantity']"
                                :decimals="0"
                                :minValue="taxQuantityMinimum(tax)"
                                :maxValue="taxQuantityMaximum(tax)"
                                :hasNegative="false"
                                @change="normalizeSelectedTaxQuantity(tax.id)">
                                <template v-slot:inputGroupPrepend>
                                    <span class="fg-field__prefix fg-tax-quantity__label">Veces</span>
                                </template>
                            </InputNumber>
                        </template>
                    </section>

                    <section class="fg-pos-sale-payments" data-validation-field="payments" aria-label="Pagos de la venta">
                        <header>
                            <div>
                                <strong>Métodos de pago</strong>
                                <small class="fg-help">{{ showPaymentEditor ? 'Ajusta los importes antes de confirmar si el pago es mixto.' : 'Revisa cómo se registrará el pago de esta venta.' }}</small>
                            </div>
                            <button type="button" class="fg-pos-payments__add fg-button fg-button--secondary" :aria-expanded="showPaymentEditor" aria-controls="fgPosPaymentEditor" @click="showPaymentEditor = !showPaymentEditor">
                                <span>{{ showPaymentEditor ? 'Ocultar edición' : 'Cambiar método de pago' }}</span>
                            </button>
                        </header>

                        <div v-if="!showPaymentEditor" class="fg-pos-payments-summary fg-document-payments">
                            <div v-for="payment in paymentSummary" :key="`confirm-summary-${payment.uid}`" class="fg-document-payment-summary__row">
                                <span>{{ payment.label }}<small v-if="payment.reference" class="d-block fg-help">{{ payment.reference }}</small></span>
                                <strong>S/ {{ separatorNumber(payment.amount) }}</strong>
                            </div>
                        </div>

                        <div v-else id="fgPosPaymentEditor" class="fg-pos-payments-editor">
                            <article v-for="(payment, index) in payments" :key="`confirm-${payment.uid}`" class="fg-pos-payment" :class="{'fg-pos-payment--with-variant': paymentVariantOptions(payment).length}">
                                <FgSelect
                                :disabled="saving"
                                    v-model="payment.method"
                                    :aria-label="`Medio de pago ${index + 1}`"
                                    :options="paymentMethodOptions"
                                    :clearable="false"
                                    :searchable="true"
                                    placeholder="Método"
                                    @update:modelValue="syncPaymentVariant(payment)">
                                    <template #selected-option="{ label, data }">
                                        <span class="fg-payment-select-option">
                                            <img v-if="paymentAssetUrl(data)" :src="paymentAssetUrl(data)" alt="" class="fg-payment-select-option__image">
                                            <span>{{ label }}</span>
                                        </span>
                                    </template>
                                    <template #option="{ label, data }">
                                        <span class="fg-payment-select-option">
                                            <img v-if="paymentAssetUrl(data)" :src="paymentAssetUrl(data)" alt="" class="fg-payment-select-option__image">
                                            <span>{{ label }}</span>
                                        </span>
                                    </template>
                                </FgSelect>
                                <FgSelect
                                :disabled="saving"
                                    v-if="paymentVariantOptions(payment).length"
                                    v-model="payment.variant"
                                    :aria-label="`Variante del medio ${index + 1}`"
                                    :options="paymentVariantOptions(payment)"
                                    :clearable="false"
                                    :searchable="true"
                                    placeholder="Variante">
                                    <template #selected-option="{ label, data }">
                                        <span class="fg-payment-select-option">
                                            <img v-if="paymentAssetUrl(data)" :src="paymentAssetUrl(data)" alt="" class="fg-payment-select-option__image">
                                            <span>{{ label }}</span>
                                        </span>
                                    </template>
                                    <template #option="{ label, data }">
                                        <span class="fg-payment-select-option">
                                            <img v-if="paymentAssetUrl(data)" :src="paymentAssetUrl(data)" alt="" class="fg-payment-select-option__image">
                                            <span>{{ label }}</span>
                                        </span>
                                    </template>
                                </FgSelect>
                                <InputNumber
                                    :disabled="saving"
                                    v-model="payment.amount"
                                    :data-validation-field="`payments.${index}.amount`"
                                    :aria-label="`Importe del método ${index + 1}`"
                                    title=""
                                    :titleClass="[]"
                                    :inputClass="['form-control', 'fg-document-payment-amount']"
                                    :minValue="0">
                                    <template v-slot:inputGroupPrepend>
                                        <span class="fg-field__prefix">S/</span>
                                    </template>
                                </InputNumber>
                                <button
                                    type="button"
                                    class="fg-pos-payment__remove fg-button fg-button--icon fg-button--danger"
                                    :disabled="saving || payments.length === 1"
                                    @click="removePayment(index)"
                                    aria-label="Quitar método de pago">
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                </button>
                                <InputText
                                    v-if="paymentRequiresReference(payment)"
                                    v-model.trim="payment.reference"
                                    :data-validation-field="`payments.${index}.reference`"
                                    class="fg-pos-payment__reference"
                                    title="Referencia del pago"
                                    :aria-label="`Referencia del método ${index + 1}`"
                                    :isRequired="true"
                                    :maxlength="100"
                                    :disabled="saving"
                                    help="Código de la operación o del comprobante."/>
                            </article>

                            <button type="button" class="fg-pos-payments__add fg-pos-payments__add-row fg-button fg-button--link" :disabled="saving" @click="addPayment(false)">
                                <span>Agregar método</span>
                            </button>
                        </div>

                        <p v-if="paymentDifference !== 0" class="fg-pos-payments__difference" role="status">
                            {{ paymentDifference > 0 ? "Falta registrar" : "El pago supera el total por" }}
                            S/ {{ separatorNumber(Math.abs(paymentDifference)) }}.
                        </p>
                        <p v-if="paymentReferenceIssue" class="fg-help mb-0" role="status">{{ paymentReferenceIssue }}</p>
                    </section>
                </div>

                <div class="modal-footer fg-modal__footer">
                    <button type="button" class="fg-button fg-button--secondary" :disabled="saving" data-bs-dismiss="modal">Cerrar</button>
                    <button
                        type="button"
                        class="fg-button"
                        :disabled="saving || !canSubmit"
                        @click="confirmSale">
                        <span>{{ saving ? 'Confirmando cobro' : 'Confirmar cobro' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import {navbarItem} from "@System/Layout/Menu.js";
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";
import * as Utils from "@System/Helpers/Utils.js";
import {createOptionSearch} from "@/Shared/Options.js";
import AddCustomer from "@System/Components/Customers/AddCustomer.vue";
import {requestCustomerValidation} from "@System/Components/Customers/customerValidation.js";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
import ProductIdentity from "@System/Components/Generics/ProductIdentity.vue";
import CatalogImageGallery from "@System/Components/Catalogs/CatalogImageGallery.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import SearchButton from "@/Shared/SearchButton.vue";
import PosProductCard from "./PosProductCard.vue";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";

export default {
    mixins: [InitialPageMixin, createOptionSearch("items", "customers")],
    components: {
        CatalogImageGallery,
        ProductIdentity,
        PosProductCard,
        SearchInput,
        SearchButton,
        AddCustomer,
        InputNumber,
        InputText
    },
    data() {
        return {
            config: Requests.config({entity: "sales"}),
            loading: false,
            saving: false,
            search: "",
            catalogView: "grid",
            mobileView: "catalog",
            catalogNotice: "",
            lineSequence: 0,
            scanRequestSequence: 0,
            saleError: "",
            showPaymentEditor: false,
            selectedCategoryId: null,
            branches: [],
            warehouses: [],
            optionOrigin: "sales-pos",
            initialError: false,
            options: {items: {records: []}, customers: {records: []}},
            customerConfig: {},
            catalogTotal: 0,
            categories: [],
            currencies: [],
            taxes: [],
            paymentMethods: [],
            cashSessions: [],
            selectedBranch: null,
            selectedSerie: null,
            selectedWarehouse: null,
            selectedCustomer: null,
            selectedPaymentMethod: null,
            selectedCashSession: null,
            selectedItemDetail: null,
            selectedTaxIds: [],
            selectedTaxQuantities: {},
            payments: [],
            cart: [],
            serviceSessionId: null,
            serviceSession: null,
            serviceSessionUnavailable: new URLSearchParams(window.location.search).has("service_session_id"),
            hasServiceSessionContext: new URLSearchParams(window.location.search).has("service_session_id"),
            serviceSessionError: "",
            serviceSessionCheckoutComplete: false,
            serviceSessionRequestSequence: 0,
            posFeedbackAbort: null,
            posDisposed: false
        };
    },
    computed: {
        breadcrumbTitles() {
            return [{title: "Ventas"}, {title: "POS venta", active: true}];
        },
        branchOptions() {
            return this.branches.map(branch => ({...branch, label: branch.name}));
        },
        warehouseOptions() {
            const branchId = this.selectedBranch?.id;
            return this.warehouses
                .filter(warehouse => warehouse?.status === "active" && (!branchId || warehouse.branch_id === branchId))
                .map(warehouse => ({...warehouse, label: warehouse.name}));
        },
        serieOptions() {
            return (this.selectedBranch?.series || [])
                .filter(serie => serie?.status === "active")
                .map(serie => ({
                    ...serie,
                    label: this.serieLabel(serie)
                }));
        },
        hasMultipleSeries() {
            return this.serieOptions.length > 1;
        },
        selectedSerieLabel() {
            return this.selectedSerie ? this.serieLabel(this.selectedSerie) : "Sin comprobante asignado";
        },
        customerOptions() {
            return this.options.customers.records.map(customer => ({...customer, label: customer.name}));
        },
        customerQuickCreateOptions() {
            return {
                identityDocumentTypes: this.customerConfig?.identityDocumentTypes || [],
                genders: this.customerConfig?.genders || [],
                statuses: this.customerConfig?.statuses || [],
                customerBirthdatePolicy: this.customerConfig?.customerBirthdatePolicy,
                validation: this.customerConfig?.validation
            };
        },
        paymentMethodOptions() {
            return this.paymentMethods.map(method => ({...method, code: method.id, label: method.name, data: method}));
        },
        cashSessionOptions() {
            return this.cashSessions
                .filter(session => !this.serviceSession || session.branch_id === this.serviceSession.branch_id)
                .map(session => ({
                    ...session,
                    label: `${session.register?.name || 'Caja'} - ${session.branch?.name || 'Sucursal'}`
                }));
        },
        hasOpenCashSessions() {
            return this.cashSessionOptions.length > 0;
        },
        hasSingleCashSession() {
            return this.cashSessionOptions.length === 1;
        },
        showWarehouseInput() {
            return this.warehouseOptions.length > 1;
        },
        posConfigurationIssue() {
            if(!this.hasOpenCashSessions || !this.selectedBranch) return null;

            if(!this.serieOptions.length) {
                return "Esta sucursal no tiene una serie activa. Crea o activa una serie antes de vender.";
            }

            if(!this.warehouseOptions.length) {
                return "Esta sucursal no tiene un almacén activo. Crea o activa un almacén antes de vender.";
            }

            return null;
        },
        activePosScopeLabel() {
            const cash = this.selectedCashSession?.register?.name || "Caja no seleccionada";
            const branch = this.selectedBranch?.name || this.selectedCashSession?.branch?.name || "Sucursal no seleccionada";
            const warehouse = this.selectedWarehouse?.name || "Almacén no seleccionado";

            return [cash, branch, warehouse].join(" · ");
        },
        visibleCategories() {
            return this.categories.filter(category => category.sale_items_count > 0);
        },
        totalQuantity() {
            return Utils.sum(this.cart.map(line => line.quantity));
        },
        grossSubtotal() {
            return Utils.sum(this.cart.map(line => this.lineTotal(line)));
        },
        subtotal() {
            return Utils.subtract(this.grossSubtotal, this.includedTaxTotal);
        },
        requiredTaxes() {
            return this.taxes.filter(tax => this.taxIsRequired(tax?.data || tax));
        },
        optionalTaxes() {
            return this.taxes.filter(tax => !this.taxIsRequired(tax?.data || tax));
        },
        appliedTaxes() {
            return this.taxes.filter(tax => {
                const data = tax?.data || tax;
                return this.taxIsRequired(data) || this.selectedTaxIds.includes(data.id);
            });
        },
        taxSummary() {
            return this.appliedTaxes.map(tax => {
                const taxData = tax?.data || tax || {};
                const line = this.calculateSaleTaxLine(taxData);

                return {
                    tax_id: taxData.id ?? tax.code ?? tax.id,
                    name: taxData.name ?? tax.label ?? "IGV",
                    label: this.taxLabel(taxData),
                    rate: Number(taxData.rate ?? taxData.percentage ?? 0),
                    calculation_type: taxData.calculation_type || "percentage",
                    operation_type: taxData.operation_type || "addition",
                    is_required: this.taxIsRequired(taxData),
                    quantity: this.isFixedTax(taxData) ? this.selectedTaxQuantity(taxData.id) : 1,
                    base_amount: Number(line.baseAmount || 0),
                    total_impact: Number(line.totalImpact || 0),
                    amount: Number(line.amount || 0)
                };
            });
        },
        totalTax() {
            return Utils.sum(this.taxSummary.map(tax => tax.amount));
        },
        taxImpactTotal() {
            return Utils.sum(this.taxSummary.map(tax => tax.total_impact));
        },
        includedTaxTotal() {
            return Utils.subtract(this.totalTax, this.taxImpactTotal);
        },
        total() {
            return Utils.sum([this.grossSubtotal, this.taxImpactTotal]);
        },
        paymentsTotal() {
            return Utils.sum(this.payments.map(payment => payment.amount));
        },
        paymentSummary() {
            return this.payments
                .filter(payment => payment.method)
                .map(payment => ({
                    uid: payment.uid,
                    label: payment.variant?.label || payment.method?.label || payment.method?.name || "Método de pago",
                    amount: Number(payment.amount || 0),
                    reference: String(payment.reference || "").trim()
                }));
        },
        paymentReferenceIssue() {
            const missing = this.payments.find(payment => this.paymentRequiresReference(payment) && !String(payment.reference || "").trim());
            return missing ? `Ingresa la referencia del pago con ${missing.variant?.label || missing.method?.label || missing.method?.name || 'el método seleccionado'}.` : "";
        },
        paymentDifference() {
            return Utils.subtract(this.total, this.paymentsTotal);
        },
        canSubmit() {
            return !this.saving && this.cart.length > 0
                && !this.serviceSessionUnavailable
                && this.hasOpenCashSessions
                && this.selectedBranch
                && this.selectedSerie
                && this.selectedWarehouse
                && this.selectedCustomer
                && this.selectedCashSession
                && this.payments.length > 0
                && this.payments.every(payment => payment.method && Number(payment.amount || 0) > 0)
                && !this.paymentReferenceIssue
                && this.paymentDifference === 0;
        },
        serviceReturnLabel() {
            return this.serviceSession?.session_type === "catalog_service" ? "Volver a Servicios en curso" : "Volver a POS restaurante";
        },
        serviceReturnUrl() {
            const params = new URLSearchParams();
            if(this.serviceSession?.branch_id) params.set("branch_id", this.serviceSession.branch_id);
            const page = this.serviceSession?.session_type === "catalog_service" ? "services" : "restaurant";
            if(page === "restaurant" && this.serviceSession?.station?.service_floor_id) params.set("service_floor_id", this.serviceSession.station.service_floor_id);
            return `/service_operations/${page}${params.size ? `?${params}` : ""}`;
        }
    },
    watch: {
        search(value) {
            this.catalogNotice = "";
            this.scanRequestSequence++;
            this.searchOptions("items", value);
        },
        selectedCategoryId() {
            this.scanRequestSequence++;
            this.resetOptions("items");
            this.searchOptions("items", this.search);
        },
        total() {
            this.syncDefaultPaymentAmount();
        }
    },
    async mounted() {
        navbarItem("menu-parent-operations", {addClass: "open"});
        navbarItem("menu-sales-pos", {addClass: "active"});
        window.addEventListener("keydown", this.handlePosShortcut);
        document.getElementById("fgPosSaleConfirmationModal")?.addEventListener("hide.bs.modal", this.guardSaleClose);
        await this.initializePage();
    },
    beforeUnmount() {
        this.posDisposed = true;
        window.removeEventListener?.("keydown", this.handlePosShortcut);
        this.serviceSessionRequestSequence++;
        this.scanRequestSequence++;
        this.posFeedbackAbort?.abort();
        document.getElementById?.("fgPosSaleConfirmationModal")?.removeEventListener("hide.bs.modal", this.guardSaleClose);
    },
    methods: {
        guardSaleClose(event) {
            if(this.saving) event.preventDefault();
        },
        loadCustomerValidation() {
            return requestCustomerValidation(Requests, this.config.routes.initParams, "pos");
        },
        async initializePage() {
            if(this.saving || this.posDisposed) return;
            if(this.hasServiceSessionContext) this.serviceSessionUnavailable = true;
            this.initialLoading = true;
            const ready = await this.loadInitialParams(async () => {
                const loaded = await this.initParams();
                this.initialError = !loaded;
                if(loaded) await this.preloadServiceSession();
                return loaded;
            });
            if(ready) await this.openOptions("items");
        },
        optionFilters(entity) {
            return entity === "items" ? {category_id: this.selectedCategoryId} : undefined;
        },
        taxLabel(tax = {}) {
            const name = tax?.name || "IGV";
            const rate = Number(tax?.rate || 0);
            const calculationType = tax?.calculation_type || "percentage";
            const operationType = tax?.operation_type || "addition";
            const sign = operationType === "subtraction" ? "-" : "+";

            if(calculationType === "fixed") {
                return `${name} ${sign} S/ ${this.separatorNumber(rate)}`;
            }

            return `${name} ${sign}${this.separatorNumber(rate)}%`;
        },
        isFixedTax(tax = {}) {
            return (tax?.calculation_type || "percentage") === "fixed";
        },
        taxQuantityMinimum(tax = {}) {
            return Math.max(1, Number(tax?.min_apply_quantity ?? 1));
        },
        taxQuantityMaximum(tax = {}) {
            return tax?.max_apply_quantity == null ? undefined : Math.max(this.taxQuantityMinimum(tax), Number(tax.max_apply_quantity));
        },
        taxById(taxId) {
            return this.taxes.find(tax => Number((tax?.data || tax)?.id) === Number(taxId))?.data || this.taxes.find(tax => Number(tax?.id) === Number(taxId)) || {};
        },
        clampTaxQuantity(taxId, quantity) {
            const tax = this.taxById(taxId);
            const minimum = this.taxQuantityMinimum(tax);
            const maximum = this.taxQuantityMaximum(tax);
            const normalized = Math.max(minimum, parseInt(Number(quantity || minimum), 10));

            return maximum === undefined ? normalized : Math.min(normalized, maximum);
        },
        selectedTaxQuantity(taxId) {
            return this.clampTaxQuantity(taxId, this.selectedTaxQuantities[taxId]);
        },
        normalizeSelectedTaxQuantity(taxId) {
            this.selectedTaxQuantities[taxId] = this.clampTaxQuantity(taxId, this.selectedTaxQuantities[taxId]);
        },
        syncSelectedTaxQuantity(tax = {}) {
            if(!this.isFixedTax(tax)) return;
            this.selectedTaxQuantities[tax.id] = this.selectedTaxIds.includes(tax.id) ? this.taxQuantityMinimum(tax) : 0;
        },
        taxIsRequired(tax = {}) {
            return [true, 1, "1", "true"].includes(tax?.is_required);
        },
        isIgvTax(tax = {}) {
            const code = String(tax?.code || "").toUpperCase();
            const name = String(tax?.name || "").toUpperCase();

            return code.includes("IGV") || name === "IGV";
        },
        calculateSaleTaxLine(tax = {}) {
            const isIgvTax = this.isIgvTax(tax);
            const quantity = this.isFixedTax(tax) ? this.selectedTaxQuantity(tax.id) : 1;
            const lines = this.cart.map(line => ({
                total: this.lineTotal(line),
                includesTax: this.includesTax(line.item),
                exempt: isIgvTax && this.itemIsIgvExempt(line.item)
            }));
            const result = Utils.documentTax(tax, lines, quantity);

            return {
                baseAmount: this.fixedNumber(result.baseAmount),
                amount: this.fixedNumber(result.amount),
                totalImpact: this.fixedNumber(result.totalImpact)
            };
        },
        async initParams() {
            this.loading = true;
            const result = await Requests.get({route: this.config.routes.initParams, data: {page: "pos"}});
            this.loading = false;

            if(!Requests.valid({result})) return false;

            const data = result.data.config;
            this.branches = data.branches?.records || [];
            this.warehouses = data.warehouses?.records || [];
            this.customerConfig = data.customers || {};
            const defaultCustomer = data.customers?.records?.[0];
            this.catalogTotal = data.items?.total || 0;
            this.categories = data.categories?.records || [];
            this.currencies = data.currencies?.records || [];
            this.taxes = data.taxes?.records || [];
            this.paymentMethods = data.paymentMethods?.records || [];
            this.cashSessions = data.cashSessions?.records || [];

            this.selectedBranch = this.branchOptions[0] || null;
            this.selectedCustomer = defaultCustomer ? {...defaultCustomer, label: defaultCustomer.name} : null;
            this.selectedPaymentMethod = this.paymentMethodOptions[0] || null;
            this.selectedCashSession = this.cashSessionOptions[0] || null;
            this.syncFromCashSession();
            this.resetPayments();
            Alerts.tooltips({});
            return true;
        },
        async preloadServiceSession() {
            if(!this.hasServiceSessionContext) return;
            const sequence = ++this.serviceSessionRequestSequence;
            const sessionId = Number(new URLSearchParams(window.location.search).get("service_session_id"));
            this.serviceSessionUnavailable = true;
            this.serviceSessionError = "";
            this.serviceSessionCheckoutComplete = false;
            this.serviceSessionId = null;
            this.serviceSession = null;
            this.cart = [];
            if(!Number.isSafeInteger(sessionId) || sessionId <= 0) {
                this.serviceSessionError = "El enlace de la atención no es válido. Vuelve al restaurante y selecciona la mesa.";
                return;
            }

            const serviceRoutes = Requests.config({entity: "service_operations"}).routes;
            const result = await Requests.get({route: `${serviceRoutes.sessions}/${sessionId}`});
            if(this.posDisposed || sequence !== this.serviceSessionRequestSequence) return;

            if(!Requests.valid({result})) {
                this.serviceSessionError = "No fue posible consultar la atención. Reintenta o vuelve al restaurante para revisar la mesa.";
                return;
            }

            const session = result.data.data;
            if(!["pending", "in_progress"].includes(session.status)) {
                this.serviceSessionError = "La atención ya fue finalizada o cancelada. No puede volver a cobrarse.";
                return;
            }
            const branch = this.branchOptions.find(branch => branch.id === session.branch_id);
            if(!branch) {
                this.serviceSessionError = "La sucursal de esta atención no está disponible para tu usuario.";
                return;
            }

            this.serviceSessionId = session.id;
            this.serviceSession = session;
            this.selectedBranch = branch;
            this.selectedCashSession = this.cashSessionOptions.find(cash => cash.branch_id === session.branch_id) || null;
            this.syncFromCashSession();

            if(session.customer) {
                this.selectedCustomer = {...session.customer, label: session.customer.name};
            }

            const details = session.items || [];
            if(details.some(detail => !detail.item)) {
                this.serviceSessionError = "Hay ítems de la atención que ya no están disponibles. Revisa el pedido en el restaurante antes de cobrar.";
                return;
            }
            this.cart = details.map(detail => ({
                key: `service-${++this.lineSequence}`,
                item: detail.item,
                quantity: Number(detail.quantity || 1),
                price: Number(detail.unit_price ?? detail.item.price ?? 0)
            }));
            this.resetPayments();

            if(!this.cart.length) {
                this.serviceSessionError = "La atención no contiene pedidos disponibles para cobrar.";
                return;
            }
            this.serviceSessionUnavailable = false;
        },
        syncBranchDependents() {
            this.selectedSerie = this.serieOptions[0] || null;
            this.selectedWarehouse = this.warehouseOptions[0] || null;
            this.selectedCashSession = this.cashSessionOptions[0] || null;
        },
        syncFromCashSession() {
            const branchId = this.selectedCashSession?.branch_id;

            this.selectedBranch = this.branchOptions.find(branch => branch.id === branchId) || this.selectedBranch || this.branchOptions[0] || null;
            this.selectedSerie = this.serieOptions[0] || null;
            this.selectedWarehouse = this.warehouseOptions[0] || null;
        },
        serieLabel(serie) {
            const documentType = serie?.document_type || serie?.documentType || {};
            const documentName = this.documentTypeLabel(documentType);
            const serieName = serie?.legible_serie || serie?.serie || serie?.code || serie?.name || "";

            return [serieName, documentName].filter(Boolean).join(" - ");
        },
        documentTypeLabel(documentType) {
            const value = String(documentType?.name || documentType?.code || "Comprobante").trim().toUpperCase();

            if(value.includes("BOLETA") || value === "BV") return "Boleta";
            if(value === "FACTURA" || value === "FA") return "Factura";

            return value;
        },
        defaultPaymentMethod() {
            return this.paymentMethodOptions.find(method => {
                const name = String(method.name || method.label || "").toLowerCase();
                const code = String(method.code || "").toLowerCase();

                return method.is_default || code.includes("cash") || name.includes("efectivo");
            }) || this.paymentMethodOptions[0] || null;
        },
        paymentAssetUrl(record) {

            const path = record?.image_path || record?.data?.image_path;

            if(!path) return "";

            if(/^https?:\/\//i.test(path) || path.startsWith("/")) return path;

            return `/${path}`;

        },
        paymentVariantOptions(payment) {

            const method = payment?.method?.data || payment?.method || {};
            const variants = method.supports_variants ? (method.variants || []) : [];

            return variants
                .filter(variant => variant.status !== "inactive")
                .map(variant => ({
                    code: variant.id,
                    label: variant.name,
                    data: variant
                }));

        },
        syncPaymentVariant(payment) {

            if(!payment) return;

            const options = this.paymentVariantOptions(payment);

            if(options.length === 0) {
                payment.variant = null;
                return;
            }

            const current = options.find(option => Number(option.code) === Number(payment.variant?.code));
            payment.variant = current || options.find(option => option.data?.is_default) || options[0];

        },
        paymentRequiresReference(payment) {
            return Boolean(payment?.variant?.data?.requires_reference ?? payment?.method?.data?.requires_reference ?? payment?.method?.requires_reference);
        },
        paymentReference(payment) {
            const reference = String(payment.reference || "").trim();
            return reference || (this.paymentRequiresReference(payment) ? "" : "POS");
        },
        resetPayments() {
            const payment = {
                uid: Date.now(),
                method: this.defaultPaymentMethod(),
                variant: null,
                amount: this.fixedNumber(this.total),
                reference: ""
            };

            this.syncPaymentVariant(payment);
            this.payments = [payment];
            this.showPaymentEditor = false;
        },
        syncDefaultPaymentAmount() {
            if(this.payments.length !== 1) return;

            this.payments[0].amount = this.fixedNumber(this.total);
        },
        addPayment(openEditor = true) {
            if(openEditor) {
                this.showPaymentEditor = true;
            }

            const payment = {
                uid: Date.now() + this.payments.length,
                method: this.paymentMethodOptions.find(method => !this.payments.some(payment => payment.method?.id === method.id)) || this.paymentMethodOptions[0] || null,
                variant: null,
                amount: Math.max(this.fixedNumber(this.paymentDifference), 0),
                reference: ""
            };

            this.syncPaymentVariant(payment);
            this.payments.push(payment);
        },
        removePayment(index) {
            if(this.payments.length === 1) return;

            this.payments.splice(index, 1);
            this.syncDefaultPaymentAmount();
        },
        addItem(item) {
            if(this.saving || this.serviceSessionUnavailable) return;
            const line = this.cart.find(row => row.item.id === item.id);

            if(line) {
                this.increaseCartLine(line);
                return;
            }

            this.cart.push({
                key: `pos-${++this.lineSequence}`,
                item,
                quantity: 1,
                price: Number(item.price || 0)
            });
        },
        decreaseItem(itemId) {
            const line = this.cart.find(row => row.item.id === itemId);
            if(line) this.decreaseCartLine(line);
        },
        increaseCartLine(line) {
            if(this.saving || !this.cart.includes(line)) return;
            line.quantity = Utils.sum([line.quantity, 1]);
        },
        decreaseCartLine(line) {
            if(this.saving || !this.cart.includes(line)) return;
            line.quantity = Utils.subtract(line.quantity, 1);
            if(line.quantity <= 0) {
                this.cart = this.cart.filter(row => row !== line);
            }
        },
        quantityInCart(itemId) {
            return Utils.sum(this.cart.filter(row => row.item.id === itemId).map(row => row.quantity));
        },
        setCartLineQuantity(line, value) {
            const quantity = Number(value);
            if(this.saving || !this.cart.includes(line) || !Number.isFinite(quantity) || quantity <= 0) return;
            line.quantity = quantity;
        },
        removeCartLine(line) {
            if(this.saving) return;
            this.cart = this.cart.filter(row => row !== line);
        },
        async requestClearCart() {
            if(this.saving || !this.cart.length) return;
            if(await Alerts.confirmAction({title: "¿Vaciar el ticket?", text: "Se quitarán todos los productos de esta venta.", confirmButtonText: "Vaciar ticket", confirmTone: "danger"})) {
                if(this.saving || this.posDisposed) return;
                this.clearCart();
                this.focusProductSearch();
            }
        },
        setMobileView(view) {
            this.mobileView = view;
            this.$nextTick(() => { if(view === "ticket") this.$refs.ticket?.focus({preventScroll: true}); });
        },
        focusProductSearch() {
            this.mobileView = "catalog";
            this.$nextTick(() => this.$refs.productSearch?.focus());
        },
        handlePosShortcut(event) {
            if(event.defaultPrevented || event.repeat || event.altKey || event.ctrlKey || event.metaKey || this.saving || this.initialLoading || this.initialError || this.serviceSessionUnavailable) return;
            if(document.querySelector(".modal.show, .swal2-container")) return;
            if(!["F2", "F4", "F8"].includes(event.key)) return;
            event.preventDefault();
            if(event.key === "F2") this.focusProductSearch();
            if(event.key === "F4") this.setMobileView("ticket");
            if(event.key === "F8") this.openSaleConfirmation();
        },
        async addExactMatch() {
            const term = String(this.search || "").trim();
            if(!term || this.saving || this.serviceSessionUnavailable) return;
            const requestSequence = ++this.scanRequestSequence;
            const state = this.remoteOptions.items;
            // Enter cancels the debounce and waits for this exact query, never for stale results.
            if(state.timer) { clearTimeout(state.timer); state.timer = null; }
            state.controller?.abort();
            state.term = term;
            await this.loadOptions("items", 1);
            if(requestSequence !== this.scanRequestSequence || this.posDisposed || this.search.trim() !== term || state.term !== term || state.error || state.loading || this.saving) return;
            const matches = this.options.items.records.filter(item => [item.barcode, item.internal_code].some(code => code != null && String(code).trim().toLocaleLowerCase() === term.toLocaleLowerCase()));
            if(matches.length === 1 && !state.hasMore) {
                this.addItem(matches[0]);
                this.search = "";
                await this.$nextTick();
                if(this.posDisposed) return;
                this.catalogNotice = `${matches[0].name} agregado al ticket.`;
                this.focusProductSearch();
            } else this.catalogNotice = "Selecciona el producto del catálogo para agregarlo al ticket.";
        },
        clearCart() {
            this.cart = [];
            this.resetPayments();
        },
        lineTotal(line) {
            return Utils.lineTotal(line.quantity, line.price);
        },
        fixedNumber(value, decimals = null) {
            return Utils.roundNumber(value, decimals);
        },
        currencySign(item = null) {
            return item?.currency?.sign || this.currencies[0]?.sign || "S/";
        },
        separatorNumber(value) {
            return Utils.separatorNumber(value || 0);
        },
        today() {
            return new Date().toISOString().slice(0, 10);
        },
        itemIsIgvExempt(item) {
            const value = item?.igv_exempt ?? item?.data?.igv_exempt ?? false;

            return [true, 1, "1", "true"].includes(value);
        },
        includesTax(item) {
            if(this.itemIsIgvExempt(item)) return false;

            const value = item?.price_includes_tax ?? item?.data?.price_includes_tax ?? true;

            return [true, 1, "1", "true"].includes(value);
        },
        itemIcon(item) {
            if(item?.type === "service") return "fa-solid fa-dumbbell";
            if(item?.type === "subscription") return "fa-solid fa-id-card";

            return "fa-solid fa-box-open";
        },
        itemImageStyle(item) {
            if(item?.type === "service") {
                return {
                    background: "color-mix(in srgb, var(--fg-warning-soft) 78%, var(--fg-surface))",
                    color: "var(--fg-warning)"
                };
            }

            if(item?.type === "subscription") {
                return {
                    background: "color-mix(in srgb, var(--fg-success-soft) 74%, var(--fg-surface))",
                    color: "var(--fg-success)"
                };
            }

            return {
                background: "color-mix(in srgb, var(--fg-primary-soft) 78%, var(--fg-surface))",
                color: "var(--fg-primary-hover)"
            };
        },
        itemCardStyle(item) {
            if(item?.type === "service") {
                return {
                    "--fg-pos-item-accent": "var(--fg-warning)",
                    "--fg-pos-item-hover": "color-mix(in srgb, var(--fg-warning-soft) 68%, var(--fg-surface))"
                };
            }

            if(item?.type === "subscription") {
                return {
                    "--fg-pos-item-accent": "var(--fg-success)",
                    "--fg-pos-item-hover": "color-mix(in srgb, var(--fg-success-soft) 68%, var(--fg-surface))"
                };
            }

            return {
                "--fg-pos-item-accent": "var(--fg-primary)",
                "--fg-pos-item-hover": "color-mix(in srgb, var(--fg-primary-soft) 68%, var(--fg-surface))"
            };
        },
        openItemDetail(item) {
            this.selectedItemDetail = item;
            Alerts.modals({type: "show", id: "fgPosItemDetailModal"});
        },
        itemTypeLabel(item) {
            if(item?.type === "service") return "Servicio";
            if(item?.type === "subscription") return "Membresía";

            return "Producto";
        },
        formattedItemCategories(item) {
            const categories = (item?.category_items || item?.categoryItems || [])
                .map(row => row.category?.name)
                .filter(Boolean);

            return categories.length ? categories.join(", ") : "Sin categorías";
        },
        boolLabel(value) {
            return value ? "Sí" : "No";
        },
        openSaleConfirmation() {
            if(this.saving || this.serviceSessionUnavailable) return;
            if(!this.cart.length) {
                Alerts.toastrs({type: "warning", subtitle: "Agrega al menos un producto, servicio o membresía al detalle."});
                return;
            }

            if(!this.hasOpenCashSessions) {
                this.setMobileView("ticket");
                Alerts.toastrs({type: "warning", subtitle: "Abre una caja para registrar ventas POS."});
                return;
            }
            if(this.posConfigurationIssue) {
                Alerts.toastrs({type: "warning", subtitle: this.posConfigurationIssue});
                return;
            }

            this.showPaymentEditor = Boolean(this.paymentReferenceIssue);
            Alerts.modals({type: "show", id: "fgPosSaleConfirmationModal"});
        },
        confirmSale() {
            if(this.saving) return;
            if(!this.canSubmit) {
                Alerts.toastrs({type: "warning", subtitle: this.paymentReferenceIssue || "Revisa los métodos de pago. El total pagado debe cuadrar con la venta."});
                return;
            }

            return this.submitSale();
        },
        addCustomerPostAction({response = null}) {
            if(!Requests.valid({result: response}) || !response?.data?.customer) return;

            const customer = response.data.customer;
            this.selectedCustomer = {...customer, label: customer.name};
        },
        buildPayload() {
            return {
                source_channel: "pos",
                service_session_id: this.serviceSessionId,
                branch_id: this.selectedBranch?.id,
                serie_id: this.selectedSerie?.id,
                warehouse_id: this.selectedWarehouse?.id,
                cash_session_id: this.selectedCashSession?.id,
                holder_id: this.selectedCustomer?.id,
                currency_id: this.currencies[0]?.id || this.cart[0]?.item?.currency_id,
                issue_date: this.today(),
                observation: "POS venta",
                details: this.cart.map(line => ({
                    item_id: line.item.id,
                    type: line.item.type,
                    currency_id: line.item.currency_id,
                    name: line.item.name,
                    quantity: line.quantity,
                    price: line.price,
                    igv_exempt: this.itemIsIgvExempt(line.item),
                    price_includes_tax: this.includesTax(line.item),
                    commission_type: line.item?.commission_type || (Number(line.item?.commission_rate || 0) > 0 ? "percentage" : "none"),
                    commission_value: Number(line.item?.commission_value ?? line.item?.commission_rate ?? 0),
                    observation: null
                })),
                taxes: this.taxSummary.map(tax => ({
                    tax_id: tax.tax_id,
                    rate: tax.rate,
                    calculation_type: tax.calculation_type,
                    operation_type: tax.operation_type,
                    is_required: tax.is_required,
                    quantity: tax.quantity,
                    base_amount: this.fixedNumber(tax.base_amount),
                    amount: this.fixedNumber(tax.amount)
                })),
                payments: this.payments.map(payment => ({
                    payment_method_id: payment.method?.id,
                    payment_method_variant_id: payment.variant?.code || null,
                    name: payment.variant?.label || payment.method?.label || payment.method?.name || null,
                    amount: this.fixedNumber(payment.amount || 0),
                    reference: this.paymentReference(payment),
                    note: null
                }))
            };
        },
        async submitSale() {
            if(this.saving) return;
            if(!this.canSubmit) {
                Alerts.toastrs({type: "warning", subtitle: this.paymentReferenceIssue || "Completa caja, cliente, pagos y productos. Los pagos deben cuadrar con el total."});
                return;
            }

            this.saving = true;
            Alerts.loading?.({message: "Generando venta"});

            this.saleError = "";
            let result;
            try {
                result = await Requests.post({route: this.config.routes.store, data: this.buildPayload()});
            } catch {
                this.saleError = "No pudimos confirmar el resultado del cobro. Comprueba el listado de ventas antes de volver a cobrar.";
                if(!this.posDisposed) Alerts.toastrs({type: "error", subtitle: this.saleError});
                return;
            } finally {
                this.saving = false;
                Alerts.close?.();
                window.Swal?.close?.();
            }
            if(this.posDisposed) return;
            if(!Requests.valid({result})) {
                this.saleError = !result?.bool && !result?.code
                    ? "No pudimos confirmar el resultado del cobro. Comprueba el listado de ventas antes de volver a cobrar."
                    : result?.data?.msg || "No fue posible registrar la venta. Revisa los datos y vuelve a intentarlo.";
                if(result?.errors || result?.data?.errors) {
                    this.saleError = "";
                    this.posFeedbackAbort?.abort();
                    this.posFeedbackAbort = new AbortController();
                    await presentFormErrors({signal: this.posFeedbackAbort.signal, errors: result.errors || result.data.errors, modalId: "fgPosSaleConfirmationModal", labels: {holder: "Cliente", cash_session: "Caja", details: "Productos", payments: "Pagos", serie: "Comprobante"}, reveal: field => {
                        if(field.startsWith("payments")) this.showPaymentEditor = true;
                    }});
                } else Alerts.toastrs({type: "error", subtitle: this.saleError});
                return;
            }
            Alerts.modals({type: "hide", id: "fgPosSaleConfirmationModal"});
            this.mobileView = "catalog";
            Alerts.toastrs({type: "success", subtitle: result.data?.msg || "Venta generada correctamente."});
            if(this.serviceSessionId) {
                this.serviceSessionCheckoutComplete = true;
                this.serviceSessionUnavailable = true;
                this.$nextTick(() => {
                    if(!this.posDisposed) this.$refs.serviceReturnLink?.focus();
                });
            }
            this.clearCart();
            this.serviceSessionId = null;
        }
    }
};
</script>
