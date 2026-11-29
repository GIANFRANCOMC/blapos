<template>
    <div class="fg-workspace-skeleton fg-skeleton" role="status" aria-live="polite">
        <span class="fg-sr-only">Cargando Inicio</span>

        <div class="fg-workspace__welcome" aria-hidden="true">
            <div class="fg-workspace__welcome-copy">
                <span class="fg-skeleton-line fg-workspace-skeleton__title"></span>
            </div>
            <span class="fg-skeleton-line fg-workspace__search fg-workspace-skeleton__search"></span>
        </div>

        <div class="fg-workspace__pending" aria-hidden="true">
            <div class="fg-workspace__pending-heading">
                <span class="fg-skeleton-line fg-workspace-skeleton__side-title"></span>
                <span class="fg-skeleton-line fg-workspace__pending-refresh fg-workspace-skeleton__overview-action"></span>
            </div>
            <div class="fg-workspace__pending-list">
                <div v-for="index in 3" :key="index" class="fg-workspace__pending-row">
                    <span class="fg-workspace__overview-icon fg-skeleton-line"></span>
                    <span class="fg-workspace__pending-copy">
                        <span class="fg-skeleton-line fg-workspace-skeleton__company-name"></span>
                        <span class="fg-skeleton-line fg-workspace-skeleton__action-description"></span>
                    </span>
                    <span class="fg-workspace__pending-state fg-skeleton-line fg-workspace-skeleton__overview-state"></span>
                    <span class="fg-workspace__pending-action fg-skeleton-line fg-workspace-skeleton__overview-action"></span>
                </div>
            </div>
        </div>

        <div class="fg-workspace__layout" aria-hidden="true">
            <div class="fg-workspace__main">
                <div class="fg-workspace__section">
                    <div class="fg-workspace__section-heading fg-workspace-skeleton__heading">
                        <span class="fg-skeleton-line fg-workspace-skeleton__section-label"></span>
                    </div>
                    <div class="fg-workspace__links">
                        <div v-for="index in 6" :key="index" class="fg-workspace__link">
                            <span class="fg-skeleton-line fg-workspace-skeleton__action-icon"></span>
                            <span class="fg-workspace__link-copy">
                                <span class="fg-skeleton-line fg-workspace-skeleton__action-title"></span>
                                <span class="fg-skeleton-line fg-workspace-skeleton__action-description"></span>
                            </span>
                            <span class="fg-skeleton-line fg-workspace-skeleton__action-arrow"></span>
                        </div>
                    </div>
                </div>

                <div v-if="showFavorites" class="fg-workspace__favorites">
                    <span class="fg-skeleton-line fg-workspace-skeleton__side-title"></span>
                    <div class="fg-workspace__favorites-list">
                        <span v-for="index in 2" :key="index" class="fg-workspace__favorite fg-workspace-skeleton__favorite">
                            <span class="fg-skeleton-line fg-workspace-skeleton__favorite-label"></span>
                        </span>
                    </div>
                    <span class="fg-workspace__favorites-config fg-workspace-skeleton__favorites-config">
                        <span class="fg-skeleton-line fg-workspace-skeleton__favorite-label"></span>
                    </span>
                </div>
            </div>

            <div class="fg-workspace__aside">
                <div class="fg-workspace__panel fg-workspace__context fg-workspace__resources">
                    <span class="fg-skeleton-line fg-workspace-skeleton__side-title"></span>
                    <div class="fg-workspace__resource-list">
                        <div v-for="index in 3" :key="index" class="fg-workspace__resource-link">
                            <span class="fg-workspace__overview-icon fg-skeleton-line"></span>
                            <span class="fg-workspace__resource-copy">
                                <span class="fg-skeleton-line fg-workspace-skeleton__company-name"></span>
                                <span class="fg-skeleton-line fg-workspace-skeleton__company-document"></span>
                            </span>
                            <span class="fg-skeleton-line fg-workspace-skeleton__action-arrow"></span>
                        </div>
                    </div>
                </div>
                <div class="fg-workspace__panel fg-workspace__context">
                    <span class="fg-skeleton-line fg-workspace-skeleton__side-title"></span>
                    <div class="fg-workspace__company-summary">
                        <span class="fg-skeleton-line fg-workspace-skeleton__logo"></span>
                        <span class="fg-workspace-skeleton__company-head-copy">
                            <span class="fg-skeleton-line fg-workspace-skeleton__company-name"></span>
                            <span class="fg-skeleton-line fg-workspace-skeleton__company-document"></span>
                        </span>
                    </div>
                    <div class="fg-workspace__company-disclosure fg-workspace-skeleton__disclosure">
                        <span class="fg-skeleton-line fg-workspace-skeleton__section-label"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    props: {
        showFavorites: {type: Boolean, default: true}
    }
};
</script>
