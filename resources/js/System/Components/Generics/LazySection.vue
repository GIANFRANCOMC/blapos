<template>
    <component v-if="section" :is="section" ref="content" v-bind="componentProps"/>
    <FgListLoading v-else-if="loading" :label="loadingLabel"/>
    <FgEmptyState v-else-if="failed" state="error" :title="errorTitle" description="Revisa tu conexión y vuelve a intentarlo."><FgButton tone="secondary" @click="load">Volver a intentar</FgButton></FgEmptyState>
</template>
<script>
import {markRaw} from "vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";

// Cache code only, never customer records. Failed downloads remain retryable.
const sectionLoads = new WeakMap();
function loadSection(loader) {
    if(sectionLoads.has(loader)) return sectionLoads.get(loader);
    const pending = Promise.resolve().then(loader).then(module => {
        const component = module?.default || module;
        if(!component || !["object", "function"].includes(typeof component)) throw new TypeError("No se pudo identificar el componente de la sección.");
        return markRaw(component);
    }).catch(error => {sectionLoads.delete(loader); throw error;});
    sectionLoads.set(loader, pending);
    return pending;
}

export default {
    name: "LazySection",
    inheritAttrs: false,
    components: {FgListLoading, FgEmptyState, FgButton},
    props: {loader: {type: Function, required: true}, active: {type: Boolean, default: true}, componentProps: {type: Object, default: () => ({})}, loadingLabel: {type: String, default: "Cargando sección…"}, errorTitle: {type: String, default: "No se pudo cargar esta sección"}},
    data() {return {section: null, loading: false, failed: false, generation: 0};},
    watch: {
        active: {immediate: true, handler(value) {if(!value) this.cancelRequests({preserve: true}); else if(!this.section && !this.loading) this.load();}},
        loader() {this.cancelRequests(); this.section = null; this.failed = false; if(this.active) this.load();}
    },
    beforeUnmount() {this.cancelRequests();},
    methods: {
        async load() {
            if(!this.active || this.loading || this.section) return;
            const generation = ++this.generation;
            this.loading = true; this.failed = false;
            try {
                const section = await loadSection(this.loader);
                if(generation === this.generation && this.active) this.section = section;
            } catch {
                if(generation === this.generation && this.active) this.failed = true;
            } finally {if(generation === this.generation) this.loading = false;}
        },
        markDirty(options) {this.$refs.content?.markDirty?.(options);},
        cancelRequests(options = {}) {
            this.generation += 1; this.loading = false;
            this.$refs.content?.cancelRequests?.(options);
            this.$refs.content?.suspend?.(options);
        }
    }
};
</script>
