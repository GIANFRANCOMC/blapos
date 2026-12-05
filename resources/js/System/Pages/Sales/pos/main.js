import "../../../../../css/System/fg/pos.css";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import { createApp } from "vue";

import App from "./main.vue";


createApp(App)
    .component("FgSelect", FgSelect)
    .component("FgListLoading", FgListLoading)
    .component("FgEmptyState", FgEmptyState)
    .mount("#app");
