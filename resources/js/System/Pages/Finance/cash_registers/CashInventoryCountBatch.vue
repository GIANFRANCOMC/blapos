<template>
    <section class="fg-cash-inventory-count" aria-labelledby="cashInventoryBatchTitle" data-validation-field="inventory_counts">
        <header class="fg-cash-inventory-count__header">
            <div>
                <strong id="cashInventoryBatchTitle">Conteo físico de inventario</strong>
                <span>Registra y guarda el conteo por lote antes de cerrar la caja principal.</span>
            </div>
            <FgButton
                icon="fa-solid fa-check-double"
                tone="secondary"
                :disabled="blocked || dirty"
                :loading="operation === 'fill'"
                @click="fillPending">
                Usar saldo del sistema en pendientes
            </FgButton>
        </header>

        <div class="fg-cash-inventory-count__summary" role="status">
            <span><strong>{{ formatCount(summary.counted) }} de {{ formatCount(summary.total) }}</strong> existencias contadas</span>
            <strong>{{ pendingCount ? `${formatCount(pendingCount)} pendientes` : 'Conteo completo' }}</strong>
        </div>

        <div class="fg-cash-inventory-count__header">
            <div class="form-check mb-0">
                <input
                    id="cashInventoryBatchPending"
                    class="form-check-input"
                    type="checkbox"
                    :checked="pendingOnly"
                    :disabled="closing || loading || busy || dirty"
                    @change="setPendingFilter($event.target.checked)">
                <label class="form-check-label" for="cashInventoryBatchPending">Solo pendientes</label>
            </div>
            <div v-if="dirty" class="fg-cash-inventory-batch__actions">
                <FgButton tone="secondary" :disabled="closing || loading || busy" @click="discardDraft">Descartar cambios</FgButton>
                <FgButton icon="fa-solid fa-floppy-disk" :disabled="blocked" :loading="operation === 'save'" @click="savePage">Guardar lote</FgButton>
            </div>
        </div>

        <p v-if="dirty" class="fg-cash__muted mb-0" role="status">
            Guarda o descarta los cambios del lote para cambiar de página o cerrar la caja.
        </p>
        <div v-if="notice" class="fg-cash-inventory-batch__notice" role="status">
            <p class="mb-0">{{ notice }}</p>
            <FgButton v-if="needsRefresh" tone="secondary" :disabled="closing || loading || busy" @click="loadPage()">Actualizar inventario</FgButton>
        </div>

        <FgListLoading v-if="loading" label="Consultando el inventario…"/>
        <FgEmptyState v-else-if="loadError" state="error" title="No se pudo consultar el inventario" :description="loadError">
            <FgButton tone="secondary" :disabled="closing || busy" @click="loadPage()">Volver a intentar</FgButton>
        </FgEmptyState>
        <ResponsiveTable v-else-if="page.data.length" class="fg-cash-inventory-batch__table">
            <table class="fg-table fg-cash-table mb-0" role="table" aria-label="Conteo físico por lote">
                <thead class="fg-table-header-surface" role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Producto y almacén</th>
                        <th scope="col" role="columnheader" class="text-end">Sistema</th>
                        <th scope="col" role="columnheader" class="text-end">Conteo real</th>
                        <th scope="col" role="columnheader" class="text-end">Diferencia</th>
                        <th scope="col" role="columnheader">Observación</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <tr v-for="row in page.data" :key="inventoryCountKey(row)" role="row">
                        <td role="cell" class="fg-cash-inventory-batch__item">
                            <strong>{{ row.item_name }}</strong>
                            <span v-if="row.item_internal_code || row.brand_name" class="fg-cash__muted d-block">
                                {{ [row.item_internal_code, row.brand_name].filter(Boolean).join(' · ') }}
                            </span>
                            <span class="d-block">{{ row.warehouse_name }}</span>
                            <strong v-if="row.needs_review" class="d-block">El saldo cambió. Revisa el conteo.</strong>
                        </td>
                        <td role="cell" class="text-end fw-medium" data-column="Sistema">
                            {{ stockNumber(row.system_quantity) }}
                        </td>
                        <td role="cell" data-column="Conteo real">
                            <InputNumber
                                :data-validation-field="rowField(row, 'counted_quantity')"
                                :model-value="entry(row).counted_quantity"
                                :min-value="quantityAttrs.minValue"
                                :max-value="quantityAttrs.maxValue"
                                :disabled="blocked || quantityAttrs.disabled"
                                :aria-label="`Conteo real de ${row.item_name} en ${row.warehouse_name}`"
                                has-text-bottom
                                :text-bottom-info="errors[rowField(row, 'counted_quantity')]"
                                @update:model-value="updateEntry(row, 'counted_quantity', $event)"/>
                        </td>
                        <td role="cell" class="text-end fw-medium" data-column="Diferencia">
                            {{ hasCountedQuantity(entry(row).counted_quantity) ? stockNumber(subtractText(entry(row).counted_quantity, row.system_quantity)) : '—' }}
                        </td>
                        <td role="cell" class="fg-cash-inventory-batch__observation" data-column="Observación">
                            <InputText
                                :data-validation-field="rowField(row, 'observation')"
                                :model-value="entry(row).observation || ''"
                                v-bind="observationAttrs"
                                :disabled="blocked || observationAttrs.disabled"
                                :aria-label="`Observación de ${row.item_name} en ${row.warehouse_name}`"
                                placeholder="Opcional"
                                has-text-bottom
                                :text-bottom-info="errors[rowField(row, 'observation')]"
                                @update:model-value="updateEntry(row, 'observation', $event)"/>
                        </td>
                    </tr>
                </tbody>
            </table>
        </ResponsiveTable>
        <p v-else class="fg-cash-inventory-count__empty mb-0" role="status">
            {{ pendingOnly && !cursor && pendingCount === 0 ? 'Todas las existencias tienen un conteo vigente.' : 'No hay existencias en esta página.' }}
        </p>
        <CursorPaginator
            v-if="cursor || page.next_cursor || page.prev_cursor"
            aria-label="Paginación del conteo de inventario"
            :pagination="pagination"
            :loading="loading"
            :failed="Boolean(loadError)"
            :has-cursor="Boolean(cursor)"
            singular="existencia"
            plural="existencias"
            @navigate="loadPage"
            @reset="loadPage(null)"/>
    </section>
