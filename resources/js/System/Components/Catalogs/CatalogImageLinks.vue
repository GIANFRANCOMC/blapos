<template>
    <FgField data-validation-field="image_urls" label="Imágenes por enlaces" :error="errors?.image_urls || (changed ? localErrors.image_urls : null)" :help="`${urls.length} de ${limit} enlaces. La primera imagen será la portada. Puedes cambiar el orden con los botones.${urls.length > limit && !changed ? ' La galería actual se conserva; para cambiarla, reduce los enlaces al máximo vigente.' : ''}`">
        <template #default="{id, describedBy}">
            <div :id="id" class="catalog-image-links" role="group" aria-label="Imágenes por enlaces" :aria-describedby="describedBy" tabindex="-1">
                <p v-if="!urls.length" class="fg-help">Sin imágenes. Agrega un enlace para mostrar una portada en el catálogo y los puntos de venta.</p>
                <article v-for="(url, index) in urls" :key="index" class="catalog-image-links__row" :data-image-index="index">
                    <div class="catalog-image-links__preview"><CatalogImage :src="previewUrls[index] || ''" :alt="`Vista previa de la imagen ${index + 1}`"/></div>
                    <div class="catalog-image-links__content">
                        <span v-if="index === 0" class="fg-badge">Portada</span>
                        <InputText :data-validation-field="`image_urls.${index}`" :model-value="url" :title="`Enlace de imagen ${index + 1}`" inputmode="url" :maxlength="limits.maxLength" :length-unit="limits.lengthUnit" :show-char-counter="false" placeholder="https://ejemplo.com/imagen.jpg" :disabled="disabled" has-text-bottom :text-bottom-info="errors?.[`image_urls.${index}`] || (touched[index] && localErrors[`image_urls.${index}`]) || []" :help="`Usa un enlace directo de hasta ${limits.maxLength} caracteres.`" @update:model-value="update(index, $event)" @blur="commitPreview(index)" @enterKeyPressed="commitPreview(index)"/>
                        <div class="catalog-image-links__actions">
                            <button type="button" class="fg-button fg-button--secondary" :disabled="disabled || index === 0" :aria-label="`Mover imagen ${index + 1} hacia arriba`" @click="move(index, -1)">Mover arriba</button>
                            <button type="button" class="fg-button fg-button--secondary" :disabled="disabled || index === urls.length - 1" :aria-label="`Mover imagen ${index + 1} hacia abajo`" @click="move(index, 1)">Mover abajo</button>
                            <button type="button" class="fg-button fg-button--secondary fg-icon-danger" :disabled="disabled" :aria-label="`Quitar imagen ${index + 1}`" @click="remove(index)">Quitar</button>
                        </div>
                    </div>
                </article>
                <button ref="addButton" type="button" class="fg-button fg-button--secondary" :disabled="disabled || urls.length >= limit" @click="add">Agregar enlace de imagen</button>
            </div>
        </template>
    </FgField>
</template>
<script>
import FgField from '@System/Components/Figma/FgField.vue';
import InputText from '@System/Components/InputText.vue';
import CatalogImage from './CatalogImage.vue';
import {catalogImageValidation, catalogImagesChanged, isCatalogImageUrl, validateCatalogImageUrls} from '@/Shared/catalogImages.js';

export default {
    components: {FgField, InputText, CatalogImage},
    emits: ['update:modelValue'],
    props: {modelValue: {type: Array, default: () => []}, originalValue: {type: Array, default: () => []}, maximum: {type: [String, Number], default: 10}, validation: Object, disabled: Boolean, errors: {type: Object, default: () => ({})}},
    data() { return {touched: {}, previewUrls: [], pendingUrls: null}; },
    watch: {
        modelValue: {
            immediate: true,
            handler(values) {
                // Edits update the form immediately; image requests wait until the URL is committed.
                if(this.pendingUrls && JSON.stringify(values) === JSON.stringify(this.pendingUrls)) { this.pendingUrls = null; return; }
                this.pendingUrls = null;
                this.previewUrls = (Array.isArray(values) ? values : []).map(value => this.previewUrl(value));
            }
        }
    },
    computed: {
        urls() { return Array.isArray(this.modelValue) ? this.modelValue : []; },
        limits() { return catalogImageValidation(this.validation, this.maximum); },
        limit() { return this.limits.maxItems; },
        changed() { return catalogImagesChanged(this.urls, this.originalValue); },
        localErrors() { return validateCatalogImageUrls(this.urls, this.maximum, this.validation); }
    },
    methods: {
        previewUrl(raw) {
            const url = typeof raw === 'string' ? raw.trim() : '';
            return isCatalogImageUrl(url, this.limits.maxLength) ? url : '';
        },
        commitPreview(index) {
            this.touched[index] = true;
            this.previewUrls[index] = this.previewUrl(this.urls[index]);
        },
        update(index, value) {
            if(this.disabled) return;
            const urls = [...this.urls]; urls[index] = value; this.pendingUrls = urls; this.$emit('update:modelValue', urls);
        },
        focusRow(index) {
            this.$nextTick(() => { const field = this.$el.querySelector(`[data-image-index="${index}"] input`); (field || this.$refs.addButton)?.focus(); });
        },
        add() {
            if(this.disabled || this.urls.length >= this.limit) return;
            const index = this.urls.length; this.$emit('update:modelValue', [...this.urls, '']); this.focusRow(index);
        },
        remove(index) {
            if(this.disabled) return;
            const urls = this.urls.filter((_, position) => position !== index); this.$emit('update:modelValue', urls); this.touched = {}; this.focusRow(Math.min(index, urls.length - 1));
        },
        move(index, direction) {
            const next = index + direction;
            if(this.disabled || next < 0 || next >= this.urls.length) return;
            const urls = [...this.urls]; [urls[index], urls[next]] = [urls[next], urls[index]];
            this.$emit('update:modelValue', urls); this.touched = {}; this.focusRow(next);
        }
    }
};
</script>
<style scoped>
.catalog-image-links { display: grid; gap: var(--fg-space-3); min-width: 0; }
.catalog-image-links__row { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: var(--fg-space-3); padding: var(--fg-space-3); border: 1px solid var(--fg-border); border-radius: var(--fg-radius); }
.catalog-image-links__preview { inline-size: 6rem; block-size: 6rem; overflow: hidden; border-radius: var(--fg-radius); background: var(--fg-table-head); }
.catalog-image-links__preview > * { inline-size: 100%; block-size: 100%; }
.catalog-image-links__content { display: grid; gap: var(--fg-space-2); min-width: 0; }
.catalog-image-links__content > .fg-badge { justify-self: start; }
.catalog-image-links__actions { display: flex; flex-wrap: wrap; gap: var(--fg-space-2); }
.catalog-image-links > .fg-button { justify-self: start; }
@media (max-width: 575px) { .catalog-image-links__row { grid-template-columns: minmax(0, 1fr); } }
</style>
