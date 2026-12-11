<template>
    <section class="fg-master-data fg-skeleton" role="status" aria-live="polite" aria-busy="true" aria-label="Cargando datos maestros">
        <span class="visually-hidden">Cargando datos maestros</span>

        <div class="fg-tabs fg-master-data__tabs" aria-hidden="true">
            <div class="fg-tabs__list">
                <span v-for="index in 7" :key="index" class="fg-tabs__item">
                    <span class="fg-skeleton-line fg-master-skeleton__tab-label"></span>
                </span>
            </div>
        </div>

        <div class="fg-master-data__workspace" aria-hidden="true">
            <header class="fg-master-data__header">
                <span class="fg-master-skeleton__header-copy">
                    <span class="fg-skeleton-line fg-master-skeleton__title"></span>
                    <span class="fg-skeleton-line fg-master-skeleton__subtitle"></span>
                </span>
                <div v-if="showCreate || showUpdate" class="fg-page-header__actions">
                    <span class="fg-skeleton-line fg-master-skeleton__header-button"></span>
                    <span v-if="showCreate" class="fg-skeleton-line fg-master-skeleton__header-button"></span>
                </div>
            </header>

            <div class="fg-filters fg-filter-grid fg-master-data__filters">
                <div v-for="index in 2" :key="index" class="fg-catalog-skeleton__field">
                    <span class="fg-catalog-skeleton__label"><span class="fg-skeleton-line"/></span>
                    <span class="fg-skeleton-control"><span class="fg-skeleton-line fg-catalog-skeleton__value"/></span>
                </div>
                <div class="fg-filter-bar__actions"><FgSkeletonFilterActions/></div>
            </div>

            <RecordListSection title="Registros de configuraciones">
                <template #heading="{headingId}">
                    <h3 :id="headingId" class="fg-section-title"><span class="fg-skeleton-line fg-master-skeleton__title"/></h3>
                    <span class="fg-skeleton-control fg-master-skeleton__order"><span class="fg-skeleton-line fg-catalog-skeleton__value"/></span>
                </template>
                <template #table>
                    <table class="fg-table fg-record-table fg-master-data__table">
                        <thead><tr><th scope="col">Registro</th><th scope="col">Detalle</th><th scope="col" class="fg-align-center">Estado</th>
                            <th v-if="showUpdate" scope="col" class="fg-master-data__actions"><span class="visually-hidden">Acciones</span></th></tr></thead>
                        <tbody><tr class="fg-table__state"><td :colspan="showUpdate ? 4 : 3"><FgListLoading label="Cargando configuraciones…"/></td></tr></tbody>
                    </table>
                </template>
            </RecordListSection>
        </div>
    </section>
</template>

<script setup>
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgSkeletonFilterActions from "@System/Components/Figma/FgSkeletonFilterActions.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";

defineProps({showCreate: Boolean, showUpdate: Boolean});
</script>
