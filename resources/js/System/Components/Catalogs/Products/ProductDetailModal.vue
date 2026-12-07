<template>
    <FormModal :modal-id="modalId" title="Ficha del producto" :show-submit="false" @hidden="closed">
        <template #body>
            <article v-if="record" class="fg-stack fg-product-detail">
                <header class="fg-section-heading fg-product-detail__identity">
                    <h3 class="fg-section-title">{{ record.name }}</h3>
                    <StatusBadge :status="record.status" :formatted-status="record.formatted_status"/>
                </header>

                <div class="fg-product-detail__overview">
                    <section class="fg-product-detail__section" :aria-labelledby="`${modalId}-data`">
                        <h4 :id="`${modalId}-data`" class="fg-section-title">Datos del producto</h4>
                        <dl class="fg-product-detail__data">
                            <div><dt>Código interno</dt><dd>{{ record.internal_code || '—' }}</dd></div>
                            <div v-if="record.barcode"><dt>Código de barras</dt><dd>{{ record.barcode }}</dd></div>
                            <div><dt>Precio de venta</dt><dd><CatalogPriceCell :record="record"/></dd></div>
                            <div><dt>IGV</dt><dd>{{ taxLabel }}</dd></div>
                            <div v-if="record.measurement_unit"><dt>Unidad de medida</dt><dd>{{ record.measurement_unit.name || record.measurement_unit.abbreviation }}</dd></div>
                            <div v-if="record.brand?.name"><dt>Marca</dt><dd>{{ record.brand.name }}</dd></div>
                            <div v-if="categories.length" class="fg-product-detail__full"><dt>Categorías</dt><dd>{{ categories.join(', ') }}</dd></div>
                            <div v-if="record.description" class="fg-product-detail__full"><dt>Descripción</dt><dd>{{ record.description }}</dd></div>
                        </dl>
                    </section>

                    <div class="fg-product-detail__section">
                        <h4 class="fg-section-title">Imágenes</h4>
                        <CatalogImageGallery :urls="record.image_urls" :name="record.name" :kind="record.is_dish ? 'recipe' : 'product'"/>
                    </div>
                </div>

                <section class="fg-product-detail__section fg-product-detail__inventory" :aria-labelledby="`${modalId}-inventory`">
                    <h4 :id="`${modalId}-inventory`" class="fg-section-title">Inventario por almacén</h4>
                    <template v-if="inventoryRows.length">
                        <div class="fg-stock-summary">
                            <span class="fg-help">{{ inventoryRows.length === 1 ? '1 almacén' : `${inventoryRows.length} almacenes` }}</span>
                            <span v-if="summary.alerts" class="fg-badge fg-badge--warning">{{ summary.alerts === 1 ? '1 almacén con alerta' : `${summary.alerts} almacenes con alerta` }}</span>
                            <span class="fg-stock-summary__total">
                                <span class="fg-help">Stock total</span>
                                <strong><QuantityValue :value="summary.total" :unit="record.measurement_unit"/></strong>
                            </span>
                        </div>
                        <ProductWarehouseInventory :rows="inventoryRows" :measurement-unit="record.measurement_unit"/>
                    </template>
                    <FgEmptyState v-else-if="inventoryAvailable" title="Sin inventario registrado" description="Este producto aún no tiene existencias asignadas a un almacén."/>
                    <p v-else class="fg-help">El inventario no está disponible para esta ficha.</p>
                </section>
            </article>
        </template>
    </FormModal>
</template>

<script>
import CatalogImageGallery from "@System/Components/Catalogs/CatalogImageGallery.vue";
import CatalogPriceCell from "@System/Components/Catalogs/CatalogPriceCell.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import QuantityValue from "@System/Components/Generics/QuantityValue.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import ProductWarehouseInventory from "./ProductWarehouseInventory.vue";
import {summarizeProductStock} from "./productInventory.js";

let modalInstances = 0;

export default {
    name: "ProductDetailModal",
    components: {CatalogImageGallery, CatalogPriceCell, FgEmptyState, FormModal, ProductWarehouseInventory, QuantityValue, StatusBadge},
    emits: ["fallback-focus"],
    data() {
        return {modalId: `product-detail-${++modalInstances}`, record: null, opener: null};
    },
    computed: {
        taxLabel() {
            if(this.record.igv_exempt) return "Exonerado de IGV";
            return this.record.price_includes_tax ? "Incluido en el precio" : "Se añade al precio";
        },
        categories() {
            return (this.record.category_items ?? []).map(item => item.category?.name).filter(Boolean);
        },
        inventoryAvailable() {
            return Array.isArray(this.record?.warehouse_items);
        },
        summary() {
            return summarizeProductStock(this.record);
        },
        inventoryRows() {
            if(!this.inventoryAvailable) return [];

            return this.record.warehouse_items.map(item => ({
                warehouse_id: item.warehouse_id,
                branch_name: item.warehouse?.branch?.name ?? "Sucursal no disponible",
                warehouse_name: item.warehouse?.name ?? "Almacén no disponible",
                initial_stock: item.quantity ?? 0,
                minimum_stock: item.minimum_stock ?? 0
            })).sort((first, second) =>
                first.branch_name.localeCompare(second.branch_name, "es") ||
                first.warehouse_name.localeCompare(second.warehouse_name, "es")
            );
        }
    },
    methods: {
        open(record, opener) {
            if(!record?.id || this.record) return;
            this.record = record;
            this.opener = opener;
            Alerts.modals({type: "show", id: this.modalId});
        },
        closed() {
            const opener = this.opener;
            this.record = null;
            this.opener = null;
            if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true});
            else this.$emit("fallback-focus");
        }
    }
};
</script>
