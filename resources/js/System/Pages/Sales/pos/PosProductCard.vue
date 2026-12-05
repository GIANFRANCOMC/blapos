<template>
    <article class="pos-product" :class="{'pos-product--selected': quantity > 0}">
        <div class="pos-product__summary">
            <div v-if="item.image_urls?.[0]" class="pos-product__cover">
                <CatalogImage :src="item.image_urls[0]"/>
            </div>
            <div class="pos-product__identity">
                <small>{{ item.internal_code || 'Sin código' }} · {{ item.type === 'service' ? 'Servicio' : item.type === 'subscription' ? 'Membresía' : 'Producto' }}</small>
                <ProductIdentity :product="item" variant="expandable"/>
            </div>
        </div>
        <strong class="pos-product__price">{{ sign }} {{ price }}</strong>
        <div class="pos-product__actions">
            <button type="button" class="fg-button fg-button--secondary" :aria-label="`Ver detalle de ${item.name}`" @click="$emit('detail', item)">Detalle</button>
            <button type="button" class="fg-button" :disabled="disabled" :aria-label="`Agregar ${item.name} al ticket`" @click="$emit('add', item)"><span>Agregar<template v-if="quantity"> · {{ quantity }}</template></span></button>
        </div>
    </article>
</template>
<script>
import CatalogImage from '@System/Components/Catalogs/CatalogImage.vue';
import ProductIdentity from '@System/Components/Generics/ProductIdentity.vue';
export default {
    components: {CatalogImage, ProductIdentity},
    emits: ['detail', 'add'],
    props: {item: {type: Object, required: true}, quantity: {type: Number, default: 0}, sign: String, price: String, disabled: Boolean}
};
</script>