</template>

<script>
import CursorPaginator from "@System/Components/CursorPaginator.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import InputNumber from "@System/Components/InputNumber.vue";
import InputText from "@System/Components/InputText.vue";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import {confirmAction} from "@System/Helpers/Alerts.js";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {fixedNumber, numericInputConfig, separatorNumber, subtractText} from "@/Shared/Numbers.js";
import {requestErrorMessage} from "@/Shared/RequestError.js";
import {hasCountedQuantity, inventoryCountDrafts, inventoryCountEntry, inventoryCountKey, requestInventoryCount} from "./cashInventoryCount.js";

const form = "cashInventoryCountBatch";
const fieldLabels = {inventory_counts: "Conteo físico", "inventory_counts.*.counted_quantity": "Conteo real", "inventory_counts.*.observation": "Observación del conteo"};

export default {
    components: {CursorPaginator, FgButton, FgEmptyState, FgListLoading, InputNumber, InputText, ResponsiveTable},
    props: {
        sessionId: {type: [Number, String], required: true},
        progress: {type: Object, required: true},
        routes: Object,
        draft: Object,
        closing: Boolean
    },
    emits: ["update:draft", "update:ready", "update:busy"],
    data() {
        return {
            summary: this.progress, page: {data: []}, cursor: this.draft?.cursor ?? null,
            pendingOnly: this.draft?.pendingOnly ?? true, drafts: {...this.draft?.entries},
            request: createLatestRequest(), active: true, loaded: false, loading: false, loadError: "",
            operation: "", notice: "", needsRefresh: false, reviewingClose: false, errors: {}
        };
    },
    computed: {
        pendingCount() { return this.summary.total - this.summary.counted; },
        dirty() { return Object.keys(this.drafts).length > 0; },
        busy() { return Boolean(this.operation); },
        blocked() { return this.closing || this.loading || this.busy || !this.loaded || this.needsRefresh; },
        ready() { return this.loaded && !this.loading && !this.busy && !this.needsRefresh && !this.reviewingClose && !this.dirty && this.pendingCount === 0; },
        editedRows() { return this.page.data.filter(row => this.drafts[inventoryCountKey(row)]); },
        editedIndexes() { return new Map(this.editedRows.map((row, index) => [inventoryCountKey(row), index])); },
        quantityAttrs() { return systemFieldAttrs(form, "inventory_counts.*.counted_quantity"); },
        observationAttrs() { return systemFieldAttrs(form, "inventory_counts.*.observation"); },
        pagination() {
            const available = !this.dirty && !this.busy && !this.closing;
            return {...this.page, next_page_url: available && this.page.next_cursor, prev_page_url: available && this.page.prev_cursor};
        }
    },
    watch: {
        ready: {immediate: true, handler(value) { this.$emit("update:ready", value); }},
        busy(value) { this.$emit("update:busy", value); }
    },
    mounted() { this.loadPage(); },
    beforeUnmount() { this.active = false; this.request.cancel(); },
    methods: {
        hasCountedQuantity, inventoryCountKey, subtractText,
        formatCount(value) { return separatorNumber(value, 0); },
        stockNumber(value) { return separatorNumber(value, numericInputConfig().maxDecimals); },
        entry(row) { return this.drafts[inventoryCountKey(row)] || row; },
        rowField(row, field) {
            const index = this.editedIndexes.get(inventoryCountKey(row));
            return index === undefined ? undefined : `inventory_counts.${index}.${field}`;
        },
        cacheDraft() { this.$emit("update:draft", {entries: this.drafts, cursor: this.cursor, pendingOnly: this.pendingOnly}); },
        updateEntry(row, field, value) {
            const key = inventoryCountKey(row);
            const entry = inventoryCountEntry({...this.entry(row), [field]: value});
            const sameQuantity = hasCountedQuantity(entry.counted_quantity) === hasCountedQuantity(row.counted_quantity)
                && (!hasCountedQuantity(entry.counted_quantity) || fixedNumber(entry.counted_quantity) === fixedNumber(row.counted_quantity));
            this.errors = {};
            if(sameQuantity && entry.observation === (row.observation || null)) delete this.drafts[key];
            else this.drafts[key] = entry;
            this.cacheDraft();
        },
        discardDraft() {
            this.drafts = {};
            this.errors = {};
            this.cacheDraft();
        },
        setPendingFilter(value) {
            if(this.loading || this.busy || this.closing || this.dirty) return;
            this.pendingOnly = value;
            return this.loadPage(null);
        },
        reviewPending(errors) {
            this.notice = errors?.[0] || "El inventario cambió. Revisa las existencias pendientes antes de cerrar la caja.";
            this.reviewingClose = true;
            this.pendingOnly = true;
            return this.loadPage(null);
        },
        async loadPage(cursor = this.cursor) {
            const ticket = this.request.start();
            this.loading = true;
            this.loaded = false;
            this.loadError = "";
            this.errors = {};
            this.cursor = cursor;
            this.cacheDraft();
            try {
                const page = await requestInventoryCount({routes: this.routes, action: "page", sessionId: this.sessionId, cursor,
                    pendingOnly: this.pendingOnly, signal: ticket.signal});
                if(!ticket.current()) return;
                const drafts = inventoryCountDrafts(page.data, this.drafts);
                if(Object.keys(drafts).length < Object.keys(this.drafts).length) {
                    this.notice = "El inventario cambió. Vuelve a registrar el conteo de las existencias actualizadas.";
                }
                this.drafts = drafts;
                this.cacheDraft();
                this.page = page;
                this.summary = page;
                this.needsRefresh = false;
                if(this.pendingCount) this.reviewingClose = false;
                this.loaded = true;
            } catch(error) {
                if(ticket.current()) this.loadError = requestErrorMessage(error, "Revisa tu conexión y vuelve a intentar.");
            } finally {
                if(ticket.current()) {
                    this.loading = false;
                    this.request.finish(ticket);
                }
            }
        },
        savePage() {
            if(this.blocked || !this.editedRows.length) return;
            const data = {inventory_counts: this.editedRows.map(row => {
                const entry = this.entry(row);
                return {...entry, counted_quantity: hasCountedQuantity(entry.counted_quantity) ? fixedNumber(entry.counted_quantity) : null};
            })};
            const errors = systemFormLimitErrors(form, data);
            if(Object.keys(errors).length) return this.showErrors(errors);
            return this.mutate("save", data);
        },
        async fillPending() {
            if(this.blocked || this.dirty) return;
            this.operation = "fill";
            try {
                const confirmed = await confirmAction({
                    title: "¿Usar saldo del sistema en pendientes?",
                    text: "Se registrará el saldo actual para las existencias pendientes o que requieren revisión. Los conteos vigentes se conservarán.",
                    icon: "warning",
                    confirmButtonText: "Usar saldo del sistema"
                });
                if(confirmed && this.active) await this.mutate("fill");
            } finally {
                this.operation = "";
            }
        },
        async mutate(action, data) {
            this.operation = action;
            this.notice = "";
            this.errors = {};
            try {
                const summary = await requestInventoryCount({routes: this.routes, action, sessionId: this.sessionId, data});
                if(!this.active) return;
                this.summary = summary;
                if(action === "fill") this.reviewingClose = false;
                this.discardDraft();
                this.notice = action === "save" ? "Lote guardado." : "Se aplicó el saldo del sistema. Completa manualmente las existencias que sigan pendientes.";
                await this.loadPage(action === "fill" && this.pendingOnly ? null : this.cursor);
            } catch(error) {
                if(!this.active) return;
                const errors = error.response?.data?.errors || {};
                this.needsRefresh = Boolean(errors.inventory_counts);
                this.notice = errors.inventory_counts?.[0] || requestErrorMessage(error, "No se pudo guardar el conteo. Vuelve a intentar.");
                if(Object.keys(errors).length) await this.showErrors(errors);
            } finally {
                this.operation = "";
            }
        },
        showErrors(errors) {
            this.errors = errors;
            return presentFormErrors({errors, root: this.$el, labels: fieldLabels});
        }
    }
};
</script>

