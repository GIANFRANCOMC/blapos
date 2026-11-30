<template>
    <FgResponsiveFilters
        id="cash-work-filters"
        class="fg-cash-filters"
        :class="{'fg-cash-filters--registers': view === 'registers'}"
        label="Filtros de caja"
        :loading="loading"
        @search="$emit('search')"
        @clear="$emit('clear')">
        <FgField v-if="view !== 'registers'" label="Caja de trabajo" input-id="cash-work-register">
            <FgSelect
                :model-value="registerId"
                :options="registers"
                :reduce="register => register.id"
                :clearable="false"
                :searchable="registers.length > 6"
                placeholder="Seleccione una caja"
                @update:model-value="$emit('update:registerId', $event)"/>
        </FgField>
        <div class="fg-field-cell">
            <SearchInput
                :model-value="filters.search"
                title="Búsqueda"
                :placeholder="view === 'registers' ? 'Nombre, código o sucursal' : 'Caja, responsable o referencia'"
                maxlength="120"
                @update:model-value="update('search', $event)"/>
        </div>
        <template v-if="view !== 'registers'">
            <InputDate
                title="Desde"
                :model-value="filters.date_from"
                :max="filters.date_to || null"
                @update:model-value="update('date_from', $event)"/>
            <InputDate
                title="Hasta"
                :model-value="filters.date_to"
                :min="filters.date_from || null"
                @update:model-value="update('date_to', $event)"/>
            <FgField label="Método de pago" input-id="cash-payment-filter">
                <FgSelect
                    :model-value="filters.payment_method_id"
                    :options="paymentMethods"
                    :reduce="method => method.id"
                    :searchable="paymentMethods.length > 6"
                    placeholder="Todos los métodos"
                    @update:model-value="update('payment_method_id', $event)"/>
            </FgField>
            <FgField v-if="view === 'sessions'" label="Estado" input-id="cash-status-filter">
                <FgSelect
                    :model-value="filters.status"
                    :options="statuses"
                    :reduce="status => status.id"
                    :searchable="false"
                    placeholder="Todos los estados"
                    @update:model-value="update('status', $event)"/>
            </FgField>
            <FgField v-if="view === 'movements'" label="Tipo de movimiento" input-id="cash-type-filter">
                <FgSelect
                    :model-value="filters.movement_type"
                    :options="movementTypes"
                    :reduce="type => type.id"
                    :searchable="false"
                    placeholder="Todos los movimientos"
                    @update:model-value="update('movement_type', $event)"/>
            </FgField>
        </template>
    </FgResponsiveFilters>
</template>

<script setup>
import FgResponsiveFilters from "@System/Components/Figma/FgResponsiveFilters.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import SearchInput from "@System/Components/Generics/SearchInput.vue";
import InputDate from "@System/Components/InputDate.vue";

const props = defineProps({view: String, filters: Object, registerId: [Number, String], registers: Array, paymentMethods: Array, statuses: Array, movementTypes: Array, loading: Boolean});
const emit = defineEmits(["update:filters", "update:registerId", "search", "clear"]);
const update = (field, value) => emit("update:filters", {...props.filters, [field]: value});
</script>
