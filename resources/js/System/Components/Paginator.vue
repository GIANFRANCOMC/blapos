<template>
    <CursorPaginator v-if="cursorMode" :aria-label="$attrs['aria-label']" :pagination="pagination"
        :singular="singular" :plural="plural" :loading="loading" :failed="failed" :has-cursor="hasCursor"
        @navigate="$emit('clickPage', {url: $event})" @reset="$emit('clickPage', {url: null})"/>
    <div v-else-if="!loading && pagination.data?.length" class="fg-pagination">
        <ListResultCount :pagination="pagination" :loading="loading" :singular="singular" :plural="plural"/>
        <nav v-if="shouldShowPaginator" :aria-label="$attrs['aria-label'] || 'Navegación de páginas'"><ul class="fg-pagination__links">
            <li v-for="(link, index) in displayLinks" :key="itemKey(link, index)"><button type="button" class="fg-pagination__button" :aria-label="ariaLabel(link, index)" :aria-current="link.active ? 'page' : undefined" :disabled="!navigable(link)" @click="onPageClick(link)">{{ displayLabel(link, index) }}</button></li>
        </ul></nav>
    </div>

</template>

<script>
import ListResultCount from "./Generics/ListResultCount.vue";
import CursorPaginator from "./CursorPaginator.vue";

export default {
    name: "Paginator",
    inheritAttrs: false,
    components: {ListResultCount, CursorPaginator},
    emits: ["clickPage"],
    props: {
        singular: {type: String, default: "registro"},
        plural: {type: String, default: "registros"},
        pagination: {type: Object, required: true},
        loading: {type: Boolean, default: false},
        cursor: Boolean,
        hasCursor: Boolean,
        failed: Boolean,
        links: {
            type: Array,
            required: false,
            default: () => []
        }
    },
    watch: {
        links: {
            handler(list) {
                if(list != null && !Array.isArray(list)) {
                    console.warn("[Paginator] la prop \"links\" debe ser un array");
                }
            },
            immediate: true,
            deep: true
        }
    },
    computed: {
        cursorMode() {
            return this.cursor || this.pagination.pagination_type === "cursor";
        },
        displayLinks() {
            return this.buildWindowedLinks(this.links);
        },
        shouldShowPaginator() {
            if(!Array.isArray(this.links) || this.links.length === 0) return false;

            return this.displayLinks.some(link => link.active || this.parsePageNumber(link.label) !== null);
        }
    },
    methods: {
        stripHtml(value) {
            return String(value).replace(/<[^>]+>/g, "").trim();
        },
        parsePageNumber(label) {
            if(label == null) return null;

            const text = this.stripHtml(label);

            if(text === "..." || text === "…") return null;

            const n = parseInt(text, 10);

            return Number.isFinite(n) ? n : null;
        },
        isPreviousLink(index) {
            return index === 0;
        },
        isNextLink(index) {
            return index === this.displayLinks.length - 1;
        },
        displayLabel(link, index) {
            if(link?.kind === "first") return "Primera";
            if(link?.kind === "last") return "Última";

            const pageNumber = this.parsePageNumber(link?.label);

            if(pageNumber !== null) return String(pageNumber);
            if(link?.kind === "previous" || this.isPreviousLink(index)) return "Anterior";
            if(link?.kind === "next" || this.isNextLink(index)) return "Siguiente";

            return this.stripHtml(link?.label ?? "...");
        },
        ariaLabel(link, index) {
            const label = this.displayLabel(link, index);

            if(link?.kind === "first") return this.ariaDisabled(link) ? "Primera página no disponible" : "Ir a la primera página";
            if(link?.kind === "last") return this.ariaDisabled(link) ? `Última página, ${link.lastPage}, no disponible` : `Ir a la última página, ${link.lastPage}`;
            if(link?.active) return `Página actual, ${label}`;
            if(this.ariaDisabled(link)) return `${label} no disponible`;

            return `Ir a ${label.toLowerCase()}`;
        },
        buildPageUrl(baseUrl, page) {
            if(!baseUrl) return null;

            try {
                const u = new URL(baseUrl, window.location.origin);

                u.searchParams.set("page", String(page));

                return `${u.pathname}${u.search}${u.hash}`;
            } catch {
                return baseUrl;
            }
        },
        buildWindowedLinks(raw) {
            if(!Array.isArray(raw) || raw.length === 0) return [];

            if(raw.length < 3) return raw;

            // Anterior/Siguiente aparte; solo páginas numéricas.
            const windowSize = 5;
            const prevLink = raw[0];
            const nextLink = raw[raw.length - 1];
            const middle = raw.slice(1, -1);
            const templateUrl = raw.find(item => item.url)?.url ?? null;

            const pageMap = new Map();
            let lastPage = 1;

            for(const item of middle) {
                const n = this.parsePageNumber(item.label);

                if(n === null) continue;

                pageMap.set(n, item);
                lastPage = Math.max(lastPage, n);
            }

            if(pageMap.size === 0) return raw;

            const activeItem = middle.find(item => item.active);
            let current = activeItem ? this.parsePageNumber(activeItem.label) : null;

            if(current === null) current = pageMap.keys().next().value ?? 1;

            const half = Math.floor(windowSize / 2);
            let start = Math.max(1, Math.min(current - half, lastPage - windowSize + 1));
            let end = Math.min(lastPage, start + windowSize - 1);

            if(end - start < windowSize - 1) start = Math.max(1, end - windowSize + 1);

            const windowLinks = [];

            for(let p = start; p <= end; p++) {
                const existing = pageMap.get(p);

                if(existing) {
                    windowLinks.push({...existing, active: p === current});
                } else {
                    windowLinks.push({
                        url: this.buildPageUrl(templateUrl, p),
                        label: String(p),
                        active: p === current
                    });
                }
            }

            return [
                {kind: "first", label: "Primera", url: current > 1 ? this.buildPageUrl(templateUrl, 1) : null, active: false},
                {...prevLink, kind: "previous"},
                ...windowLinks,
                {...nextLink, kind: "next"},
                {kind: "last", label: "Última", lastPage, url: current < lastPage ? this.buildPageUrl(templateUrl, lastPage) : null, active: false}
            ];
        },
        itemKey(link, index) {
            const label = typeof link?.label === "string" ? this.stripHtml(link.label) : index;

            return `${index}-${link?.url ?? "no-url"}-${label}`;
        },
        navigable(link) {
            return !this.loading && !!(link?.url && !link.active);
        },
        ariaDisabled(link) {
            return !link?.active && !link?.url;
        },
        onPageClick(link) {
            if(!this.navigable(link)) return;

            this.$emit("clickPage", {url: link.url});
        }
    }
};
</script>