<style scoped>
.fg-cash-inventory-batch__actions, .fg-cash-inventory-batch__notice { display: flex; flex-wrap: wrap; align-items: center; gap: var(--fg-space-2); }
.fg-cash-inventory-batch__observation { inline-size: 29%; }
.fg-cash-inventory-batch__item { overflow-wrap: anywhere; }
@media (max-width: 767.98px) {
    .fg-cash-inventory-batch__table table, .fg-cash-inventory-batch__table tbody { display: block; }
    .fg-cash-inventory-batch__table table { min-inline-size: 0; }
    .fg-cash-inventory-batch__table thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
    .fg-cash-inventory-batch__table tbody tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--fg-space-2); padding: var(--fg-space-3); }
    .fg-cash-inventory-batch__table tbody tr + tr { border-block-start: 1px solid var(--fg-border); }
    .fg-cash-inventory-batch__table td { padding: 0; border: 0; }
    .fg-cash-inventory-batch__table td.text-end { text-align: start !important; }
    .fg-cash-inventory-batch__table td[data-column]::before { display: block; content: attr(data-column); color: var(--fg-muted); font-size: var(--fg-help-size); }
    .fg-cash-inventory-batch__table td :deep(.fg-field) { min-inline-size: 0; }
    .fg-cash-inventory-batch__item, .fg-cash-inventory-batch__observation { grid-column: 1 / -1; inline-size: auto; }
}
</style>
