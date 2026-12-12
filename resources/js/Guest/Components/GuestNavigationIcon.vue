<template>
    <svg class="fg-guest-navigation-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">
        <use :href="`#fg-guest-icon-${name}`"/>
    </svg>
</template>

<script setup>
defineProps({
    name: {type: String, required: true}
});
</script>
