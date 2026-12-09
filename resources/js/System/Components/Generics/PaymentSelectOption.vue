<template>
    <span class="fg-payment-select-option">
        <img v-if="imageUrl" :src="imageUrl" alt="" class="fg-payment-select-option__image">
        <span>{{ label }}</span>
    </span>
</template>

<script>
import {paymentAssetUrl} from "@System/Helpers/CommercialPayments.js";

export default {
    props: {
        label: {type: String, default: ""},
        record: {type: Object, default: null}
    },
    computed: {
        imageUrl() {
            return paymentAssetUrl(this.record);
        }
    }
};
</script>
