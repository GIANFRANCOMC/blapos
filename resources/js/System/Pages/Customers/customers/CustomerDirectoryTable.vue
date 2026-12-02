<template>
    <ResponsiveTable :aria-busy="loading">
        <table class="fg-table fg-customer-table fg-entity-table--directory fg-record-table" role="table">
            <colgroup><col style="width: 17%"><col style="width: 24%"><col style="width: 34%"><col style="width: 11%"><col style="width: 14%"></colgroup>
            <thead role="rowgroup"><tr role="row">
                <th scope="col" role="columnheader">Identificación</th><th scope="col" role="columnheader">Cliente</th><th scope="col" role="columnheader">Contacto</th>
                <th scope="col" role="columnheader" class="fg-align-center">Estado</th><th scope="col" role="columnheader"><span class="visually-hidden">Acciones</span></th>
            </tr></thead>
            <tbody role="rowgroup">
                <RecordListStateRow v-if="loading || failed || !records.length" :column-count="5" :loading="loading" :failed="failed" loading-label="Buscando clientes…"
                    error-title="No se pudieron consultar los clientes" :error-description="error"
                    :empty-title="hasCursor ? 'No hay clientes en esta página' : hasFilters ? 'No encontramos clientes con estos filtros' : 'Aún no hay clientes registrados'"
                    :empty-description="hasCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar.' : hasFilters ? 'Prueba con otro dato o limpia los filtros.' : 'Agrega un cliente o importa tu directorio para comenzar.'" @retry="$emit('retry')">
                    <FgButton v-if="hasFilters" tone="secondary" @click="$emit('clear')">Limpiar filtros</FgButton>
                </RecordListStateRow>
                <tr v-else v-for="record in records" :key="record.id" role="row">
                    <td class="fg-entity-table__identification-cell" role="cell">
                        <span class="fg-record-table__label" aria-hidden="true">Documento</span>
                        <span class="fg-record-table__value"><span class="fg-entity-identifier__label">{{ record.identity_document_type?.code?.toUpperCase() || record.identity_document_type?.name || 'Documento' }}</span>
                            <span class="fg-customer-table__document">{{ record.document_number || '—' }}</span>
                        </span>
                    </td>
                    <td class="fg-record-table__identity" role="cell">
                        <span class="fg-entity-table__name" v-text="record.name"/>
                    </td>
                    <td role="cell"><span class="fg-record-table__label" aria-hidden="true">Contacto</span>
                        <div class="fg-record-table__value fg-customer-table__stack">
                            <span v-if="record.email" class="fg-customer-table__value"><span class="visually-hidden">Correo: </span>{{ record.email }}</span>
                            <span v-if="record.phone_number" class="fg-customer-table__value"><span class="visually-hidden">Celular: </span>{{ record.phone_number }}</span>
                            <span v-if="!record.email && !record.phone_number" class="fg-customer-table__muted">Sin datos de contacto</span>
                        </div>
                    </td>
                    <td class="fg-record-table__state" role="cell"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
                    <td class="fg-record-table__actions" role="cell">
                        <div class="fg-customer-directory__actions">
                        <FgButton v-if="actions.view" tone="link" class="fg-button--small" :aria-label="`Ver ficha de ${record.name}`" @click="$emit('view', record)">Ver ficha</FgButton>
                        <TableActionsDropdown :label="`Acciones de ${record.name}`">
                            <li v-if="actions.update"><button type="button" class="fg-menu__item" @click="$emit('edit', record)">Editar cliente</button></li>
                            <li v-if="actions.view"><button type="button" class="fg-menu__item" @click="$emit('carnet', record)">Carnet</button></li>
                            <li v-if="canRegisterFingerprint"><button type="button" class="fg-menu__item" @click="$emit('fingerprint', record)">Registrar huella</button></li>
                        </TableActionsDropdown>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </ResponsiveTable>
</template>
<script setup>
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
defineProps({records: {type: Array, default: () => []}, loading: Boolean, failed: Boolean, error: String, hasFilters: Boolean, hasCursor: Boolean, actions: {type: Object, required: true}, canRegisterFingerprint: Boolean});
defineEmits(["view", "edit", "carnet", "fingerprint", "retry", "clear"]);
</script>
