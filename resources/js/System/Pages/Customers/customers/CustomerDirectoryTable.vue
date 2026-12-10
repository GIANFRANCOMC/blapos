<template>
    <ResponsiveTable :aria-busy="loading">
        <table class="fg-table fg-customer-table fg-entity-table--directory fg-record-table" role="table">
            <colgroup><col style="width: 17%"><col :style="{width: actions.view ? '24%' : '50%'}"><col v-if="actions.view" style="width: 34%"><col style="width: 11%"><col :style="{width: actions.view ? '14%' : '22%'}"></colgroup>
            <thead role="rowgroup"><tr role="row">
                <th scope="col" role="columnheader">Identificación</th><th scope="col" role="columnheader">Cliente</th><th v-if="actions.view" scope="col" role="columnheader">Contacto</th>
                <th scope="col" role="columnheader" class="fg-align-center">Estado</th><th scope="col" role="columnheader"><span class="visually-hidden">Acciones</span></th>
            </tr></thead>
            <tbody role="rowgroup">
                <RecordListStateRow :illustration="!hasCursor && hasFilters ? 'search' : 'people'" v-if="loading || failed || !records.length" :column-count="actions.view ? 5 : 4" :loading="loading" :failed="failed" loading-label="Cargando clientes…"
                    error-title="No se pudieron consultar los clientes" :error-description="error"
                    :empty-title="hasCursor ? 'No hay clientes en esta página' : hasFilters ? 'No encontramos clientes con estos filtros' : 'Aún no hay clientes registrados'"
                    :empty-description="hasCursor ? 'Los registros pueden haber cambiado. Vuelve al inicio para continuar.' : hasFilters ? 'Prueba con otro dato o limpia los filtros.' : actions.create || actions.import ? 'Agrega un cliente o importa tu directorio para comenzar.' : 'Los clientes registrados estarán disponibles aquí para consultar su información.'" @retry="$emit('retry')">
                    <template v-if="hasCursor" #default><FgButton tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                    <template #error-actions><FgButton v-if="hasCursor" tone="secondary" @click="$emit('reset')">Volver al inicio</FgButton></template>
                </RecordListStateRow>
                <tr v-else v-for="record in records" :key="record.id" role="row">
                    <td class="fg-entity-table__identification-cell" role="cell">
                        <span class="fg-record-table__label" aria-hidden="true">Documento</span>
                        <div class="fg-record-table__value fg-record-codes">
                            <small>{{ record.identity_document_type?.code?.toUpperCase() || record.identity_document_type?.name || 'Documento' }}</small>
                            <span>{{ record.document_number || '—' }}</span>
                        </div>
                    </td>
                    <td class="fg-record-table__identity" role="cell">
                        <span class="fg-entity-table__name" v-text="record.name"/>
                    </td>
                    <td v-if="actions.view" role="cell"><span class="fg-record-table__label" aria-hidden="true">Contacto</span>
                        <div class="fg-record-table__value fg-customer-table__stack">
                            <span v-if="record.email" class="fg-customer-table__value"><span class="visually-hidden">Correo: </span>{{ record.email }}</span>
                            <span v-if="record.phone_number" class="fg-customer-table__value"><span class="visually-hidden">Celular: </span>{{ record.phone_number }}</span>
                            <span v-if="!record.email && !record.phone_number" class="fg-customer-table__muted">Sin datos de contacto</span>
                        </div>
                    </td>
                    <td class="fg-record-table__state" role="cell"><StatusBadge :status="record.status" :formatted-status="record.formatted_status"/></td>
                    <td class="fg-record-table__actions" role="cell">
                        <div class="fg-customer-directory__actions">
                        <FgButton v-if="canViewWorkspace" tone="link" class="fg-button--small" :aria-label="`Ver ficha de ${record.name}`" @click="$emit('view', record)">Ver ficha</FgButton>
                        <TableActionsDropdown v-if="actions.update || canRegisterFingerprint" :label="`Acciones de ${record.name}`">
                            <li v-if="actions.update"><button type="button" class="dropdown-item fg-menu__item" @click="$emit('edit', record)">Editar cliente</button></li>
                            <li v-if="canRegisterFingerprint"><button type="button" class="dropdown-item fg-menu__item" @click="$emit('fingerprint', record)">Registrar huella</button></li>
                        </TableActionsDropdown>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </ResponsiveTable>
</template>
<script setup>
import {computed} from "vue";
import {canOpenCustomerWorkspace} from "./customerWorkspace.js";
import ResponsiveTable from "@/Shared/ResponsiveTable.vue";
import RecordListStateRow from "@System/Components/Generics/RecordListStateRow.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";
const props = defineProps({records: {type: Array, default: () => []}, loading: Boolean, failed: Boolean, error: String, hasFilters: Boolean, hasCursor: Boolean, actions: {type: Object, required: true}, canRegisterFingerprint: Boolean});
const canViewWorkspace = computed(() => canOpenCustomerWorkspace(props.actions));
defineEmits(["view", "edit", "fingerprint", "retry", "reset"]);
</script>
