<template>
    <div class="fg-cash-overview fg-skeleton" aria-hidden="true">
        <article v-for="index in 3" :key="index" class="fg-cash-overview__item">
            <span class="fg-cash-overview-skeleton__label-row" :class="index === 1 ? 'fg-status' : 'fg-field__label'">
                <span class="fg-skeleton-line fg-cash-overview-skeleton__label"/>
            </span>
            <strong class="fg-cash-overview-skeleton__value">
                <span class="fg-skeleton-line"/>
            </strong>
            <span class="fg-catalog-skeleton__label"><span class="fg-skeleton-line"/></span>
        </article>
    </div>
</template>

<style scoped>
.fg-cash-overview-skeleton__label-row { display: flex; align-items: center; min-block-size: 1lh; }
.fg-cash-overview-skeleton__label { inline-size: 10ch; block-size: 0.75em; }
.fg-cash-overview-skeleton__value { display: flex; align-items: center; min-block-size: 1.5em; }
.fg-cash-overview-skeleton__value > span { inline-size: 2ch; block-size: 0.75em; }
</style>
