<template>
    <dl class="fg-cash-overview fg-skeleton" aria-hidden="true">
        <div v-for="index in 3" :key="index" class="fg-cash-overview__item">
            <dt class="fg-cash-overview__label fg-cash-overview-skeleton__label-row">
                <span class="fg-skeleton-line fg-cash-overview-skeleton__label"/>
            </dt>
            <dd class="fg-cash-overview__value fg-cash-overview-skeleton__value">
                <span class="fg-skeleton-line"/>
            </dd>
        </div>
    </dl>
</template>

<style scoped>
.fg-cash-overview-skeleton__label-row { display: flex; align-items: center; }
.fg-cash-overview-skeleton__label { inline-size: min(10ch, 100%); block-size: 0.75em; }
.fg-cash-overview-skeleton__value { display: flex; align-items: center; }
.fg-cash-overview-skeleton__value > span { inline-size: 2ch; block-size: 0.75em; }
</style>
