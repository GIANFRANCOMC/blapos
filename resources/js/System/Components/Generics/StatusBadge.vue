<template>
    <span :class="badgeClasses" v-text="displayStatus"></span>
</template>

<script>
import { getStatusLabel, getStatusLabelClasses } from "@System/Helpers/ModuleConstants.js";

export default {
    name: "StatusBadge",
    props: {
        /** Código de estado (p. ej. active, pending). Si es null, se usa variante secondary. */
        status: {
            type: String,
            default: null
        },
        /** Etiqueta del módulo. Cuando falta, se usa la etiqueta de estado común. */
        formattedStatus: {
            type: String,
            default: null
        },
        /** Mapa estado → modificador (success, danger, …) que se fusiona con el mapa global. */
        customVariants: {
            type: Object,
            default: () => ({})
        }
    },
    computed: {
        badgeClasses() {
            return getStatusLabelClasses(this.status, this.customVariants);
        },
        displayStatus() {
            return getStatusLabel(this.status, this.formattedStatus);
        }
    }
};
</script>

