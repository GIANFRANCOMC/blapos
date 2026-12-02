<template>
    <svg class="fg-empty-illustration" viewBox="0 0 200 112" fill="none" aria-hidden="true" focusable="false">
        <path class="fg-empty-illustration__wash" d="M25 55C20 30 45 15 72 20c23 4 34-12 60-7 26 5 50 27 41 51-8 22-35 22-60 29-32 9-81-6-88-38Z"/>
        <ellipse class="fg-empty-illustration__ground" cx="100" cy="99" rx="74" ry="5"/>
        <path class="fg-empty-illustration__trail" d="M24 71c-14-15 0-39 19-36M168 24c21 0 25 21 14 32"/>
        <g transform="rotate(-9 82 56)">
            <rect class="fg-empty-illustration__back" x="48" y="19" width="65" height="75" rx="8"/>
        </g>
        <path class="fg-empty-illustration__paper" d="M69 15h43l20 20v52a8 8 0 0 1-8 8H69a8 8 0 0 1-8-8V23a8 8 0 0 1 8-8Z"/>
        <path class="fg-empty-illustration__fold" d="M112 15v14a6 6 0 0 0 6 6h14"/>
        <rect class="fg-empty-illustration__accent" x="74" y="34" width="22" height="5" rx="2.5"/>
        <path class="fg-empty-illustration__rule" d="M75 50h42M75 62h31M75 74h20"/>
        <circle class="fg-empty-illustration__badge-border" cx="142" cy="76" r="26"/>
        <circle class="fg-empty-illustration__badge" cx="142" cy="76" r="22"/>
        <g v-if="state === 'error'" class="fg-empty-illustration__on-brand">
            <path d="M142 64v14" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
            <circle cx="142" cy="85" r="1.8" fill="currentColor"/>
        </g>
        <g v-else transform="translate(131 61) scale(.78)" class="fg-empty-illustration__on-brand">
            <path fill="currentColor" d="M0 0h5v7H0zM0 8h5v30l-5-6V8Zm1 1v22l3 4V9H1ZM7 0h10c7 0 11 4 11 10 0 3.8-1.5 6.3-4.3 8 3.8 1.9 5.8 5.1 5.8 9.4 0 6.5-4.9 10.6-12.2 10.6H7v-5h10.3c4.6 0 7.2-2.1 7.2-5.7 0-3.8-2.6-5.8-7.2-5.8H7v-5h10c3.9 0 6-2 6-5.9S20.9 5 17 5H7V0Z" fill-rule="evenodd"/>
        </g>
        <path class="fg-empty-illustration__spark" d="M160 15v10m-5-5h10M34 79v6m-3-3h6"/>
        <circle class="fg-empty-illustration__accent" cx="41" cy="18" r="3"/>
        <circle class="fg-empty-illustration__ground" cx="177" cy="88" r="3"/>
    </svg>
</template>

<script setup>
defineProps({state: {type: String, default: "empty", validator: value => ["empty", "error"].includes(value)}});
</script>

<style scoped>
.fg-empty-illustration { display: block; flex: none; inline-size: min(176px, 100%); block-size: auto; }
.fg-empty-illustration__wash, .fg-empty-illustration__fold { fill: var(--fg-primary-soft); }
.fg-empty-illustration__ground { fill: var(--fg-border); }
.fg-empty-illustration__back { fill: var(--fg-primary-soft); stroke: var(--fg-primary-muted); stroke-width: 1.5; }
.fg-empty-illustration__paper { fill: var(--fg-surface); stroke: var(--fg-primary); stroke-width: 1.5; stroke-linejoin: round; }
.fg-empty-illustration__fold { stroke: var(--fg-primary); stroke-width: 1.5; stroke-linejoin: round; }
.fg-empty-illustration__accent { fill: var(--fg-info); }
.fg-empty-illustration__rule { stroke: var(--fg-border-strong); stroke-width: 3; stroke-linecap: round; }
.fg-empty-illustration__badge-border { fill: var(--fg-surface); stroke: var(--fg-primary-soft); stroke-width: 2; }
.fg-empty-illustration__badge { fill: var(--fg-primary); }
.fg-empty-illustration__on-brand { color: var(--fg-surface); }
.fg-empty-illustration__spark { stroke: var(--fg-info); stroke-width: 2; stroke-linecap: round; }
.fg-empty-illustration__trail { stroke: var(--fg-primary-muted); stroke-width: 1.5; stroke-linecap: round; stroke-dasharray: 3 5; }
</style>
