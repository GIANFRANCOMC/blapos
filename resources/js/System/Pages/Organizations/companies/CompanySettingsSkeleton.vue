<template>
    <main class="fg-company-settings fg-company-skeleton fg-skeleton" role="status" aria-live="polite" aria-label="Cargando empresa">
        <span class="visually-hidden">Cargando empresa</span>
        <section class="fg-company-settings__panel" aria-hidden="true">
            <div class="fg-editor fg-company-settings__editor">
                <div class="fg-company-skeleton__sections">
                    <span v-for="index in 3" :key="index" class="fg-skeleton-line fg-company-skeleton__section"></span>
                </div>
                <div class="fg-company-settings__content fg-grid">
                    <div v-for="index in 6" :key="index" :class="['fg-company-skeleton__field', {'fg-company-settings__full': index > 4}]">
                        <span class="fg-skeleton-line fg-company-skeleton__label"></span>
                        <span class="fg-skeleton-control"><span class="fg-skeleton-line fg-company-skeleton__value"></span></span>
                    </div>
                </div>
            </div>
            <footer class="fg-company-settings__footer">
                <span class="fg-skeleton-line fg-company-skeleton__button"></span>
            </footer>
        </section>
    </main>
</template>
