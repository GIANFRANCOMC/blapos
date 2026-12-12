<template>
    <svg class="platform-navigation-icon" viewBox="0 0 24 24" width="16" height="16" fill="none"
         stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
         aria-hidden="true" focusable="false">
        <path v-for="path in navigationPaths[name]" :key="path" :d="path"/>
    </svg>
</template>

<script setup>
defineProps({
    name: {type: String, required: true}
});

const navigationPaths = {
    tenants: [
        "M4 20.5h16M6 20.5V5a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v15.5",
        "M10 8h.01m4 0h.01M10 11.5h.01m4 0h.01M10.5 20.5v-5h3v5"
    ],
    httpErrors: [
        "M10 19H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4M3 8h18",
        "M16.6 11.75a.5.5 0 0 1 .8 0l4 7.5a.5.5 0 0 1-.4.75h-8a.5.5 0 0 1-.4-.75l4-7.5Z",
        "M17 14.7v1.05m0 2.05h.01"
    ],
    profile: [
        "M15.5 8a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z",
        "M4.5 20a7.5 7.5 0 0 1 15 0Z"
    ]
};
</script>
