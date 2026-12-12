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

            <RecordListSection title="Configuraciones registradas">
                <template #heading="{headingId}">
                    <h3 :id="headingId" class="fg-section-title"><span class="fg-skeleton-line fg-master-skeleton__title"/></h3>
                    <span class="fg-skeleton-control fg-master-skeleton__order"><span class="fg-skeleton-line fg-catalog-skeleton__value"/></span>
                </template>
                <template #table>
                    <MasterDataTable resource-code="company-settings" :can-edit="showUpdate" loading loading-label="Cargando configuraciones…"/>
                </template>
            </RecordListSection>
        </div>
    </section>
</template>

<script setup>
import FgSkeletonFilterActions from "@System/Components/Figma/FgSkeletonFilterActions.vue";
import RecordListSection from "@System/Components/Generics/RecordListSection.vue";
import MasterDataTable from "./MasterDataTable.vue";

defineProps({showCreate: Boolean, showUpdate: Boolean});
</script>
