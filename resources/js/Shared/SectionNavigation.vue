<template>
    <details ref="sectionNav" class="fg-section-navigation" :open="!compactNavigation" @click="onSectionClick" @keydown="onSectionKeydown" @toggle="revealSelectedSection">
        <summary ref="sectionSummary" class="fg-button fg-button--secondary fg-section-navigation__trigger"><span>Sección: {{ activeTabLabel }}</span><i v-if="hasErrors(modelValue)" class="fa-solid fa-circle-exclamation fg-required" aria-label="Contiene errores"/><span class="fg-chevron" aria-hidden="true"/></summary>
        <AppTabs ref="tabs" :model-value="modelValue" :tabs="displayTabs" :id-prefix="idPrefix" :controls-prefix="controlsPrefix" :shared-controls-id="sharedControlsId" :label="label" :has-errors="hasErrors" orientation="vertical" layout="content" @update:modelValue="$emit('update:modelValue', $event)"/>
    </details>
</template>
<script>
import AppTabs from "@/Shared/AppTabs.vue";
import "../../css/Shared/section-navigation.css";

export default {
    name: "SectionNavigation",
    components: {AppTabs},
    emits: ["update:modelValue"],
    props: {modelValue: {type: String, required: true}, tabs: {type: Array, required: true}, idPrefix: {type: String, required: true}, controlsPrefix: {type: String, default: ""}, sharedControlsId: {type: String, default: ""}, label: {type: String, required: true}, hasErrors: {type: Function, default: () => false}},
    data() {return {compactNavigation: false};},
    computed: {
        displayTabs() {return this.tabs.map(({id, label}) => ({id, label}));},
        activeTabLabel() {return this.tabs.find(tab => tab.id === this.modelValue)?.label || this.tabs[0]?.label || "";}
    },
    watch: {
        modelValue() {this.$nextTick(this.revealSelectedSection);}
    },
    mounted() {
        this.navigationMedia = typeof window !== "undefined" ? window.matchMedia?.("(max-width: 767.98px)") : null;
        this.navigationMedia?.addEventListener?.("change", this.updateNavigationMode);
        this.updateNavigationMode(this.navigationMedia || {matches: false});
        document.addEventListener?.("pointerdown", this.handleOutsideNavigation, true);
    },
    beforeUnmount() {
        this.closeSectionNavigation(false);
        this.navigationMedia?.removeEventListener?.("change", this.updateNavigationMode);
        document.removeEventListener?.("pointerdown", this.handleOutsideNavigation, true);
    },
    methods: {
        focusSelectedSection() {
            this.revealSelectedSection();
            const target = this.compactNavigation ? this.$refs.sectionSummary : this.$refs.tabs?.$el?.querySelector('[role="tab"][aria-selected="true"]');
            target?.focus({preventScroll: true});
        },
        revealSelectedSection() {
            if(this.compactNavigation && !this.$refs.sectionNav?.open) return;
            const viewport = this.$refs.tabs?.$el;
            const selected = viewport?.querySelector('[role="tab"][aria-selected="true"]');
            if(!selected || viewport.scrollHeight <= viewport.clientHeight) return;
            const bounds = viewport.getBoundingClientRect(), item = selected.getBoundingClientRect();
            if(item.top < bounds.top - 1) viewport.scrollBy({top: item.top - bounds.top, behavior: "instant"});
            else if(item.bottom > bounds.bottom + 1) viewport.scrollBy({top: item.bottom - bounds.bottom, behavior: "instant"});
        },
        updateNavigationMode({matches}) {
            const focusedInNavigation = this.$refs.sectionNav?.contains(document.activeElement);
            this.compactNavigation = Boolean(matches);
            this.$nextTick(() => {
                const navigation = this.$refs.sectionNav;
                if(!navigation) return;
                navigation.open = !this.compactNavigation;
                this.revealSelectedSection();
                if(focusedInNavigation) (this.compactNavigation ? this.$refs.sectionSummary : navigation.querySelector('[role="tab"][aria-selected="true"]'))?.focus({preventScroll: true});
            });
        },
        closeSectionNavigation(restoreFocus = true) {
            if(!this.compactNavigation || !this.$refs.sectionNav) return;
            this.$refs.sectionNav.open = false;
            if(restoreFocus) this.$nextTick(() => this.$refs.sectionSummary?.focus({preventScroll: true}));
        },
        onSectionClick(event) {
            const tab = event.target?.closest?.('[role="tab"]');
            if(tab && this.$refs.sectionNav?.contains(tab)) this.closeSectionNavigation();
        },
        onSectionKeydown(event) {
            if(event.key !== "Escape" || !this.compactNavigation || !this.$refs.sectionNav?.open) return;
            event.preventDefault(); event.stopPropagation();
            this.closeSectionNavigation();
        },
        handleOutsideNavigation(event) {
            if(this.compactNavigation && this.$refs.sectionNav?.open && !this.$refs.sectionNav.contains(event.target)) this.closeSectionNavigation(false);
        }
    }
};
</script>
